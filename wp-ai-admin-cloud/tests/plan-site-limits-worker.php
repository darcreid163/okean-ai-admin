<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use WPAICloudGateway\Core;
use WPAICloudGateway\Fault;
use WPAICloudGateway\Signer;
use WPAICloudGateway\Store;
use WPAICloudGateway\Vault;
[$script,$database,$prefix,$owner,$home,$token,$now]=array_pad($argv,7,'');
$dsn=getenv('TEST_MYSQL_DSN') ?: 'sqlite:'.$database;
$pdo=new PDO($dsn,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$store=new Store($pdo,$prefix);
$policy=json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
$pair=sodium_crypto_sign_keypair();
$core=new Core($store,new Vault(str_repeat('s',32)),new FakeTransport(),$policy,new Signer(sodium_crypto_sign_secretkey($pair)));
try {
    $core->connect($owner,$home,$token,(int)$now);
    echo "success";
} catch(Fault $e) {
    echo $e->reason;
    if($e->reason!=='site_plan_limit_reached') exit(2);
}
