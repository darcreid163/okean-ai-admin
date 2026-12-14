<?php
/**
 * Read-only diagnostics for Native-to-Cloud pairing credentials.
 * Never exposes bearer tokens, signing keys, status keys or exchange ciphertext.
 */
if (!defined('ABSPATH')) exit;
final class OAI_Pairing_Diagnostics {
 private static function public_key_valid($value){
  if(!is_string($value)||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$value)||!function_exists('sodium_crypto_sign_verify_detached'))return false;
  $decoded=base64_decode(strtr($value,'-_','+/').'=',true);
  return $decoded!==false&&defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES')&&strlen($decoded)===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
 }
 public static function boot(){
  add_action('admin_menu',array(__CLASS__,'menu'),30);
 }
 public static function menu(){
  add_submenu_page('okean-ai-admin','Диагностика подключений','Диагностика подключений','manage_options','oai-pairing-diagnostics',array(__CLASS__,'page'));
 }
 private static function records(){
  global $wpdb;
  $prefix=OAI_Gateway_Pairing::CREDENTIAL_PREFIX;
  $like=$wpdb->esc_like($prefix).'%';
  $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 1000",$like));
  $active=get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,null);
  $activeValid=is_string($active)&&preg_match('/^[a-f0-9]{64}$/D',$active);
  $revoked=$active==='revoked';
  $site=untrailingslashit(home_url('/'));
  $rows=array();$groups=array();$activeTargetFound=false;
  foreach((array)$names as $optionName){
   if(!is_string($optionName)||!str_starts_with($optionName,$prefix))continue;
   $hash=substr($optionName,strlen($prefix));
   if(!preg_match('/^[a-f0-9]{64}$/D',$hash))continue;
   $record=get_option($optionName,null);
   if(!is_array($record))continue;
   $recordSite=is_string($record['site_url']??null)?untrailingslashit($record['site_url']):'';
   $account=is_string($record['account_id']??null)?$record['account_id']:'';
   $keyValid=self::public_key_valid($record['signing_public_key']??null)
    &&is_string($record['signing_key_id']??null)
    &&preg_match('/^[a-f0-9]{16}$/D',$record['signing_key_id'])===1;
   $owner=(int)($record['user_id']??0);
   $ownerUser=$owner>0?get_user_by('id',$owner):false;$ownerExists=(bool)$ownerUser;$ownerIsAdmin=$ownerUser&&user_can($ownerUser,'manage_options');
   $isActive=$activeValid&&hash_equals($active,$hash);
   $sameSite=$recordSite!==''&&hash_equals($site,$recordSite);
   if($isActive){$activeTargetFound=true;$status=($sameSite&&$keyValid&&$ownerIsAdmin)?'active':'active_invalid';}
   elseif($revoked)$status='revoked_or_inactive';
   elseif($sameSite)$status='legacy_or_superseded';
   else $status='foreign_site_record';
   $rows[]=array(
    'fingerprint'=>substr($hash,0,12),
    'account_id'=>$account,
    'account_label'=>sanitize_text_field((string)($record['account_label']??'')),
    'site_url'=>$recordSite,
    'created_at_utc'=>isset($record['created_at'])?gmdate('Y-m-d H:i:s',(int)$record['created_at']):'',
    'owner_id'=>$owner,
    'owner_exists'=>$ownerExists,
    'owner_is_admin'=>(bool)$ownerIsAdmin,
    'same_site'=>$sameSite,
    'signing_key_valid'=>$keyValid,
    'active'=>$isActive&&$sameSite&&$keyValid&&$ownerIsAdmin,
    'status'=>$status,
   );
   $groupKey=$recordSite."\n".$account;
   if($recordSite!==''&&$account!=='')$groups[$groupKey]=($groups[$groupKey]??0)+1;
  }
  foreach($rows as &$row){
   $row['duplicate_site_account_count']=$groups[$row['site_url']."\n".$row['account_id']]??1;
   if($row['duplicate_site_account_count']>1&&$row['status']==='legacy_or_superseded')$row['status']='duplicate_legacy';
  }
  unset($row);
  return array(
   'generated_at_utc'=>gmdate('Y-m-d H:i:s'),
   'site_url'=>$site,
   'active_pointer_state'=>$revoked?'revoked':($activeValid?($activeTargetFound?'set':'target_missing'):($active===null?'missing':'invalid')),
   'credential_count'=>count($rows),
   'same_site_count'=>count(array_filter($rows,static fn($r)=>$r['same_site'])),
   'duplicate_groups'=>count(array_filter($groups,static fn($n)=>$n>1)),
   'records'=>$rows,
  );
 }
 public static function snapshot(){
  if(!current_user_can('manage_options'))return new WP_Error('oai_pairing_diagnostics_forbidden','Administrator capability required',array('status'=>403));
  return self::records();
 }
 public static function page(){
  if(!current_user_can('manage_options'))wp_die(esc_html__('Недостаточно прав.'));
  $data=self::snapshot();
  if(is_wp_error($data))wp_die(esc_html($data->get_error_message()));
  echo '<div class="wrap"><h1>Диагностика подключений</h1>';
  echo '<p>Только чтение. Эта страница не создаёт, не отзывает и не удаляет привязки. Секреты и токены не отображаются.</p>';
  echo '<p><strong>Сайт:</strong> '.esc_html($data['site_url']).' · <strong>Всего записей:</strong> '.(int)$data['credential_count'].' · <strong>Записей этого сайта:</strong> '.(int)$data['same_site_count'].' · <strong>Групп-дубликатов:</strong> '.(int)$data['duplicate_groups'].'</p>';
  echo '<p><strong>Указатель активной записи:</strong> '.esc_html($data['active_pointer_state']).' · <strong>Сформировано UTC:</strong> '.esc_html($data['generated_at_utc']).'</p>';
  echo '<table class="widefat striped"><thead><tr><th>Состояние</th><th>Аккаунт</th><th>ID аккаунта</th><th>Сайт</th><th>Создано UTC</th><th>Fingerprint</th><th>Проверки</th><th>Повторы</th></tr></thead><tbody>';
  if(!$data['records'])echo '<tr><td colspan="8">Локальные записи привязок не найдены.</td></tr>';
  foreach($data['records'] as $r){
   $checks='Владелец: '.($r['owner_is_admin']?'администратор':($r['owner_exists']?'не администратор':'не найден')).' (#'.(int)$r['owner_id'].'); ключ подписи: '.($r['signing_key_valid']?'валиден':'невалиден');
   echo '<tr><td>'.esc_html($r['status']).($r['active']?' (active)':'').'</td><td>'.esc_html($r['account_label']).'</td><td><code>'.esc_html($r['account_id']).'</code></td><td>'.esc_html($r['site_url']).'</td><td>'.esc_html($r['created_at_utc']).'</td><td><code>'.esc_html($r['fingerprint']).'</code></td><td>'.esc_html($checks).'</td><td>'.(int)$r['duplicate_site_account_count'].'</td></tr>';
  }
  echo '</tbody></table><p><strong>Важно:</strong> статусы legacy/duplicate не означают, что запись безопасно удалить. Сначала необходимо сверить её с Cloud Core и текущим активным указателем.</p></div>';
 }
}
