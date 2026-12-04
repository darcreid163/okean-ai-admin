<?php
declare(strict_types=1);
// Core tests load source classes without WordPress plugin bootstrap.
if (!defined('WPAI_CLOUD_VERSION')) define('WPAI_CLOUD_VERSION','0.3.13-dev');
foreach (['Security','Transport','Store','Licenses','QuotaPolicy','BatchAccounting','AbilitiesPolicy','Core','Skills','Unsplash','MediaPolicy','Gateway','Reconciliation','ReconciliationRepair'] as $name) require_once dirname(__DIR__).'/src/'.$name.'.php';

final class FakeTransport implements \WPAICloudGateway\Transport {
    public int $executions=0;
    public function rpc(string $home,string $token,array $request): array {
        if ($request['method']==='tools/list') return ['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>['tools'=>[['name'=>'ability.list','inputSchema'=>['type'=>'object']],['name'=>'ability.get','inputSchema'=>['type'=>'object']],['name'=>'wp_get_site','inputSchema'=>['type'=>'object']],['name'=>'wp_list_plugins','inputSchema'=>['type'=>'object']],['name'=>'wp_list_themes','inputSchema'=>['type'=>'object']],['name'=>'wp_read_post','inputSchema'=>['type'=>'object']],['name'=>'gutenberg_get_blocks','inputSchema'=>['type'=>'object']],['name'=>'elementor_get_structure','inputSchema'=>['type'=>'object']],['name'=>'woocommerce_search_products','inputSchema'=>['type'=>'object']],['name'=>'operation_apply','inputSchema'=>['type'=>'object']],['name'=>'wordpress_execute','inputSchema'=>['type'=>'object']],['name'=>'operation_verify','inputSchema'=>['type'=>'object']],['name'=>'operation_get_receipt','inputSchema'=>['type'=>'object']],['name'=>'operation_rollback','inputSchema'=>['type'=>'object']],['name'=>'batch_rollback','inputSchema'=>['type'=>'object']]]]];
        if (($request['params']['name']??'')==='system_manifest') return ['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>['content'=>[['type'=>'text','text'=>json_encode(['plugin_name'=>'WP AI Admin','site_id'=>'plugin-'.hash('sha256',$home),'installation_id'=>'inst-'.hash('sha256',$home),'release'=>['production_defaults'=>['direct_live_writes'=>false]]])]]]];
        $this->executions++;
        if (getenv('CLOUD_TEST_EXECUTION_LOG')) file_put_contents(getenv('CLOUD_TEST_EXECUTION_LOG'),"executed\n",FILE_APPEND|LOCK_EX);
        $args=(array)($request['params']['arguments']??[]);
        if (!empty($args['uncertain'])) throw new \WPAICloudGateway\Fault('upstream_outcome_unknown',502);
        return ['jsonrpc'=>'2.0','id'=>$request['id'],'result'=>['content'=>[['type'=>'text','text'=>'fixture result']],'isError'=>!empty($args['fail'])]];
    }
}
function fixtureStore(string $database): \WPAICloudGateway\Store {
    $dsn=getenv('TEST_MYSQL_DSN') ?: 'sqlite:'.$database;
    $pdo=new PDO($dsn,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null);
    return new \WPAICloudGateway\Store($pdo,'cloud_test_');
}
function fixtureCore(\WPAICloudGateway\Store $store,FakeTransport $transport,int $limit=100,?string $key=null): \WPAICloudGateway\Core {
    $policy=json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true);
    $policy['plans']['free']=$limit;
    // Legacy fixtures exercise multi-site mechanics independently of plan policy.
    // The dedicated plan-site-limits test uses the unmodified production catalogue.
    $policy['site_limits']=array_fill_keys(['free','daily','pro','business','businesspro'],50);
    // Accounts are issued under the final daily scheme; mirror the fixture override there.
    $policy['schemes'][\WPAICloudGateway\QuotaPolicy::TARGET]['plans']['free']=$limit;
    $pair=sodium_crypto_sign_keypair();
    return new \WPAICloudGateway\Core($store,new \WPAICloudGateway\Vault($key??str_repeat('k',32)),$transport,$policy,new \WPAICloudGateway\Signer(sodium_crypto_sign_secretkey($pair)));
}
