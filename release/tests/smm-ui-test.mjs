import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import https from 'node:https';
import {execFileSync} from 'node:child_process';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {createRequire} from 'node:module';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const req=createRequire(import.meta.url);
const {chromium}=process.env.PLAYWRIGHT_MODULE?await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE)):req('playwright');
const chrome=(await import(pathToFileURL(process.env.SPARTICUZ_MODULE||req.resolve('@sparticuz/chromium')))).default;
const php=process.env.AIR_PHP_CLI||'php',cgi=process.env.AIR_PHP_CGI||'php-cgi';
const dir=fs.mkdtempSync(path.join(os.tmpdir(),'air-ui-fixture-')),privateDir=path.join(dir,'private'),publicDir=path.join(root,'public'),sessionDir=path.join(dir,'sessions');
fs.cpSync(path.join(root,'private'),privateDir,{recursive:true});fs.mkdirSync(sessionDir,{mode:0o700});
const key=path.join(dir,'tls.key'),cert=path.join(dir,'tls.crt');
execFileSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-keyout',key,'-out',cert,'-days','1','-subj','/CN=localhost'],{stdio:'ignore'});
const config=path.join(privateDir,'config.php'),db=path.join(privateDir,'fixture.sqlite');
let origin='',host='',browser;const actions=[],external=[];let checks=0;
const ok=(v,n)=>{if(!v)throw Error(n);console.log('PASS',n);checks++};
const server=https.createServer({key:fs.readFileSync(key),cert:fs.readFileSync(cert)},async(request,response)=>{
 try {
  if(request.headers.authorization!=='Basic '+Buffer.from('fixture:offline-only').toString('base64')){response.writeHead(401,{'WWW-Authenticate':'Basic realm="Offline fixture"'});response.end();return;}
  const u=new URL(request.url,origin);
  if(u.pathname==='/api.php'){
   const chunks=[];for await(const c of request)chunks.push(c);const body=Buffer.concat(chunks);try{actions.push(JSON.parse(body).action)}catch{}
   const env={PATH:process.env.PATH,HOME:process.env.HOME,REDIRECT_STATUS:'200',REQUEST_METHOD:request.method,SCRIPT_FILENAME:path.join(publicDir,'api.php'),SCRIPT_NAME:'/api.php',DOCUMENT_ROOT:publicDir,SERVER_PROTOCOL:'HTTP/1.1',SERVER_NAME:'localhost',SERVER_PORT:String(server.address().port),HTTPS:'on',HTTP_HOST:host,HTTP_ORIGIN:request.headers.origin||'',CONTENT_TYPE:request.headers['content-type']||'',CONTENT_LENGTH:String(body.length),REMOTE_ADDR:'127.0.0.1',AUTH_TYPE:'Basic',REMOTE_USER:'fixture',AIR_CONFIG:config};
   if(request.headers.cookie)env.HTTP_COOKIE=request.headers.cookie;
   if(request.headers['x-air-csrf'])env.HTTP_X_AIR_CSRF=request.headers['x-air-csrf'];
   const raw=execFileSync(cgi,['-d','session.save_path='+sessionDir],{input:body,env,timeout:15000}).toString();
   const split=raw.indexOf('\r\n\r\n');if(split<0)throw Error('CGI headers missing');const h=raw.slice(0,split).split('\r\n');let code=200;const headers={};
   for(const line of h){const at=line.indexOf(':');if(at<0)continue;const name=line.slice(0,at).toLowerCase(),val=line.slice(at+1).trim();if(name==='status')code=Number(val.split(' ')[0]);else if(name==='set-cookie'){headers[name]??=[];headers[name].push(val);}else if(!['connection','content-length','transfer-encoding'].includes(name))headers[name]=val;}
   response.writeHead(code,headers);response.end(raw.slice(split+4));return;
  }
  const allow={'/':'index.html','/index.html':'index.html','/admin.html':'admin.html','/air.css':'air.css','/air.js':'air.js','/admin-plus.js':'admin-plus.js','/concierge.js':'concierge.js','/favicon.png':'favicon.png','/favicon.svg':'favicon.svg'};
  const f=allow[u.pathname]||(/^\/admin(?:\/|$)/.test(u.pathname)?'admin.html':'index.html');
  const mime=f.endsWith('.js')?'application/javascript':f.endsWith('.css')?'text/css':f.endsWith('.png')?'image/png':f.endsWith('.svg')?'image/svg+xml':'text/html';response.writeHead(200,{'content-type':mime});response.end(fs.readFileSync(path.join(publicDir,f)));
 }catch(e){response.writeHead(500);response.end('Local fixture failed');console.error(e.message)}
});
try{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));host='127.0.0.1:'+server.address().port;origin='https://'+host;
 fs.writeFileSync(config,"<?php return json_decode("+JSON.stringify(JSON.stringify({mode:'sandbox',origin,db,mail_enabled:false,manual_payment_enabled:false,payment_instructions:'',policy_url:'',privacy_url:'',owner_approved:false}))+',true);');
 execFileSync(php,[path.join(privateDir,'install.php'),config]);
 execFileSync(php,['-r',`$c=require $argv[1]; $d=new PDO('sqlite:'.$c['db']);$d->exec('PRAGMA foreign_keys=ON');$q=$d->prepare("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES(?,?,?,'owner',CURRENT_TIMESTAMP)");$q->execute(['owner@example.test','Fictional owner',password_hash('fixture-owner-password',PASSWORD_DEFAULT)]);$d->exec("INSERT INTO requests(user_id,service_id,service_name,units,unit_price,total,brief,state,request_key) VALUES(1,1,'Fictional request',1,15000,15000,'Fictional content','submitted','fixture-request')");$q=$d->prepare("INSERT INTO provider_dispatch_jobs(request_id,actor_id,provider_key,nonce,provider_order_id,status,last_error) VALUES(1,1,?, 'fixture-nonce',?,'pending','private fixture error')");$q->execute(['<img src=x onerror=alert(1)>','<script>unsafe</script>']);`,config]);
 browser=await chromium.launch({executablePath:await chrome.executablePath(),headless:true,args:chrome.args.filter(x=>!x.includes('web-security')&&!x.includes('site-isolation')&&!x.includes('IsolateOrigins'))});
 const ctx=await browser.newContext({ignoreHTTPSErrors:true,httpCredentials:{username:'fixture',password:'offline-only'},viewport:{width:390,height:844}});
 await ctx.route('**/*',r=>{if(!r.request().url().startsWith(origin+'/')){external.push(r.request().url());return r.abort()}return r.continue()});
 const page=await ctx.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(origin+'/admin');await page.waitForURL('**/admin/login',{timeout:15000});
 await page.locator('#email').fill('owner@example.test');await page.locator('#password').fill('fixture-owner-password');await page.getByRole('button',{name:'Sign in',exact:true}).click();await page.waitForURL('**/admin',{timeout:15000});
 for(const width of [390,1366]){
  await page.setViewportSize({width,height:900});await page.goto(origin+'/admin/integrations');
  await page.getByText('SMM World · review only',{exact:true}).waitFor({timeout:15000});
  ok(await page.getByText('Disabled (offline)',{exact:true}).isVisible(),'Owner provider card disabled at '+width+'px');
  ok(await page.getByText('Fictional integration exercise',{exact:true}).isVisible(),'Original offline exercise retained at '+width+'px');
  ok(await page.getByText('<img src=x onerror=alert(1)>',{exact:true}).isVisible(),'Untrusted provider label displayed literally');
  ok(await page.locator('img[src="x"]').count()===0,'No injected element');
  ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No document horizontal overflow at '+width+'px');
 }
 ok(actions.includes('smm_status')&&!actions.includes('smm_balance')&&!actions.includes('smm_services'),'Page requests status only');
 ok(external.length===0,'No outbound browser request');
 ok(errors.length===0,'No browser script errors');
 console.log(checks+' browser checks passed');
}finally{await browser?.close();await new Promise(r=>server.close(r));fs.rmSync(dir,{recursive:true,force:true});}
