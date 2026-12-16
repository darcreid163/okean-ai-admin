<?php
/**
 * Авторские права Андриянов Н.Г.
 */
if (!defined('ABSPATH')) exit;

/**
 * Central verification/proof state engine.
 * Verification is based on canonicalized semantic data, not raw serialized bytes.
 */
class OAI_Verify {
 public static function operation($id,$expected_override=null,$phase='after',$execution_context=false){
  $row=OAI_DB::get((int)$id);
  if(!$row)return new WP_Error('oai_not_found','Operation not found',array('status'=>404));
  $status=(string)$row['status'];
  if(!$execution_context && $expected_override===null && $phase==='after' && in_array($status,array('rolled_back','rollback_failed'),true))$phase='rollback';
  if($phase==='after' && !$execution_context && in_array($status,array('pending','approved','applying'),true))return array('id'=>(int)$row['id'],'operation_id'=>(string)$row['operation_id'],'type'=>(string)$row['type'],'target'=>(string)$row['target'],'status'=>$status,'phase'=>'preflight','verified'=>false,'execution_verified'=>false,'message'=>'Operation has not reached a terminal Apply state.');
  if($expected_override!==null)$expected=$expected_override;
  elseif($phase==='rollback')$expected=json_decode((string)$row['before_data'],true);
  elseif(!empty($row['applied_data']))$expected=json_decode((string)$row['applied_data'],true);
  else $expected=json_decode((string)$row['after_data'],true);
  $meta=json_decode((string)$row['meta_data'],true);
  if(!is_array($meta))$meta=array();
  $result=array(
   'id'=>(int)$row['id'],'operation_id'=>(string)$row['operation_id'],'type'=>(string)$row['type'],
   'target'=>(string)$row['target'],'status'=>(string)$row['status'],'phase'=>$phase,
   'verified'=>false,'checks'=>array(),'expected'=>$expected,'current'=>null,
   'checked_at'=>current_time('mysql',true)
  );

  if($row['type']==='elementor_page_create'){
   $page_id=absint($meta['preview_page_id']??0);
   if(!$page_id){
    $parts=explode(':',(string)$row['target'],2); $page_id=absint($parts[1]??0);
   }
   $result['page_id']=$page_id;
   if(!$page_id){$result['checks'][]=array('name'=>'page_id','ok'=>false,'message'=>'Elementor page id is missing');return $result;}

   // A create-operation has no pre-existing object. Its rollback contract is
   // therefore deletion. A 404 after rollback is the expected success state,
   // not a verification failure. Verify absence through both the WordPress API
   // and a direct posts-table existence check so stale object cache cannot turn
   // a successful cleanup into a false PASS or false FAIL.
   if($phase==='rollback'){
    $absence=self::created_page_absence($page_id);
    $result['current']=$absence['current'];
    $result['checks']=$absence['checks'];
    $result['verified']=$absence['verified'];
    $result['expected_deleted_object']=true;
    $result['cleanup_effective']=$absence['verified'];
    $result['verification_source']=$absence['verification_source'];
    return $result;
   }

   $result['current']=self::elementor_page($page_id);
   if(is_wp_error($result['current'])){$result['checks'][]=array('name'=>'elementor_page','ok'=>false,'message'=>$result['current']->get_error_message());return $result;}
   $current=$result['current'];
   $result['checks'][]=array('name'=>'page_exists','ok'=>true);
   $result['checks'][]=array('name'=>'elementor_data_valid','ok'=>(bool)$current['valid_json'],'bytes'=>$current['bytes']);
   $result['checks'][]=array('name'=>'node_count','ok'=>((int)$current['node_count']>0),'actual'=>(int)$current['node_count']);
   $expected_nodes=self::count_nodes($expected);
   $result['checks'][]=array('name'=>'expected_node_count','ok'=>((int)$current['node_count']===$expected_nodes),'expected'=>$expected_nodes,'actual'=>(int)$current['node_count']);
   $result['checks'][]=array('name'=>'edit_mode','ok'=>($current['edit_mode']==='builder'),'actual'=>$current['edit_mode']);
   $result['checks'][]=array('name'=>'template_type','ok'=>($current['template_type']==='wp-page'),'actual'=>$current['template_type']);
   $semantic=self::same($current['data'],$expected);
   $result['checks'][]=array('name'=>'semantic_data_match','ok'=>$semantic);
   $expected_hash=self::canonical_hash($expected);
   $result['checks'][]=array('name'=>'canonical_hash','ok'=>hash_equals((string)$current['canonical_hash'],$expected_hash),'expected'=>$expected_hash,'actual'=>$current['canonical_hash']);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  if($row['type']==='woocommerce_product_create'){
   list($exists,$current)=OAI_REST::snapshot_for_verify($row['type'],$row['target']);
   if(is_wp_error($current)){$result['checks'][]=array('name'=>'read_current','ok'=>false,'message'=>$current->get_error_message());return $result;}
   $result['current']=$current;
   if($phase==='rollback'){
    $result['checks'][]=array('name'=>'exists','ok'=>!$exists,'expected'=>false,'actual'=>$exists);
    $result['checks'][]=array('name'=>'created_product_absent','ok'=>!$exists);
    $result['verified']=self::all_checks_ok($result['checks']);
    $result['expected_deleted_object']=true;
    $result['cleanup_effective']=$result['verified'];
    return $result;
   }
   $result['checks'][]=array('name'=>'exists','ok'=>$exists,'expected'=>true,'actual'=>$exists);
   $semantic=$exists&&class_exists('OAI_WooCommerce')?OAI_WooCommerce::created_snapshot_matches($current,$expected):false;
   $result['checks'][]=array('name'=>'created_product_semantic_match','ok'=>$semantic);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  if($row['type']==='post_create'){
   $post_id=absint($meta['preview_post_id']??0);
   if(!$post_id){
    $parts=explode(':',(string)$row['target'],2); $post_id=absint($parts[1]??0);
   }
   $result['post_id']=$post_id;
   if(!$post_id){$result['checks'][]=array('name'=>'post_id','ok'=>false,'message'=>'Created post id is missing');return $result;}
   if($phase==='rollback'){
    $absence=self::created_post_absence($post_id);
    $result['current']=$absence['current'];
    $result['checks']=$absence['checks'];
    $result['verified']=$absence['verified'];
    $result['expected_deleted_object']=true;
    $result['cleanup_effective']=$absence['verified'];
    $result['verification_source']=$absence['verification_source'];
    return $result;
   }
   list($exists,$current)=OAI_REST::snapshot_for_verify($row['type'],$row['target']);
   if(is_wp_error($current)){$result['checks'][]=array('name'=>'read_current','ok'=>false,'message'=>$current->get_error_message());return $result;}
   $result['current']=$current;
   $result['checks'][]=array('name'=>'exists','ok'=>$exists,'expected'=>true,'actual'=>$exists);
   $expected=is_array($expected)?$expected:array();
   foreach(array('title','excerpt','status','post_type','name') as $field){
    $a=is_array($current)&&array_key_exists($field,$current)?$current[$field]:null;
    $b=array_key_exists($field,$expected)?$expected[$field]:null;
    $result['checks'][]=array('name'=>'created_post_'.$field,'ok'=>self::same($a,$b),'expected'=>$b,'actual'=>$a);
   }
   $content_current=is_array($current)&&array_key_exists('content',$current)?$current['content']:null;
   $content_expected=array_key_exists('content',$expected)?$expected['content']:null;
   $content_bytes_matched=is_string($content_current)&&is_string($content_expected)&&hash_equals(hash('sha256',$content_current),hash('sha256',$content_expected));
   $result['checks'][]=array('name'=>'created_post_content','ok'=>$content_bytes_matched,'expected_sha256'=>is_string($content_expected)?hash('sha256',$content_expected):null,'actual_sha256'=>is_string($content_current)?hash('sha256',$content_current):null,'expected_bytes'=>is_string($content_expected)?strlen($content_expected):null,'actual_bytes'=>is_string($content_current)?strlen($content_current):null);
   $result['checks'][]=array('name'=>'byte_exact_post_content','ok'=>$content_bytes_matched);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  if($row['type']==='woocommerce_order'){
   list($exists,$current)=OAI_REST::snapshot_for_verify($row['type'],$row['target']);
   if(is_wp_error($current)){$result['checks'][]=array('name'=>'read_current','ok'=>false,'message'=>$current->get_error_message());return $result;}
   $result['current']=$current;
   $before_exists=array_key_exists('before_exists',$meta)?(bool)$meta['before_exists']:true;
   $after_exists=array_key_exists('after_exists',$meta)?(bool)$meta['after_exists']:true;
   $expected_exists=$phase==='rollback'?$before_exists:$after_exists;
   $result['checks'][]=array('name'=>'exists','ok'=>($exists===$expected_exists),'expected'=>$expected_exists,'actual'=>$exists);
   $same=$exists&&class_exists('OAI_WooCommerce')&&OAI_WooCommerce::order_verification_matches($current,$expected);
   $result['checks'][]=array('name'=>'order_semantic_match','ok'=>$same);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  if($row['type']==='woocommerce_coupon'){
   $created=strpos((string)$row['target'],'new:')===0;
   if($created&&$phase==='rollback'){
    $coupon_id=absint($meta['coupon_id']??0);
    if(!$coupon_id&&class_exists('OAI_WooCommerce'))$coupon_id=OAI_WooCommerce::coupon_id_by_code(substr((string)$row['target'],4));
    $current=$coupon_id&&class_exists('OAI_WooCommerce')?OAI_WooCommerce::coupon_snapshot_by_id($coupon_id):null;
    $result['current']=$current;
    $result['checks'][]=array('name'=>'created_coupon_absent','ok'=>$current===null,'expected'=>false,'actual'=>$current!==null);
    $result['verified']=self::all_checks_ok($result['checks']);
    $result['expected_deleted_object']=true;
    $result['cleanup_effective']=$result['verified'];
    return $result;
   }
   list($exists,$current)=OAI_REST::snapshot_for_verify($row['type'],$row['target']);
   if(is_wp_error($current)){$result['checks'][]=array('name'=>'read_current','ok'=>false,'message'=>$current->get_error_message());return $result;}
   $result['current']=$current;
   $before_exists=array_key_exists('before_exists',$meta)?(bool)$meta['before_exists']:!$created;
   $after_exists=array_key_exists('after_exists',$meta)?(bool)$meta['after_exists']:true;
   $expected_exists=$phase==='rollback'?$before_exists:$after_exists;
   $result['checks'][]=array('name'=>'exists','ok'=>($exists===$expected_exists),'expected'=>$expected_exists,'actual'=>$exists);
   $same=$exists&&class_exists('OAI_WooCommerce')&&OAI_WooCommerce::coupon_verification_matches($current,$expected);
   $result['checks'][]=array('name'=>'coupon_semantic_match','ok'=>$same);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  list($exists,$current)=OAI_REST::snapshot_for_verify($row['type'],$row['target']);
  if(is_wp_error($current)){$result['checks'][]=array('name'=>'read_current','ok'=>false,'message'=>$current->get_error_message());return $result;}
  $result['current']=$current;
  $before_exists=array_key_exists('before_exists',$meta)?(bool)$meta['before_exists']:true;
  $after_exists=array_key_exists('after_exists',$meta)?(bool)$meta['after_exists']:true;
  $expected_exists=$phase==='rollback'?$before_exists:$after_exists;
  $result['checks'][]=array('name'=>'exists','ok'=>($exists===$expected_exists),'expected'=>$expected_exists,'actual'=>$exists);

  // Authoritative verification: compare the normal WordPress read with a
  // fresh persistent-state read for post fields/meta. A same-request object
  // cache can otherwise report OLD immediately after wp_update_post(), while
  // the database already contains NEW. Never call that situation verified.
  $authoritative=self::authoritative_snapshot($row['type'],$row['target']);
  if(is_wp_error($authoritative)){
   $result['checks'][]=array('name'=>'authoritative_read','ok'=>false,'message'=>$authoritative->get_error_message());
   return $result;
  }
  if(is_array($authoritative)){
   $result['authoritative']=$authoritative;
   $auth_exists=(bool)($authoritative['exists']??false);
   $auth_current=$authoritative['value']??null;
   $result['checks'][]=array('name'=>'authoritative_exists','ok'=>($auth_exists===$expected_exists),'expected'=>$expected_exists,'actual'=>$auth_exists);
   $wp_matches_authoritative=($exists===$auth_exists) && (!$exists || self::same($current,$auth_current));
   $result['checks'][]=array('name'=>'authoritative_consistency','ok'=>$wp_matches_authoritative,'wp'=>$current,'persistent'=>$auth_current);
   $result['verification_source']=$wp_matches_authoritative?'dual_match':'conflict';
   $same=$expected_exists ? self::same($auth_current,$expected) : !$auth_exists;
   // Gutenberg patches store the exact intended post_content bytes. Semantic
   // canonicalisation must not hide a save filter that rewrote the document.
   if($same && $expected_exists && $row['type']==='post_content' && ($meta['kind']??'')==='gutenberg_block_patch'){
    $byte_exact=is_string($auth_current)&&is_string($expected)&&hash_equals(hash('sha256',$auth_current),hash('sha256',$expected));
    $result['checks'][]=array('name'=>'byte_exact_post_content','ok'=>$byte_exact,'expected_sha256'=>is_string($expected)?hash('sha256',$expected):null,'actual_sha256'=>is_string($auth_current)?hash('sha256',$auth_current):null,'expected_bytes'=>is_string($expected)?strlen($expected):null,'actual_bytes'=>is_string($auth_current)?strlen($auth_current):null);
    $same=$byte_exact;
   }
   // post_update applies title/excerpt/content as one atomic bundle. The stored
   // post_content must be byte-identical to the intended value; semantic
   // canonicalisation must not hide a save filter that rewrote the document.
   if($same && $expected_exists && $row['type']==='post_update' && is_array($auth_current) && is_array($expected)){
    $auth_content=$auth_current['content']??null;
    $exp_content=$expected['content']??null;
    $byte_exact=is_string($auth_content)&&is_string($exp_content)&&hash_equals(hash('sha256',$auth_content),hash('sha256',$exp_content));
    $result['checks'][]=array('name'=>'byte_exact_post_content','ok'=>$byte_exact,'expected_sha256'=>is_string($exp_content)?hash('sha256',$exp_content):null,'actual_sha256'=>is_string($auth_content)?hash('sha256',$auth_content):null,'expected_bytes'=>is_string($exp_content)?strlen($exp_content):null,'actual_bytes'=>is_string($auth_content)?strlen($auth_content):null);
    $same=$byte_exact;
   }
   $result['checks'][]=array('name'=>'value_match','ok'=>$same);
   $result['checks'][]=array('name'=>'authoritative_value_match','ok'=>$same);
   $result['verified']=self::all_checks_ok($result['checks']);
   return $result;
  }

  $same=$expected_exists ? OAI_REST::same_snapshot($row['type'],$current,$expected) : !$exists;
  $result['checks'][]=array('name'=>'value_match','ok'=>$same);
  $result['verified']=self::all_checks_ok($result['checks']);
  return $result;
 }

 private static function all_checks_ok($checks){foreach($checks as $c)if(empty($c['ok']))return false;return true;}

 private static function authoritative_snapshot($type,$target){
  if(!class_exists('OAI_Authoritative'))return null;
  if(in_array($type,array('post_title','post_excerpt','post_content'),true)){
   $parts=explode(':',(string)$target,2);
   return OAI_Authoritative::post_field(absint($parts[0]??0),$type);
  }
  if($type==='post_update'){
   $parts=explode(':',(string)$target,2);
   return OAI_Authoritative::post_snapshot(absint($parts[0]??0));
  }
  if(in_array($type,array('elementor_widget_html','elementor_widget_settings'),true)){
   $parts=explode(':',(string)$target,2);
   $post_id=absint($parts[0]??0); $widget_id=(string)($parts[1]??'');
   if($post_id && $widget_id!=='')return OAI_Authoritative::elementor_widget($post_id,$widget_id,$type==='elementor_widget_html'?'html':'settings');
  }
  return null;
 }

 public static function canonicalize($value){
  if(is_array($value)){
   $is_list=array_keys($value)===range(0,count($value)-1);
   if($is_list)return array_map(array(__CLASS__,'canonicalize'),$value);
   $out=array();
   foreach($value as $k=>$v){
    $key=(string)$k;
    $canon=self::canonicalize($v);
    // WooCommerce treats product categories and tags as unordered sets.
    // Their API/read layer may return the same IDs in a different order
    // after a save. Canonicalize only these semantic sets so Verify does
    // not roll back an otherwise correct price/stock update. Keep ordered
    // collections such as gallery_ids, variations and attributes intact.
    if(in_array($key,array('categories','tags'),true) && is_array($canon) && array_keys($canon)===range(0,count($canon)-1)){
     usort($canon,function($a,$b){
      return strcmp(wp_json_encode($a,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),wp_json_encode($b,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
     });
    }
    $out[$key]=$canon;
   }
   ksort($out,SORT_STRING); return $out;
  }
  if(is_object($value))return self::canonicalize((array)$value);
  return $value;
 }
 public static function canonical_hash($value){return hash('sha256',wp_json_encode(self::canonicalize($value),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
 private static function canonical_content($value){if(!is_string($value)||strpos($value,'<!-- wp:')===false||!function_exists('parse_blocks')||!function_exists('serialize_blocks'))return $value;return serialize_blocks(parse_blocks($value));}
 public static function same($a,$b){$a=self::canonical_content($a);$b=self::canonical_content($b);return self::canonical_hash($a)===self::canonical_hash($b);}

 private static function count_nodes($data){
  if(!is_array($data))return 0; $n=0;
  $walk=function($x)use(&$walk,&$n){
   if(!is_array($x))return;
   if(isset($x['elType']))$n++;
   if(isset($x['elements'])&&is_array($x['elements']))foreach($x['elements'] as $c)$walk($c);
   elseif(array_keys($x)===range(0,count($x)-1))foreach($x as $c)$walk($c);
  };
  $walk($data); return $n;
 }

 private static function find_nodes($data,&$out){
  if(!is_array($data))return;
  if(isset($data['id']))$out[(string)$data['id']]=$data;
  if(isset($data['elements'])&&is_array($data['elements']))foreach($data['elements'] as $c)self::find_nodes($c,$out);
  elseif(array_keys($data)===range(0,count($data)-1))foreach($data as $c)self::find_nodes($c,$out);
 }
 private static function semantic_details($expected,$current){
  $a=array();$b=array();self::find_nodes($expected,$a);self::find_nodes($current,$b);
  $missing=array();$different=array();
  foreach($a as $id=>$node){if(!isset($b[$id])){$missing[]=$id;continue;} if(!self::same($node,$b[$id]))$different[]=$id;}
  return array('missing_ids'=>$missing,'different_ids'=>$different,'unexpected_ids'=>array_values(array_diff(array_keys($b),array_keys($a))));
 }

 public static function created_page_absence($page_id){
  global $wpdb;
  $page_id=absint($page_id);
  if(!$page_id)return array('verified'=>false,'current'=>null,'verification_source'=>'invalid_page_id','checks'=>array(array('name'=>'page_id','ok'=>false,'message'=>'Elementor page id is missing')));
  if(function_exists('clean_post_cache'))clean_post_cache($page_id);
  $wp_post=get_post($page_id);
  $db_id=isset($wpdb)&&isset($wpdb->posts)?$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",$page_id)):null;
  $db_available=isset($wpdb)&&isset($wpdb->posts)&&isset($wpdb->last_error)&&$wpdb->last_error==='';
  if(!$db_available)return array('verified'=>false,'current'=>null,'verification_source'=>'database_unavailable','checks'=>array(array('name'=>'database_post_absent','ok'=>false,'message'=>'Database absence could not be established')));
  $wp_absent=!$wp_post;$db_absent=$db_id===null;
  $checks=array(
   array('name'=>'wp_post_absent','ok'=>$wp_absent,'expected'=>true,'actual'=>$wp_absent),
   array('name'=>'database_post_absent','ok'=>$db_absent,'expected'=>true,'actual'=>$db_absent)
  );
  return array(
   'verified'=>$wp_absent&&$db_absent,
   'current'=>($wp_absent&&$db_absent)?null:array('wp_exists'=>!$wp_absent,'database_exists'=>!$db_absent,'post_status'=>$wp_post?(string)$wp_post->post_status:null),
   'verification_source'=>($wp_absent&&$db_absent)?'dual_absence':'conflict',
   'checks'=>$checks
  );
 }

 public static function created_post_absence($post_id){
  global $wpdb;
  $post_id=absint($post_id);
  if(!$post_id)return array('verified'=>false,'current'=>null,'verification_source'=>'invalid_post_id','checks'=>array(array('name'=>'post_id','ok'=>false,'message'=>'Created post id is missing')));
  if(function_exists('clean_post_cache'))clean_post_cache($post_id);
  $wp_post=get_post($post_id);
  $db_id=isset($wpdb)&&isset($wpdb->posts)?$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",$post_id)):null;
  $db_available=isset($wpdb)&&isset($wpdb->posts)&&isset($wpdb->last_error)&&$wpdb->last_error==='';
  if(!$db_available)return array('verified'=>false,'current'=>null,'verification_source'=>'database_unavailable','checks'=>array(array('name'=>'database_post_absent','ok'=>false,'message'=>'Database absence could not be established')));
  $wp_absent=!$wp_post;$db_absent=$db_id===null;
  $checks=array(
   array('name'=>'wp_post_absent','ok'=>$wp_absent,'expected'=>true,'actual'=>$wp_absent),
   array('name'=>'database_post_absent','ok'=>$db_absent,'expected'=>true,'actual'=>$db_absent)
  );
  return array(
   'verified'=>$wp_absent&&$db_absent,
   'current'=>($wp_absent&&$db_absent)?null:array('wp_exists'=>!$wp_absent,'database_exists'=>!$db_absent,'post_status'=>$wp_post?(string)$wp_post->post_status:null),
   'verification_source'=>($wp_absent&&$db_absent)?'dual_absence':'conflict',
   'checks'=>$checks
  );
 }

 public static function elementor_page($page_id){
  $p=get_post($page_id); if(!$p)return new WP_Error('oai_not_found','Preview page not found',array('status'=>404));
  $raw=get_post_meta($page_id,'_elementor_data',true);
  if(!is_string($raw))$raw=wp_json_encode($raw);
  $data=json_decode((string)$raw,true); $valid=(json_last_error()===JSON_ERROR_NONE && is_array($data));
  $hash=$valid?self::canonical_hash($data):hash('sha256',(string)$raw);
  return array(
   'page_id'=>$page_id,'status'=>$p->post_status,'bytes'=>strlen((string)$raw),'valid_json'=>$valid,
   'node_count'=>$valid?self::count_nodes($data):0,'edit_mode'=>(string)get_post_meta($page_id,'_elementor_edit_mode',true),
   'template_type'=>(string)get_post_meta($page_id,'_elementor_template_type',true),'data_hash'=>hash('sha256',(string)$raw),
   'canonical_hash'=>$hash,'data'=>$valid?$data:null,'permalink'=>get_permalink($page_id),'title'=>$p->post_title
  );
 }
}

