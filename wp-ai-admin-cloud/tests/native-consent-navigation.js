#!/usr/bin/env node
// Native pairing handler contract; Cloud browser-navigation separately proves real cross-origin navigation/referrer behavior.
const assert=require('node:assert/strict'),net=require('node:net'),path=require('node:path'),fs=require('node:fs'),os=require('node:os');
const {spawn}=require('node:child_process');
let checks=0;
function verify(ok,message){assert(ok,message);checks++;}
async function port(){const s=net.createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
(async()=>{
 const p=await port(),origin='http://127.0.0.1:'+p,tmp=fs.mkdtempSync(path.join(os.tmpdir(),'wpai-native-cloud-connect-')),store=path.join(tmp,'options.json');
 const cloudUrl='https://cloud-test.example';const env={...process.env,WPAI_NATIVE_FIXTURE_ORIGIN:origin,WPAI_NATIVE_FIXTURE_STORE:store,WPAI_NATIVE_TEST_CLOUD_URL:cloudUrl};
 const server=spawn(process.env.WPAI_TEST_PHP||'php',['-n','-S','127.0.0.1:'+p,path.join(__dirname,'native-consent-router.php')],{env,stdio:'ignore'});
 try{
  let ready=false;for(let i=0;i<100;i++){try{await fetch(origin+'/fixture-options');ready=true;break;}catch{await new Promise(r=>setTimeout(r,30));}}assert(ready,'PHP fixture failed');
  const url=origin+'/wp-admin/admin-post.php?action=oai_gateway_pair&state='+'s'.repeat(43)+'&fixture_referer=cloud';
  let response=await fetch(url,{redirect:'manual'});
  verify(response.status===303,'Native must return a one-use Cloud callback redirect: '+response.status+' '+await response.text());
  const location=response.headers.get('location');verify(typeof location==='string','Native callback Location header missing');
  const callback=new URL(location);verify(callback.origin===cloudUrl&&callback.pathname==='/wpai-cloud/pair/callback','Native callback destination is not the configured Cloud endpoint');
  verify(callback.searchParams.get('state')==='s'.repeat(43)&&/^[A-Za-z0-9_-]{43}$/.test(callback.searchParams.get('code')||''),'One-use code/state not returned');
  verify(response.headers.get('referrer-policy')==='no-referrer','Native callback must suppress referrer leakage');
  const options=await (await fetch(origin+'/fixture-options')).json();
  verify(options.codes===1&&options.credentials===0&&options.mcp_enabled===false&&options.browser_states===1,'Pairing must not create credentials or restore local MCP toggle');
  response=await fetch(url,{redirect:'manual'});verify(response.status===409,'Browser pairing state was reusable');
  response=await fetch(url.replace('s'.repeat(43),'a'.repeat(43)).replace('&fixture_referer=cloud',''),{redirect:'manual'});verify(response.status===403,'Missing Cloud referrer was accepted');
  response=await fetch(url.replace('s'.repeat(43),'b'.repeat(43)).replace('fixture_referer=cloud','fixture_referer=evil'),{redirect:'manual'});verify(response.status===403,'Untrusted referrer was accepted');
  for(const suffix of ['&fixture_reader=1','&fixture_logged_out=1','&fixture_http=1','&fixture_wrong_home=1']){
   response=await fetch(url+suffix,{redirect:'manual'});verify(response.status===(suffix.includes('wrong_home')?400:403),'Invalid permission/HTTPS/descriptor accepted: '+suffix);
  }
  response=await fetch(origin+'/wp-admin/admin-post.php?action=oai_gateway_pair&state=invalid',{redirect:'manual'});verify(response.status===400,'Invalid state accepted');
  response=await fetch(origin+'/wp-admin/admin-post.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'oai_gateway_pair',state:'s'.repeat(43)}),redirect:'manual'});verify(response.status===405,'Legacy local consent POST remains enabled');
  const badPort=await port(),badOrigin='http://127.0.0.1:'+badPort,badTmp=fs.mkdtempSync(path.join(os.tmpdir(),'wpai-native-bad-cloud-')),badStore=path.join(badTmp,'options.json');
  const badEnv={...env,WPAI_NATIVE_FIXTURE_ORIGIN:badOrigin,WPAI_NATIVE_FIXTURE_STORE:badStore,WPAI_NATIVE_TEST_CLOUD_URL:'http://cloud-test.example'};
  const badServer=spawn(process.env.WPAI_TEST_PHP||'php',['-n','-S','127.0.0.1:'+badPort,path.join(__dirname,'native-consent-router.php')],{env:badEnv,stdio:'ignore'});
  try {
   let badReady=false;for(let i=0;i<100;i++){try{await fetch(badOrigin+'/fixture-options');badReady=true;break;}catch{await new Promise(r=>setTimeout(r,30));}}
   assert(badReady,'Invalid-config PHP fixture failed');
   response=await fetch(badOrigin+'/wp-admin/admin-post.php?action=oai_gateway_pair&state='+'z'.repeat(43)+'&fixture_referer=cloud',{redirect:'manual'});
   verify(response.status===403,'Insecure Cloud gateway override must fail closed');
  } finally {badServer.kill();fs.rmSync(badTmp,{recursive:true,force:true});}
  console.log('PASS '+checks+' Native Cloud-origin proof, one-use state, configured callback, admin/HTTPS checks and local consent removal');
 }finally{server.kill();fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e.stack);process.exitCode=1;});
