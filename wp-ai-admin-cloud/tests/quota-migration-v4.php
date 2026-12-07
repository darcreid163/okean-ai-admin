<?php
declare(strict_types=1);
/** Recovery gate: real additive v3 -> v4 migration on isolated SQLite or MySQL. */
require dirname(__DIR__).'/src/Time.php';
require dirname(__DIR__).'/src/Security.php';
require dirname(__DIR__).'/src/Store.php';
require dirname(__DIR__).'/src/BatchAccounting.php';
require dirname(__DIR__).'/src/QuotaPolicy.php';
require dirname(__DIR__).'/src/Core.php';
use WPAICloudGateway\{Store,QuotaPolicy,Fault};
$checks=0;
function migrationCheck(bool $ok,string $label): void { global $checks; ++$checks; if(!$ok) throw new RuntimeException($label); }
$mysql=(string)getenv('TEST_MYSQL_DSN')!=='';
$database=tempnam(sys_get_temp_dir(),'wpai-quota-v4-');
if($database===false) throw new RuntimeException('No disposable DB');
$pdo=new PDO($mysql?(string)getenv('TEST_MYSQL_DSN'):'sqlite:'.$database,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$store=new Store($pdo,'qa_v4_'.bin2hex(random_bytes(5)).'_');
$tail=$mysql?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin':'';
$tables=['oauth_access','oauth_refresh','oauth_grants','oauth_codes','oauth_clients','audit','rate','batch_steps','requests','tokens','sites','balances','accounts','oauth_rate','licenses','license_activations','license_events'];
try {
    $store->execute('CREATE TABLE '.$store->table('accounts').' (owner VARCHAR(64) PRIMARY KEY,plan VARCHAR(20) NOT NULL,disabled INTEGER NOT NULL DEFAULT 0,sequence INTEGER NOT NULL DEFAULT 1)'.$tail);
    $store->execute('CREATE TABLE '.$store->table('balances').' (owner VARCHAR(64) NOT NULL,period VARCHAR(7) NOT NULL,used INTEGER NOT NULL DEFAULT 0,reserved INTEGER NOT NULL DEFAULT 0,PRIMARY KEY(owner,period))'.$tail);
    $store->execute('CREATE TABLE '.$store->table('sites').' (id VARCHAR(64) PRIMARY KEY,owner VARCHAR(64) NOT NULL,home VARCHAR(512) NOT NULL,url_hash VARCHAR(64) NOT NULL UNIQUE,plugin_site_id VARCHAR(120) NOT NULL,installation_id VARCHAR(120) NOT NULL,token_sealed TEXT NOT NULL,status VARCHAR(20) NOT NULL,created_at BIGINT NOT NULL)'.$tail);
    $store->execute('CREATE TABLE '.$store->table('oauth_grants').' (id VARCHAR(64) PRIMARY KEY,owner VARCHAR(64) NOT NULL,client VARCHAR(64) NOT NULL,resource VARCHAR(512) NOT NULL,scopes TEXT NOT NULL,sites TEXT NOT NULL,revoked INTEGER NOT NULL DEFAULT 0,expires BIGINT NOT NULL)'.$tail);
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan) VALUES (?,?)',['owner1','free']);
    $store->execute('INSERT INTO '.$store->table('balances').' (owner,period,used,reserved) VALUES (?,?,?,?)',['owner1','2026-10',17,3]);
    $store->execute('INSERT INTO '.$store->table('sites').' (id,owner,home,url_hash,plugin_site_id,installation_id,token_sealed,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)',['reg_one','owner1','https://wpaiadmin.ru',hash('sha256','https://wpaiadmin.ru'),'original-site','original-installation','sealed-original','active',1790000000]);
    $store->execute('INSERT INTO '.$store->table('oauth_grants').' (id,owner,client,resource,scopes,sites,expires) VALUES (?,?,?,?,?,?,?)',['grant-one','owner1','client-one','https://wpaiadmin.ru/mcp','["mcp:read"]','["reg_one"]',1900000000]);
    $store->migrate(); $store->migrate();
    // Preserve the deployed PRO++ contract: current tariffs_v3 account and
    // linked server licence must be byte-for-byte stable across retired-scheme cutover.
    $store->ensureLicenseSchema();
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan,disabled,sequence,quota_scheme,license_id) VALUES (?,?,?,?,?,?)',['live-pro-plus-plus','businesspro',0,7,QuotaPolicy::TARGET,'lic_live_v3']);
    $store->execute('INSERT INTO '.$store->table('licenses').' (id,key_hash,key_prefix,owner,plan,quota_scheme,status,activation_limit,activations,issued_at,starts_at,expires_at,activated_at,revoked_at,replaced_by,replaces,comment,issued_by,source,sequence) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        ['lic_live_v3',hash('sha256','live-v3-fixture'),'wpai_lic_live','live-pro-plus-plus','businesspro',QuotaPolicy::TARGET,'active',1,1,1790000000,1790000000,null,1790000000,null,null,null,'production compatibility fixture','system','automatic',3]);

    $account=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['owner1']);
    $balance=$store->row('SELECT * FROM '.$store->table('balances').' WHERE owner=? AND period=?',['owner1','2026-10']);
    $site=$store->row('SELECT * FROM '.$store->table('sites').' WHERE id=?',['reg_one']);
    $grant=$store->row('SELECT * FROM '.$store->table('oauth_grants').' WHERE id=?',['grant-one']);
    migrationCheck($account!==null&&$account['quota_scheme']===QuotaPolicy::LEGACY,'Additive schema migration must not rewrite stored schemes');
    migrationCheck($balance!==null&&(int)$balance['used']===17&&(int)$balance['reserved']===3,'Historical balance reset');
    migrationCheck($site!==null&&$site['plugin_site_id']==='original-site'&&$site['installation_id']==='original-installation'&&$site['token_sealed']==='sealed-original','Site identity/token changed');
    migrationCheck($grant!==null&&$grant['owner']==='owner1'&&$grant['client']==='client-one'&&$grant['sites']==='["reg_one"]'&&(int)$grant['revoked']===0,'OAuth grant changed');
    $policy=json_decode((string)file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
    QuotaPolicy::validate($policy);
    // Retired monthly schemes resolve to the final daily catalogue at read time;
    // the stored row itself is only rewritten by the explicit audited cutover.
    $legacy=QuotaPolicy::terms($policy,$account);
    migrationCheck($legacy['limit']===50&&$legacy['period_kind']===QuotaPolicy::DAY&&$legacy['quota_scheme']===QuotaPolicy::TARGET,'Retired legacy terms were not transferred to the daily catalogue');
    $before=QuotaPolicy::window($legacy,strtotime('2026-10-31T20:59:59Z'));
    $after=QuotaPolicy::window($legacy,strtotime('2026-10-31T21:00:00Z'));
    migrationCheck($before['period']==='2026-10-31'&&$before['next_period_at']===strtotime('2026-10-31T21:00:00Z')&&$after['period']==='2026-11-01','Moscow midnight daily rollover failed');
    foreach(['free'=>[50,QuotaPolicy::DAY],'daily'=>[500,QuotaPolicy::DAY],'pro'=>[2000,QuotaPolicy::DAY],'business'=>[5000,QuotaPolicy::DAY],'businesspro'=>[10000,QuotaPolicy::DAY]] as $plan=>[$limit,$kind]){
        $terms=QuotaPolicy::terms($policy,['plan'=>$plan,'quota_scheme'=>QuotaPolicy::CURRENT]);
        migrationCheck($terms['limit']===$limit&&$terms['period_kind']===$kind,'Bad approved limit for '.$plan);
        if($kind===QuotaPolicy::DAY){
            $day=QuotaPolicy::window($terms,strtotime('2026-03-29T20:59:59Z'));
            migrationCheck($day['period']==='2026-03-29'&&$day['next_period_at']===strtotime('2026-03-29T21:00:00Z'),'Moscow local-day boundary failure for '.$plan);
        }
    }
    $store->execute('UPDATE '.$store->table('accounts').' SET plan=?,quota_scheme=? WHERE owner=?',['pro',QuotaPolicy::CURRENT,'owner1']);
    $updated=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['owner1']);
    migrationCheck(QuotaPolicy::terms($policy,$updated)['period_kind']===QuotaPolicy::DAY,'Explicit daily assignment failed');
    $historic=$store->row('SELECT * FROM '.$store->table('balances').' WHERE owner=? AND period=?',['owner1','2026-10']);
    migrationCheck((int)$historic['used']===17&&(int)$historic['reserved']===3,'Changing plans rewrote historic balance');
    // Retired v2 plan slugs are rewritten only for current-scheme accounts, are
    // audited, and remain idempotent across repeated boots.
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan,quota_scheme) VALUES (?,?,?)',['alias-biznes','biznes',QuotaPolicy::CURRENT]);
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan,quota_scheme) VALUES (?,?,?)',['alias-biznespro','biznespro',QuotaPolicy::CURRENT]);
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan,quota_scheme) VALUES (?,?,?)',['alias-legacy','biznes',QuotaPolicy::LEGACY]);
    migrationCheck(\WPAICloudGateway\Core::migratePlanAliases($store,1790000000)===2,'Alias migration skipped current accounts');
    migrationCheck(\WPAICloudGateway\Core::migratePlanAliases($store,1790000000)===0,'Alias migration is not idempotent');
    foreach(['alias-biznes','alias-biznespro'] as $owner) {
        $row=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',[$owner]);
        migrationCheck($row['plan']==='business'&&(int)$row['sequence']===2,'Current plan alias not rewritten: '.$owner);
        migrationCheck(QuotaPolicy::terms($policy,$row)['limit']===5000,'Aliased plan lost its PRO+ limit: '.$owner);
    }
    $legacyAlias=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['alias-legacy']);
    migrationCheck($legacyAlias['plan']==='biznes'&&(int)$legacyAlias['sequence']===1,'Legacy plan alias was rewritten');
    $aliasAudit=$store->row('SELECT COUNT(*) AS n FROM '.$store->table('audit').' WHERE event=?',['plan_alias_migrated']);
    migrationCheck((int)$aliasAudit['n']===2,'Alias migration audit trail incomplete');
    // An unknown persisted slug is never guessed: the cutover must leave the
    // row intact and raise one operator-visible flag instead of inventing terms.
    $store->execute('INSERT INTO '.$store->table('accounts').' (owner,plan,quota_scheme) VALUES (?,?,?)',['alias-unknown','enterprise',QuotaPolicy::LEGACY]);
    // Explicit owner-approved cutover (16.11.2026): retired monthly and
    // pre-cutover schemes plus their retired plan slugs are transferred once,
    // audited, and never rewrite historical balances.
    $liveAccountBefore=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['live-pro-plus-plus']);
    $liveLicenseBefore=$store->row('SELECT * FROM '.$store->table('licenses').' WHERE id=?',['lic_live_v3']);
    $cutover=\WPAICloudGateway\Core::migrateRetiredSchemes($store,$policy,1790000000);
    migrationCheck($cutover===4,'Retired-scheme cutover covered the wrong accounts');
    $liveAccountAfter=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['live-pro-plus-plus']);
    $liveLicenseAfter=$store->row('SELECT * FROM '.$store->table('licenses').' WHERE id=?',['lic_live_v3']);
    migrationCheck($liveAccountBefore!==null&&$liveAccountAfter!==null
        &&$liveAccountAfter['plan']===$liveAccountBefore['plan']
        &&$liveAccountAfter['quota_scheme']===$liveAccountBefore['quota_scheme']
        &&$liveAccountAfter['license_id']===$liveAccountBefore['license_id']
        &&(int)$liveAccountAfter['sequence']===(int)$liveAccountBefore['sequence'],
        'Current tariffs_v3 PRO++ account was changed by the retired-scheme cutover');
    migrationCheck($liveLicenseBefore!==null&&$liveLicenseAfter!==null
        &&$liveLicenseAfter['plan']===$liveLicenseBefore['plan']
        &&$liveLicenseAfter['quota_scheme']===$liveLicenseBefore['quota_scheme']
        &&$liveLicenseAfter['status']===$liveLicenseBefore['status']
        &&(int)$liveLicenseAfter['sequence']===(int)$liveLicenseBefore['sequence'],
        'Current tariffs_v3 PRO++ licence was changed by the retired-scheme cutover');

    $cutOwner1=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['owner1']);
    migrationCheck($cutOwner1['quota_scheme']===QuotaPolicy::TARGET&&$cutOwner1['plan']==='pro','Retired pre-cutover account was not normalised');
    $cutLegacy=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['alias-legacy']);
    migrationCheck($cutLegacy['quota_scheme']===QuotaPolicy::TARGET&&$cutLegacy['plan']==='business','Retired legacy alias was not transferred to PRO+');
    migrationCheck(QuotaPolicy::terms($policy,$cutLegacy)['limit']===5000,'Transferred legacy alias lost its PRO+ limit');
    $afterCutover=$store->row('SELECT * FROM '.$store->table('balances').' WHERE owner=? AND period=?',['owner1','2026-10']);
    migrationCheck((int)$afterCutover['used']===17&&(int)$afterCutover['reserved']===3,'Cutover rewrote a historical balance');
    $retiredAudit=$store->row('SELECT COUNT(*) AS n FROM '.$store->table('audit').' WHERE event=?',['quota_scheme_retired']);
    migrationCheck((int)$retiredAudit['n']===4,'Cutover audit trail incomplete');
    $slugAudit=$store->row('SELECT COUNT(*) AS n FROM '.$store->table('audit').' WHERE event=?',['plan_slug_retired']);
    migrationCheck((int)$slugAudit['n']===1,'Retired plan-slug audit trail incomplete');
    $skipped=$store->row('SELECT * FROM '.$store->table('accounts').' WHERE owner=?',['alias-unknown']);
    migrationCheck($skipped['plan']==='enterprise'&&$skipped['quota_scheme']===QuotaPolicy::LEGACY,'Unknown plan slug was guessed during cutover');
    $skipAudit=$store->row('SELECT COUNT(*) AS n FROM '.$store->table('audit').' WHERE event=? AND owner=?',['quota_cutover_skipped','alias-unknown']);
    migrationCheck((int)$skipAudit['n']===1,'Skipped cutover was not audited');
    migrationCheck(\WPAICloudGateway\Core::migrateRetiredSchemes($store,$policy,1790000000)===0,'Retired-scheme cutover is not idempotent');
    $bad=$policy; $bad['plans']['pro']='500';
    try{QuotaPolicy::validate($bad);throw new RuntimeException('String limit incorrectly accepted');}
    catch(Fault $e){migrationCheck($e->reason==='invalid_plan_limit','Wrong quota validation fault');}
    echo 'PASS '.$checks.' v4 migration/Moscow-time/identity assertions; driver='.($mysql?'mysql':'sqlite')."\n";
} finally {
    foreach($tables as $name) $store->execute('DROP TABLE IF EXISTS '.$store->table($name));
    if(!$mysql) { unset($store); $pdo=null; foreach([$database,$database.'-wal',$database.'-shm'] as $file) if(is_file($file)) @unlink($file); }
}
