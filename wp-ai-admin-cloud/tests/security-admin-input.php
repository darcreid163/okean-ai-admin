<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require dirname(__DIR__).'/src/Admin.php';
if(!function_exists('wp_unslash')){function wp_unslash($value){return stripslashes($value);}}
$method=new ReflectionMethod(\WPAICloudGateway\Admin::class,'submittedInteger');
$count=0;
$original=$_POST;
try{
 foreach([['activation_limit',1,50,1],['license_days',0,3650,0]] as [$name,$min,$max,$default]){
  foreach([''=>$default,(string)$min=>$min,(string)$max=>$max] as $raw=>$expected){
   $_POST=[$name=>(string)$raw];
   if($method->invoke(null,$name,$min,$max,$default)!==$expected)throw new RuntimeException('Valid integer rejected');
   ++$count;
  }
  $_POST=[];
  if($method->invoke(null,$name,$min,$max,$default)!==$default)throw new RuntimeException('Missing default');
  ++$count;
  foreach([[],true,1,1.5,'-1','1.5','1e2','1abc',' 1','+1','01',(string)($max+1),str_repeat('9',100),str_repeat('9',2049),"1\n"] as $bad){
   $_POST=[$name=>$bad];
   try{$method->invoke(null,$name,$min,$max,$default);}
   catch(\WPAICloudGateway\Fault $e){if($e->reason!=='invalid_form_input')throw $e;++$count;continue;}
   throw new RuntimeException('Invalid integer accepted');
  }
 }
 echo "PASS Cloud admin input: $count checks\n";
}finally{$_POST=$original;}
