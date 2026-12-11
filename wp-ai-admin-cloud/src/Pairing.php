<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/** Cloud-initiated browser proof uses a one-use code; Native requires a live WP admin session and the trusted Cloud referrer. */
final class Pairing {
    public const CALLBACK='https://wpaiadmin.ru/wpai-cloud/pair/callback';
    public static function gatewayUrl(): string {
        return Security::home(home_url('/'));
    }
    public static function callbackUrl(): string {
        return rtrim(self::gatewayUrl(),'/').'/wpai-cloud/pair/callback';
    }
    public function __construct(private readonly Core $core,private readonly Vault $vault,private readonly PairingTransport $transport) {}
    private static function key(string $state): string {
        if(!preg_match('/^[A-Za-z0-9_-]{43}$/D',$state))throw new Fault('invalid_pairing_state');
        return 'wpai_pair_request_'.hash('sha256',$state);
    }
    private function pending(string $state,int $now): array {
        $value=get_option(self::key($state),null);
        if(!is_array($value)||($value['expires']??0)<=$now)throw new Fault('pairing_request_expired',410);
        return $value;
    }
    public function checkSite(string $owner,string $home,int $now): array {
        $home=Security::home($home);$this->core->ensureAccount($owner);$this->core->throttle($owner,'pairing_check',$now,10);
        $cap=$this->transport->pairing($home,'capabilities');
        if(($cap['protocol']??null)!=='wpai-browser-pairing-v1'||($cap['site_url']??null)!==$home)throw new Fault('pairing_client_update_required',422);
        $version=$cap['plugin_version']??'';
        return ['site_url'=>$home,'protocol'=>'wpai-browser-pairing-v1','plugin_version'=>is_string($version)&&preg_match('/^[0-9][A-Za-z0-9.+_-]{0,63}$/D',$version)?$version:'unknown','pairing_available'=>true];
    }
    public function start(string $owner,string $home,string $label,int $now): string {
        self::callbackUrl(); // Require a canonical public HTTPS Cloud Core origin.
        $home=Security::home($home);$this->core->ensureAccount($owner);$this->core->throttle($owner,'pairing_start',$now,10);
        $cap=$this->transport->pairing($home,'capabilities');
        if(($cap['protocol']??null)!=='wpai-browser-pairing-v1'||($cap['site_url']??null)!==$home)throw new Fault('pairing_client_update_required',422);
        $state=Security::b64(random_bytes(32));$verifier=Security::b64(random_bytes(32));
        preg_match('/^.{0,100}/us',$label,$labelMatch);
        $record=['owner'=>$owner,'home'=>$home,'label'=>$labelMatch[0]??('Аккаунт '.$owner),'challenge'=>Security::b64(hash('sha256',$verifier,true)),'expires'=>$now+600,'verifier'=>$this->vault->seal($verifier,'pairing:'.$state)];
        if(!add_option(self::key($state),$record,'',false))throw new Fault('pairing_request_conflict',409);
        wp_schedule_single_event($record['expires'],'wpai_gateway_pair_cleanup',[self::key($state)]);
        return $home.'/wp-admin/admin-post.php?action=oai_gateway_pair&state='.rawurlencode($state);
    }
    /**
     * Both sides derive the same site-scoped read key from the one-use pairing
     * state and the PKCE verifier that already travelled over the pinned back
     * channel. It authorizes only the read-only usage projection.
     */
    public static function siteStatusKey(string $state,string $verifier): string {
        return hash_hmac('sha256','wpai-site-status-v1|'.$state,$verifier);
    }
    public function descriptor(string $state,int $now): array {
        $r=$this->pending($state,$now);
        $descriptor=['protocol'=>'wpai-browser-pairing-v1','state'=>$state,'site_url'=>$r['home'],'gateway'=>self::gatewayUrl(),'callback'=>self::callbackUrl(),'account_id'=>$r['owner'],'account_label'=>$r['label'],'challenge'=>$r['challenge'],'expires'=>$r['expires']];
        $public=$this->core->signingPublicKey();
        if($public!==null) {
            $descriptor['signing_public_key']=$public;
            $descriptor['signing_key_id']=(string)$this->core->signingKeyId();
            $descriptor['usage_projection']='wpai-site-usage-v1';
        }
        return $descriptor;
    }
    private function claim(string $owner,string $state,int $now): array {
        $r=$this->pending($state,$now);
        if($r['owner']!==$owner)throw new Fault('pairing_account_mismatch',403);
        // delete_option's database delete is the atomic winner even if two requests read the same cached option.
        if(!delete_option(self::key($state)))throw new Fault('pairing_request_already_used',409);
        return $r;
    }
    public function cancel(string $owner,string $state,int $now): void { $this->claim($owner,$state,$now); }
    public function complete(string $owner,string $state,string $code,int $now): array {
        if(!preg_match('/^[A-Za-z0-9_-]{43}$/D',$code))throw new Fault('invalid_pairing_code');
        // Keep the Cloud-side state until the remote exchange and local
        // registration both succeed. A timeout after Native consumes the
        // one-use code must remain retryable; Native returns the same
        // credential for an authenticated idempotent retry.
        $r=$this->pending($state,$now);
        if($r['owner']!==$owner)throw new Fault('pairing_account_mismatch',403);
        $verifier=$this->vault->open($r['verifier'],'pairing:'.$state);
        $reply=$this->transport->pairing($r['home'],'exchange',['state'=>$state,'code'=>$code,'verifier'=>$verifier,'callback'=>self::callbackUrl()]);
        if(($reply['site_url']??null)!==$r['home']||!is_string($reply['token']??null)||!preg_match('/^oai_pair_[A-Za-z0-9_-]{43}$/D',$reply['token']))throw new Fault('invalid_pairing_response',502);
        $result=$this->core->connect($owner,$r['home'],$reply['token'],$now,true,hash('sha256',self::siteStatusKey($state,$verifier)));
        // Retain the short-lived Cloud state until its scheduled expiry.
        // This makes the final browser callback redirect retryable too: if
        // the browser loses the success response, the same state/code can
        // safely complete again through Native's idempotent exchange and the
        // site's idempotent Core::connect() path.
        return $result;
    }
}
