<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/** Beta authorization server; WordPress owns user authentication and consent CSRF protection. */
final class OAuth {
    public function __construct(private readonly Store $store,private readonly Core $core,private readonly string $resource) {}
    public function register(array $input,int $now): array {
        $redirects=$input['redirect_uris']??null;
        $name=$input['client_name']??'MCP client';
        if (!is_array($redirects)||!array_is_list($redirects)||!$redirects||count($redirects)>5||!is_string($name)||strlen($name)>100||trim($name)==='') throw new Fault('invalid_client_metadata');
        if (($input['token_endpoint_auth_method']??'none')!=='none') throw new Fault('unsupported_client_auth_method');
        if (!is_array($input['grant_types']??[]) || !is_array($input['response_types']??[])) throw new Fault('invalid_client_metadata');
        if (array_diff($input['grant_types']??['authorization_code','refresh_token'],['authorization_code','refresh_token']) || !in_array('authorization_code',$input['grant_types']??['authorization_code','refresh_token'],true) || array_diff($input['response_types']??['code'],['code'])) throw new Fault('unsupported_client_grant');
        foreach($redirects as $uri) {
            if(!is_string($uri)||strlen($uri)>2048||preg_match('/[\x00-\x20]/',$uri)) throw new Fault('invalid_redirect_uri');
            $p=parse_url($uri);$loopback=($p['scheme']??'')==='http'&&in_array($p['host']??'',['127.0.0.1','[::1]'],true);
            if(!$p||!isset($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||(!($p['scheme']==='https')&&!$loopback)) throw new Fault('invalid_redirect_uri');
        }
        if((int)$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table('oauth_clients'))['n']>=10000) throw new Fault('client_registration_limit',429);
        $id='client_'.bin2hex(random_bytes(16));
        $this->store->execute('INSERT INTO '.$this->store->table('oauth_clients').' (id,name,redirects,created_at) VALUES (?,?,?,?)',[$id,$name,Security::canonical(array_values(array_unique($redirects))),$now]);
        return ['client_id'=>$id,'client_id_issued_at'=>$now,'client_name'=>$name,'redirect_uris'=>$redirects,'token_endpoint_auth_method'=>'none','grant_types'=>['authorization_code','refresh_token'],'response_types'=>['code']];
    }
    private function client(string $id): array {
        $row=$this->store->row('SELECT * FROM '.$this->store->table('oauth_clients').' WHERE id=?',[$id]);
        if(!$row)throw new Fault('invalid_client',401);return $row;
    }
    public function authorization(array $p): array {
        foreach(['client_id','redirect_uri','resource','response_type','code_challenge','code_challenge_method','state'] as $key)if(!is_string($p[$key]??null))throw new Fault('invalid_request');
        $client=$this->client($p['client_id']);
        if(!in_array($p['redirect_uri'],json_decode($client['redirects'],true),true))throw new Fault('invalid_redirect_uri');
        if($p['resource']!==$this->resource)throw new Fault('invalid_target');
        if($p['response_type']!=='code'||$p['code_challenge_method']!=='S256'||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$p['code_challenge']))throw new Fault('pkce_s256_required');
        if($p['state']===''||strlen($p['state'])>512)throw new Fault('state_required');
        $scope=$p['scope']??'mcp:read';if(!is_string($scope))throw new Fault('invalid_scope');
        $scopes=array_values(array_unique(explode(' ',$scope)));sort($scopes);
        if(!in_array('mcp:read',$scopes,true)||array_diff($scopes,['mcp:read','mcp:write']))throw new Fault('invalid_scope');
        return ['client_id'=>$p['client_id'],'client_name'=>$client['name'],'redirect_uri'=>$p['redirect_uri'],'resource'=>$this->resource,'challenge'=>$p['code_challenge'],'scopes'=>$scopes,'state'=>$p['state']];
    }
    public function approve(string $owner,array $auth,array $sites,int $now): string {
        // Revalidate the registered redirect and PKCE contract after the user consent POST.
        $verified=$this->authorization(['client_id'=>$auth['client_id'],'redirect_uri'=>$auth['redirect_uri'],'resource'=>$auth['resource'],'response_type'=>'code','code_challenge'=>$auth['challenge'],'code_challenge_method'=>'S256','scope'=>implode(' ',$auth['scopes']),'state'=>$auth['state']]);
        return $this->store->transaction(function() use($owner,$verified,$sites,$now) {
            // Serialize consent issuance with account suspension. Once the
            // account row is locked as active, suspension cannot revoke access
            // and then have a stale authorization code inserted afterward.
            $this->core->assertActiveAccount($owner,true,$now);
            $owned=array_column($this->core->sites($owner),'id');
            if(!$sites||!array_is_list($sites)||count($sites)>Core::MAX_SITES||array_filter($sites,fn($s)=>!is_string($s))||array_diff($sites,$owned)||count(array_unique($sites))!==count($sites))throw new Fault('invalid_site_consent',403);
            $code=Security::b64(random_bytes(32));
            $hash=hash('sha256',$code);
            $this->store->execute('INSERT INTO '.$this->store->table('oauth_codes').' (hash,owner,client,redirect,resource,scopes,sites,challenge,expires) VALUES (?,?,?,?,?,?,?,?,?)',[$hash,$owner,$verified['client_id'],$verified['redirect_uri'],$this->resource,Security::canonical($verified['scopes']),Security::canonical($sites),$verified['challenge'],$now+300]);
            $this->store->audit($owner,'','oauth_consent',$hash,$now);
            return $code;
        });
    }
    private function issue(array $grant,int $now): array {
        $scopes=json_decode($grant['scopes'],true);$sites=json_decode($grant['sites'],true);
        $token=$this->core->mint($grant['owner'],$sites,array_values(array_intersect($scopes,['mcp:read','mcp:write'])),$now,Core::SESSION_TTL);
        $this->store->execute('INSERT INTO '.$this->store->table('oauth_access').' (hash,grant_id,resource) VALUES (?,?,?)',[hash('sha256',$token['access_token']),$grant['id'],$grant['resource']]);
        $refresh=Security::b64(random_bytes(32));
        $this->store->execute('INSERT INTO '.$this->store->table('oauth_refresh').' (hash,grant_id,used,expires) VALUES (?,?,0,?)',[hash('sha256',$refresh),$grant['id'],(int)$grant['expires']]);
        $token['refresh_token']=$refresh;$token['refresh_token_expires_in']=max(0,(int)$grant['expires']-$now);
        $token['scope']=implode(' ',$scopes);$token['resource']=$grant['resource'];unset($token['site_ids']);
        return $token;
    }
    public function exchange(array $p,int $now,callable $eligible): array {
        if(!is_string($p['client_id']??null))throw new Fault('invalid_client',401);
        $this->client($p['client_id']);
        if(($p['grant_type']??'')==='refresh_token')return $this->refresh($p,$now,$eligible);
        if(($p['grant_type']??'')!=='authorization_code')throw new Fault('unsupported_grant_type');
        foreach(['code','redirect_uri','code_verifier','resource'] as $k)if(!is_string($p[$k]??null))throw new Fault('invalid_request');
        if(!preg_match('/^[A-Za-z0-9._~-]{43,128}$/D',$p['code_verifier']))throw new Fault('invalid_grant');

        // Validate the immutable code binding and provision/check the server
        // account before opening the transaction. The eligible callback may
        // idempotently create the default FREE licence and must never perform
        // nested DDL/licence transactions while the OAuth code row is locked.
        $hash=hash('sha256',$p['code']);
        $probe=$this->store->row('SELECT owner,client,redirect,resource,challenge,expires,used FROM '.$this->store->table('oauth_codes').' WHERE hash=?',[$hash]);
        if(!$probe||(int)$probe['used']!==0||(int)$probe['expires']<=$now||$probe['client']!==$p['client_id']||$probe['redirect']!==$p['redirect_uri']||$probe['resource']!==$p['resource']||$probe['resource']!==$this->resource||!hash_equals($probe['challenge'],Security::b64(hash('sha256',$p['code_verifier'],true))))throw new Fault('invalid_grant');
        if(!$eligible((string)$probe['owner']))throw new Fault('access_denied',403);

        return $this->store->transaction(function()use($p,$now,$hash,$probe){
            // Re-check the active account and every one-use code binding while
            // holding the account-first lock order shared with suspension/mint.
            try { $this->core->assertActiveAccount((string)$probe['owner'],true,$now); }
            catch(Fault $e) { if($e->reason==='account_unavailable')throw new Fault('invalid_grant'); throw $e; }
            $c=$this->store->row('SELECT * FROM '.$this->store->table('oauth_codes').' WHERE hash=?'.$this->store->lock(),[$hash]);
            if(!$c||$c['owner']!==$probe['owner']||(int)$c['used']!==0||(int)$c['expires']<=$now||$c['client']!==$p['client_id']||$c['redirect']!==$p['redirect_uri']||$c['resource']!==$p['resource']||$c['resource']!==$this->resource||!hash_equals($c['challenge'],Security::b64(hash('sha256',$p['code_verifier'],true))))throw new Fault('invalid_grant');
            $grant=['id'=>bin2hex(random_bytes(16)),'owner'=>$c['owner'],'client'=>$c['client'],'resource'=>$c['resource'],'scopes'=>$c['scopes'],'sites'=>$c['sites'],'expires'=>$now+2592000];
            $this->store->execute('UPDATE '.$this->store->table('oauth_codes').' SET used=1 WHERE hash=?',[$c['hash']]);
            $this->store->execute('INSERT INTO '.$this->store->table('oauth_grants').' (id,owner,client,resource,scopes,sites,expires) VALUES (?,?,?,?,?,?,?)',array_values($grant));
            return $this->issue($grant,$now);
        });
    }
    private function refresh(array $p,int $now,callable $eligible): array {
        foreach(['refresh_token','client_id'] as $key)if(!is_string($p[$key]??null))throw new Fault('invalid_request');
        if(isset($p['resource'])&&(!is_string($p['resource'])||$p['resource']!==$this->resource))throw new Fault('invalid_target');
        $this->client($p['client_id']);
        $hash=hash('sha256',$p['refresh_token']);
        // Provision/reconcile the Cloud account before opening the transaction.
        // The eligibility callback can perform additive DDL on first use and
        // must never run while OAuth rows are locked.
        $probe=$this->store->row('SELECT r.grant_id,r.used,r.expires,g.owner,g.client,g.resource,g.revoked,g.expires AS grant_expires FROM '.$this->store->table('oauth_refresh').' r INNER JOIN '.$this->store->table('oauth_grants').' g ON g.id=r.grant_id WHERE r.hash=?',[$hash]);
        if(!$probe||$probe['client']!==$p['client_id']||$probe['resource']!==$this->resource||(int)$probe['revoked']!==0||(int)$probe['grant_expires']<=$now||(int)$probe['expires']<=$now)throw new Fault('invalid_grant');
        $eligibleNow=(int)$probe['used']!==0?true:(bool)$eligible((string)$probe['owner']);
        $result=$this->store->transaction(function()use($p,$now,$hash,$probe,$eligibleNow){
            $row=$this->store->row('SELECT * FROM '.$this->store->table('oauth_refresh').' WHERE hash=?'.$this->store->lock(),[$hash]);
            if(!$row||$row['grant_id']!==$probe['grant_id'])return ['error'=>'invalid_grant'];
            $grant=$this->store->row('SELECT * FROM '.$this->store->table('oauth_grants').' WHERE id=?'.$this->store->lock(),[$row['grant_id']]);
            if(!$grant||$grant['client']!==$p['client_id']||$grant['resource']!==$this->resource||(int)$grant['revoked']!==0||(int)$grant['expires']<=$now||(int)$row['expires']<=$now)return ['error'=>'invalid_grant'];
            if((int)$row['used']!==0){
                // Reuse of a rotated credential is evidence of token theft.
                // Commit revocation before returning the protocol error.
                $this->revokeGrant($grant['id']);
                return ['error'=>'refresh_token_reuse'];
            }
            if(!$eligibleNow){$this->revokeGrant($grant['id']);return ['error'=>'invalid_grant'];}
            try{$this->core->assertActiveAccount((string)$grant['owner'],true,$now);}
            catch(Fault $e){if($e->reason==='account_unavailable'){$this->revokeGrant($grant['id']);return ['error'=>'invalid_grant'];}throw $e;}
            $this->store->execute('UPDATE '.$this->store->table('oauth_refresh').' SET used=1 WHERE hash=? AND used=0',[$hash]);
            return ['token'=>$this->issue($grant,$now)];
        });
        if(isset($result['error']))throw new Fault('invalid_grant');
        return $result['token'];
    }
    private function revokeGrant(string $id): void {
        $this->store->execute('UPDATE '.$this->store->table('oauth_grants').' SET revoked=1 WHERE id=?',[$id]);
        $this->store->execute('UPDATE '.$this->store->table('oauth_refresh').' SET used=1 WHERE grant_id=?',[$id]);
        $this->store->execute('UPDATE '.$this->store->table('tokens').' SET revoked=1 WHERE hash IN (SELECT hash FROM '.$this->store->table('oauth_access').' WHERE grant_id=?)',[$id]);
    }
    public function revoke(string $token,string $client): void {
        $this->store->transaction(function()use($token,$client){
            $hash=hash('sha256',$token);
            $binding=$this->store->row('SELECT grant_id FROM '.$this->store->table('oauth_refresh').' WHERE hash=?',[$hash])??$this->store->row('SELECT grant_id FROM '.$this->store->table('oauth_access').' WHERE hash=?',[$hash]);
            if(!$binding)return;
            $grant=$this->store->row('SELECT * FROM '.$this->store->table('oauth_grants').' WHERE id=?'.$this->store->lock(),[$binding['grant_id']]);
            if($grant&&$grant['client']===$client)$this->revokeGrant($grant['id']);
        });
    }
    public function binding(array $actor,int $now): void {
        $b=$this->store->row('SELECT * FROM '.$this->store->table('oauth_access').' WHERE hash=?',[$actor['token_hash']]);
        if(!$b)return; // Preserved short-lived pilot credentials.
        $g=$this->store->row('SELECT * FROM '.$this->store->table('oauth_grants').' WHERE id=?',[$b['grant_id']]);
        if(!$g||$g['owner']!==$actor['owner']||$g['resource']!==$this->resource||$b['resource']!==$this->resource||(int)$g['revoked']!==0||(int)$g['expires']<=$now)throw new Fault('invalid_or_expired_token',401);
    }
    public function rate(string $bucket,int $now,int $limit=30): void {
        $this->store->transaction(function()use($bucket,$now,$limit){
            $slot=intdiv($now,60);
            $this->store->execute($this->store->ignore().' INTO '.$this->store->table('oauth_rate').' (bucket,slot) VALUES (?,?)',[$bucket,$slot]);
            $r=$this->store->row('SELECT hits FROM '.$this->store->table('oauth_rate').' WHERE bucket=? AND slot=?'.$this->store->lock(),[$bucket,$slot]);
            if((int)$r['hits']>=$limit)throw new Fault('oauth_rate_limit',429);
            $this->store->execute('UPDATE '.$this->store->table('oauth_rate').' SET hits=hits+1 WHERE bucket=? AND slot=?',[$bucket,$slot]);
            $this->store->execute('DELETE FROM '.$this->store->table('oauth_rate').' WHERE slot<?',[$slot-1440]);
        });
    }
}
