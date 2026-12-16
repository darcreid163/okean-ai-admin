<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use WPAICloudGateway\Store;
use WPAICloudGateway\Licenses;
use WPAICloudGateway\Fault;
[$script,$database,$prefix,$owner,$site,$now,$gate]=$argv;
$key=trim(stream_get_contents(STDIN));
$pdo=new PDO(getenv('TEST_MYSQL_DSN')?:'sqlite:'.$database,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$store=new Store($pdo,$prefix);
$policy=json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
$deadline=microtime(true)+15;
while(!is_file($gate)){if(microtime(true)>$deadline)exit(3);usleep(1000);}
try{
 $result=Licenses::activate($store,$policy,$owner,$key,$site,(int)$now);
 echo $result['idempotent']?'repeat':'success';
}catch(Fault $e){echo $e->reason;}
