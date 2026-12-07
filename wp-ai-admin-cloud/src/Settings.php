<?php
declare(strict_types=1);
namespace WPAICloudGateway;

/** Pilot configuration. Keys never appear in HTML, REST, logs or autoloaded options. */
final class Settings {
    private const KEY_OPTION='wpai_gateway_wrapped_keys_v1';
    private const ACCESS_META='wpai_gateway_access';
    public static function endpoint(): string {
        $url=defined('WP_AI_CLOUD_PUBLIC_MCP_URL')?WP_AI_CLOUD_PUBLIC_MCP_URL:'https://wpaiadmin.ru/mcp';
        $p=is_string($url)?parse_url($url):false;
        if(!$p||($p['scheme']??'')!=='https'||!isset($p['host'])||isset($p['user'])||isset($p['query'])||isset($p['fragment'])||($p['path']??'')!=='/mcp')throw new Fault('invalid_public_mcp_url',503);
        return $url;
    }
    public static function sseEndpoint(): string {
        $url=defined('WP_AI_CLOUD_PUBLIC_SSE_URL')?WP_AI_CLOUD_PUBLIC_SSE_URL:preg_replace('#/mcp$#','/sse',self::endpoint());
        $p=is_string($url)?parse_url($url):false;$m=parse_url(self::endpoint());
        if(!$p||($p['scheme']??'')!=='https'||!isset($p['host'])||isset($p['user'])||isset($p['query'])||isset($p['fragment'])||($p['path']??'')!=='/sse'||strtolower($p['host'])!==strtolower((string)($m['host']??'')))throw new Fault('invalid_public_sse_url',503);
        return $url;
    }
    public static function eligible(string $owner): bool {
        $user=get_user_by('id',(int)$owner);
        if(!$user||!user_can($user,'read'))return false;
        // An explicit service-access revocation is independent of WordPress role
        // and must survive later registration/provisioning checks.
        if (get_user_meta((int)$owner,'wpai_gateway_access_revoked',true)==='1') return false;
        // Backfill legacy registered users once; do not rewrite an existing
        // access marker on every request.
        if (get_user_meta((int)$owner,self::ACCESS_META,true)!=='1') self::grantGatewayAccess($owner);
        if(get_user_meta((int)$owner,self::ACCESS_META,true)!=='1')return false;

        // Access is determined only by a valid server-side entitlement.
        // Every authenticated WordPress user receives an automatic Free
        // licence; paid plans require a paid-order settlement or manual issue.
        // Administrator and beta-user status never substitutes for a licence.
        global $wpdb;
        $accounts=$wpdb->prefix.'wpai_gateway_accounts';
        $licenses=$wpdb->prefix.'wpai_gateway_licenses';
        $audit=$wpdb->prefix.'wpai_gateway_audit';
        try {
            // The licence link was added lazily to historical accounts. Detect
            // the column before selecting it so pre-registry installs remain
            // eligible only through their exact migration receipt.
            $hasLicenseLink=$wpdb->get_var("SHOW COLUMNS FROM \`{$accounts}\` LIKE 'license_id'")==='license_id';
            $licenseColumn=$hasLicenseLink?',a.license_id AS account_license_id':'';
            $accountSql="SELECT a.plan AS account_plan,a.quota_scheme AS account_scheme{$licenseColumn}
                FROM \`{$accounts}\` a
                WHERE a.owner=%s AND a.disabled=0
                LIMIT 1";
            $account=$wpdb->get_row($wpdb->prepare($accountSql,$owner),ARRAY_A);
        } catch (\Throwable $e) {
            return false;
        }
        if (!is_array($account)) return false;

        // Historical accounts without a linked licence may retain access only
        // when migration evidence is bound to this exact owner, active scheme
        // and plan. A generic quota_scheme_retired event is not sufficient proof.
        $accountPlan=(string)($account['account_plan']??'');
        $accountScheme=(string)($account['account_scheme']??'');
        if ((!$hasLicenseLink || empty($account['account_license_id'])) && $accountPlan!=='' && $accountScheme!=='') {
            $migrationKey=hash('sha256',$owner.'|'.$accountScheme.'|'.$accountPlan);
            try {
                $migrationSql="SELECT request_key FROM `{$audit}`
                    WHERE owner=%s AND event=%s AND request_key=%s LIMIT 1";
                $migration=$wpdb->get_var($wpdb->prepare($migrationSql,$owner,'quota_scheme_retired',$migrationKey));
                if (is_string($migration) && hash_equals($migrationKey,$migration)) return true;
            } catch (\Throwable $e) {
                // Older schemas may not contain the audit table; the normal
                // licence lookup below remains available and fail-closed.
            }
        }

        try {
            $licenseSql="SELECT l.plan,l.status,l.starts_at,l.expires_at
                FROM `{$accounts}` a
                INNER JOIN `{$licenses}` l ON l.id=a.license_id
                WHERE a.owner=%s AND a.disabled=0
                LIMIT 1";
            $row=$wpdb->get_row($wpdb->prepare($licenseSql,$owner),ARRAY_A);
        } catch (\Throwable $e) {
            // Missing/inaccessible Cloud licence tables must never grant access.
            return false;
        }
        if (!is_array($row) || ($row['status']??'')!==Licenses::ACTIVE || !is_string($row['plan']??null) || $row['plan']==='') return false;
        $now=time();
        return (int)($row['starts_at']??0)<=$now
            && ($row['expires_at']===null || (int)$row['expires_at']>$now);
    }
    public static function grantGatewayAccess(string $owner): void {
        $user=get_user_by('id',(int)$owner);
        if(!$user||!user_can($user,'read'))return;
        if(get_user_meta((int)$owner,'wpai_gateway_access_revoked',true)==='1')return;
        update_user_meta((int)$owner,self::ACCESS_META,'1');
    }
    public static function enabled(): bool {
        if (get_option('wpai_gateway_manual_state_v1','')==='disabled') return false;
        // WordPress may return a cached boolean immediately after update_option,
        // but a scalar read back from the database is a string on later requests.
        return in_array(get_option('wpai_gateway_enabled',false),[true,1,'1'],true);
    }
    private static function wrapper(): Vault {
        foreach (['AUTH_KEY','AUTH_SALT'] as $name) {
            if (!defined($name) || !is_string(constant($name)) || strlen(constant($name))<32 || str_contains(constant($name),'put your unique phrase here')) throw new Fault('strong_wp_config_auth_keys_required',503);
        }
        return new Vault(hash_hkdf('sha256',AUTH_KEY."\0".AUTH_SALT,32,'WP AI Admin Cloud gateway key wrapping v1'));
    }
    /** Report only the active key source; never expose key material or fingerprints. */
    public static function keySource(): string {
        if (defined('WP_AI_CLOUD_VAULT_KEY') || defined('WP_AI_CLOUD_SIGNING_KEY')) return 'wp_config_constants';
        $sealed=get_option(self::KEY_OPTION,'');
        return is_string($sealed) && $sealed!=='' ? 'wrapped_database_option' : 'missing';
    }
    public static function keys(): array {
        if (defined('WP_AI_CLOUD_VAULT_KEY') || defined('WP_AI_CLOUD_SIGNING_KEY')) {
            if (!defined('WP_AI_CLOUD_VAULT_KEY') || !defined('WP_AI_CLOUD_SIGNING_KEY')) throw new Fault('both_gateway_keys_required',503);
            return ['vault'=>Security::key(WP_AI_CLOUD_VAULT_KEY,32),'signing'=>Security::key(WP_AI_CLOUD_SIGNING_KEY,64)];
        }
        $sealed=get_option(self::KEY_OPTION,'');
        if (!is_string($sealed) || $sealed==='') throw new Fault('gateway_keys_missing',503);
        $values=json_decode(self::wrapper()->open($sealed,self::KEY_OPTION),true,8,JSON_THROW_ON_ERROR);
        return ['vault'=>Security::key($values['vault']??'',32),'signing'=>Security::key($values['signing']??'',64)];
    }
    public static function prepareKeys(): void {
        if (defined('WP_AI_CLOUD_VAULT_KEY') || defined('WP_AI_CLOUD_SIGNING_KEY') || get_option(self::KEY_OPTION,'')!=='') { self::keys(); return; }
        $pair=sodium_crypto_sign_keypair();
        $sealed=self::wrapper()->seal(Security::canonical(['vault'=>base64_encode(random_bytes(32)),'signing'=>base64_encode(sodium_crypto_sign_secretkey($pair))]),self::KEY_OPTION);
        // Atomic first writer wins. Never overwrite keys on an update or a repeated button click.
        add_option(self::KEY_OPTION,$sealed,'',false);
        self::keys();
    }
    public static function policy(): array {
        global $wpdb;
        $rows=$wpdb->get_results('SELECT p.slug,v.version_key,v.scheme,v.quota_status,v.monthly_actions,v.batch_objects_per_action,v.failed_actions_billable,v.rollback_billable,v.verify_billable FROM '.\WPAI_Cloud_DB::table('plans').' p INNER JOIN '.\WPAI_Cloud_DB::table('plan_versions').' v ON v.plan_id=p.id WHERE p.active=1 AND v.active=1 ORDER BY v.id',ARRAY_A);
        $policy=self::catalogPolicy();
        $policy=QuotaPolicy::mergePlanVersions($policy,$rows??[]);
        // The shipped catalogue enables Batch. An operator can still explicitly
        // disable it with this option; an absent option must not silently
        // override the catalogue after an upgrade.
        $batchOverride=get_option('wpai_gateway_batch_object_v1',null);
        if ($batchOverride!==null) {
            $policy['batch']=in_array($batchOverride,[true,1,'1'],true)?BatchAccounting::POLICY:'disabled_until_receipt_accounting_contract';
        }
        $policy['version']='tariffs-v5-'.substr(hash('sha256',Security::canonical([$policy,$rows??[]])),0,24);
        QuotaPolicy::validate($policy);
        return $policy;
    }
    public static function catalogPolicy(): array {
        try { $policy=json_decode((string)file_get_contents(dirname(__DIR__).'/config/plans.json'),true,16,JSON_THROW_ON_ERROR); }
        catch (\Throwable $e) { throw new Fault('invalid_quota_policy',503); }
        if (!is_array($policy) || ($policy['period']??'')!=='per_plan_utc') throw new Fault('invalid_quota_policy',503);
        QuotaPolicy::validate($policy);
        return $policy;
    }
    public static function account(string $owner): void {
        global $wpdb;
        $table=\WPAI_Cloud_DB::table('accounts');
        $row=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM $table WHERE wp_user_id=%d",(int)$owner),ARRAY_A);
        if (!$row) {
            $now=gmdate('Y-m-d H:i:s');
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (wp_user_id,status,created_at,updated_at) VALUES (%d,'active',%s,%s)",(int)$owner,$now,$now));
            $row=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM $table WHERE wp_user_id=%d",(int)$owner),ARRAY_A);
        }
        if (!$row || $row['status']!=='active') throw new Fault('core_account_unavailable',403);
        // Every registered user is admitted to the Free baseline. WordPress
        // role changes do not revoke service access; account/license status does.
        self::grantGatewayAccess($owner);
    }
}
