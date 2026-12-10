#!/usr/bin/env node
// Test real Chromium navigation against actual Surface.php, with WordPress/session/back-channel fixtures.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const net = require('node:net');
const { spawn } = require('node:child_process');
const { chromium } = require('playwright');
const here = __dirname;
const baseline = process.argv.includes('--baseline');
const php = process.env.WPAI_TEST_PHP || 'php';
let checks = 0;
const verify = (ok, message) => { assert(ok, message); checks++; };
async function freePort(exclude = null) {
  for (let attempt=0;attempt<20;attempt++) {
    const server = net.createServer();
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const port = server.address().port;
    await new Promise(resolve => server.close(resolve));
    if (port!==exclude) return port;
    await new Promise(resolve=>setTimeout(resolve,25));
  }
  throw new Error('Could not allocate two distinct local PHP fixture ports');
}
async function ready(url, matches) {
  for (let i=0;i<100;i++) {
    try {
      const response=await fetch(url);
      const body=await response.text();
      if(response.ok && matches(response,body)) return;
    } catch {}
    await new Promise(resolve=>setTimeout(resolve,30));
  }
  throw new Error('PHP fixture did not start or answered from the wrong origin');
}
(async () => {
  const centralPort = await freePort();
  const nativePort = await freePort(centralPort);
  const central = 'http://127.0.0.1:' + centralPort;
  const native = 'http://127.0.0.1:' + nativePort;
  const env = { ...process.env, WPAI_BROWSER_NATIVE_ORIGIN:native, WPAI_BROWSER_CENTRAL_ORIGIN:central };
  if (baseline) {
    assert(process.env.WPAI_BASELINE_SURFACE, 'Provide exact previous release Surface.php');
    env.WPAI_SURFACE_SOURCE = path.resolve(process.env.WPAI_BASELINE_SURFACE);
  } else delete env.WPAI_SURFACE_SOURCE;
  const servers = [
    spawn(php, ['-n','-S','127.0.0.1:'+centralPort,path.join(here,'frontend-session-router.php')], {env,stdio:'ignore'}),
    spawn(php, ['-n','-S','127.0.0.1:'+nativePort,path.join(here,'browser-native-router.php')], {env,stdio:'ignore'})
  ];
  let browser;
  try {
    await Promise.all([
      ready(central+'/fixture-cookies',(response)=>String(response.headers.get('content-type')||'').includes('application/json')),
      ready(native+'/fixture-site-consent',(_response,body)=>body.includes('Подключить этот сайт?'))
    ]);
    console.log('[browser-navigation] checkpoint: both isolated PHP origins ready');
    browser = await chromium.launch({headless:true,args:['--no-sandbox']});
    console.log('[browser-navigation] checkpoint: Chromium launched');
    const context = await browser.newContext();
    await context.addCookies([{name:'wordpress_logged_in_fixture',value:'validated-session',url:central,httpOnly:true,sameSite:'Lax'}]);
    const page = await context.newPage();
    let violations = [];
    const oauthTrace = [];
    page.on('console',message=>{ if(message.text().includes('form-action')) violations.push(message.text()); });
    await page.addInitScript(()=>{
      addEventListener('securitypolicyviolation',event=>{
        const item={event:'securitypolicyviolation',blockedURI:event.blockedURI,effectiveDirective:event.effectiveDirective,violatedDirective:event.violatedDirective,sourceFile:event.sourceFile,lineNumber:event.lineNumber,columnNumber:event.columnNumber,disposition:event.disposition,documentURI:event.documentURI,originalPolicy:event.originalPolicy};
        window.__wpaiCspViolations=window.__wpaiCspViolations||[];
        window.__wpaiCspViolations.push(item);
      });
    });
    // Control experiment: determine whether Chromium itself rejects a minimal
    // same-origin POST under form-action 'self' in this exact local HTTP setup.
    const controlPage=await context.newPage();
    const controlTrace=[];
    controlPage.on('request',request=>{if(request.url()===central+'/fixture-csp-form'||request.url()===central+'/wpai-cloud/oauth/authorize')controlTrace.push({event:'request',url:request.url(),method:request.method(),headers:request.headers()});});
    controlPage.on('requestfailed',request=>{if(request.url().startsWith(central+'/fixture-csp-form')||request.url().startsWith(central+'/wpai-cloud/oauth/authorize'))controlTrace.push({event:'requestfailed',url:request.url(),method:request.method(),failure:request.failure()?.errorText});});
    controlPage.on('console',message=>controlTrace.push({event:'console',type:message.type(),text:message.text()}));
    controlPage.on('pageerror',error=>controlTrace.push({event:'pageerror',message:error.message}));
    await controlPage.addInitScript(()=>addEventListener('securitypolicyviolation',event=>{window.__controlCsp=window.__controlCsp||[];window.__controlCsp.push({blockedURI:event.blockedURI,effectiveDirective:event.effectiveDirective,originalPolicy:event.originalPolicy});}));
    await controlPage.goto(central+'/fixture-csp-form');
    const controlResponsePromise=controlPage.waitForResponse(response=>response.url().startsWith(central+'/wpai-cloud/oauth/authorize?fixture_csp_control=1')&&response.request().method()==='POST',{timeout:5000});
    await controlPage.getByRole('button',{name:'Разрешить выбранные сайты',exact:true}).click({noWaitAfter:true});
    let controlResponse=null,controlResult=null;
    try {controlResponse=await controlResponsePromise;controlResult=await controlResponse.json();}
    catch(error) {
      const controlState=await controlPage.evaluate(()=>({url:location.href,origin:location.origin,windowOrigin:window.origin,domain:document.domain,frameElement:Boolean(window.frameElement),referrer:document.referrer,form:document.querySelector('form')?.outerHTML,csp:document.querySelector('meta[http-equiv="Content-Security-Policy"]')?.content||null,cspViolations:window.__controlCsp||[]}));
      console.error('Same-origin CSP control failure:',JSON.stringify({message:error.message,state:controlState,trace:controlTrace},null,2));
      throw error;
    }
    verify(controlResponse.status()===200,'Same-origin CSP form control failed');
    verify(controlResult.method==='POST','Same-origin CSP form did not POST');
    console.log('Same-origin CSP control:',JSON.stringify({result:controlResult,trace:controlTrace}));
    await controlPage.close();
    console.log('[browser-navigation] checkpoint: same-origin CSP control passed');

    // Same-path control: serve a minimal consent-like document from the exact
    // OAuth route and POST back to that same route under the identical policy.
    const samePathControl=await context.newPage();
    const samePathTrace=[];
    samePathControl.on('request',request=>{if(request.method()==='POST')samePathTrace.push({event:'request',url:request.url(),method:request.method(),headers:request.headers()});});
    samePathControl.on('requestfailed',request=>samePathTrace.push({event:'requestfailed',url:request.url(),method:request.method(),failure:request.failure()?.errorText}));
    samePathControl.on('console',message=>samePathTrace.push({event:'console',type:message.type(),text:message.text()}));
    await samePathControl.setExtraHTTPHeaders({'x-wpai-csp-control':'1'});
    await samePathControl.goto(central+'/wpai-cloud/oauth/authorize');
    const samePathResponsePromise=samePathControl.waitForResponse(response=>response.url().startsWith(central+'/wpai-cloud/oauth/authorize?')&&response.request().method()==='POST',{timeout:5000});
    await samePathControl.getByRole('button',{name:'Разрешить выбранные сайты',exact:true}).click({noWaitAfter:true});
    const samePathResponse=await samePathResponsePromise;
    const samePathResult=await samePathResponse.json();
    verify(samePathResponse.status()===200,'Same-path CSP control failed');
    verify(samePathResult.method==='POST','Same-path CSP control did not POST');
    console.log('Same-path OAuth CSP control:',JSON.stringify({result:samePathResult,trace:samePathTrace}));
    await samePathControl.close();
    console.log('[browser-navigation] checkpoint: same-path OAuth CSP control passed');
    page.on('requestfailed',request=>{ if(request.url().startsWith(native+'/') || request.url().startsWith(central+'/wpai-cloud/oauth/')) oauthTrace.push({event:'requestfailed',url:request.url(),method:request.method(),error:request.failure()?.errorText}); });
    page.on('request',request=>{ if(request.url()===central+'/wpai-cloud/oauth/authorize' && request.method()==='POST') oauthTrace.push({event:'oauth-post-request',url:request.url(),method:request.method(),headers:request.headers()}); });
    page.on('response',response=>{
      if(response.url().startsWith(native+'/') || response.url()===central+'/wpai-cloud/oauth/authorize') {
        const headers=response.headers();
        oauthTrace.push({event:'response',url:response.url(),status:response.status(),location:headers['location']||null,csp:headers['content-security-policy']||null,origin:headers['access-control-allow-origin']||null});
      }
    });
    const response = await page.goto(central+'/wpai-cloud/connect');
    const portalMarkup=await page.content();
    verify(portalMarkup.includes('Подключить автоматически'),'Cloud portal must expose browser pairing as the only site connection path');
    verify(!portalMarkup.includes('Подключить существующим MCP-токеном')&&!portalMarkup.includes('name="site_token"'),'Legacy local MCP-token connection fallback must be absent');
    verify(!portalMarkup.includes('В тестовом режиме доступно'),'Customer portal must not advertise beta-only site admission');
    const connectCsp=response.headers()['content-security-policy'];
    verify(connectCsp.includes("form-action 'self'"), 'Strict form-action policy missing');
    verify(!connectCsp.includes('form-action https:'), 'Policy widened to every HTTPS origin');
    verify(!connectCsp.includes('*'), 'Wildcard source is forbidden in form-action policy');
    await page.locator('input[name=home]').first().fill('https://wpaiadmin.ru');
    await page.getByRole('button',{name:'Подключить автоматически',exact:true}).click({noWaitAfter:true});
    await page.waitForURL(central+'/fixture-site-consent?state=*', {timeout:5000});
    verify((await page.content()).includes('same-origin-consent-reached'), 'Same-origin pairing failed');
    console.log('[browser-navigation] checkpoint: same-origin pairing passed');

    await page.goto(central+'/wpai-cloud/connect');
    await page.locator('input[name=home]').first().fill('https://okean.market');
    await page.getByRole('button',{name:'Подключить автоматически',exact:true}).click({noWaitAfter:true});
    if (baseline) {
      await page.waitForTimeout(700);
      verify(page.url().startsWith(central+'/wpai-cloud/connect'), 'Baseline must block cross-origin form redirect');
      verify(violations.length>0, 'Baseline did not produce CSP form-action violation');
    } else {
      await page.waitForURL(native+'/fixture-site-consent?state=*',{timeout:5000});
      verify((await page.content()).includes('Подключить этот сайт?'), 'Second-site consent not reached');
      verify(violations.length===0, 'Candidate still violates CSP');
      await page.getByRole('button',{name:'Подключить сайт',exact:true}).click({noWaitAfter:true});
      await page.waitForURL(central+'/wpai-cloud/connect?connected=1',{timeout:5000});
      verify((await page.content()).includes('second-site'), 'Second site not shown after callback');
      verify((await page.content()).includes('Подключено сайтов: <strong>2 из '), 'Multi-site account count or tariff site limit wrong');
      verify((await page.content()).includes('Осталось: 1992'), 'Shared account balance missing');
      const dashboard = await page.content();
      verify(dashboard.includes('История действий'), 'Account action history section missing');
      verify(dashboard.includes('wp_get_site') && dashboard.includes('elementor_create_draft'), 'Safe ledger action rows missing');
      verify(dashboard.includes('Требует сверки') && dashboard.includes('в обработке: 1'), 'Uncertain ledger state/reservation missing');
      verify(!dashboard.includes('fixture-private-request-key') && !dashboard.includes('fixture-private-uncertain-key'), 'Private ledger request key leaked into account dashboard');
      await page.locator('input[name=home]').first().fill('https://okean.market');
      await Promise.all([
        page.waitForNavigation({waitUntil:'load'}),
        page.getByRole('button',{name:'Проверить связь',exact:true}).click({noWaitAfter:true})
      ]);
      verify((await page.content()).includes('Связь с сайтом подтверждена'), 'Preflight result missing');
      verify(page.url().startsWith(central+'/wpai-cloud/connect'), 'Preflight navigated to remote site');
      console.log('[browser-navigation] checkpoint: cross-origin pairing and preflight passed');
    }
    await context.addCookies([
      {name:'fixture_connected',value:'1',url:central,httpOnly:true,sameSite:'Lax'},
      {name:'fixture_oauth',value:'ready',url:central,httpOnly:true,sameSite:'Lax'}
    ]);
    // Fresh top-level tab control: distinguish a policy/document-context issue
    // from a defect caused by the preceding cross-origin pairing navigation.
    const freshOAuthPage = await context.newPage();
    const freshOAuthViolations = [];
    freshOAuthPage.on('console',message=>{if(message.text().includes('form-action'))freshOAuthViolations.push(message.text());});
    await freshOAuthPage.addInitScript(()=>addEventListener('securitypolicyviolation',event=>{
      window.__freshOAuthCsp=window.__freshOAuthCsp||[];
      window.__freshOAuthCsp.push({blockedURI:event.blockedURI,effectiveDirective:event.effectiveDirective,originalPolicy:event.originalPolicy});
    }));
    const freshTrace=[];
    freshOAuthPage.on('request',request=>{if(request.method()==='POST')freshTrace.push({event:'request',url:request.url(),method:request.method(),headers:request.headers()});});
    freshOAuthPage.on('requestfailed',request=>freshTrace.push({event:'requestfailed',url:request.url(),method:request.method(),failure:request.failure()?.errorText}));
    freshOAuthPage.on('console',message=>freshTrace.push({event:'console',type:message.type(),text:message.text()}));
    freshOAuthPage.on('pageerror',error=>freshTrace.push({event:'pageerror',message:error.message}));
    const freshDocumentResponse=await freshOAuthPage.goto(central+'/wpai-cloud/oauth/authorize');
    const freshResponseHeaders=await freshDocumentResponse.headersArray();
    const freshDocumentOrigin=await freshOAuthPage.evaluate(()=>location.origin);
    for (const field of await freshOAuthPage.locator('input[name="sites[]"]').all()) await field.check();
    const freshCallbackPromise=freshOAuthPage.waitForResponse(response=>response.url().startsWith(native+'/oauth-client/callback?'),{timeout:10000});
    await freshOAuthPage.getByRole('button',{name:'Разрешить выбранные сайты',exact:true}).click({noWaitAfter:true});
    let freshCallback;
    try { freshCallback=await freshCallbackPromise; }
    catch(error) {
      const freshState=await freshOAuthPage.evaluate(()=>({
        url:location.href,origin:location.origin,windowOrigin:window.origin,domain:document.domain,
        ancestorOrigins:Array.from(location.ancestorOrigins||[]),frameElement:Boolean(window.frameElement),
        referrer:document.referrer,isSecureContext:window.isSecureContext,documentURL:document.URL,
        form:document.querySelector('form')?.outerHTML,
        formActionAttribute:document.querySelector('form')?.getAttribute('action'),
        formAction:document.querySelector('form')?.action,formTarget:document.querySelector('form')?.target,
        cspViolations:window.__freshOAuthCsp||[]
      }));
      console.error('Fresh-tab OAuth CSP failure:',JSON.stringify({
        message:error.message,state:freshState,headers:freshResponseHeaders,trace:freshTrace
      },null,2));
      throw error;
    }
    verify(freshCallback.status()===200,'Fresh-tab OAuth callback did not return HTTP 200');
    verify(freshOAuthViolations.length===0,'Fresh-tab OAuth consent triggered CSP violation');
    console.log('Fresh-tab OAuth control:',JSON.stringify({
      callbackStatus:freshCallback.status(),
      cspViolations:freshOAuthViolations,
      originBeforeConsent:freshDocumentOrigin
    }));
    // Keep the callback tab alive until browser.close() in finally. Closing a
    // Chromium page immediately after a cross-origin form redirect can hang the
    // browser protocol even after the callback response has arrived.
    console.log('[browser-navigation] checkpoint: fresh-tab OAuth consent passed');

    violations = [];
    await page.goto(central+'/wpai-cloud/oauth/authorize');
    for (const field of await page.locator('input[name="sites[]"]').all()) await field.check();
    if (baseline) {
      await page.getByRole('button',{name:'Разрешить выбранные сайты',exact:true}).click({noWaitAfter:true});
      await page.waitForTimeout(700);
      verify(page.url().startsWith(central+'/wpai-cloud/oauth/authorize'), 'Baseline OAuth callback must be blocked');
      verify(violations.length>0, 'Baseline OAuth redirect did not trigger CSP');
    } else {
      const callbackResponsePromise = page.waitForResponse(response => response.url().startsWith(native+'/oauth-client/callback?'), {timeout:10000});
      await page.getByRole('button',{name:'Разрешить выбранные сайты',exact:true}).click({noWaitAfter:true});
      let callbackResponse;
      try {
        callbackResponse = await callbackResponsePromise;
      } catch (error) {
        const centralState = {
          url:page.url(),
          origin:await page.evaluate(()=>location.origin),
          windowOrigin:await page.evaluate(()=>window.origin),
          domain:await page.evaluate(()=>document.domain),
          ancestorOrigins:await page.evaluate(()=>Array.from(location.ancestorOrigins||[])),
          frameElement:await page.evaluate(()=>Boolean(window.frameElement)),
          referrer:await page.evaluate(()=>document.referrer),
          title:await page.title(),
          csp:await page.evaluate(()=>document.querySelector('meta[http-equiv="Content-Security-Policy"]')?.content||null),
          form:await page.locator('form').first().evaluate(form=>({action:form.action,method:form.method,base:document.baseURI})),
          body:(await page.locator('body').innerText()).slice(0,2000),
          cspViolations:await page.evaluate(()=>window.__wpaiCspViolations||[])
        };
        console.error('OAuth browser trace:',JSON.stringify({centralState,oauthTrace,violations},null,2));
        throw error;
      }
      verify(callbackResponse.status()===200, 'OAuth callback did not return HTTP 200');
      const callback = JSON.parse(await callbackResponse.text());
      verify(callback.query.code==='c'.repeat(43), 'OAuth code lost');
      verify(callback.query.state==='state+and&value', 'OAuth state encoding changed');
      verify(callback.query.existing==='one', 'Registered callback query lost');
      verify(callback.method==='GET', 'Form POST leaked across origins');
      verify(callback.referer===null, 'Referrer exposed callback data');
      verify(violations.length===0, 'OAuth still blocked by CSP');
      await page.goto(central+'/wpai-cloud/oauth/authorize');
      const deniedResponsePromise = page.waitForResponse(response => response.url().startsWith(native+'/oauth-client/callback?'), {timeout:5000});
      await page.getByRole('button',{name:'Отказать',exact:true}).click({noWaitAfter:true});
      const deniedResponse = await deniedResponsePromise;
      verify(deniedResponse.status()===200, 'OAuth denial callback did not return HTTP 200');
      const denied = JSON.parse(await deniedResponse.text());
      verify(denied.query.error==='access_denied'&&!denied.query.code, 'Deny flow widened consent');
      const rejected = await context.request.post(central+'/wpai-cloud/connect',{form:{home:'https://okean.market',connect_mode:'automatic',wpai_nonce:'invalid'}});
      verify(rejected.status()===403&&!(await rejected.text()).includes('http-equiv="refresh"'), 'Invalid nonce reached navigation');
      console.log('[browser-navigation] checkpoint: OAuth allow and deny flows passed');
    }
    console.log('PASS '+checks+' Chromium '+(baseline?'exact 0.3.5 baseline failure reproduction':'two-origin pairing/OAuth and shared-account checks'));
    console.log('[browser-navigation] checkpoint: browser scenarios complete');
  } finally {
    if (browser) { await browser.close(); console.log('[browser-navigation] checkpoint: Chromium closed'); }
    for (const server of servers) { if(server.exitCode===null) server.kill('SIGKILL'); }
    console.log('[browser-navigation] checkpoint: PHP fixture servers terminated');
  }
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
