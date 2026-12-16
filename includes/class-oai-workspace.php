<?php
/**
 * AI Admin workspace / draft-theme engine.
 *
 * Авторские права Андриянов Н.Г.
 */
if (!defined('ABSPATH')) exit;

class OAI_Workspace {
 public static function root(){
  $u=wp_upload_dir();
  return trailingslashit($u['basedir']).'ai-admin-workspaces';
 }
 public static function url_root(){
  $u=wp_upload_dir();
  return trailingslashit($u['baseurl']).'ai-admin-workspaces';
 }
 private static function ensure_root(){
  $root=self::root();
  if(!is_dir($root)) wp_mkdir_p($root);
  return is_dir($root)?$root:false;
 }
 private static function id(){return OAI_Operations::new_id('ws');}
 public static function list_workspaces(){
  $root=self::ensure_root(); if(!$root)return array('items'=>array());
  $items=array();
  foreach(scandir($root) as $name){
   if($name==='.'||$name==='..'||strpos($name,'ws-')!==0)continue;
   $meta=$root.'/'.$name.'/workspace.json';
   $data=is_file($meta)?json_decode((string)file_get_contents($meta),true):array();
   $items[]=array('id'=>$name,'created_at'=>$data['created_at']??null,'active'=>$data['active']??false,'theme'=>$data['theme']??null,'path'=>$root.'/'.$name);
  }
  usort($items,function($a,$b){return strcmp((string)$b['id'],(string)$a['id']);});
  return array('root'=>$root,'items'=>$items);
 }
 public static function create($clone_theme=true,$request_key=''){
  // Check permission before touching uploads or creating directories.

  // Creation writes a new filesystem artifact before any operation ledger entry.
  // Reserve an actor/theme/clone intent atomically using the unique options key.
  // Unknown outcomes remain held: no automatic TTL or age-based replacement.
  $actor=get_current_user_id();
  if($actor<=0 || !current_user_can('manage_options'))return new WP_Error('oai_workspace_auth','Administrator required',array('status'=>403));
  // A distinct client request_key permits a new intentional workspace with the
  // same theme. Legacy calls without a key remain conservatively deduplicated.
  // A retry must reuse the original key; changing it opts into a new creation.
  if(!is_string($request_key) || ($request_key!=='' && !preg_match('/^[A-Za-z0-9._~-]{16,128}$/D',$request_key)))
   return new WP_Error('oai_workspace_request_key','Invalid workspace idempotency_key',array('status'=>400));
  $ready=OAI_DB::intent_autocommit();if(is_wp_error($ready))return $ready;
  $payload_fingerprint=OAI_Creation_Intent::fingerprint(array('stylesheet'=>get_stylesheet(),'template'=>get_template(),'clone_theme'=>(bool)$clone_theme));
  if(!is_string($payload_fingerprint))return new WP_Error('oai_workspace_intent','Cannot encode workspace payload',array('status'=>503));
  // An explicit retry key identifies one request, not each different payload.
  // Legacy calls without a key keep the existing per-theme/clone fingerprint.
  $identity=wp_json_encode($request_key!==''?array('workspace-v3',get_current_blog_id(),$actor,$request_key):array('workspace-v2',get_current_blog_id(),$actor,get_stylesheet(),get_template(),(bool)$clone_theme,''),JSON_UNESCAPED_SLASHES);
  if(!is_string($identity))return new WP_Error('oai_workspace_intent','Cannot encode workspace intent',array('status'=>503));
  $intent='oai_workspace_creation_'.hash('sha256',$identity);
  global $wpdb;
  if($request_key!==''){
   $old_identity=wp_json_encode(array('workspace-v2',get_current_blog_id(),$actor,get_stylesheet(),get_template(),(bool)$clone_theme,$request_key),JSON_UNESCAPED_SLASHES);
   if(!is_string($old_identity))return new WP_Error('oai_workspace_intent','Cannot encode legacy request',array('status'=>503));
   $old_name='oai_workspace_creation_'.hash('sha256',$old_identity);
   $old_record=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$old_name));
   if($old_record!==null)return new WP_Error('oai_workspace_creation_pending','Existing creation claim requires reconciliation before retry',array('status'=>409));
   if($wpdb->last_error!=='')return new WP_Error('oai_workspace_storage','Legacy reservation lookup unavailable',array('status'=>503));
  }
  $existing=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$intent));
  if($existing!==null){
   $prior=OAI_Creation_Intent::decode_stored($existing);
   if(OAI_Creation_Intent::classify($prior,$payload_fingerprint)==='conflict')
    return new WP_Error('oai_workspace_intent_conflict','Workspace creation key reused with changed payload',array('status'=>409));
   return new WP_Error('oai_workspace_creation_pending','Workspace creation requires reconciliation',array('status'=>409));
  }
  if($wpdb->last_error!=='')return new WP_Error('oai_workspace_storage','Workspace reservation unavailable',array('status'=>503));
  $root=self::ensure_root(); if(!$root)return new WP_Error('oai_workspace_root','Could not create workspace root',array('status'=>500));
  $id=self::id();
  $claim=OAI_Creation_Intent::record($payload_fingerprint,array('id'=>$id,'actor'=>$actor,'state'=>'reserved','created_at'=>time()));
  $admission=OAI_DB::insert_creation_claim($intent,$claim);
  if(is_wp_error($admission))return $admission;
  if($admission!==true)
   return new WP_Error('oai_workspace_creation_pending','Workspace creation intent already reserved; verify its files before retry',array('status'=>409));
  $base=$root.'/'.$id;
  if(!wp_mkdir_p($base))return new WP_Error('oai_workspace_dir','Could not initialize workspace directory',array('status'=>500));
  $theme=array('stylesheet'=>get_stylesheet(),'template'=>get_template(),'name'=>wp_get_theme()->get('Name'),'version'=>wp_get_theme()->get('Version'));
  $meta=array('id'=>$id,'created_at'=>gmdate('c'),'active'=>true,'theme'=>$theme,'clone_theme'=>(bool)$clone_theme);
  $theme_dir=$base.'/theme';if(!wp_mkdir_p($theme_dir)){self::remove_tree($base);return new WP_Error('oai_workspace_dir','Could not initialize the isolated theme directory',array('status'=>500));}
  if($clone_theme){
   $source=trailingslashit(get_stylesheet_directory());
   $ok=self::copy_tree($source,$theme_dir);
   if(is_wp_error($ok)){ self::remove_tree($base); return $ok; }
   $meta['theme_path']=$theme_dir;
  }
  $encoded=wp_json_encode($meta,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(!is_string($encoded)||file_put_contents($base.'/workspace.json',$encoded,LOCK_EX)!==strlen($encoded))
   return new WP_Error('oai_workspace_metadata','Workspace metadata could not be persisted; creation held for reconciliation',array('status'=>503));
  if(!update_option('oai_active_workspace',$id,false) && get_option('oai_active_workspace')!==$id)
   return new WP_Error('oai_workspace_activation','Workspace persisted but activation outcome requires reconciliation',array('status'=>503));
  return $meta;
 }
 private static function copy_tree($src,$dst){
  if(!is_dir($src))return new WP_Error('oai_workspace_source','Theme source directory not found',array('status'=>404));
  if(!wp_mkdir_p($dst))return new WP_Error('oai_workspace_dir','Could not create workspace directory',array('status'=>500));
  $fs= self::fs();
  if($fs){
   foreach(self::tree($src) as $file){
    $rel=ltrim(str_replace('\\','/',substr($file,strlen(rtrim($src,'/\\')))),'/');
    if(is_link($file)||OAI_Security::has_executable_extension($rel)||preg_match('#(^|/)\\.[^/]+#',$rel))continue;
    $source_real=realpath($file);$source_root=realpath($src);
    if(!$source_real||!$source_root||strpos($source_real,trailingslashit($source_root))!==0)continue;
    $target=trailingslashit($dst).$rel; $dir=dirname($target); if(!is_dir($dir)){ if(!wp_mkdir_p($dir)) return new WP_Error('oai_workspace_dir','Could not create workspace directory',array('status'=>500,'file'=>$rel)); }
    $data=$fs->get_contents($file); if($data===false)return new WP_Error('oai_workspace_read','Could not read theme file',array('status'=>500,'file'=>$rel));
    if(!$fs->put_contents($target,$data,FS_CHMOD_FILE))return new WP_Error('oai_workspace_write','Could not copy theme file',array('status'=>500,'file'=>$rel));
   }
   return true;
  }
  return new WP_Error('oai_workspace_fs','WordPress Filesystem could not initialize',array('status'=>500));
 }
 private static function remove_tree($dir){
  if(!is_dir($dir))return;
  $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
  foreach($it as $f){ if($f->isDir()) @rmdir($f->getPathname()); else @unlink($f->getPathname()); }
  @rmdir($dir);
 }
 private static function tree($dir){
  $out=array(); $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
  foreach($it as $f)if($f->isFile())$out[]=$f->getPathname();
  return $out;
 }
 private static function fs(){
  global $wp_filesystem;
  if(!empty($wp_filesystem))return $wp_filesystem;
  if(!function_exists('WP_Filesystem'))require_once ABSPATH.'wp-admin/includes/file.php';
  if(!WP_Filesystem())return false;
  return $wp_filesystem;
 }
 public static function get($id=''){
  $id=$id?:get_option('oai_active_workspace',''); if(!$id)return null;
  if(!is_string($id)||!preg_match('/^ws-[A-Za-z0-9_-]+$/D',$id))return null;
  $base=self::root().'/'.$id;
  $file=$base.'/workspace.json';
  if(is_link(self::root())||is_link($base)||is_link($file))return null;
  if(!is_file($file))return null; $x=json_decode((string)file_get_contents($file),true); return is_array($x)?$x:null;
 }
 private static function base($id=''){
  $w=self::get($id); if(!$w||empty($w['id'])||!is_string($w['id'])||!preg_match('/^ws-[A-Za-z0-9_-]+$/D',$w['id'])||$w['id']!==($id?:get_option('oai_active_workspace','')))return new WP_Error('oai_workspace','Workspace not found',array('status'=>404));
  return self::root().'/'.$w['id'];
 }
 public static function files($id='',$path=''){
  $base=self::base($id); if(is_wp_error($base))return $base; $root=$base.'/theme';
  $path=ltrim(str_replace('\\','/',(string)$path),'/');
  if(strpos($path,'..')!==false)return new WP_Error('oai_path_denied','Invalid workspace path',array('status'=>403));
  if(is_link(self::root())||is_link($base)||is_link($root)||($path!==''&&!self::safe_relative($base,$path)))return new WP_Error('oai_path_denied','Unsafe workspace read path',array('status'=>403));
  $target=$root.($path!==''?'/'.$path:''); $real=realpath($target); $root_real=realpath($root);
  if(!$root_real)return new WP_Error('oai_path_denied','Workspace root unavailable',array('status'=>403));
  if($real===false){
   $parent=realpath(dirname($target));
   if(!$parent || ($parent!==$root_real && strpos($parent,trailingslashit($root_real))!==0))return new WP_Error('oai_path_denied','Workspace path denied',array('status'=>403));
   return new WP_Error('oai_not_file','Workspace file not found',array('status'=>404));
  }
  if($real!==$root_real && strpos($real,trailingslashit($root_real))!==0)return new WP_Error('oai_path_denied','Workspace path denied',array('status'=>403));
  if(is_file($real))return array('workspace'=>self::get($id),'path'=>$path,'type'=>'file','bytes'=>filesize($real),'sha256'=>hash_file('sha256',$real));
  $items=array(); foreach(scandir($real) as $name){if($name==='.'||$name==='..'||$name[0]==='.')continue;$f=$real.'/'.$name;if(is_link($f))continue;$items[]=array('name'=>$name,'type'=>is_dir($f)?'dir':'file','bytes'=>is_file($f)?filesize($f):null,'sha256'=>is_file($f)?hash_file('sha256',$f):null);}
  return array('workspace'=>self::get($id),'path'=>$path,'type'=>'dir','items'=>$items);
 }
 public static function read($id,$path){
  $x=self::files($id,$path); if(is_wp_error($x))return $x; if(($x['type']??'')!=='file')return new WP_Error('oai_not_file','Workspace path is not a file',array('status'=>400));
  $base=self::base($id); $file=$base.'/theme/'.ltrim(str_replace('\\','/',(string)$path),'/'); $fs=self::fs(); $content=$fs?$fs->get_contents($file):@file_get_contents($file); if($content===false)return new WP_Error('oai_read','Could not read workspace file',array('status'=>500));
  return array('workspace'=>$id,'path'=>$path,'bytes'=>strlen($content),'sha256'=>hash('sha256',$content),'content'=>$content);
 }
 private static function safe_relative($base,$path){
  if(is_link(self::root())||is_link($base)||is_link($base.'/theme'))return false;
  $current=$base.'/theme';
  foreach(explode('/',$path) as $part){
   if($part===''||$part[0]==='.'||strpos($part,chr(0))!==false)return false;
   $current.='/'.$part;
   if(is_link($current))return false;
  }
  return true;
 }
 public static function write($id,$path,$content){
  $base=self::base($id); if(is_wp_error($base))return $base; $path=ltrim(str_replace('\\','/',(string)$path),'/');
  if($path===''||strpos($path,'..')!==false||preg_match('#(^|/)\.\.?(/|$)#',$path))return new WP_Error('oai_path_denied','Invalid workspace path',array('status'=>403));
  if(!self::safe_relative($base,$path))return new WP_Error('oai_path_denied','Unsafe workspace path',array('status'=>403));
  $file=$base.'/theme/'.$path; $root=realpath($base.'/theme'); $parent=realpath(dirname($file)); if($parent===false){$parent=dirname($file);wp_mkdir_p($parent);$parent=realpath($parent);} if(!$root||($parent!==$root && strpos($parent,trailingslashit($root))!==0))return new WP_Error('oai_path_denied','Workspace path denied',array('status'=>403));
  $fs=self::fs(); $old_exists=is_file($file); $old=$old_exists?($fs?$fs->get_contents($file):@file_get_contents($file)):''; if($old===false)$old='';
  $guard=OAI_Security::php_guard($file,$content); if(empty($guard['ok']))return new WP_Error('oai_php_guard','PHP safety check failed',$guard);
  if($fs){if(!$fs->put_contents($file,$content,FS_CHMOD_FILE))return new WP_Error('oai_write','Workspace write failed',array('status'=>500));}else return new WP_Error('oai_workspace_fs','WordPress Filesystem unavailable',array('status'=>500));
  return array('before_exists'=>$old_exists,'before'=>$old,'after'=>$content,'before_sha256'=>hash('sha256',$old),'after_sha256'=>hash('sha256',$content),'path'=>$path,'bytes'=>strlen($content));
 }
 public static function restore($id,$path,$exists,$content=''){
  $base=self::base($id); if(is_wp_error($base))return $base;
  $path=ltrim(str_replace('\\','/',(string)$path),'/');
  if($path===''||strpos($path,'..')!==false||preg_match('#(^|/)\.\.?(/|$)#',$path))return new WP_Error('oai_path_denied','Invalid workspace path',array('status'=>403));
  if(!self::safe_relative($base,$path)||($exists&&!OAI_Security::php_guard($path,(string)$content)['ok']))return new WP_Error('oai_path_denied','Unsafe workspace restore',array('status'=>403));
  $root=realpath($base.'/theme'); $file=$base.'/theme/'.$path; $parent=realpath(dirname($file));
  if(!$root||!$parent||($parent!==$root && strpos($parent,trailingslashit($root))!==0))return new WP_Error('oai_path_denied','Workspace path denied',array('status'=>403));
  $fs=self::fs(); if(!$fs)return new WP_Error('oai_workspace_fs','WordPress Filesystem unavailable',array('status'=>500));
  if($exists){if(!$fs->put_contents($file,(string)$content,FS_CHMOD_FILE))return new WP_Error('oai_write','Workspace restore failed',array('status'=>500));}
  elseif(is_file($file) && !$fs->delete($file,false,'f'))return new WP_Error('oai_write','Workspace restore delete failed',array('status'=>500));
  return true;
 }

 public static function surfaces($id=''){
  $w=self::get($id); $theme=$w['theme']??array();
  return array('workspace'=>$w,'surfaces'=>array(
   array('id'=>'theme.files','kind'=>'theme','scope'=>'workspace','editable'=>true,'description'=>'Draft theme files'),
   array('id'=>'theme.tokens','kind'=>'theme','editable'=>true,'description'=>'theme.css @theme design tokens'),
   array('id'=>'page.title','kind'=>'page','editable'=>true,'description'=>'WordPress page title'),
   array('id'=>'page.content','kind'=>'page','editable'=>true,'description'=>'WordPress page content'),
   array('id'=>'page.hero_heading','kind'=>'page_meta','editable'=>true,'description'=>'Starter-theme hero heading'),
   array('id'=>'page.hero_subheading','kind'=>'page_meta','editable'=>true,'description'=>'Starter-theme hero subheading'),
   array('id'=>'elementor.widget','kind'=>'elementor','editable'=>true,'description'=>'Elementor widget settings/content'),
   array('id'=>'woocommerce.product','kind'=>'woocommerce','editable'=>true,'description'=>'WooCommerce product fields'),
   array('id'=>'gutenberg.blocks','kind'=>'gutenberg','editable'=>true,'description'=>'Parsed Gutenberg block tree'),
   array('id'=>'menu.primary','kind'=>'menu','editable'=>true,'description'=>'Primary navigation menu'),
   array('id'=>'site.options','kind'=>'option','editable'=>true,'description'=>'Approved site options')
  ));
 }
}

