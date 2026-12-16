<?php
if(getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||!in_array(wp_parse_url(home_url(),PHP_URL_HOST),['localhost','127.0.0.1'],true))throw new RuntimeException('Disposable localhost WordPress required');
wp_set_current_user(1);
$count=0;
$check=function($ok,$label)use(&$count){++$count;if(!$ok)throw new RuntimeException($label);};
$id=wp_insert_post(['post_type'=>'page','post_status'=>'draft','post_title'=>'Visual QA security fixture'],true);
$check(!is_wp_error($id)&&$id>0,'Fixture creation');
$probe='';
try{
 $start=OAI_Visual_QA::start($id);
 $check(!is_wp_error($start),'Probe creation');
 $probe=$start['probe_id'];
 parse_str(wp_parse_url($start['url'],PHP_URL_QUERY),$query);
 $req=new WP_REST_Request('POST','/okean-ai/v1/visual-qa/report/'.$probe);
 $req->set_param('probe',$probe);
 $req->set_param('token',$query['token']);
 $req->set_param('expires',$query['expires']);
 $req->set_header('Content-Type','application/json');
 $check(OAI_Visual_QA::signed_perm($req),'Valid signature');
 $req->set_param('token',str_repeat('0',64));
 $check(!OAI_Visual_QA::signed_perm($req),'Invalid signature rejected');
 $req->set_param('token',$query['token']);
 $data=['probe_id'=>$probe,'post_id'=>$id,'viewports'=>[]];
 foreach(OAI_Visual_QA::viewports() as $name=>$width){
  $v=['viewport'=>$name,'width'=>$width,'horizontal_overflow'=>false,'counts'=>[]];
  foreach(['clipped','small_targets','small_text','overlaps','offscreen'] as $k){$v[$k]=[];$v['counts'][$k]=0;}
  $data['viewports'][$name]=$v;
 }
 $submit=function($d)use($req){$req->set_body(wp_json_encode($d));return OAI_Visual_QA::report($req);};
 $ok=$submit($data);
 $check(!is_wp_error($ok)&&$ok['qa_status']==='PASS','Valid report');
 $saved=OAI_Visual_QA::result($probe);
 $check($saved['report']['measurement_trust']==='client_reported_unverified','Evidence trust label');
 foreach(['width','viewport','horizontal_overflow','counts','extra','missing','binding','size'] as $case){
  $bad=$data;
  switch($case){
   case 'width':$bad['viewports']['desktop']['width']=1;break;
   case 'viewport':$bad['viewports']['desktop']['viewport']='mobile';break;
   case 'horizontal_overflow':$bad['viewports']['desktop']['horizontal_overflow']='false';break;
   case 'counts':$bad['viewports']['desktop']['counts']['clipped']=1;break;
   case 'extra':$bad['viewports']['extra']=$bad['viewports']['desktop'];break;
   case 'missing':unset($bad['viewports']['mobile']);break;
   case 'binding':$bad['post_id']=$id+1;break;
   case 'size':$bad['padding']=str_repeat('x',200001);break;
  }
  $check(is_wp_error($submit($bad)),'Rejected malformed report: '.$case);
 }
 $check(OAI_Visual_QA::result($probe)['report']===$saved['report'],'Rejected reports did not overwrite evidence');
 // Signed preview authorization must remain scoped and time bounded.
 wp_set_current_user(0);
 try{
  $preview=new WP_REST_Request('GET','/okean-ai/v1/preview/123');
  $preview->set_param('id',123);
  $expiry=time()+120;
  $preview->set_param('expires',$expiry);
  $preview->set_param('preview_token',OAI_REST::preview_token(123,$expiry));
  $check(OAI_REST::preview_perm($preview),'Valid preview signature');
  $preview->set_param('id',124);
  $check(!OAI_REST::preview_perm($preview),'Preview ID binding');
  $preview->set_param('id',123);
  foreach([time()-10,time()+3600] as $invalid){
   $preview->set_param('expires',$invalid);
   $preview->set_param('preview_token',OAI_REST::preview_token(123,$invalid));
   $check(!OAI_REST::preview_perm($preview),'Preview lifetime boundary');
  }
  $preview->set_param('expires',$expiry);
  $preview->set_param('preview_token',str_repeat('z',64));
  $check(!OAI_REST::preview_perm($preview),'Malformed preview signature');
  $preview->set_param('preview_token','');
  $check(!OAI_REST::preview_perm($preview),'Unsigned preview denied');
 }finally{wp_set_current_user(1);}
 echo "PASS visual QA security: ".$count." checks\n";
}finally{
 if($probe!==''){delete_transient('oai_vqa_'.substr(hash('sha256',$probe),0,40));delete_transient('oai_vqar_'.substr(hash('sha256',$probe),0,40));}
 wp_delete_post($id,true);
}
