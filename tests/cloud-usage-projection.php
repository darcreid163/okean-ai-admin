<?php
declare(strict_types=1);
/**
 * #135 Native verification and dashboard state: a projection is accepted only
 * with a valid Ed25519 signature bound to this site/account, fresh claims and a
 * consistent server-calculated balance. No WordPress or network I/O.
 */
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/class-oai-cloud-usage.php';

function usageAssert($ok,$message){if(!$ok)throw new RuntimeException($message);}
function usageCanonical($value){
    $sort=function($item)use(&$sort){
        if(!is_array($item))return $item;
        if(!array_is_list($item))ksort($item,SORT_STRING);
        foreach($item as $key=>$child)$item[$key]=$sort($child);
        return $item;
    };
    return json_encode($sort($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
}
function usageEncode($value){return rtrim(strtr(base64_encode($value),'+/','-_'),'=');}
function usageDecode($value){return base64_decode(strtr($value,'-_','+/').str_repeat('=',(4-strlen($value)%4)%4),true);}
function usageSigned(array $claims,string $secret,int $now,string $site,string $id,int $ttl=300): array {
    $claims=['contract_version'=>1,'issuer'=>'okean-cloud-gateway','audience'=>'wp-ai-admin-native',
        'issued_at'=>$now,'expires_at'=>$now+$ttl]+$claims;
    $payload=usageEncode(usageCanonical($claims));
    $public=sodium_crypto_sign_publickey_from_secretkey($secret);
    return ['contract'=>'wpai-site-usage-v1','site_url'=>$site,'site_id'=>$id,'envelope'=>[
        'alg'=>'Ed25519','key_id'=>substr(hash('sha256',$public),0,16),'payload'=>$payload,
        'signature'=>usageEncode(sodium_crypto_sign_detached("OAI-SITE-USAGE-V1\n".$payload,$secret)),
    ]];
}
function usageContext(string $public,string $keyId,string $site,string $account): array {
    return ['public_key'=>$public,'key_id'=>$keyId,'site_url'=>$site,'account_id'=>$account];
}

$nativeUsageSource=(string)file_get_contents(dirname(__DIR__).'/includes/class-oai-cloud-usage.php');
usageAssert(str_contains($nativeUsageSource,"'native_version'=>defined('OAI_VERSION')?(string)OAI_VERSION:'0.0.0'"),'Native usage request does not send its version');
usageAssert(str_contains($nativeUsageSource,"'native_update_required'"),'Native usage client does not recognize the upgrade-required response');
$now=strtotime('2026-11-06T12:00:00Z');
usageAssert(OAI_Cloud_Usage::format_moscow('2026-11-06T00:00:00Z')==='06.11.2026 03:00','Native ISO timestamp was not converted to Moscow time');
usageAssert(OAI_Cloud_Usage::format_moscow('2026-11-06 00:00:00')==='06.11.2026 03:00','Native SQL timestamp was not treated as UTC before Moscow conversion');
$keys=sodium_crypto_sign_keypair();
$secret=sodium_crypto_sign_secretkey($keys);
$public=usageEncode(sodium_crypto_sign_publickey($keys));
$keyId=substr(hash('sha256',sodium_crypto_sign_publickey($keys)),0,16);
$site='https://usage.example.com';
$siteId='reg_'.str_repeat('a',32);
$claims=[
    'site_url'=>$site,'site_id'=>$siteId,'account_id'=>'42','plan'=>'pro',
    'limit'=>2000,'used'=>7,'reserved'=>3,'remaining'=>1990,
    'site_limit'=>1,'active_sites'=>1,'sites_over_limit'=>false,
    'period'=>'2026-11-06','period_kind'=>'calendar_day_utc','quota_scheme'=>'tariffs_v2',
    'period_start_utc'=>'2026-11-05T21:00:00Z','period_end_utc'=>'2026-11-06T21:00:00Z',
    'policy_version'=>'tariffs-v3-1','timezone'=>'UTC',
    'quota_period_kind'=>'calendar_day_moscow','quota_timezone'=>'Europe/Moscow',
];
$context=usageContext($public,$keyId,$site,'42');
$response=usageSigned($claims,$secret,$now,$site,$siteId);

$valid=OAI_Cloud_Usage::verify($response,$context,$now);
usageAssert($valid['valid']===true&&$valid['reason']==='','Fresh signed projection rejected: '.$valid['reason']);
usageAssert($valid['claims']['remaining']===1990,'Projection claims not returned intact');

// Old UTC-only projections and forged/mismatched Moscow boundaries must fail closed.
$utcOnly=$claims;unset($utcOnly['quota_period_kind'],$utcOnly['quota_timezone']);
usageAssert(OAI_Cloud_Usage::verify(usageSigned($utcOnly,$secret,$now,$site,$siteId),$context,$now)['reason']==='timezone_period_mismatch','UTC-only projection accepted');
$wrongZone=$claims;$wrongZone['quota_timezone']='UTC';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongZone,$secret,$now,$site,$siteId),$context,$now)['reason']==='timezone_period_mismatch','Non-Moscow quota timezone accepted');
$wrongPeriod=$claims;$wrongPeriod['quota_period_kind']='calendar_day_utc';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongPeriod,$secret,$now,$site,$siteId),$context,$now)['reason']==='timezone_period_mismatch','UTC quota period accepted');
$wrongBoundary=$claims;$wrongBoundary['period_start_utc']='2026-11-06T00:00:00Z';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongBoundary,$secret,$now,$site,$siteId),$context,$now)['reason']==='quota_boundary','Mismatched UTC midnight boundary accepted');

// Byte-level tampering of the signed payload.
$tampered=$response;$tampered['envelope']['payload']=usageEncode(str_replace('1990','9999',usageDecode($response['envelope']['payload'])));
usageAssert(OAI_Cloud_Usage::verify($tampered,$context,$now)['reason']==='signature','Tampered payload accepted');

// Envelope/key binding.
$wrongAlg=$response;$wrongAlg['envelope']['alg']='RS256';
usageAssert(OAI_Cloud_Usage::verify($wrongAlg,$context,$now)['reason']==='envelope','Non-Ed25519 envelope accepted');
$wrongKeyId=$response;$wrongKeyId['envelope']['key_id']=str_repeat('0',16);
usageAssert(OAI_Cloud_Usage::verify($wrongKeyId,$context,$now)['reason']==='key_id','Unexpected key id accepted');
$otherKeys=sodium_crypto_sign_keypair();
$wrongPublic=usageContext(usageEncode(sodium_crypto_sign_publickey($otherKeys)),$keyId,$site,'42');
usageAssert(OAI_Cloud_Usage::verify($response,$wrongPublic,$now)['reason']==='signature','Foreign public key accepted');

// Site and account isolation.
$otherSite=$response;$otherSite['site_url']='https://other.example.com';
usageAssert(OAI_Cloud_Usage::verify($otherSite,$context,$now)['reason']==='site_url','Foreign site_url accepted');
$otherSiteId=$response;$otherSiteId['site_id']='reg_'.str_repeat('b',32);
usageAssert(OAI_Cloud_Usage::verify($otherSiteId,$context,$now)['reason']==='site_id','Foreign site_id accepted');
usageAssert(OAI_Cloud_Usage::verify($response,usageContext($public,$keyId,$site,'43'),$now)['reason']==='account_id','Foreign account accepted');

// Freshness windows.
usageAssert(OAI_Cloud_Usage::verify($response,$context,$now+361)['reason']==='expired','Expired projection accepted');
usageAssert(OAI_Cloud_Usage::verify($response,$context,$now-61)['reason']==='not_yet_valid','Future-dated projection accepted');
$longClaims=$claims;$longResponse=usageSigned($longClaims,$secret,$now,$site,$siteId);
usageAssert(OAI_Cloud_Usage::verify($longResponse,$context,$now+301)['valid']===true,'Projection rejected inside its signed lifetime');
$slow=usageSigned($claims,$secret,$now-400,$site,$siteId,600);
usageAssert(OAI_Cloud_Usage::verify($slow,$context,$now)['reason']==='stale','Aged projection accepted as fresh');

// Server-calculated balance must be internally consistent.
$badRemaining=$claims;$badRemaining['remaining']=1;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badRemaining,$secret,$now,$site,$siteId),$context,$now)['reason']==='remaining','Inconsistent remaining accepted');
$badPeriod=$claims;$badPeriod['period_kind']='rolling_30d';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badPeriod,$secret,$now,$site,$siteId),$context,$now)['reason']==='claims','Unknown period kind accepted');
$badScheme=$claims;$badScheme['quota_scheme']='v1';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badScheme,$secret,$now,$site,$siteId),$context,$now)['reason']==='claims','Unknown quota scheme accepted');
$badLimit=$claims;$badLimit['limit']=0;$badLimit['remaining']=0;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badLimit,$secret,$now,$site,$siteId),$context,$now)['reason']==='claims','Zero-limit projection accepted');

// Retired monthly account slugs remain on their historical monthly quota,
// but the calendar and boundaries must be Moscow-local, never UTC-local.
$legacy=$claims;
$legacy['plan']='free';$legacy['limit']=100;$legacy['used']=0;$legacy['reserved']=0;$legacy['remaining']=100;
$legacy['period']='2026-11';$legacy['period_kind']='calendar_month_utc';$legacy['quota_period_kind']='calendar_month_moscow';$legacy['quota_scheme']='legacy_monthly_v1';$legacy['quota_status']='approved';$legacy['timezone']='UTC';$legacy['quota_timezone']='Europe/Moscow';
$legacy['period_start_utc']='2026-10-31T21:00:00Z';$legacy['period_end_utc']='2026-11-30T21:00:00Z';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($legacy,$secret,$now,$site,$siteId),$context,$now)['valid']===true,'Legacy Moscow monthly projection rejected');
$legacyWrongBoundary=$legacy;$legacyWrongBoundary['period_start_utc']='2026-11-01T00:00:00Z';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($legacyWrongBoundary,$secret,$now,$site,$siteId),$context,$now)['reason']==='quota_boundary','Legacy monthly UTC-midnight boundary accepted');
$pending=$legacy;$pending['limit']=null;$pending['remaining']=null;$pending['quota_status']='requires_owner_approval';
$pendingResult=OAI_Cloud_Usage::verify(usageSigned($pending,$secret,$now,$site,$siteId),$context,$now);
usageAssert($pendingResult['valid']===true,'Unapproved legacy quota was rejected instead of shown as pending');
usageAssert($pendingResult['claims']['limit']===null&&$pendingResult['claims']['remaining']===null,'Pending quota fabricated a balance');
$pendingZero=$pending;$pendingZero['limit']=0;$pendingZero['remaining']=0;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($pendingZero,$secret,$now,$site,$siteId),$context,$now)['reason']==='quota_pending','Pending quota with a numeric balance accepted');
$unknownStatus=$legacy;$unknownStatus['quota_status']='unlimited';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($unknownStatus,$secret,$now,$site,$siteId),$context,$now)['reason']==='claims','Unknown quota status accepted');

$currentV3=$claims;
$currentV3['plan']='businesspro';$currentV3['plan_label']='PRO++';$currentV3['limit']=10000;$currentV3['site_limit']=50;
$currentV3['used']=125;$currentV3['reserved']=5;$currentV3['remaining']=9870;
$currentV3['period']='2026-11-06';$currentV3['period_kind']='calendar_day_utc';$currentV3['quota_period_kind']='calendar_day_moscow';$currentV3['quota_scheme']='tariffs_v3';$currentV3['quota_status']='approved';$currentV3['timezone']='UTC';$currentV3['quota_timezone']='Europe/Moscow';
$currentV3['period_start_utc']='2026-11-05T21:00:00Z';$currentV3['period_end_utc']='2026-11-06T21:00:00Z';
$currentResult=OAI_Cloud_Usage::verify(usageSigned($currentV3,$secret,$now,$site,$siteId),$context,$now);
usageAssert($currentResult['valid']===true,'Current PRO++ tariffs_v3 projection rejected: '.$currentResult['reason']);
usageAssert($currentResult['claims']['period_kind']==='calendar_day_moscow'&&$currentResult['claims']['timezone']==='Europe/Moscow','Native did not normalize the signed compatibility fields to Moscow time');
$projectionMethod=new ReflectionMethod(OAI_Cloud_Usage::class,'public_projection');
$projectionMethod->setAccessible(true);
$currentProjection=$projectionMethod->invoke(null,$currentResult['claims']);
usageAssert($currentProjection['plan_label']==='PRO++','Current PRO++ label not canonicalized');
usageAssert($currentProjection['quota_timezone']==='Europe/Moscow'&&$currentProjection['quota_period_kind']==='calendar_day_moscow','Public projection omitted the Moscow quota calendar');
usageAssert($currentProjection['site_limit']===50&&$currentProjection['active_sites']===1&&$currentProjection['sites_over_limit']===false,'Native projection lost signed paired-site capacity');
$badSiteLimit=$claims;$badSiteLimit['site_limit']=0;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badSiteLimit,$secret,$now,$site,$siteId),$context,$now)['reason']==='site_limit','Invalid paired-site limit accepted');
$badSiteCount=$claims;$badSiteCount['active_sites']=2;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badSiteCount,$secret,$now,$site,$siteId),$context,$now)['reason']==='site_limit','Inconsistent over-limit flag accepted');
$partialSitePolicy=$claims;unset($partialSitePolicy['site_limit']);
usageAssert(OAI_Cloud_Usage::verify(usageSigned($partialSitePolicy,$secret,$now,$site,$siteId),$context,$now)['reason']==='site_limit','Partial paired-site claims accepted');
$legacyGatewayClaims=$claims;unset($legacyGatewayClaims['site_limit'],$legacyGatewayClaims['active_sites'],$legacyGatewayClaims['sites_over_limit']);
$legacyGatewayResult=OAI_Cloud_Usage::verify(usageSigned($legacyGatewayClaims,$secret,$now,$site,$siteId),$context,$now);
usageAssert($legacyGatewayResult['valid']===true,'Older Gateway without paired-site claims was rejected');
$legacyGatewayProjection=$projectionMethod->invoke(null,$legacyGatewayResult['claims']);
usageAssert($legacyGatewayProjection['site_limit']===null&&$legacyGatewayProjection['active_sites']===null,'Older Gateway fabricated paired-site data');
$wrongV3Limit=$currentV3;$wrongV3Limit['limit']=50;$wrongV3Limit['remaining']=0;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongV3Limit,$secret,$now,$site,$siteId),$context,$now)['valid']===true,'Native duplicated the Cloud plan-to-limit catalogue');
$wrongV3Period=$currentV3;$wrongV3Period['period_kind']='calendar_month_utc';$wrongV3Period['quota_period_kind']='calendar_month_moscow';$wrongV3Period['period']='2026-11';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongV3Period,$secret,$now,$site,$siteId),$context,$now)['reason']==='timezone_period_mismatch','UTC/monthly tariffs_v3 projection accepted');
$wrongV3Label=$currentV3;$wrongV3Label['plan_label']='Free';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($wrongV3Label,$secret,$now,$site,$siteId),$context,$now)['valid']===true,'Native rejected a signed server-defined plan label');
$pendingV3=$currentV3;$pendingV3['limit']=null;$pendingV3['remaining']=null;$pendingV3['quota_status']='requires_owner_approval';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($pendingV3,$secret,$now,$site,$siteId),$context,$now)['valid']===true,'Pending current PRO++ entitlement rejected');
// Licence display claims are signed evidence, strict and all-or-nothing.
$licensed=$legacy;
$licensed['plan']='business';
$licensed['plan_label']='PRO+';
$licensed['license_id']='lic_'.str_repeat('a',24);
$licensed['license_key_prefix']='wpai_lic_abcdefg';
$licensed['license_status']='active';
$licensed['license_activation_limit']=3;
$licensed['license_activations']=1;
$licensed['license_issued_at']=$now-100;
$licensed['license_expires_at']=$now+100000;
$licensedResult=OAI_Cloud_Usage::verify(usageSigned($licensed,$secret,$now,$site,$siteId),$context,$now);
usageAssert($licensedResult['valid']===true,'Valid licence claims rejected: '.$licensedResult['reason']);
usageAssert($licensedResult['claims']['plan_label']==='PRO+','Plan label not preserved');
// A perpetual licence has a null expiry; the other claims remain mandatory and
// the expiry key must still be part of the all-or-nothing set.
$perpetual=$licensed;$perpetual['license_expires_at']=null;
$perpetualResult=OAI_Cloud_Usage::verify(usageSigned($perpetual,$secret,$now,$site,$siteId),$context,$now);
usageAssert($perpetualResult['valid']===true,'Perpetual licence claims rejected: '.$perpetualResult['reason']);
$missingExpiryKey=$licensed;unset($missingExpiryKey['license_expires_at']);
usageAssert(OAI_Cloud_Usage::verify(usageSigned($missingExpiryKey,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Licence without expiry key accepted');
$expiryOnly=$legacy;$expiryOnly['license_expires_at']=null;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($expiryOnly,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Expiry-only licence claims accepted');
$projectionMapper=new ReflectionMethod('OAI_Cloud_Usage','public_projection');
$projectionMapper->setAccessible(true);
$licensedProjection=$projectionMapper->invoke(null,$licensedResult['claims']);
usageAssert($licensedProjection['plan_label']==='PRO+','Projection lost the server plan label');
usageAssert($licensedProjection['license_key_prefix']==='wpai_lic_abcdefg'&&$licensedProjection['license_status']==='active','Projection lost licence display claims');
usageAssert($licensedProjection['license_activations']===1&&$licensedProjection['license_activation_limit']===3,'Projection lost licence activation counts');
$plainProjection=$projectionMapper->invoke(null,$valid['claims']);
usageAssert($plainProjection['license_id']===null&&$plainProjection['license_status']===null,'Projection invented licence claims');
$badPrefix=$licensed;$badPrefix['license_key_prefix']='not-a-licence-key';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badPrefix,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Invalid licence prefix accepted');
$partialLicence=$licensed;unset($partialLicence['license_status']);
usageAssert(OAI_Cloud_Usage::verify(usageSigned($partialLicence,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Partial licence claims accepted');
$overActivated=$licensed;$overActivated['license_activations']=4;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($overActivated,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Activation count above limit accepted');
$badExpiry=$licensed;$badExpiry['license_expires_at']=$now-200;
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badExpiry,$secret,$now,$site,$siteId),$context,$now)['reason']==='license','Licence expiry before issue accepted');
$badLabel=$licensed;$badLabel['plan_label']='<script>';
usageAssert(OAI_Cloud_Usage::verify(usageSigned($badLabel,$secret,$now,$site,$siteId),$context,$now)['reason']==='claims','Unsafe plan label accepted');

// Garbage and legacy (unsigned) responses fail closed.
usageAssert(OAI_Cloud_Usage::verify(['contract'=>'wpai-site-usage-v1'],$context,$now)['reason']==='site','Malformed projection accepted');
usageAssert(OAI_Cloud_Usage::verify(['contract'=>'other'],$context,$now)['reason']==='contract','Unknown contract accepted');
usageAssert(OAI_Cloud_Usage::verify('not-an-array',$context,$now)['reason']==='contract','Non-array response accepted');
$garbage=$response;$garbage['envelope']['payload']='!!!';
usageAssert(OAI_Cloud_Usage::verify($garbage,$context,$now)['reason']==='signature','Invalid base64 payload accepted');

// Dashboard state: only verified server data is "available"; no local fallback.
$GLOBALS['wpai_test_options']=[];
$GLOBALS['wpai_credentials']=[];
class OAI_Gateway_Pairing { const CREDENTIAL_PREFIX='oai_pair_credential_'; }
class OAI_Quota { public static function status(){return self::local_status();} public static function local_status(){return ['plan'=>'unknown','limit'=>null,'used'=>null,'remaining'=>null,'label'=>'Тариф не подтверждён сервером','source'=>'cloud','state'=>'unpaired','available'=>false];} }
class WPAI_Usage_DB { public $options='wp_options'; public function prepare($sql,...$args){return $sql;} public function esc_like($value){return addcslashes((string)$value,'_%\\');} public function get_col($sql){return $GLOBALS['wpai_credentials']; } }
$GLOBALS['wpdb']=new WPAI_Usage_DB();
function is_user_logged_in(){return true;}
function current_user_can($cap){return true;}
function get_current_user_id(){return 42;}
function get_option($key,$default=false){return $GLOBALS['wpai_test_options'][$key]??$default;}
function home_url($path=''){global $usage_home;return $usage_home.$path;}
$usage_home=$site;

$empty=OAI_Cloud_Usage::status();
usageAssert($empty['state']==='unpaired'&&$empty['available']===false&&$empty['projection']===null,'Unpaired dashboard fabricated server usage');
usageAssert(($empty['local']['used']??null)===null&&($empty['local']['limit']??null)===null,'Unpaired local quota fallback was exposed');

$hash=str_repeat('c',64);$GLOBALS['wpai_credentials']=['oai_pair_credential_'.$hash];
$GLOBALS['wpai_test_options']['oai_pair_credential_'.$hash]=['user_id'=>42,'account_id'=>'42','account_label'=>'Owner','created_at'=>$now,
    'usage_projection'=>'wpai-site-usage-v1','status_key'=>str_repeat('d',64),
    'signing_public_key'=>$public,'signing_key_id'=>$keyId];

$projection=$valid['claims'];
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]=['fetched_at'=>time(),'verified_at'=>time(),'valid'=>true,'reason'=>'',
    'projection'=>$projection,'site_url'=>$site,'site_id'=>$siteId,'account_id'=>'42','retry_at'=>0];
$verified=OAI_Cloud_Usage::status();
usageAssert($verified['state']==='verified'&&$verified['available']===true,'Verified server projection not displayed');
usageAssert($verified['projection']['remaining']===1990&&$verified['projection']['plan']==='pro','Dashboard used a non-server balance');
usageAssert($verified['projection']['site_limit']===1&&$verified['projection']['active_sites']===1,'Dashboard lost signed paired-site capacity');

// Pending paid quota is displayable as an explicit state, never as a number.
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['projection']=$pendingResult['claims'];
$pendingState=OAI_Cloud_Usage::status();
usageAssert($pendingState['state']==='verified'&&$pendingState['projection']['quota_status']==='requires_owner_approval','Pending quota state not exposed');
usageAssert($pendingState['projection']['limit']===null&&$pendingState['projection']['remaining']===null,'Pending quota fabricated a dashboard balance');
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['projection']=$licensedProjection;
$licenseState=OAI_Cloud_Usage::status();
usageAssert($licenseState['projection']['plan_label']==='PRO+','Dashboard lost the server plan label');
usageAssert($licenseState['projection']['license_key_prefix']==='wpai_lic_abcdefg','Dashboard lost the licence prefix');
usageAssert($licenseState['projection']['license_status']==='active','Dashboard lost the licence status');
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['projection']=$projection;

$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['valid']=false;
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['reason']='signature';
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['retry_at']=time()+60;
$invalid=OAI_Cloud_Usage::status();
usageAssert($invalid['state']==='unknown'&&$invalid['available']===false&&$invalid['projection']===null,'Invalid signature fell back to a number');

$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['valid']=true;
$GLOBALS['wpai_test_options']['oai_cloud_usage_'.substr($hash,0,32)]['verified_at']=time()-3600;
$stale=OAI_Cloud_Usage::status();
usageAssert($stale['state']==='stale'&&$stale['available']===true,'Old verified projection not labelled stale');

// #147 regression: the dashboard "update server quota" button handler must
// actually execute for every server state it can render. A missing "$" here is
// an undefined constant: php -l and a green CI that never presses the button
// cannot see it, but the real admin POST would fail at runtime.
require dirname(__DIR__).'/includes/class-oai-admin.php';
if(!function_exists('esc_html')){function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}}
if(!function_exists('esc_attr')){function esc_attr($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}}
$handler_states=array(
    'verified'=>array('state'=>'verified','available'=>true,'reason'=>'','projection'=>array('remaining'=>1990)),
    'stale'=>array('state'=>'stale','available'=>true,'reason'=>'stale','projection'=>array('remaining'=>1990)),
    'unknown'=>array('state'=>'unknown','available'=>false,'reason'=>'signature','projection'=>null),
    'upgrade'=>array('state'=>'unknown','available'=>false,'reason'=>'native_update_required','projection'=>null),
    'unpaired'=>array('state'=>'unpaired','available'=>false,'reason'=>'not_paired','projection'=>null),
);
foreach($handler_states as $handler_state=>$handler_fresh){
    $handler_notice=OAI_Admin::cloud_usage_refresh_notice($handler_fresh);
    $handler_class=in_array($handler_state,array('verified','stale'),true)?'notice-success':'notice-error';
    usageAssert(strpos($handler_notice,'notice '.$handler_class)!==false,'Quota button handler rendered the wrong notice class for '.$handler_state);
    if($handler_state==='upgrade')usageAssert(strpos($handler_notice,'2.1.20')!==false,'Upgrade-required notice did not tell the administrator the minimum Native version');
    usageAssert($handler_class==='notice-error'||strpos($handler_notice,'notice-error')===false,'Quota button handler mixed success and error classes for '.$handler_state);
}
// Drive the real status() output (not a hand-built array) through the same handler.
$handler_real=OAI_Admin::cloud_usage_refresh_notice(OAI_Cloud_Usage::status());
usageAssert(strpos($handler_real,'notice-success')!==false,'Quota button handler rejected the real verified/stale status()');

echo "PASS cloud usage projection assertions + 9 quota button handler assertions\n";
