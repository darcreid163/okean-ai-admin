<?php
declare(strict_types=1);
/**
 * #135 server usage projection: the paired site reads only its own owner's
 * signed usage, and the projection matches the authoritative ledger exactly.
 * Synthetic sites/credentials only; no WordPress or network I/O.
 */
require __DIR__.'/bootstrap.php';
use WPAICloudGateway\{Core,Vault,Signer,Fault};

$checks=0;
function usageCheck(bool $ok,string $message): void { global $checks; ++$checks; if(!$ok)throw new RuntimeException($message); }
function usageReject(callable $fn,string $reason): void {
    try{$fn();}catch(Fault $e){usageCheck($e->reason===$reason,'Expected '.$reason.', got '.$e->reason);return;}
    throw new RuntimeException('Missing fault: '.$reason);
}
function usageB64d(string $value): string {
    $padding=(4-strlen($value)%4)%4;
    $bytes=base64_decode(strtr($value,'-_','+/').str_repeat('=',$padding),true);
    if($bytes===false)throw new RuntimeException('Invalid projection encoding');
    return $bytes;
}
function usageClaims(array $projection): array {
    usageCheck(($projection['contract']??null)==='wpai-site-usage-v1','Projection contract changed');
    $envelope=$projection['envelope']??null;
    usageCheck(is_array($envelope)&&($envelope['alg']??null)==='Ed25519','Projection envelope changed');
    return json_decode(usageB64d((string)$envelope['payload']),true,32,JSON_THROW_ON_ERROR);
}
function usageSignatureValid(array $projection,Core $core): bool {
    $payload=(string)$projection['envelope']['payload'];
    return sodium_crypto_sign_verify_detached(
        usageB64d((string)$projection['envelope']['signature']),
        "OAI-SITE-USAGE-V1\n".$payload,
        usageB64d((string)$core->signingPublicKey())
    );
}

$now=strtotime('2026-11-06T12:00:00Z');
$routeSource=(string)file_get_contents(dirname(__DIR__).'/src/WordPress.php');
usageCheck(str_contains($routeSource,"\$p['native_version']") && str_contains($routeSource,"siteUsage(\$p['site_url'],\$p['status_key'],time(),\$nativeVersion)"),'REST usage route does not forward the Native version');
usageCheck(str_contains($routeSource,"minimum_version']=Core::MIN_NATIVE_VERSION"),'Upgrade-required REST response omits the minimum Native version');
$database=tempnam(sys_get_temp_dir(),'wpai-site-usage-');
if($database===false)throw new RuntimeException('No disposable database');
$pdo=new PDO(getenv('TEST_MYSQL_DSN')?:'sqlite:'.$database,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$store=new WPAICloudGateway\Store($pdo,'qa_usage_'.bin2hex(random_bytes(5)).'_');
$store->migrate();
try {
$policy=json_decode((string)file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
// This suite validates signed usage projection independently of the dedicated capacity contract.
$policy['site_limits']=array_fill_keys(['free','daily','pro','business','businesspro'],50);
$pair=sodium_crypto_sign_keypair();
$signer=new Signer(sodium_crypto_sign_secretkey($pair));
$core=new Core($store,new Vault(str_repeat('k',32)),new FakeTransport(),$policy,$signer);
$core->ensureAccount('1');$core->ensureAccount('2');
// The fixture clock predates automatic issuance (which uses real time). Move
// the synthetic licence into the fixture window without changing its terms.
$store->execute('UPDATE '.$store->table('licenses').' SET issued_at=?,starts_at=? WHERE owner=?',[$now-100,$now-100,'1']);

$homeA='https://usage-a.example.com';
$keyA=hash('sha256','site-a-status-seed');
$tokenA='fixture-usage-credential-owner-a';
$siteA=$core->connect('1',$homeA,$tokenA,$now,false,hash('sha256',$keyA));

$homeB='https://usage-b.example.com';
$keyB=hash('sha256','site-b-status-seed');
$siteB=$core->connect('2',$homeB,'fixture-usage-credential-owner-b',$now,false,hash('sha256',$keyB));

// Signing identity is published for pair-time pinning.
usageCheck(is_string($core->signingPublicKey())&&strlen(usageB64d($core->signingPublicKey()))===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,'Signing public key missing');
usageCheck($core->signingKeyId()===$signer->keyId()&&preg_match('/^[a-f0-9]{16}$/D',(string)$core->signingKeyId())===1,'Signing key id mismatch');

// The sealed site credential never stores the read key in cleartext.
$sealed=(string)$store->row('SELECT token_sealed FROM '.$store->table('sites').' WHERE id=?',[$siteA['id']])['token_sealed'];
usageCheck($sealed!==''&&!str_contains($sealed,$keyA)&&!str_contains($sealed,$tokenA),'Site read key stored in cleartext');

// The paired usage endpoint must fail closed for absent, malformed and old clients.
usageReject(fn()=>$core->siteUsage($homeA,$keyA,$now,''),'native_update_required');
usageReject(fn()=>$core->siteUsage($homeA,$keyA,$now,'2.1.19'),'native_update_required');
usageReject(fn()=>$core->siteUsage($homeA,$keyA,$now,'2.1.20-rc1'),'native_update_required');
usageCheck(is_array($core->siteUsage($homeA,$keyA,$now,'2.1.20')),'Minimum supported Native version was rejected');
usageCheck(is_array($core->siteUsage($homeA,$keyA,$now,'2.2.0')),'Newer Native version was rejected');
$projection=$core->siteUsage($homeA,$keyA,$now,'2.1.20');
$claims=usageClaims($projection);
usageCheck(usageSignatureValid($projection,$core),'Projection signature invalid');
usageCheck(($projection['envelope']['key_id']??null)===$core->signingKeyId(),'Projection signed by an unexpected key');
usageCheck(($projection['site_url']??null)===$homeA&&($projection['site_id']??null)===$siteA['id'],'Projection site binding changed');
usageCheck($claims['contract_version']===1&&$claims['issuer']==='okean-cloud-gateway'&&$claims['audience']==='wp-ai-admin-native','Projection claims contract changed');
usageCheck($claims['site_url']===$homeA&&$claims['site_id']===$siteA['id']&&$claims['account_id']==='1','Projection claim binding changed');
usageCheck($claims['plan']==='free'&&$claims['quota_scheme']==='tariffs_v3'&&$claims['period_kind']==='calendar_day_utc'&&$claims['quota_period_kind']==='calendar_day_moscow','Projection tariff claims changed');
usageCheck($claims['site_limit']===50&&$claims['active_sites']===1&&$claims['sites_over_limit']===false,'Signed projection paired-site policy claims changed');
usageCheck($claims['timezone']==='UTC'&&$claims['quota_timezone']==='Europe/Moscow'&&$claims['period']===WPAICloudGateway\QuotaPolicy::window(['period_kind'=>WPAICloudGateway\QuotaPolicy::DAY],$now)['period'],'Projection period is not the Moscow calendar day');
usageCheck($claims['issued_at']===$now&&$claims['expires_at']===$now+300,'Projection freshness window changed');
usageCheck($claims['policy_version']===$policy['version'],'Projection policy version mismatch');
usageCheck($claims['plan_label']==='Free','Projection plan label mismatch');
usageCheck(preg_match('/^lic_[a-f0-9]{24}$/D',(string)$claims['license_id'])===1,'Projection licence id missing');
usageCheck(preg_match('/^wpai_lic_[A-Za-z0-9_-]{7}$/D',(string)$claims['license_key_prefix'])===1,'Projection licence prefix invalid');
usageCheck($claims['license_status']==='active','Projection licence status mismatch');
usageCheck($claims['license_activation_limit']===1&&$claims['license_activations']===0,'Projection licence activation summary wrong');
usageCheck($claims['license_expires_at']===null&&$claims['license_issued_at']===$now-100,'Projection licence lifetime wrong');

// The projection reconciles with the authoritative ledger after real usage.
usageCheck($claims['limit']===(int)$core->usage('1',$now)['limit'],'Projection limit differs from ledger');
$actor=$core->authenticate($core->mint('1',[$siteA['id']],['mcp:read','mcp:write'],$now)['access_token'],$now);
$core->call($actor,$siteA['id'],'wp_get_site',[],'usage-projection-nonce-1',$now);
$ledger=$core->usage('1',$now);
usageCheck($ledger['used']===1,'Fixture usage was not recorded');
$after=$core->siteUsage($homeA,$keyA,$now+1,'2.1.20');
$afterClaims=usageClaims($after);
foreach(['limit','used','reserved','remaining','period','quota_scheme','policy_version','site_limit','active_sites','sites_over_limit'] as $field)
    usageCheck($afterClaims[$field]===$ledger[$field],'Projection '.$field.' differs from the ledger');
usageCheck($afterClaims['quota_period_kind']===$ledger['period_kind']&&$afterClaims['quota_timezone']==='Europe/Moscow','Projection effective quota calendar differs from the ledger');
usageCheck($afterClaims['remaining']===$afterClaims['limit']-$afterClaims['used']-$afterClaims['reserved'],'Projection remaining is not derived by the server');

// Nothing credential-shaped leaks through the read-only projection.
$wire=(string)json_encode($projection);
usageCheck(!str_contains($wire,$tokenA)&&!str_contains($wire,$keyA),'Projection leaked the site credential');

// Tampering with the signed payload invalidates the signature.
$tampered=$projection;
$claims['remaining']=999999;
$tampered['envelope']['payload']=rtrim(strtr(base64_encode(json_encode($claims)),'+/','-_'),'=');
usageCheck(!usageSignatureValid($tampered,$core),'Tampered projection still verifies');

// Site/owner fencing: one site can never read another site's or account's usage.
usageReject(fn()=>$core->siteUsage($homeA,$keyB,$now,'2.1.20'),'site_usage_denied');
usageReject(fn()=>$core->siteUsage($homeB,$keyA,$now,'2.1.20'),'site_usage_denied');
usageReject(fn()=>$core->siteUsage($homeA,hash('sha256','wrong-status-key'),$now,'2.1.20'),'site_usage_denied');
usageReject(fn()=>$core->siteUsage('https://unregistered.example.com',$keyA,$now,'2.1.20'),'site_usage_denied');
usageReject(fn()=>$core->siteUsage($homeA,'not-a-hash',$now,'2.1.20'),'site_usage_denied');
usageReject(fn()=>$core->connect('1','https://usage-c.example.com','fixture-usage-credential-owner-c',$now,false,'not-a-hash'),'invalid_site_status_hash');

// A legacy registration without a negotiated read key cannot read usage.
$homeC='https://usage-legacy.example.com';
$core->connect('1',$homeC,'fixture-usage-legacy-credential',$now);
usageReject(fn()=>$core->siteUsage($homeC,$keyA,$now,'2.1.20'),'site_usage_denied');

// Revocation and credential rotation both fence the old read key.
$homeD='https://usage-d.example.com';
$oldKey=hash('sha256','site-d-status-old');
$siteD=$core->connect('1',$homeD,'fixture-usage-credential-owner-d-old',$now,false,hash('sha256',$oldKey));
usageCheck(is_array($core->siteUsage($homeD,$oldKey,$now,'2.1.20')),'Freshly paired site cannot read usage');
$newKey=hash('sha256','site-d-status-new');
$core->connect('1',$homeD,'fixture-usage-credential-owner-d-new',$now+1,true,hash('sha256',$newKey));
usageReject(fn()=>$core->siteUsage($homeD,$oldKey,$now+2,'2.1.20'),'site_usage_denied');
usageCheck(is_array($core->siteUsage($homeD,$newKey,$now+2,'2.1.20')),'Rotated read key rejected');
$core->disconnect('1',$siteD['id'],$now+3);
usageReject(fn()=>$core->siteUsage($homeD,$newKey,$now+4,'2.1.20'),'site_usage_denied');
usageCheck(is_array($core->siteUsage($homeA,$keyA,$now,'2.1.20')),'Revoking one site broke another site');
usageCheck(is_array($core->siteUsage($homeB,$keyB,$now,'2.1.20')),'Revoking one site broke another account');

// #193 site-bound licence activation: the paired site is the only caller
// identity, and plan/account/site are always derived from Cloud rows.
$issued=$core->issueLicense('synthetic-operator',null,'pro',$now+5,null,['activation_limit'=>1,'comment'=>'synthetic site activation']);
usageCheck(preg_match('/^wpai_lic_[A-Za-z0-9_-]{43}$/D',(string)$issued['license_key'])===1,'Issued key has an unexpected format');
usageCheck($issued['owner']===null&&$issued['status']==='unused','Unbound licence was not issued unused');
$activated=$core->siteActivateLicense($homeA,$keyA,(string)$issued['license_key'],$now+6);
usageCheck($activated['contract']==='wpai-site-license-v1'&&$activated['activated']===true&&$activated['idempotent']===false,'Site activation failed');
usageCheck($activated['site_id']===$siteA['id']&&$activated['license']['plan']==='pro','Site activation changed site or plan');
usageCheck($activated['license']['plan_label']==='Pro','Site activation plan label mismatch');
usageCheck($activated['license']['status']==='active'&&$activated['license']['activations']===1,'Site activation status/count wrong');
usageCheck($activated['license']['expires_at']===null,'Synthetic licence unexpectedly expires');
usageCheck(!str_contains((string)json_encode($activated),(string)$issued['license_key']),'Activation response leaked the plaintext key');
$repeatActivation=$core->siteActivateLicense($homeA,$keyA,(string)$issued['license_key'],$now+7);
usageCheck($repeatActivation['idempotent']===true&&$repeatActivation['license']['activations']===1,'Repeated activation was not idempotent');
usageReject(fn()=>$core->siteActivateLicense($homeB,$keyB,(string)$issued['license_key'],$now+8),'license_bound_to_other_account');
usageReject(fn()=>$core->siteActivateLicense($homeA,hash('sha256','wrong-activation-key'),(string)$issued['license_key'],$now+8),'site_license_denied');
usageReject(fn()=>$core->siteActivateLicense($homeA,$keyA,'not-a-licence-key',$now+8),'license_invalid');
usageReject(fn()=>$core->siteActivateLicense('https://unregistered.example.com',$keyA,(string)$issued['license_key'],$now+8),'site_license_denied');

$homeE='https://usage-e.example.com';
$keyE=hash('sha256','site-e-status-seed');
$core->connect('1',$homeE,'fixture-usage-credential-owner-e',$now+9,false,hash('sha256',$keyE));
$limited=$core->issueLicense('synthetic-operator',null,'pro',$now+10,null,['activation_limit'=>1]);
$core->siteActivateLicense($homeA,$keyA,(string)$limited['license_key'],$now+11);
usageReject(fn()=>$core->siteActivateLicense($homeE,$keyE,(string)$limited['license_key'],$now+12),'license_activation_limit_reached');

$revoked=$core->issueLicense('synthetic-operator',null,'pro',$now+13,null,['activation_limit'=>1]);
$core->revokeLicense('synthetic-operator',$revoked['id'],$now+14);
usageReject(fn()=>$core->siteActivateLicense($homeA,$keyA,(string)$revoked['license_key'],$now+15),'license_revoked');

/** @var Core $core */
echo 'PASS '.$checks.' site usage projection assertions'.PHP_EOL;
} finally {
    if(!getenv('TEST_MYSQL_DSN')) @unlink($database);
}
