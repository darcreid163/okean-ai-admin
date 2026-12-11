<?php
declare(strict_types=1);

// HTTP regression fixture: WordPress session validation is stubbed, cookie path
// selection is performed by the real HTTP client. Never load this in WordPress.
namespace WPAICloudGateway {
    function wp_generate_uuid4(): string { $b=bin2hex(random_bytes(16)); return substr($b,0,8).'-'.substr($b,8,4).'-4'.substr($b,13,3).'-8'.substr($b,17,3).'-'.substr($b,20,12); }
    require_once dirname(__DIR__).'/src/Time.php';
    require_once dirname(__DIR__).'/src/QuotaPolicy.php';
    final class Fault extends \RuntimeException { public function __construct(public string $reason,public int $status=400){parent::__construct($reason);} }
    final class Settings {
        public static function endpoint(): string {return 'https://wpaiadmin.ru/mcp';}
        // The fixture represents an active server-issued FREE licence.
        // Legacy beta allowlist cookies must not block a registered user.
        public static function eligible(string $owner): bool {return true;}
        public static function account(string $owner): void {}
    }
    final class Core {
        public const MAX_SITES=50;
        public function ensureAccount(string $owner): void {}
        public function sites(string $owner): array {
            $sites=[['home'=>'https://owned.example','id'=>'owned-site']];
            if(($_COOKIE['fixture_connected']??'')==='1')$sites[]=['home'=>'https://okean.market','id'=>'second-site'];
            return $sites;
        }
        public function usage(string $owner,int $now): array {
            $policy=json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
            $plan=($_COOKIE['fixture_plan']??'')==='free'?'free':'pro';
            $terms=QuotaPolicy::terms($policy,['plan'=>$plan,'quota_scheme'=>(($_COOKIE['fixture_quota']??'')==='legacy'?QuotaPolicy::LEGACY:QuotaPolicy::CURRENT)]);
            $activeSites=count($this->sites($owner));
            return QuotaPolicy::window($terms,strtotime('2026-10-22T12:00:00Z'))+$terms+
                ['plan'=>$plan,'used'=>7,'reserved'=>1,'remaining'=>$terms['limit']-8,'timezone'=>'Europe/Moscow','policy_version'=>$policy['version'],'batch_available'=>false,'site_limit'=>50,'active_sites'=>$activeSites,'sites_over_limit'=>$activeSites>50];
        }
        public function ledger(string $owner,int $limit=50,?array $allowedSiteIds=null): array {
            $rows=[
                ['request_key'=>'fixture-private-request-key','site_id'=>'owned-site','period'=>'2026-10-22','tool'=>'wp_get_site','state'=>'succeeded','policy_version'=>'fixture-v1','created_at'=>1792670400,'updated_at'=>1792670400,'charged_units'=>1],
                ['request_key'=>'fixture-private-uncertain-key','site_id'=>'second-site','period'=>'2026-10-22','tool'=>'elementor_create_draft','state'=>'uncertain','policy_version'=>'fixture-v1','created_at'=>1792670460,'updated_at'=>1792670460,'charged_units'=>null,'pending_units'=>1]
            ];
            return array_slice($rows,0,max(1,min(100,$limit)));
        }
        public function connect(string $owner,string $home,string $token,int $now): void {echo '<p>fixture-connect-called</p>';}
    }
    final class Security {public static function canonical(mixed $value): string {return json_encode($value,JSON_THROW_ON_ERROR);}}
    final class WordPress {
        public static function operatorCore(): Core {
            if(($_COOKIE['fixture_gateway']??'')==='off')throw new Fault('cloud_not_configured');
            return new Core();
        }
        public static function oauth(): object {return new class {
            public function authorization(array $input): array {
                if(($_COOKIE['fixture_oauth']??'')!=='ready')throw new Fault('fixture-consent-reached');
                return ['client_id'=>'fixture-client','client_name'=>'ChatGPT fixture','redirect_uri'=>(getenv('WPAI_BROWSER_NATIVE_ORIGIN')?:'https://client.example').'/oauth-client/callback?existing=one','resource'=>'https://wpaiadmin.ru/mcp','challenge'=>str_repeat('a',43),'scopes'=>['mcp:read','mcp:write'],'state'=>'state+and&value'];
            }
            public function approve(string $owner,array $auth,array $sites,int $now): string {
                if($owner!=='7'||$sites!==['owned-site','second-site'])throw new Fault('invalid_site_consent');
                return str_repeat('c',43);
            }
        };}
        public static function pairing(): object {return new class {
            public function start(string $owner,string $home,string $label,int $now): string {
                if(!in_array($home,['https://okean.market','https://wpaiadmin.ru'],true))throw new Fault('invalid_site_input');
                $origin=$home==='https://wpaiadmin.ru'?home_url(''):(getenv('WPAI_BROWSER_NATIVE_ORIGIN')?:'https://other.example');
                return $origin.'/fixture-site-consent?state='.str_repeat('s',43);
            }
            public function checkSite(string $owner,string $home,int $now): array {
                if($home!=='https://okean.market')throw new Fault('invalid_site_input');
                return ['site_url'=>$home,'plugin_version'=>'2.1.12','protocol'=>'wpai-browser-pairing-v1','pairing_available'=>true];
            }
            public function complete(string $owner,string $state,string $code,int $now): void {
                if($owner!=='7'||$state!==str_repeat('s',43)||$code!==str_repeat('c',43))throw new Fault('invalid_pairing_response');
                setcookie('fixture_connected','1',['path'=>'/','httponly'=>true,'samesite'=>'Lax']);
            }
        };}
    }
}
namespace {
    function home_url(string $path=''): string {return 'http://'.$_SERVER['HTTP_HOST'].$path;}
    function is_ssl(): bool {return true;} // Production still requires real HTTPS.
    function nocache_headers(): void {header('Cache-Control: no-store');}
    function status_header(int $code): void {http_response_code($code);}
    function is_user_logged_in(): bool {return ($_COOKIE['wordpress_logged_in_fixture']??'')==='validated-session';}
    function get_current_user_id(): int {return is_user_logged_in()?7:0;}
    function wp_get_current_user(): object {return (object)['display_name'=>'Fixture owner'];}
    function wp_unslash(mixed $value): mixed {return is_array($value)?array_map('wp_unslash',$value):(is_string($value)?stripslashes($value):$value);}
    function add_query_arg(array $query,string $url): string {return $url.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);}
    function wp_login_url(string $redirect='',bool $reauth=false): string {return add_query_arg(['redirect_to'=>$redirect]+($reauth?['reauth'=>'1']:[]),home_url('/wp-login.php'));}
    function wp_safe_redirect(string $url,int $code=302,string $by=''): void {header('Location: '.$url,true,$code);}
    function wp_redirect(string $url,int $code=302,string $by=''): void {header('Location: '.$url,true,$code);}
    function auth_redirect(): void { // Emulates the old admin-cookie guard.
        if(($_COOKIE['wordpress_admin_fixture']??'')!=='validated-session'){wp_safe_redirect(wp_login_url(home_url($_SERVER['REQUEST_URI']),true));exit;}
    }
    function esc_html(string $value): string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
    function esc_attr(string $value): string {return esc_html($value);}
    function esc_url(string $value): string {return esc_html($value);}
    function wp_nonce_field(string $action,string $name): void {echo '<input name="'.esc_attr($name).'" value="fixture-nonce">';}
    function check_admin_referer(string $action,string $name): void {if(($_POST[$name]??'')!=='fixture-nonce'){status_header(403);exit('fixture-invalid-nonce');}}
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-login'){
        setcookie('wordpress_logged_in_fixture','validated-session',['path'=>'/','httponly'=>true,'samesite'=>'Lax']);
        setcookie('wordpress_admin_fixture','validated-session',['path'=>'/wp-admin','httponly'=>true,'samesite'=>'Lax']);
        wp_safe_redirect(home_url('/wpai-cloud/connect'));exit;
    }
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/wpai-cloud/oauth/authorize' && ($_SERVER['HTTP_X_WPAI_CSP_CONTROL']??'')==='1' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
        ob_start();
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        $query=http_build_query([
            'client_id'=>'fixture-client',
            'redirect_uri'=>(getenv('WPAI_BROWSER_NATIVE_ORIGIN')?:'http://127.0.0.1:0').'/oauth-client/callback?existing=one',
            'response_type'=>'code','scope'=>'mcp:read mcp:write','state'=>'state+and&value',
            'code_challenge'=>str_repeat('a',43),'code_challenge_method'=>'S256',
            'resource'=>'https://wpaiadmin.ru/mcp'
        ],'','&',PHP_QUERY_RFC3986);
        $action='/wpai-cloud/oauth/authorize?'.$query;
        echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Same-path control</title><style>body{font:16px system-ui}</style><main><h1>WP AI Admin</h1><h2>Разрешить подключение?</h2><p>Клиент: <strong>ChatGPT fixture</strong> (название указано клиентом).</p><p>Возврат: <code>fixture callback</code></p><p>Права: <code>mcp:read mcp:write</code>. Записи проходят sandbox и подтверждение в WordPress.</p><form method="post" action="'.htmlspecialchars($action,ENT_QUOTES,'UTF-8').'"><input name="wpai_nonce" value="fixture-nonce"><label><input type="checkbox" name="sites[]" value="owned-site"> https://owned.example</label><label><input type="checkbox" name="sites[]" value="second-site" checked> https://okean.market</label><button name="decision" value="allow">Разрешить выбранные сайты</button> <button name="decision" value="deny">Отказать</button></form></main></html>';ob_end_flush();exit;
    }
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/wpai-cloud/oauth/authorize' && ((($_SERVER['HTTP_X_WPAI_CSP_CONTROL']??'')==='1') || (($_GET['fixture_csp_control']??'')==='1')) && ($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['method'=>'POST','origin'=>$_SERVER['HTTP_ORIGIN']??null,'path'=>'/wpai-cloud/oauth/authorize']);exit;
    }
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-csp-form') {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        $controlQuery=http_build_query([
            'fixture_csp_control'=>'1',
            'client_id'=>'fixture-client',
            'redirect_uri'=>(getenv('WPAI_BROWSER_NATIVE_ORIGIN')?:'http://127.0.0.1:0').'/oauth-client/callback?existing=one',
            'response_type'=>'code',
            'scope'=>'mcp:read mcp:write',
            'state'=>'state+and&value',
            'code_challenge'=>str_repeat('a',43),
            'code_challenge_method'=>'S256',
            'resource'=>'https://wpaiadmin.ru/mcp'
        ],'','&',PHP_QUERY_RFC3986);
        $controlAction='/wpai-cloud/oauth/authorize?'.$controlQuery;
        echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Control</title><style>body{font:16px system-ui}</style><form method="post" action="'.htmlspecialchars($controlAction,ENT_QUOTES,'UTF-8').'"><input name="wpai_nonce" value="fixture-nonce"><label><input type="checkbox" name="sites[]" value="owned-site"> https://owned.example</label><label><input type="checkbox" name="sites[]" value="second-site" checked> https://okean.market</label><button name="decision" value="allow">Разрешить выбранные сайты</button> <button name="decision" value="deny">Отказать</button></form></html>';exit;
    }
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-cookies'){header('Content-Type: application/json');echo json_encode($_COOKIE);exit;}
    if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-site-consent'){echo 'same-origin-consent-reached';exit;}
    require getenv('WPAI_SURFACE_SOURCE')?:dirname(__DIR__).'/src/Surface.php';
    \WPAICloudGateway\Surface::serve();
}
