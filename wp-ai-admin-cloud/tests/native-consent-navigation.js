#!/usr/bin/env node
// Cloud-owned connect initiation; Native proves the authenticated WP admin session and returns a one-use code.
const assert=require('node:assert/strict'),net=require('node:net'),path=require('node:path'),fs=require('node:fs'),os=require('node:os');
const {spawn}=require('node:child_process'),{chromium}=require('playwright');
let checks=0,refererMode='cloud';
function verify(ok,message){assert(ok,message);checks++;}
async function port(){const s=net.createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
(async()=>{
 const p=await port(),origin='http://localhost:'+p,tmp=fs.mkdtempSync(path.join(os.tmpdir(),'wpai-native-cloud-connect-')),store=path.join(tmp,'options.json');
 const env={...process.env,WPAI_NATIVE_FIXTURE_ORIGIN:origin,WPAI_NATIVE_FIXTURE_STORE:store};
 const server=spawn(process.env.WPAI_TEST_PHP||'php',['-n','-S','127.0.0.1:'+p,path.join(__dirname,'native-consent-router.php')],{env,stdio:'ignore'});let browser;
 try{
  let ready=false;for(let i=0;i<100;i++){try{await fetch('http://127.0.0.1:'+p+'/fixture-options');ready=true;break;}catch{await new Promise(r=>setTimeout(r,30));}}assert(ready,'PHP fixture failed');
  browser=await chromium.launch({headless:true,args:['--no-sandbox']});const context=await browser.newContext();let callbacks=[];
  await context.route('https://wpaiadmin.ru/**',async route=>{
   const req=route.request(),u=new URL(req.url());verify(u.pathname==='/wpai-cloud/pair/callback','Callback target changed');callbacks.push({query:Object.fromEntries(u.searchParams),method:req.method(),referer:req.headers().referer});
   await route.fulfill({status:200,contentType:'text/html',body:'<!doctype html><h1>Cloud callback reached</h1>'});
  });
  await context.route(origin+'/**',async route=>{
   const req=route.request(),u=new URL(req.url());
   if(u.pathname==='/wp-admin/admin-post.php'&&req.method()==='GET'){
    const headers={...req.headers()};delete headers.referer;
    if(refererMode==='cloud')headers.referer='https://wpaiadmin.ru/';
    else if(refererMode==='evil')headers.referer='https://attacker.example/';
    await route.continue({headers});
   }else await route.continue();
  });
  const page=await context.newPage(),url=origin+'/wp-admin/admin-post.php?action=oai_gateway_pair&state='+'s'.repeat(43);
  let response=await page.goto(url);await page.waitForURL('https://wpaiadmin.ru/wpai-cloud/pair/callback?*',{timeout:5000});
  verify(callbacks.length===1&&callbacks[0].method==='GET','Cloud callback not reached with GET');
  const cb=callbacks[0];verify(cb.query.state==='s'.repeat(43)&&/^[A-Za-z0-9_-]{43}$/.test(cb.query.code),'One-use code/state not returned');
  verify(!cb.query.token&&!cb.query.verifier&&!cb.referer,'Durable secret or referrer leaked to Cloud callback');
  const options=await (await fetch('http://127.0.0.1:'+p+'/fixture-options')).json();
  verify(options.codes===1&&options.credentials===0&&options.mcp_enabled===false&&options.browser_states===1,'Pairing must not create credentials or restore local MCP toggle');
  response=await page.goto(url);verify(response.status()===409,'Browser pairing state was reusable');
  refererMode='none';response=await page.goto(url.replace('s'.repeat(43),'a'.repeat(43)));verify(response.status()===403,'Missing Cloud referrer was accepted');
  refererMode='evil';response=await page.goto(url.replace('s'.repeat(43),'b'.repeat(43)));verify(response.status()===403,'Untrusted referrer was accepted');
  refererMode='cloud';
  for(const suffix of ['&fixture_reader=1','&fixture_logged_out=1','&fixture_http=1','&fixture_wrong_home=1']){
   response=await page.goto(url+suffix);verify(response.status()===(suffix.includes('wrong_home')?400:403),'Invalid permission/HTTPS/descriptor accepted');
  }
  response=await page.goto(origin+'/wp-admin/admin-post.php?action=oai_gateway_pair&state=invalid');verify(response.status()===400,'Invalid state accepted');
  const post=await context.request.post(origin+'/wp-admin/admin-post.php',{form:{action:'oai_gateway_pair',state:'s'.repeat(43)}});verify(post.status()===405,'Legacy local consent POST remains enabled');
  console.log('PASS '+checks+' Chromium Cloud-owned connect, origin-bound admin proof, one-use state and local consent removal checks');
 }finally{if(browser)await browser.close();server.kill();fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e.stack);process.exitCode=1;});
