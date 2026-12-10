<?php
/**
 * Авторские права Андриянов Н.Г.
 */
if (!defined('ABSPATH')) exit;
class OAI_Admin {
 const ACTION_TABLE_LIMIT=50;
 const OPERATIONS_PER_PAGE=25;
 public static function ensure_token(){
  $current_build=defined('OAI_BUILD_ID')?(string)OAI_BUILD_ID:'';
  $previous_build=(string)get_option('oai_runtime_build_id','');
  if($current_build!==''&&($previous_build===''||!hash_equals($previous_build,$current_build))){
   if(class_exists('OAI_AI_Lifecycle_Control')&&method_exists('OAI_AI_Lifecycle_Control','reset_for_build_change'))OAI_AI_Lifecycle_Control::reset_for_build_change();
   if(class_exists('OAI_Test_Automation')&&method_exists('OAI_Test_Automation','reset_for_build_change'))OAI_Test_Automation::reset_for_build_change();
   update_option('oai_runtime_build_id',$current_build,false);
   if(!defined('OAI_BUILD_CHANGED_THIS_REQUEST'))define('OAI_BUILD_CHANGED_THIS_REQUEST',true);
  }
  $migration_ok=OAI_DB::migrate_token();
  $legacy_plain=(string)get_option('oai_bearer_token','');$legacy_alias=(string)get_option('oai_api_token','');
  if($migration_ok!==true&&($legacy_plain!==''||$legacy_alias!==''))return;
  $bearer_hash=get_option('oai_bearer_token_hash','');
  if(!is_string($bearer_hash)||!preg_match('/^[a-f0-9]{64}$/D',$bearer_hash)){
   $new_token=wp_generate_password(48,false,false);$new_hash=hash('sha256',$new_token);
   update_option('oai_bearer_token_hash',$new_hash,false);
   $persisted=get_option('oai_bearer_token_hash','');
   if(!is_string($persisted)||!hash_equals($new_hash,$persisted))return;
  }
  if(!get_option('oai_bearer_user_id',0)){
   // The bearer token is a read-only API identity, not a local licence owner.
   // Bind it to the currently authenticated administrator during wp-admin
   // initialization; never derive identity or entitlement from oai_license.
   $uid=(is_user_logged_in()&&current_user_can('manage_options'))?absint(get_current_user_id()):0;
   if($uid && user_can($uid,'manage_options')) update_option('oai_bearer_user_id',$uid,false);
  }
 }
 public static function dashboard_url(){return admin_url('admin.php?page=okean-ai-admin');}
 public static function menu(){
  add_menu_page('WP AI Admin','WP AI Admin','manage_options','okean-ai-admin',array(__CLASS__,'page'),'dashicons-admin-generic',58);
  // Register the parent and explicit first child before any connection submenu.
  // WordPress uses the first child as the top-level link and resolves its page hook from the parent.
  add_submenu_page('okean-ai-admin','WP AI Admin — Рабочий стол','Рабочий стол','manage_options','okean-ai-admin',array(__CLASS__,'page'),0);
  if(class_exists('OAI_Gateway_Pairing'))OAI_Gateway_Pairing::menu();
 }
 /** Dashboard "update server quota" button handler: render the confirmation or
  *  error notice for the server-projection state. Extracted so tests execute the
  *  exact button path; a missing "$" here is invisible to php -l and green CI. */
 public static function cloud_usage_refresh_notice($fresh_usage){
  $confirmed=in_array($fresh_usage['state'],array('verified','stale'),true);
  $reason=(string)($fresh_usage['reason']??'unknown');
  $message=$reason==='native_update_required'?'Требуется обновить WP AI Admin до версии 2.1.20 или новее. Сервер временно блокирует выдачу квоты старым версиям, чтобы исключить неверный расчёт московских суток.':($confirmed?($fresh_usage['state']==='verified'?'Серверные данные квоты обновлены и подтверждены подписью.':'Серверные данные получены, но подтверждение уже устарело.'):('Нет подтверждённых серверных данных о квоте ('.$reason.').'));
  return '<div class="notice '.($confirmed?'notice-success':'notice-error').'"><p>'.esc_html($message).'</p></div>';
 }
 private static function sandbox_admin_action($id,$action){
  if(!current_user_can('manage_options'))return new WP_Error('oai_forbidden','Administrator capability required',array('status'=>403));
  if(!in_array($action,array('approve','reject','apply','rollback'),true))return new WP_Error('oai_action','Unknown sandbox action',array('status'=>400));
  $req=new WP_REST_Request('POST','/okean-ai/v1/sandbox/'.absint($id).'/'.$action);
  $req->set_url_params(array('id'=>absint($id),'action'=>$action));
  if(!defined('OAI_ADMIN_HUMAN_APPROVAL')) define('OAI_ADMIN_HUMAN_APPROVAL',true);
  return OAI_REST::sandbox_action($req);
 }
 private static function operation_status_label($status){
  $map=array(
   'pending'=>'Ожидает подтверждения',
   'approved'=>'Подтверждена',
   'applying'=>'Применяется',
   'applied'=>'Применена',
   'proved'=>'Применена и проверена',
   'rejected'=>'Отклонена',
   'expired'=>'Истекла',
   'apply_failed'=>'Ошибка применения',
   'verification_failed'=>'Не прошла проверку',
   'rollback_pending'=>'Ожидает отката',
   'rolling_back'=>'Откатывается',
   'rolled_back'=>'Откатана',
   'rollback_failed'=>'Ошибка отката',
  );
  return isset($map[$status])?$map[$status]:$status;
 }
 private static function operation_status_class($status){
  if(in_array($status,array('applied','proved','rolled_back'),true))return 'oai-ok';
  if(in_array($status,array('pending','approved','applying','rollback_pending','rolling_back'),true))return 'oai-warn';
  if(in_array($status,array('rejected','expired'),true))return 'oai-muted-badge';
  return 'oai-bad';
 }
 private static function operation_type_label($type){
  $map=array(
   'post_title'=>'Заголовок записи',
   'post_excerpt'=>'Краткое описание',
   'post_content'=>'Содержимое записи',
   'post_create'=>'Создание записи',
   'post_update'=>'Обновление записи',
   'content_patch'=>'Изменение содержимого',
   'workspace_write'=>'Запись в рабочую область',
   'elementor_widget_html'=>'HTML виджета Elementor',
   'elementor_widget_settings'=>'Настройки виджета Elementor',
   'elementor_page_create'=>'Создание страницы Elementor',
   'elementor_page_layout'=>'Структура страницы Elementor',
   'woo_product_price'=>'Цена товара',
   'woo_product_stock'=>'Остаток товара',
   'woocommerce_patch'=>'Изменение WooCommerce',
   'woocommerce_product'=>'Товар WooCommerce',
   'woocommerce_product_create'=>'Создание товара',
   'woocommerce_order'=>'Заказ WooCommerce',
   'woocommerce_coupon'=>'Купон WooCommerce',
   'media_alt'=>'Alt-текст медиафайла',
   'media_title'=>'Название медиафайла',
   'media_featured'=>'Изображение записи',
   'media_upload'=>'Загрузка медиафайла',
   'menu_create'=>'Создание меню',
   'menu_add_item'=>'Добавление пункта меню',
   'menu_remove_item'=>'Удаление пункта меню',
   'menu_move_item'=>'Перемещение пункта меню',
   'menu_assign_location'=>'Расположение меню',
  );
  return isset($map[$type])?$map[$type]:$type;
 }
 private static function operation_risk_label($risk){
  $map=array('low'=>'Низкий','medium'=>'Средний','high'=>'Высокий');
  return isset($map[$risk])?$map[$risk]:$risk;
 }
 private static function operation_risk_class($risk){
  return in_array($risk,array('low','medium','high'),true)?'oai-risk-'.$risk:'oai-risk-high';
 }
 private static function license_status_label($status){
  $map=array(
   'unused'=>'Не активирована',
   'active'=>'Активна',
   'expired'=>'Истекла',
   'suspended'=>'Приостановлена',
   'revoked'=>'Отозвана',
   'exhausted'=>'Исчерпала активации',
   'replaced'=>'Заменена',
  );
  return isset($map[$status])?$map[$status]:($status!==''?$status:'—');
 }
 private static function render_operation_rows($rows,$creators,$empty_text='Операций пока нет.'){
  if(!$rows){echo '<tr><td colspan="5" class="oai-empty">'.esc_html($empty_text).'</td></tr>';return;}
  foreach($rows as $r){
   $creator_id=$creators[(int)$r['id']]??0;$creator=$creator_id?get_userdata($creator_id):false;$who=$creator?$creator->display_name.' (ID '.$creator_id.')':($creator_id?'Пользователь #'.$creator_id:'Не установлен');
   $before=json_decode((string)$r['before_data'],true);$after=json_decode((string)$r['after_data'],true);
   $pretty=function($v){return is_string($v)?$v:wp_json_encode($v,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);};
   echo '<tr>';
   echo '<td class="oai-op-main"><strong>#'.(int)$r['id'].'</strong><br><small class="oai-muted">'.esc_html(OAI_Cloud_Usage::format_moscow((string)$r['created_at'])).' МСК</small><br><span class="oai-op-type">'.esc_html(self::operation_type_label((string)$r['type'])).'</span><br><small><code>'.esc_html((string)$r['operation_id']).'</code></small></td>';
   echo '<td>'.esc_html((string)$r['target']).'</td>';
   echo '<td><span class="oai-status '.self::operation_status_class((string)$r['status']).'">'.esc_html(self::operation_status_label((string)$r['status'])).'</span></td>';
   echo '<td><span class="oai-risk '.self::operation_risk_class((string)$r['risk']).'">'.esc_html(self::operation_risk_label((string)$r['risk'])).'</span></td>';
   echo '<td><div class="oai-actions"><details><summary>Просмотр изменений</summary><div class="oai-detail"><strong>Операция #'.(int)$r['id'].': '.esc_html(self::operation_type_label((string)$r['type'])).' → '.esc_html((string)$r['target']).'</strong><small>Создана: '.esc_html(OAI_Cloud_Usage::format_moscow((string)$r['created_at'])).' МСК · Автор: '.esc_html($who).' · Статус: '.esc_html(self::operation_status_label((string)$r['status'])).'</small><strong>Было</strong><pre>'.esc_html($pretty($before)).'</pre><strong>Станет после применения</strong><pre>'.esc_html($pretty($after)).'</pre><small>До применения показан план. Просмотр ничего не меняет на сайте.</small>';
   if(in_array($r['type'],array('post_title','post_excerpt','post_content','elementor_widget_html','elementor_widget_settings','elementor_page_create'),true)&&in_array($r['status'],array('pending','approved'),true)){
    $exp=time()+3600;$pt=OAI_REST::preview_token((int)$r['id'],$exp);$route=$r['type']==='elementor_page_create'?'preview-page/':'preview/';$pl=add_query_arg(array('expires'=>$exp,'preview_token'=>$pt),rest_url('okean-ai/v1/'.$route.(int)$r['id']));
    echo '<a class="button oai-preview-page-button" target="_blank" rel="noopener noreferrer" href="'.esc_url($pl).'">Открыть страницу с изменением ↗</a>';
   }
   echo '</div></details><form method="post">';wp_nonce_field('oai_sandbox_action');echo '<input type="hidden" name="oai_sandbox_id" value="'.(int)$r['id'].'">';$current_page=max(1,absint($_REQUEST['oai_ops_page']??1));echo '<input type="hidden" name="oai_ops_page" value="'.$current_page.'">';
   if($r['status']==='pending') echo '<button class="button button-primary" name="oai_sandbox_action" value="approve" onclick="return confirm(\'Подтвердить операцию?\')">Подтвердить</button> <button class="button" name="oai_sandbox_action" value="reject">Отклонить</button>';
   elseif($r['status']==='approved') echo '<button class="button button-primary" name="oai_sandbox_action" value="apply" onclick="return confirm(\'Применить изменение на сайте?\')">Применить</button> <button class="button" name="oai_sandbox_action" value="reject">Отклонить</button>';
   elseif($r['status']==='applied'||($r['status']==='rollback_failed'&&!empty($r['applied_at']))) echo '<button class="button" name="oai_sandbox_action" value="rollback" onclick="return confirm(\'Откатить изменение?\')">Откатить</button>';
   echo '</form></div></td></tr>';
  }
 }
 private static function render_operation_table($rows,$creators,$empty_text='Операций пока нет.'){
  echo '<div class="oai-scroll"><table class="widefat striped oai-ops-table"><thead><tr><th>Операция</th><th>Объект</th><th>Статус</th><th>Риск</th><th>Изменения и действие</th></tr></thead><tbody>';
  self::render_operation_rows($rows,$creators,$empty_text);
  echo '</tbody></table></div>';
 }
 public static function page(){
  if(!current_user_can('manage_options')) wp_die(esc_html__('Недостаточно прав.'));
  if(isset($_POST['oai_save_uninstall_policy']) && check_admin_referer('oai_uninstall_data_save')){
   $posted=isset($_POST['oai_delete_data_on_uninstall'])&&is_string($_POST['oai_delete_data_on_uninstall'])?wp_unslash($_POST['oai_delete_data_on_uninstall']):'0';
   $enabled=$posted==='1'?'1':'0';
   update_option('oai_delete_data_on_uninstall',$enabled,false);
   echo '<div class="notice notice-success"><p>'.esc_html($enabled==='1'?'Согласие на удаление данных при деинсталляции сохранено.':'Данные будут сохранены при удалении плагина.').'</p></div>';
  }

