<?php
declare(strict_types=1);
namespace WPAICloudGateway;

require_once __DIR__.'/AbilitiesPolicy.php';
require_once __DIR__.'/Licenses.php';

final class Core {
    // Exceeds the bounded HTTPS catalog + tool request timeouts. Expiry only
    // fences local settlement; it never proves a remote mutation did not occur.
    public const DISPATCH_LEASE_SECONDS = 300;
    public const MAX_SITES = 50;
    /** Server-issued MCP access session lifetime: twelve hours. */
    public const SESSION_TTL = 43200;
    public const READ_TOOLS = ['woodmart_status','woodmart_list_settings','woodmart_get_setting','wp_get_site','wp_inspect_html','wp_visual_qa_start','wp_visual_qa_result','system_page_qa_run','wp_get_theme_mods','wp_list_plugins','wp_list_themes','wp_list_post_types','wp_list_taxonomies','wp_list_media','wp_list_menus','wp_list_options','wp_list_users','wp_list_comments','wp_list_widgets','wp_health','wp_diagnostics','wp_list_operations','operation_get','operation_verify','operation_proof','operation_preview_link','wp_list_files','wp_search_files','wp_execution_readiness','elementor_get_structure','elementor_get_widget','elementor_get_schema','elementor_get_globals','elementor_get_container','elementor_get_page_layout','woocommerce_get_product','operation_get_receipt','gutenberg_get_blocks','gutenberg_get_outline','gutenberg_locate_block','builder_catalog','builder_detect','system_capabilities','wp_read_content','wp_read_post','wp_read_meta','wp_read_option','wp_rest_routes','wp_rest_read','file_read','wp_file_outline','woocommerce_search_products','woocommerce_get_variations','woocommerce_search_orders','woocommerce_get_product_full','operation_status','operation_diff','preview_get','verify_operation','proof_operation','elementor_inspect_page','elementor_inspect_widget','system_manifest','batch_plan','batch_preflight','batch_dry_run','batch_list','batch_status','batch_receipt','batch_proof','file_diff','system_tool_catalog','system_self_test','system_security_status','system_test_automation_status','system_regression_history','system_coverage_report','woocommerce_search_customers','woocommerce_get_customer','woocommerce_get_order','woocommerce_search_coupons','woocommerce_get_coupon','system_security_fuzz'];
    public const FREE_TOOLS = ['operation_get','operation_status','operation_verify','operation_proof','operation_preview_link','operation_get_receipt','operation_diff','operation_rollback','verify_operation','proof_operation','preview_get','batch_receipt','batch_proof','batch_status','batch_list','batch_rollback'];
    public static function units(string $name): int { return in_array(str_replace('.','_',$name),self::FREE_TOOLS,true)?0:1; }
    public function __construct(private readonly Store $store, private readonly Vault $vault, private readonly Transport $transport, private readonly array $policy, private readonly ?Signer $signer=null) {
        QuotaPolicy::validate($policy);
    }
    public function ensureAccount(string $owner): void {
        Security::identifier($owner,64);
        $this->store->ensureLicenseSchema();
        $scheme=QuotaPolicy::scheme($this->policy);
        if (!QuotaPolicy::offers($this->policy,$scheme,'free')) throw new Fault('free_plan_unavailable',503);
        $inserted=$this->store->execute($this->store->ignore().' INTO '.$this->store->table('accounts').' (owner,plan,quota_scheme) VALUES (?,?,?)',[$owner,'free',$scheme])->rowCount()===1;

        // A paid plan is never inferred from the mutable account.plan column.
        // If a valid server-issued licence exists but its link was lost during
        // an interrupted upgrade, restore that link from the licence registry.
        $account=$this->store->row('SELECT owner,plan,quota_scheme,license_id,disabled FROM '.$this->store->table('accounts').' WHERE owner=?',[$owner]);
        if (!$account) return;
        $now=time();
        if (!empty($account['license_id'])) {
            // Refresh expiry and apply the licence subsystem's audited Free
            // fallback before deciding whether a new baseline is required.
            $account=Licenses::syncAccount($this->store,$this->policy,$owner,$now,$account);
            if (!empty($account['license_id'])) return;
        }
        $issued=$this->store->row(
            'SELECT id,plan,quota_scheme FROM '.$this->store->table('licenses').'
             WHERE owner=? AND status=? AND starts_at<=? AND (expires_at IS NULL OR expires_at>?)
             ORDER BY issued_at DESC LIMIT 1',
            [$owner,Licenses::ACTIVE,$now,$now]
        );
        if ($issued && QuotaPolicy::offers($this->policy,(string)$issued['quota_scheme'],(string)$issued['plan'])) {
            $this->store->execute(
                'UPDATE '.$this->store->table('accounts').' SET plan=?,quota_scheme=?,license_id=?,sequence=sequence+1 WHERE owner=? AND license_id IS NULL',
                [$issued['plan'],$issued['quota_scheme'],$issued['id'],$owner]
            );
            return;
        }

        // A newly created Gateway account, or an existing Free account,
        // receives the automatic Free baseline. Historical paid-looking rows
        // without a server-issued licence are not grandfathered into paid plans;
        // leave them unlicensed for explicit operator reconciliation.
        if (!$inserted && (string)$account['plan']!=='free') return;

        // Without an active server-issued licence, the account receives Free.
        // Local/stale plan slugs cannot grant paid quota.
        $this->store->execute(
            'UPDATE '.$this->store->table('accounts').' SET plan=?,quota_scheme=?,sequence=sequence+1 WHERE owner=? AND license_id IS NULL',
            ['free',$scheme,$owner]
        );
        Licenses::ensureBound($this->store,$this->policy,$owner,'free',$scheme,$now,'system',true);
    }
    /**
     * Repairs retired plan slugs that are still attached to a known tariff
     * scheme. Legacy monthly accounts are never touched. The update is guarded
     * by the old slug and scheme, so repeated or interrupted runs are harmless.
     * A BusinessPro alias on tariffs_v3 now resolves to the real businesspro
     * plan instead of silently degrading it to business.
     */
    public static function migratePlanAliases(Store $store,int $now): int {
        $aliases=[
            QuotaPolicy::CURRENT=>['biznes'=>'business','biznespro'=>'business'],
            QuotaPolicy::TARGET=>['biznes'=>'business','biznespro'=>'businesspro'],
        ];
        return (int)$store->transaction(function() use($store,$now,$aliases): int {
            $changed=0;
            foreach($aliases as $scheme=>$map) {
                $rows=$store->rows('SELECT owner,plan FROM '.$store->table('accounts').' WHERE quota_scheme=? AND (plan=? OR plan=?) ORDER BY owner',[$scheme,'biznes','biznespro']);
                foreach($rows as $row) {
                    $target=$map[$row['plan']]??null;
                    if($target===null) continue;
                    $updated=$store->execute('UPDATE '.$store->table('accounts').' SET plan=?,sequence=sequence+1 WHERE owner=? AND plan=? AND quota_scheme=?',[$target,$row['owner'],$row['plan'],$scheme])->rowCount();
                    if($updated!==1) continue;
                    $store->audit($row['owner'],'','plan_alias_migrated',hash('sha256',$row['owner'].'|'.$scheme.'|'.$row['plan'].'|'.$target),$now);
                    ++$changed;
                }
            }
            return $changed;
        });
    }
    /**
     * Explicit, audited cutover for retired quota schemes. Owner decision
     * 16.11.2026 removed monthly accounting: stored legacy_monthly_v1 and
     * tariffs_v2 rows are normalised to the single final daily catalogue and
     * the retired plan slugs are transferred to the closest final plan.
     * Historical balances are never rewritten and the update is idempotent.
     * Returns the number of account and licence rows transferred.
     */
    public static function migrateRetiredSchemes(Store $store,array $policy,int $now): int {
        // Licence schema is optional on historical installations. Migrate it
        // only when it already exists; the quota cutover must not create new
        // tables or change the database table set as a side effect.
        $hasLicenses=$store->hasTable('licenses');
        if($hasLicenses) $store->ensureLicenseSchema();
        $active=QuotaPolicy::scheme($policy);
        return (int)$store->transaction(function() use($store,$policy,$now,$active,$hasLicenses): int {
            $rows=$store->rows('SELECT owner,plan,quota_scheme FROM '.$store->table('accounts').' WHERE quota_scheme=? OR quota_scheme=? ORDER BY owner',[QuotaPolicy::LEGACY,QuotaPolicy::CURRENT]);
            $changed=0;
            foreach($rows as $row) {
                $scheme=(string)$row['quota_scheme'];
                $target=QuotaPolicy::normalizePlan($scheme,(string)$row['plan']);
                // An unknown persisted slug is never guessed or silently
                // reduced, and a plan the active catalogue does not offer is
                // never written; both stay untouched and are flagged.
                if($target===null || !QuotaPolicy::offers($policy,$active,$target)) {
                    $store->audit($row['owner'],'','quota_cutover_skipped',hash('sha256',$row['owner'].'|'.$scheme.'|'.(string)$row['plan']),$now);
                    continue;
                }
                $updated=$store->execute('UPDATE '.$store->table('accounts').' SET plan=?,quota_scheme=?,sequence=sequence+1 WHERE owner=? AND plan=? AND quota_scheme=?',[$target,$active,$row['owner'],$row['plan'],$scheme])->rowCount();
                if($updated!==1) continue;
                // Bind grandfathered access evidence to the exact final
                // plan, not merely the fact that some quota cutover occurred.
                $store->audit($row['owner'],'','quota_scheme_retired',hash('sha256',$row['owner'].'|'.$active.'|'.$target),$now);
                if($target!==(string)$row['plan']) $store->audit($row['owner'],'','plan_slug_retired',hash('sha256',$row['owner'].'|'.$row['plan'].'|'.$target),$now);
                ++$changed;
            }
            // Licences are authoritative for the account's plan. A stale
            // licence that still carries a retired scheme would otherwise
            // revert the migrated account on the next billable call.
            if($hasLicenses) {
                $licenses=$store->rows('SELECT * FROM '.$store->table('licenses').' WHERE quota_scheme=? OR quota_scheme=? ORDER BY id',[QuotaPolicy::LEGACY,QuotaPolicy::CURRENT]);
                foreach($licenses as $license) {
                    $before=(string)$license['quota_scheme'];
                    $after=Licenses::migrateRetiredScheme($store,$policy,$license,$now);
                    if((string)$after['quota_scheme']!==$before) ++$changed;
                }
            }
            return $changed;
        });
    }
    private function account(string $owner,bool $lock=false,?int $now=null): array {
        $now=$now??time();
        $a=$this->store->row('SELECT * FROM '.$this->store->table('accounts').' WHERE owner=?'.($lock?$this->store->lock():''),[$owner]);
        if (!$a || (int)$a['disabled']!==0) throw new Fault('account_unavailable',403);
        if (!array_key_exists('license_id',$a)) {
            // Pre-licence-schema legacy accounts remain readable only on the
            // retired legacy quota scheme, whose policy is fail-closed/pending.
            if ((string)($a['quota_scheme']??'')!==QuotaPolicy::LEGACY) throw new Fault('license_schema_required',503);
        } elseif (!empty($a['license_id'])) {
            $a=Licenses::syncAccount($this->store,$this->policy,$owner,$now,$a);
        } else {
            // The only unlicensed paid accounts that remain valid are exact,
            // owner+scheme+plan-bound legacy cutover receipts. New paid access
            // must always be represented by an active server-issued licence.
            $plan=(string)($a['plan']??'');
            $scheme=(string)($a['quota_scheme']??'');
            if ($plan!=='free') {
                $receipt=hash('sha256',$owner.'|'.$scheme.'|'.$plan);
                $approved=$this->store->row(
                    'SELECT id FROM '.$this->store->table('audit').' WHERE owner=? AND event=? AND request_key=? LIMIT 1',
                    [$owner,'quota_scheme_retired',$receipt]
                );
                if (!$approved) throw new Fault('license_required',403);
            }
            // FREE is a server-created baseline entitlement and may be represented
            // directly by the account row on pre-licence-schema fixtures. Paid plans
            // still require an active licence or exact legacy migration receipt.
        }
        QuotaPolicy::terms($this->policy,$a);
        return $a;
    }
    private function ownedSite(string $owner,string $id): array {
        $s=$this->store->row('SELECT * FROM '.$this->store->table('sites').' WHERE id=? AND owner=? AND status=?',[$id,$owner,'active']);
        if (!$s) throw new Fault('site_unavailable',404);
        return $s;
    }
    public function assertActiveAccount(string $owner,bool $lock=false,?int $now=null): void {
        $this->account($owner,$lock,$now);
    }
    public function sites(string $owner): array {
        $this->account($owner);
        return $this->store->rows('SELECT id,home,plugin_site_id,installation_id,status,created_at FROM '.$this->store->table('sites').' WHERE owner=? AND status=? ORDER BY created_at',[$owner,'active']);
    }
    public function closureInventory(string $owner): array {
        $this->account($owner);
        $count=function(string $table,string $where,array $args) {
            $row=$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table($table).' WHERE '.$where,$args);
            return (int)($row['n']??0);
        };
        return [
            'owner'=>$owner,
            'active_sites'=>$count('sites','owner=? AND status=?',[$owner,'active']),
            'active_tokens'=>$count('tokens','owner=? AND revoked=0',[$owner]),
            'active_oauth_grants'=>$count('oauth_grants','owner=? AND revoked=0',[$owner]),
            'unused_oauth_codes'=>$count('oauth_codes','owner=? AND used=0',[$owner]),
            'retained_requests'=>$count('requests','owner=?',[$owner]),
            'retained_audit'=>$count('audit','owner=?',[$owner]),
            'retained_balances'=>$count('balances','owner=?',[$owner]),
            'action'=>'suspend_first_delete_later_under_retention_policy',
            'destructive_delete_performed'=>false,
        ];
    }
    public function suspendAccount(string $owner,int $now): array {
        return $this->store->transaction(function() use($owner,$now) {
            $before=$this->closureInventory($owner);
            $this->account($owner,true,$now);
            // Clear credentials from every historical registration for this owner,
            // including legacy rows already marked revoked.
            $this->store->execute('UPDATE '.$this->store->table('sites').' SET status=?,token_sealed=? WHERE owner=?',['revoked','',$owner]);
            $this->store->execute('UPDATE '.$this->store->table('tokens').' SET revoked=1 WHERE owner=?',[$owner]);
            $this->store->execute('UPDATE '.$this->store->table('oauth_grants').' SET revoked=1 WHERE owner=?',[$owner]);
            $this->store->execute('UPDATE '.$this->store->table('oauth_codes').' SET used=1 WHERE owner=? AND used=0',[$owner]);
            $this->store->execute('UPDATE '.$this->store->table('accounts').' SET disabled=1,sequence=sequence+1 WHERE owner=?',[$owner]);
            $this->store->audit($owner,'','account_suspended','',$now);
            return [
                'suspended'=>true,
                'access_revoked'=>true,
                'site_credentials_cleared'=>true,
                'destructive_delete_performed'=>false,
                'retained_evidence'=>[
                    'requests'=>$before['retained_requests'],
                    'audit'=>$before['retained_audit']+1,
                    'balances'=>$before['retained_balances'],
                ],
            ];
        });
    }
    public function connect(string $owner,string $home,string $token,int $now,bool $replace=false,?string $statusHash=null): array {
        $this->account($owner,false,$now); $home=Security::home($home);
        $this->throttle($owner,'site_proof',$now,10);
        if (!preg_match('/^[A-Za-z0-9._~-]{20,512}$/D',$token)) throw new Fault('invalid_site_token');
        if ($statusHash!==null && !preg_match('/^[a-f0-9]{64}$/D',$statusHash)) throw new Fault('invalid_site_status_hash');
        $proofRequest=['jsonrpc'=>'2.0','id'=>'cloud-proof-'.bin2hex(random_bytes(8)),'method'=>'tools/call','params'=>['name'=>'system_manifest','arguments'=>(object)[]]];
        if(!$this->signer)throw new Fault('signer_not_configured',503);
        $proofToken=$this->signer->siteAuthorization($owner,$home,null,'mcp:read',$proofRequest,$now,'pairing_proof');
        $reply=$this->transport->rpc($home,$proofToken,$proofRequest);
        if (isset($reply['error']) || !empty($reply['result']['isError'])) throw new Fault('site_admin_proof_failed',403);
        $texts=$reply['result']['content']??[]; $manifest=null;
        foreach ($texts as $block) if (($block['type']??'')==='text') { $v=json_decode($block['text']??'',true); if (is_array($v) && isset($v['site_id'],$v['installation_id'])) { $manifest=$v; break; } }
        if (!$manifest || ($manifest['plugin_name']??'')!=='WP AI Admin' || ($manifest['release']['production_defaults']['direct_live_writes']??null)!==false) throw new Fault('site_manifest_incompatible',422);
        $pluginSite=Security::identifier($manifest['site_id']); $installation=Security::identifier($manifest['installation_id']);
        return $this->store->transaction(function() use ($owner,$home,$token,$pluginSite,$installation,$now,$statusHash) {
            $account=$this->account($owner,true,$now);
            $siteLimit=QuotaPolicy::siteLimit($this->policy,$account);
            $activeCount=(int)$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table('sites').' WHERE owner=? AND status=?',[$owner,'active'])['n'];
            $hash=hash('sha256',$home); $existing=$this->store->row('SELECT * FROM '.$this->store->table('sites').' WHERE url_hash=?',[$hash]);
            if($existing) {
                // A URL can never be claimed by another account, even if its old row is revoked.
                if($existing['owner']!==$owner)throw new Fault('site_already_registered',409);
                if($existing['plugin_site_id']!==$pluginSite||$existing['installation_id']!==$installation)throw new Fault('site_identity_changed',409);
                // Repeating the connection for this same owned installation is idempotent.
                // Keep its registration ID (and existing usage-projection key for token-only
                // reconnects), so valid grants are not needlessly invalidated.
                if($existing['status']!=='active') {
                    if($activeCount>=$siteLimit)throw new Fault('site_plan_limit_reached',409);
                }
                $id=$existing['status']==='active'?$existing['id']:'reg_'.bin2hex(random_bytes(16));
                $effectiveStatusHash=$statusHash;
                $sealedCredential=null;
                if($existing['status']==='active') {
                    $previous=$this->siteCredential($existing);
                    if($effectiveStatusHash===null)$effectiveStatusHash=$previous['status_hash'];
                    // Preserve ciphertext on a true reconnect. Rotating a pairing
                    // secret/status key or restoring a revoked registration must
                    // re-seal against the new credential binding.
                    if($id===$existing['id']&&hash_equals((string)$previous['token'],$token)
                        &&$previous['status_hash']===$effectiveStatusHash)$sealedCredential=$existing['token_sealed'];
                }
                if(!is_string($sealedCredential))$sealedCredential=$this->sealSiteCredential($token,$owner,$id,$effectiveStatusHash);
                $this->store->execute('UPDATE '.$this->store->table('sites').' SET id=?,token_sealed=?,status=?,created_at=? WHERE id=?',[$id,$sealedCredential,'active',$now,$existing['id']]);
                $this->store->audit($owner,$id,'site_reconnected','',$now);
                return ['id'=>$id,'home'=>$home,'plugin_site_id'=>$pluginSite,'installation_id'=>$installation,'status'=>'active'];
            }
            // Disconnected registrations remain in the audit history but do not
            // consume the account's active-site capacity.
            if ($activeCount>=$siteLimit) throw new Fault('site_plan_limit_reached',409);
            $id='reg_'.bin2hex(random_bytes(16));
            try {
                $this->store->execute('INSERT INTO '.$this->store->table('sites').' (id,owner,home,url_hash,plugin_site_id,installation_id,token_sealed,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$owner,$home,$hash,$pluginSite,$installation,$this->sealSiteCredential($token,$owner,$id,$statusHash),'active',$now]);
            } catch (\PDOException $e) {
                // Another request may have registered the same canonical URL
                // after our initial lookup but before this INSERT. On MySQL the
                // winning row can still be uncommitted/invisible to this
                // transaction, so do not rely on a follow-up SELECT. Normalize
                // only duplicate-key integrity violations; propagate unrelated
                // storage failures.
                $driverCode=(int)($e->errorInfo[1]??0);
                if ((string)$e->getCode()==='23000' && $driverCode===1062) {
                    throw new Fault('site_already_registered',409);
                }
                // SQLite duplicate uniqueness is also an ownership race.
                if ((string)$e->getCode()==='23000' || str_contains(strtolower($e->getMessage()),'unique constraint failed')) {
                    throw new Fault('site_already_registered',409);
                }
                throw $e;
            }
            $this->store->audit($owner,$id,'site_connected','',$now);
            return ['id'=>$id,'home'=>$home,'plugin_site_id'=>$pluginSite,'installation_id'=>$installation,'status'=>'active'];
        });
    }
    public function disconnect(string $owner,string $id,int $now): void {
        $this->store->transaction(function() use($owner,$id,$now) {
            $this->account($owner,true,$now); $this->ownedSite($owner,$id);
            $this->store->execute('UPDATE '.$this->store->table('sites').' SET status=?,token_sealed=? WHERE owner=? AND id=?',['revoked','',$owner,$id]);
            $this->store->execute('UPDATE '.$this->store->table('accounts').' SET sequence=sequence+1 WHERE owner=?',[$owner]);
            $this->store->audit($owner,$id,'site_disconnected','',$now);
        });
    }
    public function mint(string $owner,array $siteIds,array $scopes,int $now,int $ttl=self::SESSION_TTL): array {
        if (!$siteIds || count($siteIds)>self::MAX_SITES || !array_is_list($siteIds) || !array_is_list($scopes) || count($scopes)>2 || array_filter($siteIds,fn($v)=>!is_string($v)) || array_filter($scopes,fn($v)=>!is_string($v))) throw new Fault('invalid_token_policy');
        if (count(array_unique($siteIds,SORT_STRING))!==count($siteIds) || !in_array('mcp:read',$scopes,true) || array_diff($scopes,['mcp:read','mcp:write']) || count(array_unique($scopes))!==count($scopes) || $ttl<60 || $ttl>self::SESSION_TTL) throw new Fault('invalid_token_policy');

        // Serialize bearer issuance with account suspension. Without the account
        // row lock, a mint that read "active" just before suspension could
        // insert a fresh non-revoked token after the suspension's bulk revoke.
        return $this->store->transaction(function() use($owner,$siteIds,$scopes,$now,$ttl) {
            $this->account($owner,true,$now);
            foreach ($siteIds as $id) $this->ownedSite($owner,Security::identifier($id));
            $token='wpai_cloud_'.Security::b64(random_bytes(32));
            $hash=hash('sha256',$token);
            $this->store->execute('INSERT INTO '.$this->store->table('tokens').' (hash,owner,scopes,site_ids,expires_at) VALUES (?,?,?,?,?)',[$hash,$owner,Security::canonical($scopes),Security::canonical($siteIds),$now+$ttl]);
            $this->store->audit($owner,'','token_issued',$hash,$now);
            return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>$ttl,'scope'=>implode(' ',$scopes),'site_ids'=>$siteIds];
        });
    }
    public function authenticate(string $token,int $now): array {
        if (!preg_match('/^wpai_cloud_[A-Za-z0-9_-]{43}$/D',$token)) throw new Fault('bearer_required',401);
        $row=$this->store->row('SELECT * FROM '.$this->store->table('tokens').' WHERE hash=? AND revoked=0 AND expires_at>?',[hash('sha256',$token),$now]);
        if (!$row) throw new Fault('invalid_or_expired_token',401);
        // The token hash has now established the owner; reconcile FREE/licence
        // state outside any transaction before checking the active account.
        $this->ensureAccount((string)$row['owner']);
        $this->account($row['owner'],false,$now);
        $this->throttle($row['owner'],'mcp_http',$now,120);
        return ['owner'=>$row['owner'],'scopes'=>json_decode($row['scopes'],true,8,JSON_THROW_ON_ERROR),'site_ids'=>json_decode($row['site_ids'],true,8,JSON_THROW_ON_ERROR),'token_hash'=>$row['hash']];
    }
    public function revokeToken(string $owner,string $hash,int $now): void {
        if (!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new Fault('invalid_token_hash');
        $this->store->execute('UPDATE '.$this->store->table('tokens').' SET revoked=1 WHERE owner=? AND hash=?',[$owner,$hash]);
        $this->store->audit($owner,'','token_revoked',$hash,$now);
    }
    private function authorize(array $actor,string $site,string $scope,int $now): array {
        // Re-check revocation for every invocation, including replayed cached responses.
        $row=$this->store->row('SELECT hash FROM '.$this->store->table('tokens').' WHERE hash=? AND owner=? AND revoked=0 AND expires_at>?',[$actor['token_hash'],$actor['owner'],$now]);
        if (!$row) throw new Fault('invalid_or_expired_token',401);
        if (!in_array($scope,$actor['scopes'],true) || !in_array($site,$actor['site_ids'],true)) throw new Fault('scope_or_site_denied',403);
        $this->account($actor['owner'],false,$now); return $this->ownedSite($actor['owner'],$site);
    }
    public function signingPublicKey(): ?string { return $this->signer?->publicKey(); }
    public function signingKeyId(): ?string { return $this->signer?->keyId(); }
    /**
     * The site credential is a sealed JSON document when a status read key was
     * negotiated during pairing; otherwise it keeps the historical raw token.
     * Both forms stay opaque at rest and are never returned by an API.
     */
    private function sealSiteCredential(string $token,string $owner,string $id,?string $statusHash): string {
        $value=$statusHash===null?$token:Security::canonical(['token'=>$token,'status_hash'=>$statusHash]);
        return $this->vault->seal($value,'site:'.$owner.':'.$id);
    }
    private function siteCredential(array $site): array {
        $value=$this->vault->open((string)$site['token_sealed'],'site:'.$site['owner'].':'.$site['id']);
        if($value!=='' && $value[0]==='{') {
            try { $decoded=json_decode($value,true,8,JSON_THROW_ON_ERROR); }
            catch(\Throwable $e) { throw new Fault('invalid_site_credential',503); }
            if(!is_array($decoded)||!is_string($decoded['token']??null)||!preg_match('/^[A-Za-z0-9._~-]{20,512}$/D',$decoded['token'])) throw new Fault('invalid_site_credential',503);
            $status=$decoded['status_hash']??null;
            if($status!==null && (!is_string($status)||!preg_match('/^[a-f0-9]{64}$/D',$status))) throw new Fault('invalid_site_credential',503);
            return ['token'=>$decoded['token'],'status_hash'=>$status];
        }
        return ['token'=>$value,'status_hash'=>null];
    }
    /**
     * Read-only operator diagnostic. It never returns the decrypted site token,
     * status key, ciphertext, URL or any credential material.
     */
    public function diagnoseSiteCredential(string $owner,string $siteId): array {
        $site=$this->ownedSite($owner,$siteId);
        $sealed=(string)($site['token_sealed']??'');
        $bytes=base64_decode($sealed,true);
        $payloadValid=$bytes!==false && strlen($bytes)>=40;
        if(!$payloadValid) return [
            'site_id'=>$siteId,'owner'=>$owner,'status'=>$site['status'],
            'sealed_payload_format_valid'=>false,'vault_key_loaded'=>true,'decryption_attempted'=>false,'credential_readable'=>false,'vault_binding_valid'=>false,
            'binding_context'=>'site:'.$owner.':'.$siteId,'binding_failure_class'=>'invalid_sealed_payload',
            'credential_format'=>'unreadable','site_token_format_valid'=>null,
            'status_key_present'=>null,'failure'=>'invalid_sealed_secret',
        ];
        try {
            $credential=$this->siteCredential($site);
        } catch(Fault $e) {
            return [
                'site_id'=>$siteId,'owner'=>$owner,'status'=>$site['status'],
                'sealed_payload_format_valid'=>true,'vault_key_loaded'=>true,'decryption_attempted'=>true,'credential_readable'=>false,'vault_binding_valid'=>$e->reason!=='secret_binding_failed',
                'binding_context'=>'site:'.$owner.':'.$siteId,
                'binding_failure_class'=>$e->reason==='secret_binding_failed'?'authentication_failed_unknown_cause':'credential_decode_failed',
                'credential_format'=>'unreadable','site_token_format_valid'=>null,
                'status_key_present'=>null,'failure'=>$e->reason,
            ];
        } catch(\Throwable $e) {
            return [
                'site_id'=>$siteId,'owner'=>$owner,'status'=>$site['status'],
                'sealed_payload_format_valid'=>true,'vault_key_loaded'=>true,'decryption_attempted'=>true,'credential_readable'=>false,'vault_binding_valid'=>false,
                'binding_context'=>'site:'.$owner.':'.$siteId,'binding_failure_class'=>'diagnostic_exception',
                'credential_format'=>'unreadable','site_token_format_valid'=>null,
                'status_key_present'=>null,'failure'=>'credential_diagnostic_failed',
            ];
        }
        return [
            'site_id'=>$siteId,'owner'=>$owner,'status'=>$site['status'],
            'sealed_payload_format_valid'=>true,'vault_key_loaded'=>true,'decryption_attempted'=>true,'credential_readable'=>true,'vault_binding_valid'=>true,
            'binding_context'=>'site:'.$owner.':'.$siteId,'binding_failure_class'=>null,
            'credential_format'=>$credential['status_hash']===null?'legacy_token':'paired_token',
            'site_token_format_valid'=>is_string($credential['token']) && preg_match('/^[A-Za-z0-9._~-]{20,512}$/D',$credential['token'])===1,
            'status_key_present'=>is_string($credential['status_hash']) && preg_match('/^[a-f0-9]{64}$/D',$credential['status_hash'])===1,
            'failure'=>null,
        ];
    }
    /**
     * Read-only admin diagnostic for one owned site. Checks the local Vault
     * binding first, then performs exactly one upstream tools/list request.
     * It never invokes a site tool, changes storage, or consumes user quota.
     */
    public function diagnoseAccount(string $owner,int $now,?string $siteId=null): array {
        Security::identifier($owner,64);
        $account=$this->store->row('SELECT * FROM '.$this->store->table('accounts').' WHERE owner=?',[$owner]);
        $user=function_exists('get_user_by')?get_user_by('id',(int)$owner):false;
        $canRead=$user && function_exists('user_can')?user_can($user,'read'):null;
        $revoked=function_exists('get_user_meta')?get_user_meta((int)$owner,'wpai_gateway_access_revoked',true)==='1':null;
        $requiredExtensions=[];
        foreach(['sodium','curl','pdo_mysql'] as $extension)$requiredExtensions[$extension]=extension_loaded($extension);
        $tables=[];
        foreach(['accounts','sites','balances','licenses','commerce_payments'] as $table)$tables[$table]=$this->store->hasTable($table);
        $report=[
            'owner'=>$owner,
            'generated_at_moscow'=>Time::format($now),
            'read_only'=>true,
            'runtime'=>['gateway_enabled'=>Settings::enabled(),'php_version'=>PHP_VERSION,'extensions'=>$requiredExtensions,'tables'=>$tables,'policy_version'=>(string)($this->policy['version']??'unknown'),'quota_scheme'=>QuotaPolicy::scheme($this->policy)],
            'permissions'=>['wordpress_user_exists'=>(bool)$user,'roles'=>$user&&is_array($user->roles)?array_values($user->roles):[],'can_read'=>$canRead,'service_access_revoked'=>$revoked],
            'checks'=>[],
            'account'=>null,
            'license'=>null,
            'quota'=>null,
            'site'=>null,
            'payments'=>['available'=>$tables['commerce_payments'],'records'=>null],
        ];
        $runtimePassed=!in_array(false,$requiredExtensions,true) && !in_array(false,array_diff_key($tables,['commerce_payments'=>true]),true);
        $report['checks']['server_runtime']=['passed'=>$runtimePassed,'code'=>$runtimePassed?'ok':'server_dependency_missing'];
        $report['checks']['wordpress_permissions']=['passed'=>$user!==false && $canRead===true && $revoked===false,'code'=>$user===false?'wordpress_user_missing':($canRead!==true?'wordpress_read_capability_missing':($revoked?'service_access_revoked':'ok'))];
        if(!$account) {
            $report['checks']['account_exists']=['passed'=>false,'code'=>'account_missing'];
            $report['passed']=false;
            return $report;
        }
        $report['account']=[
            'exists'=>true,'disabled'=>(int)($account['disabled']??0)===1,
            'plan'=>(string)($account['plan']??''),'quota_scheme'=>(string)($account['quota_scheme']??''),
            'license_linked'=>!empty($account['license_id']),
            'sequence'=>(int)($account['sequence']??0),
        ];
        $report['checks']['account_exists']=['passed'=>true,'code'=>'ok'];
        $report['checks']['account_enabled']=['passed'=>(int)($account['disabled']??0)===0,'code'=>(int)($account['disabled']??0)===0?'ok':'account_disabled'];
        $license=null;
        if(!empty($account['license_id']) && $this->store->hasTable('licenses')) {
            $license=$this->store->row('SELECT id,owner,plan,quota_scheme,status,starts_at,expires_at,activation_limit,activations,issued_at FROM '.$this->store->table('licenses').' WHERE id=? AND owner=?',[(string)$account['license_id'],$owner]);
        }
        if($license) {
            $active=(string)$license['status']===Licenses::ACTIVE && (int)$license['starts_at']<=$now && ($license['expires_at']===null || (int)$license['expires_at']>$now);
            $matches=(string)$license['plan']===(string)$account['plan'] && (string)$license['quota_scheme']===(string)$account['quota_scheme'];
            $report['license']=[
                'found'=>true,'id'=>(string)$license['id'],'status'=>(string)$license['status'],
                'plan'=>(string)$license['plan'],'quota_scheme'=>(string)$license['quota_scheme'],
                'starts_at_moscow'=>Time::format((int)$license['starts_at']),
                'expires_at_moscow'=>$license['expires_at']===null?null:Time::format((int)$license['expires_at']),
                'activation_limit'=>(int)$license['activation_limit'],'activation_count'=>(int)$license['activations'],
                'active_by_dates'=>$active,'matches_account'=>$matches,
            ];
            $report['checks']['license_exists']=['passed'=>true,'code'=>'ok'];
            $report['checks']['license_active']=['passed'=>$active,'code'=>$active?'ok':'license_not_active'];
            $report['checks']['license_matches_account']=['passed'=>$matches,'code'=>$matches?'ok':'license_account_mismatch'];
        } elseif(!empty($account['license_id'])) {
            $report['license']=['found'=>false,'linked_id_present'=>true];
            $report['checks']['license_exists']=['passed'=>false,'code'=>'linked_license_missing'];
        } else {
            $report['license']=['found'=>false,'linked_id_present'=>false];
            $report['checks']['license_exists']=['passed'=>(string)$account['plan']==='free','code'=>(string)$account['plan']==='free'?'free_without_explicit_link':'paid_plan_without_license'];
        }
        // Site capacity is independent of whether the current action quota has
        // been approved. Keep it visible in diagnostics even when quota terms
        // fail closed and the usage projection cannot be produced.
        try {
            $siteLimit=QuotaPolicy::siteLimit($this->policy,$account);
            $activeSites=(int)$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table('sites').' WHERE owner=? AND status=?',[$owner,'active'])['n'];
            $report['site_capacity']=['limit'=>$siteLimit,'active_sites'=>$activeSites,'over_limit'=>$activeSites>$siteLimit,'source'=>'server_plan_policy'];
        } catch(Fault $e) {
            $report['site_capacity']=['available'=>false,'code'=>$e->reason,'source'=>'server_plan_policy'];
        }
        try {
            $terms=QuotaPolicy::terms($this->policy,$account);
            $usage=$this->usage($owner,$now,$account);
            $report['quota']=[
                'plan'=>(string)$usage['plan'],'limit'=>$usage['limit'],'used'=>(int)$usage['used'],
                'reserved'=>(int)$usage['reserved'],'remaining'=>$usage['remaining'],
                'period'=>(string)$usage['period'],'period_kind'=>(string)$usage['period_kind'],
                'timezone'=>(string)$usage['timezone'],'quota_status'=>(string)($usage['quota_status']??QuotaPolicy::QUOTA_APPROVED),
                'policy_version'=>(string)$usage['policy_version'],
            ];
            $approved=($terms['quota_status']??QuotaPolicy::QUOTA_APPROVED)===QuotaPolicy::QUOTA_APPROVED;
            $report['checks']['quota_policy']=['passed'=>$approved,'code'=>$approved?'ok':'quota_requires_owner_approval'];
            $report['checks']['quota_balance']=['passed'=>$usage['remaining']===null || (int)$usage['remaining']>=0,'code'=>'ok'];
        } catch(Fault $e) {
            $report['checks']['quota_policy']=['passed'=>false,'code'=>$e->reason];
        }
        if($this->store->hasTable('commerce_payments')) {
            $paymentCount=$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table('commerce_payments').' WHERE owner=?',[$owner]);
            $report['payments']=['available'=>true,'records'=>(int)($paymentCount['n']??0)];
        }
        if($siteId!==null && $siteId!=='') {
            $site=$this->store->row('SELECT id,home,status,created_at,plugin_site_id,installation_id FROM '.$this->store->table('sites').' WHERE id=? AND owner=?',[$siteId,$owner]);
            if($site) {
                $report['site']=['found'=>true,'id'=>(string)$site['id'],'home'=>(string)$site['home'],'status'=>(string)$site['status'],'created_at'=>(string)$site['created_at'],'plugin_site_id_present'=>(string)$site['plugin_site_id']!=='','installation_id_present'=>(string)$site['installation_id']!=='' ];
                $report['checks']['site_registration']=['passed'=>true,'code'=>'ok'];
                $report['checks']['site_active']=['passed'=>(string)$site['status']==='active','code'=>(string)$site['status']==='active'?'ok':'site_not_active'];
            } else {
                $report['site']=['found'=>false];
                $report['checks']['site_registration']=['passed'=>false,'code'=>'site_not_owned_or_missing'];
            }
        }
        $report['passed']=!in_array(false,array_column($report['checks'],'passed'),true);
        return $report;
    }

    /**
     * Read-only operator diagnostic. It never returns the decrypted site token,
     * status key, ciphertext, URL or any credential material.
     */
    public function diagnoseSiteConnection(string $owner,string $siteId): array {
        $credential=$this->diagnoseSiteCredential($owner,$siteId);
        $report=[
            'site_id'=>$siteId,
            'credential'=>$credential,
            'upstream'=>['attempted'=>false,'catalog_received'=>false,'tool_count'=>0,'required_tools'=>[],'missing_tools'=>[],'passed'=>false],
            'billable_actions'=>0,
            'writes_tested'=>false,
        ];
        if (($credential['failure']??null)!==null || ($credential['site_token_format_valid']??false)!==true) {
            $report['upstream']['blocked_by']='credential_check_failed';
            return $report;
        }
        $report['upstream']['attempted']=true;
        try {
            $site=$this->ownedSite($owner,$siteId);
            $request=['jsonrpc'=>'2.0','id'=>'cloud-diagnostic-catalog','method'=>'tools/list'];
            $reply=$this->upstream($site,$request,time(),'mcp:read');
            if (isset($reply['error'])) throw new Fault('upstream_rpc_error',502);
            $tools=$reply['result']['tools']??null;
            if (!is_array($tools) || count($tools)>500) throw new Fault('invalid_upstream_catalog',502);
            $names=[];
            foreach($tools as $tool) {
                if (is_array($tool) && is_string($tool['name']??null)) $names[$tool['name']]=true;
            }
            $required=[
                'wp.get_site'=>['wp.get_site','wp_get_site'],
                'wp.list_plugins'=>['wp.list_plugins','wp_list_plugins'],
                'wp.list_themes'=>['wp.list_themes','wp_list_themes'],
                'wp.read_post'=>['wp.read_post','wp_read_post'],
                'gutenberg.get_blocks'=>['gutenberg.get_blocks','gutenberg_get_blocks'],
                'elementor.get_structure'=>['elementor.get_structure','elementor_get_structure'],
                'woocommerce.search_products'=>['woocommerce.search_products','woocommerce_search_products'],
            ];
            $available=[]; $missing=[];
            foreach($required as $label=>$aliases) {
                $found=false;
                foreach($aliases as $alias) if(isset($names[$alias])) { $found=true; break; }
                $available[$label]=$found;
                if(!$found) $missing[]=$label;
            }
            $report['upstream']=[
                'attempted'=>true,
                'catalog_received'=>true,
                'tool_count'=>count($tools),
                'required_tools'=>$available,
                'missing_tools'=>$missing,
                'passed'=>count($missing)===0,
            ];
        } catch(Fault $e) {
            $report['upstream']['failure']=$e->reason;
        } catch(\Throwable $e) {
            $report['upstream']['failure']='upstream_diagnostic_failed';
        }
        return $report;
    }
    private function siteAuthorizationToken(array $site,array $request,int $now,string $scope): string {
        if(!$this->signer)throw new Fault('signer_not_configured',503);
        return $this->signer->siteAuthorization((string)$site['owner'],(string)$site['home'],(string)$site['id'],$scope,$request,$now,'dispatch');
    }
    private function upstream(array $site,array $request,int $now,string $scope): array {
        return $this->transport->rpc($site['home'],$this->siteAuthorizationToken($site,$request,$now,$scope),$request);
    }
    public function catalog(array $actor,string $siteId,int $now): array {
        $site=$this->authorize($actor,$siteId,'mcp:read',$now);
        $reply=$this->upstream($site,['jsonrpc'=>'2.0','id'=>'catalog-'.bin2hex(random_bytes(8)),'method'=>'tools/list'],$now,'mcp:read');
        $tools=$reply['result']['tools']??null;
        if (!is_array($tools) || count($tools)>500) throw new Fault('invalid_upstream_catalog',502);
        return $tools;
    }
    public static function writes(string $name,array $args): bool {
        $name=str_replace('.','_',$name);
        if (AbilitiesPolicy::isMetadataRead($name)) return false;
        if ($name==='wordpress_execute') return ($args['mode']??'read')!=='read';
        return !in_array($name,self::READ_TOOLS,true);
    }
    public function usage(string $owner,int $now,?array $account=null): array {
        $a=$account??$this->account($owner,false,$now); $terms=QuotaPolicy::terms($this->policy,$a); $window=QuotaPolicy::window($terms,$now); $period=$window['period'];
        $b=$this->store->row('SELECT used,reserved FROM '.$this->store->table('balances').' WHERE owner=? AND period=?',[$owner,$period]) ?? ['used'=>0,'reserved'=>0];
        $limit=$terms['limit'];
        $siteLimit=QuotaPolicy::siteLimit($this->policy,$a);
        $activeSites=(int)$this->store->row('SELECT COUNT(*) AS n FROM '.$this->store->table('sites').' WHERE owner=? AND status=?',[$owner,'active'])['n'];
        $out=$window+$terms+['plan'=>$a['plan'],'timezone'=>Time::ZONE,'limit'=>$limit,'used'=>(int)$b['used'],'reserved'=>(int)$b['reserved'],'remaining'=>$limit===null?null:max(0,$limit-(int)$b['used']-(int)$b['reserved']),'site_limit'=>$siteLimit,'active_sites'=>$activeSites,'sites_over_limit'=>$activeSites>$siteLimit,'policy_version'=>$this->policy['version'],'batch_available'=>$this->batchAvailable()];
        // Keep the pre-v3 response byte-identical for approved quotas. The
        // fail-closed marker is additive and only matters when a quota is not
        // approved; absence continues to mean "approved" for older clients.
        if (($out['quota_status']??QuotaPolicy::QUOTA_APPROVED)===QuotaPolicy::QUOTA_APPROVED) unset($out['quota_status']);
        return $out;
    }
    /** Private account-dashboard projection. Never include licence keys, IDs or customer data. */
    public function cabinetPlan(string $owner,int $now): array {
        $account=$this->account($owner,false,$now);
        $usage=$this->usage($owner,$now,$account);
        $license=Licenses::current($this->store,$account);
        return array_intersect_key($usage,array_flip([
            'plan','limit','used','reserved','remaining','site_limit','active_sites','period_kind','next_period_at',
        ]))+[
            'label'=>QuotaPolicy::planLabel($this->policy,(string)$usage['plan'],(string)$usage['quota_scheme']),
            'expires_at'=>$license['expires_at']??null,
        ];
    }

    /**
     * Owner-only administrative reset of one account's current Moscow daily usage.
     * Pending reservations remain charged against the limit and settle normally.
     * Monthly legacy accounts and unapproved quotas are deliberately rejected.
     */
    public function resetDailyQuota(string $operator,string $owner,int $now): array {
        $operator=Security::identifier($operator,20);
        $owner=Security::identifier($owner,64);
        if(!preg_match('/^[0-9]{1,20}$/D',$operator)) throw new Fault('invalid_operator',403);
        return $this->store->transaction(function() use($operator,$owner,$now): array {
            $account=$this->account($owner,true,$now);
            $terms=QuotaPolicy::terms($this->policy,$account);
            if(($terms['quota_status']??QuotaPolicy::QUOTA_APPROVED)!==QuotaPolicy::QUOTA_APPROVED) throw new Fault('plan_quota_not_configured',403);
            if(($terms['period_kind']??'')!==QuotaPolicy::DAY) throw new Fault('daily_quota_reset_not_supported',409);
            $window=QuotaPolicy::window($terms,$now);
            $period=(string)$window['period'];
            $this->store->execute($this->store->ignore().' INTO '.$this->store->table('balances').' (owner,period) VALUES (?,?)',[$owner,$period]);
            $balance=$this->store->row('SELECT used,reserved FROM '.$this->store->table('balances').' WHERE owner=? AND period=?'.$this->store->lock(),[$owner,$period]);
            if(!$balance) throw new Fault('quota_balance_unavailable',503);
            $previousUsed=(int)$balance['used'];
            $reserved=(int)$balance['reserved'];
            $this->store->execute('UPDATE '.$this->store->table('balances').' SET used=0 WHERE owner=? AND period=?',[$owner,$period]);
            // The existing audit schema stores the acting server administrator
            // in site_id and the affected Moscow day in request_key.
            $this->store->audit($owner,'admin:'.$operator,'manual_daily_quota_reset',$period,$now);
            $remaining=max(0,(int)$terms['limit']-$reserved);
            return [
                'reset'=>true,
                'owner'=>$owner,
                'plan'=>(string)$account['plan'],
                'quota_scheme'=>(string)$terms['quota_scheme'],
                'period'=>$period,
                'timezone'=>Time::ZONE,
                'limit'=>(int)$terms['limit'],
                'previous_used'=>$previousUsed,
                'used'=>0,
                'reserved'=>$reserved,
                'remaining'=>$remaining,
                'next_reset_at'=>(int)$window['next_period_at'],
                'operator'=>$operator,
            ];
        });
    }

    /**
     * Resolve the paired site that proves possession of the read key derived
     * during pairing. The caller never supplies an owner or site id.
     */
    private function siteByStatusKey(string $home,string $statusKey,string $reason): array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$statusKey)) throw new Fault($reason,401);
        $home=Security::home($home);
        $site=$this->store->row('SELECT * FROM '.$this->store->table('sites').' WHERE url_hash=?',[hash('sha256',$home)]);
        if(!$site || ($site['home']??'')!==$home || ($site['status']??'')!=='active') throw new Fault($reason,401);
        try { $credential=$this->siteCredential($site); }
        catch(\Throwable $e) { throw new Fault($reason,401); }
        if(!is_string($credential['status_hash']) || !hash_equals($credential['status_hash'],hash('sha256',$statusKey))) throw new Fault($reason,401);
        return $site;
    }
    /**
     * Site-scoped, read-only usage projection for the paired Native plugin.
     * The caller proves possession of the read key derived during pairing; the
     * lookup is fenced to the site's own owner and a revoked site loses access.
     * No other account's or site's data can be reached through this method.
     */
    public const MIN_NATIVE_VERSION = '2.1.20';
    public function siteUsage(string $home,string $statusKey,int $now,string $nativeVersion=''): array {
        $site=$this->siteByStatusKey($home,$statusKey,'site_usage_denied');
        $this->throttle($site['owner'],'site_usage',$now,120);
        // Older clients read the legacy UTC compatibility fields and would misread
        // Moscow civil-day boundaries. Require an explicit supported Native version.
        if (!preg_match('/^[0-9]+\\.[0-9]+\\.[0-9]+(?:-[0-9A-Za-z.-]+)?$/D',$nativeVersion)
            || version_compare($nativeVersion,self::MIN_NATIVE_VERSION,'<')) {
            throw new Fault('native_update_required',426);
        }
        if(!$this->signer) throw new Fault('signer_not_configured',503);
        $account=$this->account($site['owner'],false,$now);
        $u=$this->usage($site['owner'],$now,$account);
        $license=Licenses::current($this->store,$account);
        // Null means "quota not approved", never a fabricated zero balance.
        $approved=($u['quota_status']??QuotaPolicy::QUOTA_APPROVED)===QuotaPolicy::QUOTA_APPROVED;
        $claims=[
            'site_url'=>$home,
            'site_id'=>(string)$site['id'],
            'account_id'=>(string)$site['owner'],
            'plan'=>(string)$u['plan'],
            'plan_label'=>QuotaPolicy::planLabel($this->policy,(string)$u['plan'],(string)($u['quota_scheme']??'')),
            'limit'=>$approved?(int)$u['limit']:null,
            'used'=>(int)$u['used'],
            'reserved'=>(int)$u['reserved'],
            'remaining'=>$approved?(int)$u['remaining']:null,
            'period'=>(string)$u['period'],
            // Keep the original v1 Native claim fields UTC-compatible during
            // staggered plugin upgrades. New Native builds prefer the explicit
            // quota_* fields and render/validate Moscow calendar boundaries.
            'period_kind'=>$u['period_kind']===QuotaPolicy::DAY?'calendar_day_utc':'calendar_month_utc',
            'quota_period_kind'=>(string)$u['period_kind'],
            'quota_scheme'=>(string)$u['quota_scheme'],
            'quota_status'=>(string)($u['quota_status']??QuotaPolicy::QUOTA_APPROVED),
            'period_start_utc'=>(string)$u['period_start_utc'],
            'period_end_utc'=>(string)$u['period_end_utc'],
            'policy_version'=>(string)$u['policy_version'],
            'timezone'=>'UTC',
            'quota_timezone'=>Time::ZONE,
            'license_id'=>$license['id']??null,
            'license_key_prefix'=>$license['key_prefix']??null,
            'license_status'=>$license['status']??null,
            'license_activation_limit'=>$license['activation_limit']??null,
            'license_activations'=>$license['activations']??null,
            'license_issued_at'=>$license['issued_at']??null,
            'license_expires_at'=>$license['expires_at']??null,
            'site_limit'=>(int)$u['site_limit'],
            'active_sites'=>(int)$u['active_sites'],
            'sites_over_limit'=>(bool)$u['sites_over_limit'],
        ];
        return ['contract'=>'wpai-site-usage-v1','site_url'=>$home,'site_id'=>(string)$site['id'],'envelope'=>$this->signer->siteUsage($claims,$now)];
    }
    /**
     * Activate a purchased licence key from the paired site. The account and
     * site are derived from the site credential; the caller cannot submit a
     * plan, account id or site id. The plaintext key is never returned.
     */
    public function siteActivateLicense(string $home,string $statusKey,string $key,int $now): array {
        if(!preg_match(Licenses::KEY_PATTERN,$key)) throw new Fault('license_invalid',403);
        $site=$this->siteByStatusKey($home,$statusKey,'site_license_denied');
        $this->throttle($site['owner'],'license_activate',$now,10);
        $result=Licenses::activate($this->store,$this->policy,(string)$site['owner'],$key,(string)$site['id'],$now);
        return [
            'contract'=>'wpai-site-license-v1',
            'activated'=>(bool)$result['activated'],
            'idempotent'=>(bool)$result['idempotent'],
            'site_id'=>(string)$site['id'],
            'license'=>[
                'id'=>(string)$result['id'],
                'key_prefix'=>(string)$result['key_prefix'],
                'plan'=>(string)$result['plan'],
                'plan_label'=>QuotaPolicy::planLabel($this->policy,(string)$result['plan'],(string)$result['quota_scheme']),
                'quota_scheme'=>(string)$result['quota_scheme'],
                'status'=>(string)$result['status'],
                'activation_limit'=>(int)$result['activation_limit'],
                'activations'=>(int)$result['activations'],
                'issued_at'=>(int)$result['issued_at'],
                'expires_at'=>$result['expires_at']===null?null:(int)$result['expires_at'],
            ],
        ];
    }
    public function batchAvailable(): bool {return ($this->policy['batch']??'')===BatchAccounting::POLICY;}
    private function batchAccounting(): BatchAccounting {return new BatchAccounting($this->store,$this->vault,$this->transport,$this->policy);}
    public function batchCall(array $actor,string $siteId,array $items,string $nonce,bool $stopOnError,int $now): array {
        $items=BatchAccounting::items($items);
        $site=$this->authorize($actor,$siteId,'mcp:read',$now);
        foreach($items as $item)if(self::writes($item['tool'],$item['arguments']))$this->authorize($actor,$siteId,'mcp:write',$now);
        return $this->batchAccounting()->call($actor,$site,$items,$nonce,$stopOnError,$now,fn($scope,$at)=>$this->authorize($actor,$siteId,$scope,$at),fn($at)=>$this->catalog($actor,$siteId,$at),fn($request,$scope,$at)=>$this->upstream($site,$request,$at,$scope));
    }
    public function batchReceipt(array $actor,string $siteId,string $key,int $now): array {
        $this->authorize($actor,$siteId,'mcp:read',$now);
        return $this->batchAccounting()->receipt($actor['owner'],$siteId,$key);
    }
    public function call(array $actor,string $siteId,string $name,array $args,string $nonce,int $now): array {
        $started=time();
        Diagnostics::record('info','mcp','tool_call_started',str_replace('.','_',strtolower($name)));
        Security::identifier($name); Security::identifier($nonce);
        $scope=self::writes($name,$args)?'mcp:write':'mcp:read';
        $site=$this->authorize($actor,$siteId,$scope,$now);
        $normalized=str_replace('.','_',$name);
        if (in_array($normalized,['batch_create','batch_resume','batch_pause','batch_retry','batch_cancel','system_regression_run','system_regression_matrix'],true)) throw new Fault('batch_receipt_accounting_not_ready',422);
        if (strlen(Security::canonical($args))>65536) throw new Fault('arguments_too_large',413);
        $fingerprint=hash('sha256',Security::canonical([$siteId,$name,$args])); $key=hash('sha256',$actor['owner'].'|'.$nonce);
        $units=self::units($name);
        $reservation=$this->store->transaction(function() use ($actor,$siteId,$name,$fingerprint,$key,$now,$units) {
            $a=$this->account($actor['owner'],true,$now); $this->ownedSite($actor['owner'],$siteId);
            $previous=$this->store->row('SELECT * FROM '.$this->store->table('requests').' WHERE request_key=?',[$key]);
            if ($previous) {
                if (!hash_equals($previous['fingerprint'],$fingerprint)) throw new Fault('idempotency_conflict',409);
                if (!in_array($previous['state'],['succeeded','failed'],true)) {
                    if ($this->abandonedDispatch($previous,$now)) {
                        $this->store->execute('UPDATE '.$this->store->table('requests').' SET state=?,updated_at=? WHERE request_key=? AND state=?',['uncertain',$now,$key,'dispatching']);
                        $this->store->audit($actor['owner'],$siteId,'dispatch_lease_expired',$key,$now);
                    }
                    // Commit the stale -> uncertain fence before returning the
                    // error. Throwing inside this transaction would undo it.
                    return ['pending'=>true];
                }
                return ['cached'=>json_decode($this->vault->open($previous['response_sealed'],'response:'.$actor['owner'].':'.$key),true,64,JSON_THROW_ON_ERROR)];
            }
            $terms=QuotaPolicy::terms($this->policy,$a); $period=QuotaPolicy::window($terms,$now)['period'];
            if ($units>0 && ($terms['quota_status']??QuotaPolicy::QUOTA_APPROVED)!==QuotaPolicy::QUOTA_APPROVED) throw new Fault('plan_quota_not_configured',403);
            $this->store->execute($this->store->ignore().' INTO '.$this->store->table('balances').' (owner,period) VALUES (?,?)',[$actor['owner'],$period]);
            $b=$this->store->row('SELECT * FROM '.$this->store->table('balances').' WHERE owner=? AND period=?'.$this->store->lock(),[$actor['owner'],$period]);
            if ($units>0 && (int)$b['used']+(int)$b['reserved']+$units > $terms['limit']) throw new Fault(QuotaPolicy::exhausted($terms),429);
            $this->store->execute('UPDATE '.$this->store->table('balances').' SET reserved=reserved+? WHERE owner=? AND period=?',[$units,$actor['owner'],$period]);
            $this->store->execute('INSERT INTO '.$this->store->table('requests').' (request_key,owner,site_id,period,fingerprint,tool,state,reserved_units,policy_version,response_sealed,reconciliation_evidence,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[$key,$actor['owner'],$siteId,$period,$fingerprint,$name,'dispatching',$units,$this->policy['version'],'','',$now,$now]);
            $this->store->audit($actor['owner'],$siteId,'request_reserved',$key,$now);
            return ['key'=>$key,'period'=>$period];
        });
        if (isset($reservation['cached'])) { Diagnostics::record('info','billing','idempotent_receipt_reused',''); return $reservation['cached']; }
        if (isset($reservation['pending'])) throw new Fault('request_outcome_pending_reconciliation',409);
        try {
            // tools/list cannot execute the requested site tool. A catalog
            // failure is a known pre-dispatch failure, not an unknown write.
            try {
                $catalog=$this->catalog($actor,$siteId,$now);
                // Catalog network time must not carry revoked/expired access
                // or a replaced site credential into a new tool dispatch.
                $site=$this->authorize($actor,$siteId,$scope,$now+max(0,time()-$started));
            }
            catch (\Throwable $e) { $catalog=null; }
            $names=$catalog===null?[]:array_column($catalog,'name');
            if ($catalog===null) {
                $reply=['jsonrpc'=>'2.0','id'=>$key,'error'=>['code'=>-32603,'message'=>'Site tool unavailable before dispatch']];
            } elseif (!in_array($name,$names,true)) {
                $reply=['jsonrpc'=>'2.0','id'=>$key,'error'=>['code'=>-32602,'message'=>'Unknown site tool']];
            } else {
                $request=['jsonrpc'=>'2.0','id'=>$key,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>$args ?: (object)[]]];
                $reply=$this->upstream($site,$request,$now+max(0,time()-$started),$scope);
            }
            RpcReply::validate($reply,['jsonrpc'=>'2.0','id'=>$key,'method'=>'tools/call']);
            $success=RpcReply::succeeded($reply);
            Diagnostics::record($success?'info':'warning','mcp',$success?'tool_call_succeeded':'tool_call_failed',str_replace('.','_',strtolower($name)));
            $receipt=['request_key'=>$key,'state'=>$success?'succeeded':'failed','charged_units'=>$success?$units:0,'site_id'=>$siteId,'policy_version'=>$this->policy['version'],'upstream'=>$reply];
            $this->finish($actor['owner'],$siteId,$key,$reservation['period'],$receipt,$success,$now);
            return $receipt;
        } catch (\Throwable $e) {
            // Never retry an upstream write when its outcome is unknown. Keep the slot reserved until evidence-based reconciliation.
            $this->store->execute('UPDATE '.$this->store->table('requests').' SET state=?,updated_at=? WHERE request_key=? AND state=?',['uncertain',$now,$key,'dispatching']);
            Diagnostics::record('critical','billing','tool_outcome_uncertain','request_outcome_pending_reconciliation');
            throw new Fault('request_outcome_pending_reconciliation',502);
        }
    }
    private function abandonedDispatch(array $row,int $now): bool {
        return $row['state']==='dispatching' && $now >= (int)$row['updated_at'] + self::DISPATCH_LEASE_SECONDS;
    }
    private function finish(string $owner,string $site,string $key,string $period,array $receipt,bool $success,int $now): void {
        $sealed=$this->vault->seal(Security::canonical($receipt),'response:'.$owner.':'.$key);
        $this->store->transaction(function() use($owner,$site,$key,$period,$receipt,$success,$sealed,$now) {
            // Even an account disabled during the HTTP request must settle its existing reservation.
            $this->store->row('SELECT owner FROM '.$this->store->table('accounts').' WHERE owner=?'.$this->store->lock(),[$owner]);
            $r=$this->store->row('SELECT state,reserved_units FROM '.$this->store->table('requests').' WHERE request_key=?'.$this->store->lock(),[$key]);
            if (!$r || $r['state']!=='dispatching') throw new Fault('reservation_not_dispatching',409);
            $s=$this->store->execute('UPDATE '.$this->store->table('balances').' SET reserved=reserved-?,used=used+? WHERE owner=? AND period=? AND reserved>=?',[(int)$r['reserved_units'],$receipt['charged_units'],$owner,$period,(int)$r['reserved_units']]);
            if ((int)$r['reserved_units']>0 && $s->rowCount()!==1) throw new Fault('reservation_balance_invalid',503);
            $this->store->execute('UPDATE '.$this->store->table('requests').' SET state=?,response_sealed=?,updated_at=? WHERE request_key=?',[$receipt['state'],$sealed,$now,$key]);
            $this->store->audit($owner,$site,$success?'request_succeeded':'request_failed',$key,$now);
        });
    }
    public function foundation(string $owner,string $siteId,int $now): array {
        $a=$this->account($owner,false,$now); $site=$this->ownedSite($owner,$siteId);
        if (!$this->signer) throw new Fault('signer_not_configured',503);
        return ['purpose'=>'v1_compatibility_proof_only','commercial_entitlement_enforced'=>false,'envelope'=>$this->signer->foundation($site,(int)$a['sequence'],$now),'public_key'=>$this->signer->publicKey()];
    }
    public function throttle(string $owner,string $bucket,int $now,int $limit): void {
        Security::identifier($bucket,20);
        $this->store->transaction(function() use($owner,$bucket,$now,$limit) {
            $this->account($owner,true,$now); $slot=intdiv($now,60);
            $this->store->execute($this->store->ignore().' INTO '.$this->store->table('rate').' (owner,bucket,slot) VALUES (?,?,?)',[$owner,$bucket,$slot]);
            $row=$this->store->row('SELECT hits FROM '.$this->store->table('rate').' WHERE owner=? AND bucket=? AND slot=?',[$owner,$bucket,$slot]);
            if ((int)$row['hits']>=$limit) throw new Fault('rate_limit_exceeded',429);
            $this->store->execute('UPDATE '.$this->store->table('rate').' SET hits=hits+1 WHERE owner=? AND bucket=? AND slot=?',[$owner,$bucket,$slot]);
            $this->store->execute('DELETE FROM '.$this->store->table('rate').' WHERE owner=? AND slot<?',[$owner,$slot-1440]);
        });
    }
    /**
     * Authoritative billing history; no prompts, tool arguments, responses, or telemetry.
     * Optional site allowlist enforces each OAuth grant's explicitly selected sites.
     * Uncertain requests have null charged_units until receipt-based reconciliation.
     */
    public function ledger(string $owner,int $limit=50,?array $allowedSiteIds=null): array {
        $this->account($owner); $limit=max(1,min(100,$limit));
        $sql='SELECT request_key,site_id,period,tool,state,policy_version,response_sealed,created_at,updated_at FROM '.$this->store->table('requests').' WHERE owner=?';
        $params=[$owner];
        if ($allowedSiteIds!==null) {
            $allowedSiteIds=array_values(array_unique(array_filter($allowedSiteIds,static fn($id)=>is_string($id)&&$id!=='')));
            if (!$allowedSiteIds) return [];
            $sql.=' AND site_id IN ('.implode(',',array_fill(0,count($allowedSiteIds),'?')).')';
            array_push($params,...$allowedSiteIds);
        }
        $rows=$this->store->rows($sql.' ORDER BY created_at DESC,request_key DESC LIMIT '.$limit,$params);
        foreach($rows as &$row) {
            $state=(string)$row['state'];
            $charge=null;
            if(in_array($state,['succeeded','failed'],true)) {
                if(!is_string($row['response_sealed']) || $row['response_sealed']==='') throw new Fault('billing_receipt_missing',503);
                try {
                    $receipt=json_decode($this->vault->open($row['response_sealed'],'response:'.$owner.':'.$row['request_key']),true,64,JSON_THROW_ON_ERROR);
                } catch (\Throwable $e) {
                    throw new Fault('billing_receipt_invalid',503);
                }
                if(!is_array($receipt) || !is_int($receipt['charged_units']??null) || $receipt['charged_units']<0) throw new Fault('billing_receipt_invalid',503);
                $charge=$receipt['charged_units'];
            }
            unset($row['response_sealed']);
            if($row['tool']===BatchAccounting::TOOL){
                $batch=$this->batchAccounting()->receipt($owner,$row['site_id'],$row['request_key']);
                $charge=$batch['charged_units'];$row['pending_units']=$batch['pending_units'];
            }
            $row['charged_units']=$charge;
        }
        unset($row);
        return $rows;
    }
    /** Trusted operator only: the HTTP adapter requires manage_options. No customer may assert their own billing outcome. */
    public function reconcile(string $operator,string $owner,string $key,string $outcome,array $evidence,int $now): array {
        if (!preg_match('/^[a-f0-9]{64}$/D',$key) || !in_array($outcome,['succeeded','failed'],true) || !is_string($evidence['note']??null) || strlen($evidence['note'])<20 || strlen($evidence['note'])>2000 || !is_string($evidence['receipt_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$evidence['receipt_sha256'])) throw new Fault('operator_receipt_evidence_required');
        $batchRow=$this->store->row('SELECT tool FROM '.$this->store->table('requests').' WHERE owner=? AND request_key=?',[$owner,$key]);
        if(($batchRow['tool']??'')===BatchAccounting::TOOL)return $this->batchAccounting()->reconcile($operator,$owner,$key,$outcome,$evidence,$now);
        return $this->store->transaction(function() use($operator,$owner,$key,$outcome,$evidence,$now) {
            // Trusted reconciliation is deliberately allowed for a suspended
            // account so an uncertain pre-suspension request can release/settle
            // its reservation. This path never restores account/site/token access.
            $account=$this->store->row('SELECT owner,disabled FROM '.$this->store->table('accounts').' WHERE owner=?'.$this->store->lock(),[$owner]);
            if(!$account) throw new Fault('account_unavailable',403);
            $row=$this->store->row('SELECT * FROM '.$this->store->table('requests').' WHERE owner=? AND request_key=?'.$this->store->lock(),[$owner,$key]);
            // Fresh dispatches may still be in flight. Expired dispatches can
            // be settled by this trusted, evidence-requiring operator path.
            // The account/request locks fence any late finish() transaction.
            if (!$row || ($row['state']!=='uncertain' && !$this->abandonedDispatch($row,$now))) throw new Fault('request_not_reconcilable',409);
            $receipt=['request_key'=>$key,'site_id'=>$row['site_id'],'state'=>$outcome,'charged_units'=>$outcome==='succeeded'?(int)$row['reserved_units']:0,'policy_version'=>$row['policy_version'],'reconciled'=>true,'message'=>'Operator reconciled from independently checked site receipt; do not redispatch.'];
            $s=$this->store->execute('UPDATE '.$this->store->table('balances').' SET reserved=reserved-?,used=used+? WHERE owner=? AND period=? AND reserved>=?',[(int)$row['reserved_units'],$receipt['charged_units'],$owner,$row['period'],(int)$row['reserved_units']]);
            if ((int)$row['reserved_units']>0 && $s->rowCount()!==1) throw new Fault('reservation_balance_invalid',503);
            $proof=$this->vault->seal(Security::canonical(['operator'=>$operator,'evidence'=>$evidence]),'evidence:'.$owner.':'.$key);
            $this->store->execute('UPDATE '.$this->store->table('requests').' SET state=?,response_sealed=?,reconciliation_evidence=?,updated_at=? WHERE request_key=?',[$outcome,$this->vault->seal(Security::canonical($receipt),'response:'.$owner.':'.$key),$proof,$now,$key]);
            $this->store->audit($owner,$row['site_id'],'operator_reconciled',$key,$now);
            return $receipt;
        });
    }
    public function reactivateAccount(string $operator,string $owner,int $now): array {
        return $this->store->transaction(function() use($operator,$owner,$now) {
            $row=$this->store->row('SELECT owner,disabled FROM '.$this->store->table('accounts').' WHERE owner=?'.$this->store->lock(),[$owner]);
            if(!$row) throw new Fault('account_unavailable',404);
            if((int)$row['disabled']===0) throw new Fault('account_already_active',409);
            $this->store->execute('UPDATE '.$this->store->table('accounts').' SET disabled=0,sequence=sequence+1 WHERE owner=?',[$owner]);
            $this->store->audit($owner,'','operator_account_reactivated',hash('sha256',$operator),$now);
            return [
                'reactivated'=>true,
                'old_access_restored'=>false,
                'reconnect_required'=>true,
                'oauth_reauthorization_required'=>true,
            ];
        });
    }

    public function setPlan(string $operator,string $owner,string $plan,int $now,?string $scheme=null): void {
        // DDL must happen before the transaction: MySQL implicitly commits on
        // CREATE/ALTER and would otherwise break plan + licence atomicity.
        $this->store->ensureLicenseSchema();
        $this->store->transaction(function() use($operator,$owner,$plan,$now,$scheme) {
            $this->account($owner,true,$now);
            $current=$this->store->row('SELECT plan,quota_scheme FROM '.$this->store->table('accounts').' WHERE owner=?',[$owner]);
            $target=$scheme??QuotaPolicy::assignmentScheme($this->policy,(string)($current['quota_scheme']??''));
            $plan=QuotaPolicy::normalizePlan($target,$plan)??$plan;
            if(!QuotaPolicy::offers($this->policy,$target,$plan)) throw new Fault('unknown_plan',403);
            $this->store->execute('UPDATE '.$this->store->table('accounts').' SET plan=?,quota_scheme=?,sequence=sequence+1 WHERE owner=?',[$plan,$target,$owner]);
            Licenses::ensureBound($this->store,$this->policy,$owner,$plan,$target,$now,$operator);
            $this->store->audit($owner,'','operator_plan_changed',hash('sha256',$operator.'|'.$target.'|'.$plan),$now);
        });
    }

    /** Admin/manual licence issuance. The plaintext key is returned exactly once. */
    public function issueLicense(string $operator,?string $owner,string $plan,int $now,?string $scheme=null,array $options=[]): array {
        return Licenses::issue($this->store,$this->policy,$operator,$owner,$plan,$scheme,$now,$options);
    }
    public function licenses(string $owner,int $limit=50): array { return Licenses::listForOwner($this->store,$owner,$limit); }
    public function allLicenses(int $limit=100): array { return Licenses::listAll($this->store,$limit); }
    public function activateLicense(string $owner,string $key,string $siteId,int $now): array { return Licenses::activate($this->store,$this->policy,$owner,$key,$siteId,$now); }
    public function deactivateLicense(string $owner,string $licenseId,string $siteId,int $now): array { return Licenses::deactivate($this->store,$owner,$licenseId,$siteId,$now); }
    public function reissueLicense(string $operator,string $licenseId,int $now): array { return Licenses::reissue($this->store,$operator,$licenseId,$now); }
    public function revokeLicense(string $operator,string $licenseId,int $now): array { return Licenses::revoke($this->store,$this->policy,$operator,$licenseId,$now); }
    public function suspendLicense(string $operator,string $licenseId,int $now): array { return Licenses::suspend($this->store,$this->policy,$operator,$licenseId,$now); }
    public function reactivateLicense(string $operator,string $licenseId,int $now): array { return Licenses::reactivate($this->store,$operator,$licenseId,$now); }
}
