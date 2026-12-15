<?php
/**
 * Real WordPress acceptance for scoped Test Automation + AI Lifecycle coexistence.
 * Runs only on the disposable localhost WP-CLI smoke installation.
 */
if (getenv('OAI_DISPOSABLE_WP_TEST') !== '1' || !in_array(wp_parse_url(home_url(), PHP_URL_HOST), array('localhost','127.0.0.1'), true)) {
    throw new RuntimeException('Test Automation lifecycle test requires disposable loopback WordPress');
}
foreach (array('OAI_Test_Automation','OAI_AI_Lifecycle_Control','OAI_QA_Fixtures','OAI_MCP','OAI_REST','OAI_Verify','OAI_Regression_Matrix','OAI_License') as $class) {
    if (!class_exists($class)) throw new RuntimeException('Missing required class: '.$class);
}

function taLifecycleAssert($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function taLifecycleOperation($target, $value) {
    $request = new WP_REST_Request('POST', '/okean-ai/v1/sandbox');
    $request->set_param('type', 'option_update');
    $request->set_param('target', $target);
    $request->set_param('value', $value);
    $operation = OAI_REST::sandbox_create($request);
    if (is_wp_error($operation) || empty($operation['id'])) {
        throw new RuntimeException('Could not create disposable sandbox operation: '.(is_wp_error($operation) ? $operation->get_error_code() : 'missing_id'));
    }
    return $operation;
}
function taLifecycleVerify($id, $phase) {
    $result = OAI_Verify::operation($id);
    taLifecycleAssert(!is_wp_error($result) && !empty($result['verified']), $phase.' verification failed: '.wp_json_encode($result));
}

$admin = get_user_by('login', 'ci-admin');
taLifecycleAssert($admin && user_can($admin, 'manage_options'), 'Disposable administrator missing');
$admin_id = (int) $admin->ID;
wp_set_current_user($admin_id);
taLifecycleAssert(!OAI_Test_Automation::has_session(), 'Unexpected pre-existing Test Automation session');
taLifecycleAssert(!OAI_AI_Lifecycle_Control::is_active(), 'Unexpected pre-existing AI Lifecycle Control setting');

$client = 'qa-scoped-client-'.wp_generate_password(12, false, false);
$license_before = get_option('oai_license', null);
$before_inventory = OAI_QA_Fixtures::inventory($admin_id);
$before_gutenberg = get_posts(array(
    'post_type'=>'page','post_status'=>array('draft','private'),'author'=>$admin_id,
    'numberposts'=>-1,'fields'=>'ids',
    'meta_query'=>array(
        array('key'=>'_wpai_test_fixture','value'=>'gutenberg_regression'),
        array('key'=>'_wpai_qa_fixture_owner','value'=>$admin_id),
    ),
));
$keys = array(
    'wp_ai_admin_test_lifecycle_probe',
    'wp_ai_admin_test_lifecycle_untagged',
    'wp_ai_admin_test_lifecycle_wrong_client',
    'wp_ai_admin_test_lifecycle_expired',
);
foreach ($keys as $key) {
    taLifecycleAssert(get_option($key, null) === null, 'Disposable option already exists: '.$key);
    update_option($key, 'before', false);
}
$operation_ids = array();
$auth_property = new ReflectionProperty('OAI_MCP', 'auth_context');
$auth_property->setAccessible(true);
$previous_auth = $auth_property->getValue();
// Use the local QA helper, not the public MCP lifecycle dispatcher.
$invoke = function($id, $action) use ($auth_property) {
    $actor = (array)$auth_property->getValue();
    return OAI_Test_Automation::perform((int)$id, (string)$action, (string)($actor['client_id']??''), (int)($actor['user_id']??0));
};

try {
    // Provision the disposable Local Owner entitlement before Test Automation
    // creates its managed WooCommerce/Elementor fixtures. Fixture creation uses
    // the same real entitlement guards as the regression matrix.
    $test_license = OAI_License::activate_local_owner($admin_id);
    taLifecycleAssert(!is_wp_error($test_license) && !empty($test_license['active']), 'Could not activate disposable Local Owner License for regression matrix');

    $session = OAI_Test_Automation::enable(15, array(), array(), $admin_id);
    taLifecycleAssert(!is_wp_error($session) && !empty($session['active']), 'Could not enable short-lived Test Automation session: '.wp_json_encode($session));
    $lifecycle = OAI_AI_Lifecycle_Control::enable($admin_id);
    taLifecycleAssert(!is_wp_error($lifecycle) && !empty($lifecycle['active']), 'Could not enable overlapping AI Lifecycle Control');
    // This lifecycle suite validates Native operation safety, not Cloud billing.
    // Mark its synthetic MCP principal as already admitted by the Gateway.
    $auth_property->setValue(null, array('client_id'=>$client,'user_id'=>$admin_id,'scope'=>'mcp:read mcp:write','quota_authority'=>'central_gateway'));

    // The operation is explicitly tagged to the active Test Automation session.
    $operation = taLifecycleOperation($keys[0], 'after');
    $operation_ids[] = (int)$operation['id'];
    $tag = OAI_Test_Automation::tag_operation((int)$operation['id'], 'wp.option_update_sandbox', $client, $admin_id);
    taLifecycleAssert(!empty($tag['tagged']), 'Eligible operation was not bound to the active test session: '.wp_json_encode($tag));
    taLifecycleAssert(!empty(OAI_Test_Automation::status()['client_bound']), 'Test session did not bind to its first MCP client');

    $approved = $invoke((int)$operation['id'], 'approve');
    taLifecycleAssert(!is_wp_error($approved), 'Scoped operation.approve failed: '.(is_wp_error($approved) ? $approved->get_error_code() : ''));
    taLifecycleAssert((OAI_DB::get((int)$operation['id'])['status'] ?? '') === 'approved', 'Scoped approve state not persisted');
    $applied = $invoke((int)$operation['id'], 'apply');
    taLifecycleAssert(!is_wp_error($applied), 'Scoped operation.apply failed: '.(is_wp_error($applied) ? $applied->get_error_code() : ''));
    taLifecycleAssert(get_option($keys[0]) === 'after', 'Scoped apply did not write the test option');
    taLifecycleVerify((int)$operation['id'], 'Scoped apply');

    $replay = $invoke((int)$operation['id'], 'apply');
    taLifecycleAssert(is_wp_error($replay), 'Replayed apply was accepted');
    taLifecycleAssert(get_option($keys[0]) === 'after', 'Rejected apply replay changed the target');

    $rollback = $invoke((int)$operation['id'], 'rollback');
    taLifecycleAssert(!is_wp_error($rollback), 'Scoped rollback failed: '.(is_wp_error($rollback) ? $rollback->get_error_code() : ''));
    taLifecycleAssert(get_option($keys[0]) === 'before', 'Scoped rollback did not restore the exact original value');
    taLifecycleVerify((int)$operation['id'], 'Scoped rollback');


    // Run the product's complete sequential regression matrix against the
    // managed drafts created for this exact short-lived session. Each write
    // must use the scoped sandbox lifecycle and restore its baseline.
    $fixture_args = OAI_Test_Automation::regression_fixture_args();
    $required_fixture_args = array('content_post_id','elementor_post_id','elementor_widget_id','product_id');
    $missing_fixture_args = array_values(array_filter($required_fixture_args, static function($key) use ($fixture_args) { return empty($fixture_args[$key]); }));
    taLifecycleAssert(!$missing_fixture_args, 'Scoped regression fixture args missing: '.wp_json_encode(array('missing'=>$missing_fixture_args,'args'=>$fixture_args,'status'=>OAI_Test_Automation::status())));
    $required_fixture_args = array('content_post_id','elementor_post_id','elementor_widget_id','product_id');
    $missing_fixture_args = array_values(array_filter($required_fixture_args, static function($key) use ($fixture_args) { return !isset($fixture_args[$key]) || $fixture_args[$key] === '' || $fixture_args[$key] === 0; }));
    taLifecycleAssert(!$missing_fixture_args, 'Regression fixtures were not provisioned: '.wp_json_encode(array('missing_args'=>$missing_fixture_args,'fixture_args'=>$fixture_args,'test_automation_status'=>OAI_Test_Automation::status(),'fixture_inventory'=>OAI_QA_Fixtures::inventory($admin_id),'elementor_loaded'=>class_exists('Elementor\\Plugin'),'elementor_version'=>defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : null,'woocommerce_simple_loaded'=>class_exists('WC_Product_Simple'),'woocommerce_variable_loaded'=>class_exists('WC_Product_Variable')), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    global $wpdb;
    $quota_events_before=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.OAI_DB::quota_events_table());
    $matrix = OAI_Regression_Matrix::run(array_merge($fixture_args,array('iterations'=>1)), $client, $admin_id);
    taLifecycleAssert(!is_wp_error($matrix), 'Scoped regression matrix failed to start: '.(is_wp_error($matrix) ? $matrix->get_error_code() : ''));
    taLifecycleAssert((int)$wpdb->get_var('SELECT COUNT(*) FROM '.OAI_DB::quota_events_table())===$quota_events_before, 'Gateway-authorized lifecycle matrix wrote a duplicate Native quota event');
    $matrix_failures = array_values(array_filter((array)($matrix['tools'] ?? array()), static function($item) {
        return is_array($item) && ($item['status'] ?? '') === 'FAIL';
    }));
    taLifecycleAssert(($matrix['status'] ?? '') === 'PASS' && !empty($matrix['baseline_restored'])
        && absint($matrix['summary']['FAIL'] ?? -1) === 0,
        'Scoped regression matrix did not pass with all baselines restored: '.wp_json_encode(array(
            'summary'=>$matrix['summary'] ?? array(),
            'failures'=>$matrix_failures,
            'mutation_runs'=>$matrix['mutation_runs'] ?? array(),
        ), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $matrix_tools = array();
    foreach ((array)($matrix['tools'] ?? array()) as $tool_result) {
        if (is_array($tool_result) && !empty($tool_result['tool'])) $matrix_tools[(string)$tool_result['tool']] = (string)($tool_result['status'] ?? '');
    }
    foreach (array('content.patch','woocommerce.patch','elementor.patch_widget','wp.option_update_sandbox','file.write_sandbox','gutenberg.patch','media.upload_sandbox','menu.create_sandbox') as $required_tool) {
        taLifecycleAssert(($matrix_tools[$required_tool] ?? '') === 'PASS', 'Required scoped write-family regression did not pass: '.$required_tool.'='.($matrix_tools[$required_tool] ?? 'missing'));
    }
    foreach (OAI_QA_Fixtures::inventory($admin_id) as $fixture_kind=>$fixture) {
        taLifecycleAssert(!empty($fixture['baseline_intact']), 'Managed QA fixture baseline changed after regression matrix: '.$fixture_kind);
    }

    // An untagged operation created by the same administrator must not fall
    // through to the simultaneously enabled broad AI Lifecycle Control.
    $untagged = taLifecycleOperation($keys[1], 'must-not-apply');
    $operation_ids[] = (int)$untagged['id'];
    $denied_untagged = $invoke((int)$untagged['id'], 'approve');
    taLifecycleAssert(is_wp_error($denied_untagged) && $denied_untagged->get_error_code() === 'oai_test_untagged', 'Untagged operation bypassed Test Automation scope');
    taLifecycleAssert((OAI_DB::get((int)$untagged['id'])['status'] ?? '') === 'pending' && get_option($keys[1]) === 'before', 'Untagged denial changed operation or target');

    // A session-bound operation cannot be approved by a different MCP client.
    $wrong_client_op = taLifecycleOperation($keys[2], 'must-not-apply');
    $operation_ids[] = (int)$wrong_client_op['id'];
    $wrong_tag = OAI_Test_Automation::tag_operation((int)$wrong_client_op['id'], 'wp.option_update_sandbox', $client, $admin_id);
    taLifecycleAssert(!empty($wrong_tag['tagged']), 'Second same-client test operation was not tagged');
    $auth_property->setValue(null, array('client_id'=>$client.'-other','user_id'=>$admin_id,'scope'=>'mcp:write'));
    $wrong_client = $invoke((int)$wrong_client_op['id'], 'approve');
    taLifecycleAssert(is_wp_error($wrong_client) && $wrong_client->get_error_code() === 'oai_test_client', 'Different MCP client bypassed session binding');
    taLifecycleAssert((OAI_DB::get((int)$wrong_client_op['id'])['status'] ?? '') === 'pending', 'Wrong-client denial changed operation');
    $auth_property->setValue(null, array('client_id'=>$client,'user_id'=>$admin_id,'scope'=>'mcp:write'));

    // Expiry must fail closed even while the broader AI Lifecycle Control flag
    // remains enabled for this administrator.
    $expired_op = taLifecycleOperation($keys[3], 'must-not-apply');
    $operation_ids[] = (int)$expired_op['id'];
    $expired_tag = OAI_Test_Automation::tag_operation((int)$expired_op['id'], 'wp.option_update_sandbox', $client, $admin_id);
    taLifecycleAssert(!empty($expired_tag['tagged']), 'Expiry fixture operation was not tagged');
    $cfg = get_option(OAI_Test_Automation::OPTION, array());
    $cfg['expires_at'] = time() - 1;
    update_option(OAI_Test_Automation::OPTION, $cfg, false);
    $expired = $invoke((int)$expired_op['id'], 'approve');
    taLifecycleAssert(is_wp_error($expired) && $expired->get_error_code() === 'oai_test_inactive', 'Expired test session fell through to broad AI Lifecycle Control');
    taLifecycleAssert((OAI_DB::get((int)$expired_op['id'])['status'] ?? '') === 'pending' && get_option($keys[3]) === 'before', 'Expired-session denial changed operation or target');

    // Corrupt/partial configuration (enabled but missing session ID) must
    // also fail closed instead of silently falling through to broad control.
    $cfg = get_option(OAI_Test_Automation::OPTION, array());
    $cfg['expires_at'] = time() + 60;
    $cfg['session_id'] = '';
    update_option(OAI_Test_Automation::OPTION, $cfg, false);
    $invalid_session = $invoke((int)$expired_op['id'], 'approve');
    taLifecycleAssert(is_wp_error($invalid_session) && $invalid_session->get_error_code() === 'oai_test_inactive', 'Invalid enabled Test Automation config fell through to broad AI Lifecycle Control');
    taLifecycleAssert((OAI_DB::get((int)$expired_op['id'])['status'] ?? '') === 'pending', 'Invalid-session denial changed operation');

    echo "PASS: real Test Automation session → tagged approve/apply/verify/rollback; untagged, wrong-client, replay and expired-session bypass denied while AI Lifecycle Control overlaps\n";
} finally {
    $auth_property->setValue(null, $previous_auth);
    OAI_Test_Automation::disable('ci_cleanup', $admin_id);
    OAI_AI_Lifecycle_Control::disable($admin_id, 'ci_cleanup');
    if ($license_before === null) OAI_License::deactivate_local_owner();
    else update_option('oai_license', $license_before, false);
    global $wpdb;
    foreach ($operation_ids as $id) {
        $row = OAI_DB::get($id);
        if ($row && !empty($row['operation_id'])) {
            $wpdb->delete(OAI_DB::audit_table(), array('operation_id'=>(string)$row['operation_id']), array('%s'));
        }
        $wpdb->delete(OAI_DB::table(), array('id'=>(int)$id), array('%d'));
    }
    foreach ($keys as $key) delete_option($key);

    // Remove only QA fixtures created by this invocation; reusable fixtures
    // that existed before this test are preserved.
    try {
        $after_inventory = OAI_QA_Fixtures::inventory($admin_id);
        $registry = get_option(OAI_QA_Fixtures::OPTION, array());
        foreach ($after_inventory as $kind=>$record) {
            if (isset($before_inventory[$kind])) continue;
            $fixture_id = (int)($record['id'] ?? 0);
            if (!$fixture_id || empty($record['baseline_intact'])) continue;
            foreach (get_posts(array('post_type'=>'product_variation','post_parent'=>$fixture_id,'post_status'=>'any','numberposts'=>-1,'fields'=>'ids')) as $variation_id) {
                wp_delete_post((int)$variation_id, true);
            }
            wp_delete_post($fixture_id, true);
            unset($registry[(string)$admin_id][$kind]);
        }
        if (isset($registry[(string)$admin_id]) && !$registry[(string)$admin_id]) unset($registry[(string)$admin_id]);
        if ($registry) update_option(OAI_QA_Fixtures::OPTION, $registry, false);
        else delete_option(OAI_QA_Fixtures::OPTION);

        $gutenberg_ids = get_posts(array(
            'post_type'=>'page','post_status'=>array('draft','private'),'author'=>$admin_id,
            'numberposts'=>-1,'fields'=>'ids',
            'meta_query'=>array(
                array('key'=>'_wpai_test_fixture','value'=>'gutenberg_regression'),
                array('key'=>'_wpai_qa_fixture_owner','value'=>$admin_id),
            ),
        ));
        foreach ($gutenberg_ids as $fixture_id) {
            if (in_array((int)$fixture_id, array_map('intval', $before_gutenberg), true)) continue;
            $post = get_post($fixture_id);
            $session_tag = (string)get_post_meta($fixture_id, '_wpai_test_session_id', true);
            if ($post && $post->post_title === OAI_Test_Automation::GUTENBERG_FIXTURE_TITLE
                && $post->post_content === OAI_Test_Automation::gutenberg_fixture_content()
                && $session_tag === '') {
                wp_delete_post((int)$fixture_id, true);
            }
        }
    } catch (Throwable $cleanup_error) {
        error_log('WP AI Admin Test Automation QA fixture cleanup failed: '.$cleanup_error->getMessage());
    }
}
