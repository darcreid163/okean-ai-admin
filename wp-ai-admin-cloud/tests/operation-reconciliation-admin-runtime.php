<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    final class Fault extends \\RuntimeException {
        public string $reason;
        public function __construct(string $reason) { $this->reason=$reason; parent::__construct($reason); }
    }
    final class RuntimeLedgerFixture {
        public int $ledgerCalls=0;
        public function ledger(string $owner,int $limit): array {
            $this->ledgerCalls++;
            if($owner!=='42'||$limit!==100) throw new \\RuntimeException('unexpected_ledger_scope');
            return [
                ['state'=>'uncertain','request_key'=>str_repeat('a',64),'site_id'=>'reg_'.str_repeat('b',32),'tool'=>'wp_get_site','created_at'=>'2026-12-15T00:00:00Z'],
                ['state'=>'succeeded','request_key'=>str_repeat('c',64),'site_id'=>'reg_'.str_repeat('b',32),'tool'=>'wp_list_plugins','created_at'=>'2026-12-15T00:01:00Z'],
            ];
        }
    }
    final class WordPress {
        public static RuntimeLedgerFixture $fixture;
        public static function operatorCore(): RuntimeLedgerFixture { return self::$fixture; }
    }
    final class Diagnostics {
        public static function record(...$args): void {}
    }
}

namespace {
    use WPAICloudGateway\\OperationReconciliationAdmin;
    use WPAICloudGateway\\WordPress;

    $GLOBALS['wpai_hooks']=[];
    $GLOBALS['wpai_menu']=[];
    $GLOBALS['wpai_can']=true;
    $GLOBALS['wpai_nonce_ok']=true;
    $GLOBALS['wpai_died']=false;
    function add_action(string $hook,callable $callback): void { $GLOBALS['wpai_hooks'][$hook]=$callback; }
    function add_submenu_page(...$args): void { $GLOBALS['wpai_menu']=$args; }
    function current_user_can(string $capability): bool { return $GLOBALS['wpai_can'] && $capability==='manage_options'; }
    function nocache_headers(): void {}
    function admin_url(string $path=''): string { return 'https://cloud.example/wp-admin/'.$path; }
    function esc_url(string $value): string { return htmlspecialchars($value,ENT_QUOTES); }
    function esc_html(string $value): string { return htmlspecialchars($value,ENT_QUOTES); }
    function esc_attr(string $value): string { return htmlspecialchars($value,ENT_QUOTES); }
    function add_query_arg(array $args,string $url): string { return $url.'?'.http_build_query($args); }
    function wp_nonce_field(string $action): void { echo '<input type="hidden" name="_wpnonce_action" value="'.esc_attr($action).'">'; }
    function wp_unslash(string $value): string { return $value; }
    function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_\\-]/','',strtolower($value)); }
    function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
    function wp_die(string $message='',string $title='',array $args=[]): never { $GLOBALS['wpai_died']=true; throw new \\RuntimeException('wp_die:'.$message); }
    function check_admin_referer(string $action): void { if(!$GLOBALS['wpai_nonce_ok']) throw new \\RuntimeException('invalid_nonce:'.$action); }

    require_once __DIR__.'/../src/OperationReconciliationAdmin.php';
    WordPress::$fixture=new \\WPAICloudGateway\\RuntimeLedgerFixture();
    OperationReconciliationAdmin::boot();

    if(!isset($GLOBALS['wpai_hooks']['admin_menu'],$GLOBALS['wpai_hooks']['admin_post_wpai_cloud_operation_ledger'],$GLOBALS['wpai_hooks']['admin_post_wpai_cloud_operation_reconcile'])) {
        throw new \\RuntimeException('admin_hooks_not_registered');
    }
    $GLOBALS['wpai_hooks']['admin_menu']();
    if(count($GLOBALS['wpai_menu'])!==7 || $GLOBALS['wpai_menu'][2]!=='Сверка операций MCP' || $GLOBALS['wpai_menu'][3]!=='manage_options') {
        throw new \\RuntimeException('admin_menu_capability_or_registration_invalid');
    }

    $_GET=['owner'=>'42'];
    ob_start();
    OperationReconciliationAdmin::page();
    $html=ob_get_clean();
    if(!str_contains($html,'Сверка неопределённых операций MCP') || !str_contains($html,'uncertain') || !str_contains($html,'wp_get_site') || str_contains($html,'wp_list_plugins') || !str_contains($html,'RECONCILE aaaaaaaaaaaa')) {
        throw new \\RuntimeException('page_render_or_uncertain_filter_invalid');
    }
    if(WordPress::$fixture->ledgerCalls!==1) throw new \\RuntimeException('ledger_not_loaded_once');

    $GLOBALS['wpai_can']=false;
    ob_start();
    OperationReconciliationAdmin::page();
    $deniedPage=ob_get_clean();
    if($deniedPage!=='') throw new \\RuntimeException('non_admin_page_not_hidden');
    try { $GLOBALS['wpai_hooks']['admin_post_wpai_cloud_operation_reconcile'](); throw new \\RuntimeException('non_admin_reconcile_not_denied'); }
    catch(\\RuntimeException $e) { if(!str_starts_with($e->getMessage(),'wp_die:')) throw $e; }
    if(!$GLOBALS['wpai_died']) throw new \\RuntimeException('non_admin_handler_not_denied');

    $GLOBALS['wpai_can']=true;
    $GLOBALS['wpai_nonce_ok']=false;
    try { $GLOBALS['wpai_hooks']['admin_post_wpai_cloud_operation_ledger'](); throw new \\RuntimeException('invalid_nonce_not_rejected'); }
    catch(\\RuntimeException $e) { if(!str_starts_with($e->getMessage(),'invalid_nonce:')) throw $e; }
    if(WordPress::$fixture->ledgerCalls!==1) throw new \\RuntimeException('invalid_nonce_reached_operator_core');

    echo "MCP operation reconciliation admin runtime: PASS (menu, rendering, uncertain filtering, capability and nonce guards)\\n";
}
