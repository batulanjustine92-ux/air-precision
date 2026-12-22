'use strict';
const $=s=>document.querySelector(s), main=$('#main');
const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const safePolicy=x=>typeof x==='string'&&x.startsWith('https://');
const money=x=>new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(Number(x||0)/100);
const status=x=>'<span class="badge '+(['complete','approved','delivered'].includes(x)?'good': ['cancelled','rejected'].includes(x)?'bad':'')+'">'+esc(x.replaceAll('_',' '))+'</span>';
const key=()=>Array.from(crypto.getRandomValues(new Uint8Array(20)),n=>n.toString(16).padStart(2,'0')).join('');
let insightsGeneration=0;let session={user:null,mode:'disabled',csrf:''},data={},staffData={},reportData={},demoLast=null,mirrorPreview=null,supportDraft=null,toastTimer,renderId=0;
/* Stable paths; older hash links and protected admin entry remain valid. */
const AIR_PATHS={
 home:'/',login:'/login',register:'/register',forgot:'/forgot-password',resend:'/verify-email',recovery:'/reset-password',overview:'/dashboard',catalog:'/services','new-request':'/new-order',batch:'/bulk-orders',compare:'/compare',orders:'/orders',request:'/orders',wallet:'/wallet',tickets:'/tickets',ticket:'/tickets',account:'/account',updates:'/updates',analytics:'/analytics',activity:'/activity',rewards:'/rewards',assistant:'/assistant',reviews:'/reviews',help:'/support',
 staff:'/admin','staff-requests':'/admin/orders','staff-request':'/admin/orders','staff-tickets':'/admin/tickets','staff-ticket':'/admin/tickets','staff-catalog':'/admin/services','staff-payments':'/admin/payments','staff-users':'/admin/users','staff-audit':'/admin/audit','staff-settings':'/admin/settings','staff-providers':'/admin/provider-review','staff-integrations':'/admin/integrations','staff-reports':'/admin/reports','staff-reviews':'/admin/reviews','staff-performance':'/admin/performance','staff-faq':'/admin/faq','staff-rendering':'/admin/rendering','staff-accounts-plus':'/admin/accounts','staff-ops-plus':'/admin/operations','staff-catalog-plus':'/admin/catalog','staff-finance-plus':'/admin/finance','staff-brand-plus':'/admin/brand','staff-rewards-plus':'/admin/rewards'
};
function airRouteFromPath(path){
 const p=path.replace(/\/+$/,'')||'/'; const entry=document.body.dataset.entry;
 if(p==='/index.html')return 'home';if(p==='/admin.html')return 'staff';
 if(p==='/admin/login')return 'login';if(p==='/admin/forgot-password')return 'forgot';if(p==='/admin/verify-email')return 'resend';
 for(const [pattern,name] of [[/^\/orders\/(\d+)$/,'request'],[/^\/tickets\/(\d+)$/,'ticket'],[/^\/new-order\/(\d+)$/,'new-request'],[/^\/admin\/orders\/(\d+)$/,'staff-request'],[/^\/admin\/tickets\/(\d+)$/,'staff-ticket']]){const m=p.match(pattern);if(m)return name+'/'+m[1];}
 return Object.entries(AIR_PATHS).find(([,v])=>v===p)?.[0]||null;
}
function airPath(r,adminAuth=document.body.dataset.entry==='admin'){
 const [name,id,...rest]=String(r).split('/');if(rest.length||!AIR_PATHS[name])return '/';
 const auth=adminAuth&&['login','forgot','resend'].includes(name);
 const base=(auth?'/admin':'')+AIR_PATHS[name];return id&&/^\d+$/.test(id)?base+'/'+id:base;
}
let airRecovery=null;
function airCaptureRecovery(){const m=location.hash.match(/^#(verify|reset)=([a-f0-9]{64})$/i);if(!m)return false;airRecovery={kind:m[1].toLowerCase(),token:m[2],busy:false};history.replaceState(null,'',airRecovery.kind==='reset'?'/reset-password':'/verify-email');return true;}
function airLegacyRoute(hash=location.hash){return hash.startsWith('#/')?hash.slice(2):null;}
let route=()=>airLegacyRoute()||airRouteFromPath(location.pathname)||(document.body.dataset.entry==='admin'?'staff':'home');
function airAdminPath(path){return path==='/admin'||path.startsWith('/admin/');}
function airNormalizeLegacy(){if(airCaptureRecovery())return;const legacy=airLegacyRoute();if(!legacy){if(!location.hash&&(location.pathname==='/index.html'||location.pathname==='/admin.html'))history.replaceState(null,'',location.pathname==='/admin.html'?'/admin':'/');return;}const p=airPath(legacy);if(airAdminPath(p)!==(document.body.dataset.entry==='admin'))return;history.replaceState(null,'',p);}
const go=r=>{if(r!=='recovery'&&r!=='resend')airRecovery=null;const path=airPath(r);if(airAdminPath(path)!==(document.body.dataset.entry==='admin')){location.assign(path);return;}if(location.pathname===path&&!location.hash)return;history.pushState(null,'',path);window.dispatchEvent(new Event('hashchange'));};
window.AirRoute=route;window.AirGo=go;window.AirPath=airPath;
airNormalizeLegacy();
window.addEventListener('hashchange',airNormalizeLegacy);
window.addEventListener('popstate',()=>window.dispatchEvent(new Event('hashchange')));
function airCleanAnchors(root=document){
 const anchors=root.matches?.('a[href]')?[root]:root.querySelectorAll?.('a[href]')||[];
 for(const a of anchors){const href=a.getAttribute('href')||'';const m=href.match(/^(?:(index|admin)\.html)?#\/(.+)$/);if(m){const adminAuth=m[1]?m[1]==='admin':document.body.dataset.entry==='admin';a.setAttribute('href',airPath(m[2],adminAuth));}}
}
const airLinkObserver=new MutationObserver(records=>{for(const r of records){if(r.type==='attributes'){airCleanAnchors(r.target);continue;}for(const n of r.addedNodes)if(n.nodeType===1)airCleanAnchors(n);}});
airLinkObserver.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['href']});airCleanAnchors();
document.addEventListener('click',e=>{if(e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;const a=e.target.closest('a[href]');if(!a||a.target||a.hasAttribute('download'))return;const href=a.getAttribute('href');if(!href?.startsWith('/')||href.startsWith('//'))return;const r=airRouteFromPath(href);if(!r||airAdminPath(href)!==(document.body.dataset.entry==='admin'))return;e.preventDefault();go(r);});
const toast=m=>{const t=$('#toast');t.textContent=m;t.classList.add('active');clearTimeout(toastTimer);toastTimer=setTimeout(()=>t.classList.remove('active'),4500);};
/* AIR V6 MOTION: real operation state */
let airPendingOperations=0;
function airSetNetworkBusy(delta){
 airPendingOperations=Math.max(0,airPendingOperations+delta);
 document.body.classList.toggle('air-network-busy',airPendingOperations>0);
 const status=$('#air-loading-status'),note=airPendingOperations?'Loading Air workspace…':'';
 if(status&&status.textContent!==note)status.textContent=note;
}
function airBusyButton(button,busy){
 if(!button)return;
 button.classList.toggle('air-action-busy',busy);
 if(busy)button.setAttribute('aria-busy','true');else button.removeAttribute('aria-busy');
}
function airLoadingView(message='Opening workspace…'){
 return '<section class="card air-loading"><div class="air-loading-lead" role="status"><span class="air-loader-mark" aria-hidden="true"></span><div><h1>'+esc(message)+'</h1><p></p></div></div><div class="air-skeleton" aria-hidden="true"><i></i><i></i><i></i></div></section>';
}
let airViewSequence=0,airLastView=null,airLastIdentity=null;
async function render(){
 const run=++airViewSequence,destination=route(),segment=destination.split('/')[0],identity=session.user?.id??null;
 if(document.body.dataset.entry!=='admin'&&segment.startsWith('staff')&&hasStaff()){location.replace(airPath(destination));return;}
 const changed=destination!==airLastView||identity!==airLastIdentity;
 airLastView=destination;airLastIdentity=identity;
 main.setAttribute('aria-busy','true');main.classList.remove('air-view-enter');
 // Clear old account/view content while retrieving another server-backed pane.
 // Local routes are synchronous and do not flash a synthetic skeleton.
 if(changed&&session.user&&(segment==='request'||segment==='ticket'||segment.startsWith('staff'))){
   main.innerHTML=airLoadingView(segment.startsWith('staff')?'Opening operations…':segment==='ticket'?'Opening conversation…':'Opening order…');
 }
 try{return await renderContent();}
 finally{if(run===airViewSequence){main.removeAttribute('aria-busy');if(changed)main.classList.add('air-view-enter');}}
}
async function airApiTransport(action,p={},options={}){const r=await fetch('/api.php',{signal:options.signal,method:'POST',headers:{'Content-Type':'application/json','X-Air-CSRF':session.csrf||''},credentials:'same-origin',body:JSON.stringify({action,...p})});const d=await r.json().catch(()=>({error:'Connection unavailable'}));if(!r.ok||d.error)throw Error(d.error||'Request failed');return d;}
async function api(action,p={},options={}){
 const foreground=!(action==='service_insights'&&options.signal)&&!options.background;
 if(foreground)airSetNetworkBusy(1);
 try{return await airApiTransport(action,p,options);}
 finally{if(foreground)airSetNetworkBusy(-1);}
}

async function sync(){insightsGeneration++;session=await api('session');if(session.user)data=await api('dashboard');else data={announcements:session.announcements||[]};}
const btn=(label,action,id='',cls='')=>'<button type="button" data-action="'+esc(action)+'" data-id="'+esc(id)+'" class="'+cls+'">'+esc(label)+'</button>';
const link=(r,label,cls='button')=>'<a class="'+cls+'" href="'+airPath(r)+'">'+esc(label)+'</a>';
const hero=(tag,title,desc,actions='')=>'<section class="hero">'+(tag?'<div class="eyebrow">'+esc(tag)+'</div>':'')+'<h1>'+esc(title)+'</h1>'+(desc?'<p>'+esc(desc)+'</p>':'')+(actions?'<div class="row">'+actions+'</div>':'')+'</section>';
const card=(title,html)=>'<section class="card"><h2>'+esc(title)+'</h2>'+html+'</section>';
const field=(label,name,type='text',extra='',value='')=>'<div><label for="'+name+'">'+esc(label)+'</label><input id="'+name+'" name="'+name+'" type="'+type+'" '+extra+' value="'+esc(value)+'"></div>';
const area=(label,name)=>'<div><label for="'+name+'">'+esc(label)+'</label><textarea id="'+name+'" name="'+name+'" maxlength="2000" required></textarea></div>';
const select=(label,name,options,current='')=>'<div><label for="'+name+'">'+esc(label)+'</label><select id="'+name+'" name="'+name+'">'+options.map(([v,l])=>'<option value="'+esc(v)+'" '+(String(v)===String(current)?'selected':'')+'>'+esc(l)+'</option>').join('')+'</select></div>';
const form=(action,body,label='Save',id='')=>'<form class="form" data-form="'+action+'" data-id="'+esc(id)+'">'+body+'<div><button class="primary" type="submit">'+esc(label)+'</button></div></form>';
const empty=t=>'<div class="empty">'+esc(t)+'</div>';
const table=(headers,rows)=>rows.length?'<div class="table-wrap"><table><thead><tr>'+headers.map(x=>'<th scope="col">'+esc(x)+'</th>').join('')+'</tr></thead><tbody>'+rows.map(r=>'<tr>'+r.map((x,i)=>'<td data-label="'+esc(headers[i]||'Action')+'">'+x+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>':empty('Nothing here yet.');
const hasStaff=()=>['owner','operator'].includes(session.user?.role);
const owner=()=>session.user?.role==='owner';
const navItems=[['overview','Overview'],['catalog','Services'],['new-request','New order'],['batch','Bulk orders'],['compare','Compare services'],['orders','Orders'],['analytics','Analytics'],['activity','Activity'],['wallet','Wallet'],['tickets','Tickets'],['updates','Updates'],['account','Account'],['assistant','Concierge'],['reviews','Reviews'],['help','Help']];
const staffItems=[['staff-integrations','Integrations'],['staff-accounts-plus','Accounts directory'],['staff-ops-plus','Operations desk'],['staff-catalog-plus','Catalog & pricing'],['staff-finance-plus','Finance & reconciliation'],['staff-brand-plus','Brand & broadcasts'],['staff-rewards-plus','Promotions & referrals'],['staff','Staff overview'],['staff-requests','Order queue'],['staff-tickets','Support queue'],['staff-catalog','Manage catalog'],['staff-payments','Payment review'],['staff-users','Access management'],['staff-settings','Workspace settings'],['staff-providers','Offline provider lab'],['staff-reports','Reports'],['staff-reviews','Review moderation'],['staff-performance','Service performance'],['staff-faq','Support responses'],['staff-rendering','Creative rendering'],['staff-audit','Audit log']];
window.AirContext=()=>({identity:session.user?.id??null,ariAiReady:session.ari_ai_ready===true,mode:session.mode,balance:session.user?data.balance:null,requests:session.user?(data.requests||[]).map(x=>({id:x.id,service_name:x.service_name,state:x.state,total:x.total})):[],tickets:session.user?(data.tickets||[]).map(x=>({id:x.id,state:x.state,subject:x.subject})):[],deposits:session.user?(data.deposits||[]).map(x=>({id:x.id,state:x.state})):[],services:(session.user?data.services:session.public_services)||[],paused:Number(session.settings?.new_requests_open)===0,insights:session.insights||null,faq:session.faq||[]});
window.AirRefreshInsights=async({signal}={})=>{const generation=insightsGeneration,identity=session.user?.id??null;const r=await api('service_insights',{}, {signal});if(signal?.aborted||generation!==insightsGeneration||identity!==(session.user?.id??null))return null;session.insights=r.insights;session.faq=r.faq;window.dispatchEvent(new Event('air:context'));return r;};
window.AirAskAriAI=async(intent,{signal}={})=>{const allowed=['getting_started','creative_brief','delivery_insights'],generation=insightsGeneration,identity=session.user?.id??null;if(!identity||session.ari_ai_ready!==true||!allowed.includes(intent))return {source:'local',reason:'disabled'};const result=await api('ari_ai_ask',{intent,consent:true},{signal,background:true});if(signal?.aborted||generation!==insightsGeneration||identity!==(session.user?.id??null))return null;return result;};
window.AirDraftSupport=(body,id)=>{if(!session.user){go('login');return;}supportDraft={body:String(body).slice(0,1600),request_id:id||null};if(route()==='tickets')render();else go('tickets');};
function timeLabel(minutes){if(minutes==null)return 'Insufficient history';if(minutes<1)return 'Under 1 minute';if(minutes<60)return Math.round(minutes)+' min';if(minutes<1440)return (Math.round(minutes/60*10)/10)+' hr';return (Math.round(minutes/1440*10)/10)+' days';}
function suggestions(insights=session.insights){const paused=Number(session.settings?.new_requests_open)===0;const rows=(insights?.services||[]).filter(s=>s.median_minutes!==null).sort((a,b)=>a.median_minutes-b.median_minutes).slice(0,3);return card('Fastest measured delivery', '<div class="row between"><p>First delivery times for completed work over the last 30 days; not a guarantee. '+(session.mode==='sandbox'?'Sample workspace records only.':'')+'</p>'+btn('Refresh','refresh-insights')+'</div>'+(rows.length?'<div class="grid recommendation-grid">'+rows.map(s=>card(s.name,'<span class="badge good">Measured median</span><div class="metric">'+esc(timeLabel(s.median_minutes))+'</div><p>'+esc(s.completed_count)+' completed orders</p>'+link(session.user?'new-request/'+s.id:'login','View service'))).join('')+'</div>':empty('No eligible service has enough completed work from distinct customers to rank yet.'))+'<small>Updated '+esc(insights?.as_of?.replace('T',' ').slice(0,16)||'when records load')+' UTC · minimum three distinct customers.</small>');}
function performancePage(d){return hero('Operational intelligence','Service performance','All enabled creative services, measured from saved work. Compare delivery history without making promises.',btn('Refresh analytics','refresh-insights','', 'primary'))+suggestions(d)+card('30-day completion and first-delivery history',table(['Service','Completed','Median first delivery'],(d.services||[]).map(x=>[esc(x.name),esc(x.completed_count),esc(timeLabel(x.median_minutes))])));}
function faqForm(s={}){return form('faq_save',select('Topic','intent',[['services','Services'],['wallet','Wallet'],['track','Order tracking'],['account','Account'],['guide','Rules and help'],['support','Support'],['brief','Creative brief']],s.intent||'guide')+field('Keyword or short phrase','keyword','text','required minlength="3" maxlength="60"',s.keyword)+field('Customer question','question','text','required minlength="3" maxlength="100"',s.question)+'<div><label for="faq-answer">Approved answer</label><textarea id="faq-answer" name="answer" required minlength="10" maxlength="500">'+esc(s.answer||'')+'</textarea></div>'+select('Publish response','enabled',[[0,'Draft'],[1,'Available']],s.enabled??0),'Save response',s.id||0);}
let faqData=[];
function faqAdmin(d){faqData=d.entries;return hero('Owner support playbook','Automated responses','Manage concise approved answers for Air Concierge. Nothing is sent externally.')+card('Response library',table(['Topic','Question','Keyword','State',''],d.entries.map(x=>[esc(x.intent),esc(x.question),esc(x.keyword),status(x.enabled?'available':'paused'),btn('Edit','edit-faq',x.id)])))+card('Create or edit answer','<div id="faq-editor">'+faqForm()+'</div><p>Use honest policies only. Do not include credentials, private information, payment links, promises of speed or third-party instructions.</p>');}
function renderingPage(d){return hero('Creative production','Creative rendering','Specific optional connector: Creatomate, for approved genuine image templates only.')+'<div class="grid">'+card('Connection status','<span class="badge '+(d.ready?'good':'')+'">'+(d.ready?'Configured':'Disabled / not configured')+'</span><p>Provider: '+esc(d.provider)+'</p><p>Private host config controls the approved image template, genuine Design service and daily cap. No generic provider URL or key can be entered here.</p>'+(d.template_check?'<div class="notice"><b>Approved template:</b> '+esc(d.template_check.template_name)+'<br>Checked '+esc(new Date(d.template_check.checked_at*1000).toISOString().slice(0,16).replace('T',' '))+' UTC</div>':'<p>No approved template metadata checked yet.</p>')+(d.ready?btn('Check approved template','render-template-check'):'') )+card('Create one original image',d.ready?(d.eligible.length?form('render_create',select('Eligible in-progress one-image order','id',d.eligible.map(r=>[r.id,'#'+r.id+' '+r.service_name]))+field('Approved text for the image','approved_copy','text','required maxlength="300"')+'<label class="consent"><input type="checkbox" name="approve" value="yes" required> I approve sending this licensed, non-confidential copy for one render, including any provider credit usage.</label>','Create approved image'):'<p>No eligible requests.</p>'):'<div class="notice">Disabled in this candidate. No paid calls have been made. Configure a real Creatomate account and an approved genuine image template on the private production host only.</div>')+'</div><br>'+card('Render jobs',table(['Order','Status','Output','Action'],d.jobs.map(j=>['#'+esc(j.request_id),status(j.status),j.status==='succeeded'&&/^https:\/\/cdn\.creatomate\.com\/renders\/[0-9a-f-]+\.(?:png|jpg)$/i.test(j.output_url||'')?'<a class="button" href="'+esc(j.output_url)+'" rel="noopener noreferrer" target="_blank">Review image</a>':'—',j.released?'<span class="badge good">Delivered</span>':j.status==='succeeded'?btn('Deliver reviewed image','render-deliver',j.id,'primary'):d.ready&&j.provider_id&&['planned','waiting','transcribing','rendering'].includes(j.status)?btn('Refresh status','render-refresh',j.id):'—'])))+card('Safe fulfillment','<p>The owner must review the rendered file, rights and customer suitability before delivering it through the existing order workflow. A lost response is marked uncertain and never automatically retried.</p>');}
function reviewCards(rows){return rows.length?'<div class="grid">'+rows.map(x=>card(x.service_name||'Completed creative work','<div class="rating" aria-label="'+esc(x.rating)+' out of 5 stars"><span class="rating-value">'+esc(x.rating)+' / 5</span></div><p class="detail">'+esc(x.body)+'</p><small>Verified customer · '+esc(x.created_at?.slice(0,10)||'')+'</small>')).join('')+'</div>':empty('No consented customer reviews have been published yet.');}
function reviewsPage(){return hero('Verified feedback','Customer reviews','Reviews are submitted after completed creative work and published only with customer consent.')+card('Published reviews',reviewCards(session.public_reviews||[]))+(session.user?card('Your feedback',(data.reviews||[]).length?table(['Order','Rating','Visibility',''],data.reviews.map(r=>['#'+esc(r.request_id),esc(r.rating)+' / 5',status(r.state),r.consent?btn('Withdraw consent','review-withdraw',r.id):'Private'])):empty('You can leave feedback from a completed order.')):'');}
function reviewForm(x,r){return card('Review completed work',r?'<div class="rating">'+esc(r.rating)+' / 5</div><p class="detail">'+esc(r.body)+'</p><p>Visibility: '+esc(r.state)+'</p>'+(r.consent?btn('Withdraw public consent','review-withdraw',r.id):''):'<p>Share honest feedback. Public display is optional and is moderated for privacy or abuse; a low rating alone is not a reason to hide a review.</p>'+form('review_submit',select('Rating','rating',[[5,'5 — Excellent'],[4,'4 — Good'],[3,'3 — Fair'],[2,'2 — Poor'],[1,'1 — Very poor']],5)+ '<div><label for="review-body">Your review (10–500 characters)</label><textarea name="body" id="review-body" required minlength="10" maxlength="500"></textarea></div><label class="consent"><input type="checkbox" name="consent" value="1"> I consent to public display as an anonymous verified customer.</label>','Save review',x.id));}
function reviewAdmin(d){return hero('Owner moderation','Review moderation','Publish only consented, genuine feedback. Hide for privacy or abuse, not because of a low rating.')+card('Consented reviews',d.reviews.length?d.reviews.map(r=>'<div class="card"><div class="row between"><h3>'+esc(r.service_name)+'</h3>'+status(r.state)+'</div><p class="rating">'+esc(r.rating)+' / 5</p><p class="detail">'+esc(r.body)+'</p><div class="row">'+btn('Publish','review-publish',r.id,'primary')+btn('Hide for privacy / abuse','review-hide',r.id)+'</div></div>').join(''):empty('No consented reviews awaiting moderation.'));}
function assistantPage(){return hero('Air Concierge','Your Air Concierge','Meet Ari. Get contextual help, review your own order status, prepare a support draft and summarize non-confidential notes. Private questions stay local; optional Groq help is available only for selected generic topics when enabled.','<button type="button" class="primary" data-concierge-open>Open Concierge</button>')+'<div class="grid three">'+card('Find your next step','<p>Ask about your own order, balance, available services, or account settings.</p>')+card('Private by design','<p>The conversation stays in this browser tab and clears when your identity changes. Never paste passwords or payment details.</p>')+card('Human support','<p>Prepare a ticket draft. You review and submit it yourself; nothing is sent automatically.</p>')+'</div><br>'+card('Brief summarizer','<p>Extract three distinct sentences locally. No external AI connection or content upload.</p><label for="brief-helper">Draft text</label><textarea id="brief-helper" maxlength="3000"></textarea><br>'+btn('Extract key sentences','summarize')+'<div id="summary-output" class="notice" aria-live="polite">Your extracted sentences appear here.</div>')+card('Common questions','<details><summary>Where is my order?</summary><p>Open Orders and select a saved order to view its timeline.</p></details><details><summary>Can I cancel an order?</summary><p>Submitted work may be cancelled before fulfillment starts. For other cases, contact support.</p></details><details><summary>How is balance updated?</summary><p>Approved payment references are credited after independent review. A pending reference does not add balance.</p></details>');}
const glyphs={'staff-integrations':'codeNavI','staff-accounts-plus':'peopleNavI','staff-ops-plus':'boxI','staff-catalog-plus':'listI','staff-finance-plus':'walletI','staff-brand-plus':'bellNavI','staff-rewards-plus':'diamondMobile','rewards':'diamondMobile',home:'houseNavI',overview:'grid',catalog:'listI','new-request':'plusMobile',batch:'bulkI',compare:'diamondMobile',orders:'boxI',analytics:'trendMobile',activity:'timeI',wallet:'walletI',tickets:'helpI',updates:'bellNavI',account:'personMobile',assistant:'helpI',reviews:'checkI',help:'bookNavI',login:'personMobile',register:'plusMobile',staff:'shieldNavI','staff-requests':'boxI','staff-tickets':'helpI','staff-catalog':'listI','staff-payments':'walletI','staff-users':'peopleNavI','staff-settings':'grid','staff-providers':'codeNavI','staff-reports':'receiptMobile','staff-reviews':'checkI','staff-performance':'trendMobile','staff-faq':'helpI','staff-rendering':'photoI','staff-audit':'shieldNavI'};
const icon=n=>'<svg class="ic" aria-hidden="true"><use href="#'+(glyphs[n]||n||'grid')+'"/></svg>';
const iconTile=(n,cls='')=>'<span class="air-tile '+cls+'" aria-hidden="true">'+icon(n)+'</span>';
const landingAudio=$('#landingAudio');landingAudio.volume=.4;
function musicLabel(){const b=$('#music-toggle');if(!b)return;const playing=!landingAudio.paused;b.setAttribute('aria-pressed',String(playing));b.setAttribute('aria-label',playing?'Turn music off':'Turn music on');b.querySelector('span').textContent=playing?'Music on':'Music off';}
landingAudio.addEventListener('play',musicLabel);landingAudio.addEventListener('pause',musicLabel);
document.addEventListener('visibilitychange',()=>{if(document.hidden)landingAudio.pause();});

/* AIR_V6_TOPBAR */
const airTopbar=(()=>{
 const preferenceKey=()=> 'air-device-theme-v1:'+(session.user?String(session.user.id):'guest');
 const memory=new Map();
 const themeDefault=()=>['light','dark','system'].includes(session.user?.theme)?session.user.theme:'system';
 const media=matchMedia('(prefers-color-scheme: dark)');
 const svg=(path)=>'<svg class="air-topbar-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'+path+'</svg>';
 const moon=svg('<path d="M20.8 15.2a9 9 0 0 1-12-12A9 9 0 1 0 20.8 15.2Z"/>');
 const sun=svg('<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4m11.2 11.2L19 19M19 5l-1.4 1.4M6.4 17.6 5 19"/>');
 const bell=svg('<path d="M18 8a6 6 0 0 0-12 0c0 6-2 7-2 8h16c0-1-2-2-2-8M10 20h4"/>');
 const x=svg('<path d="m6 6 12 12M18 6 6 18"/>');
 const validTheme=v=>v==='dark'||v==='light';
 function override(){
  const key=preferenceKey();let value=memory.get(key);
  try{const saved=localStorage.getItem(key);value=saved?JSON.parse(saved):value;}catch{}
  return value&&validTheme(value.theme)&&value.accountTheme===themeDefault()?value.theme:null;
 }
 function clearOverride(){const key=preferenceKey();memory.delete(key);try{localStorage.removeItem(key);}catch{}}
 function saveOverride(theme){
  const key=preferenceKey(),value={theme,accountTheme:themeDefault()};memory.set(key,value);
  try{localStorage.setItem(key,JSON.stringify(value));}catch{}
 }
 function resolvedTheme(){const value=override()||themeDefault();return value==='system'?(media.matches?'dark':'light'):value;}
 function updateTheme(){
  const dark=resolvedTheme()==='dark';document.body.dataset.theme=dark?'dark':'light';
  const b=document.getElementById('air-topbar-theme');if(!b)return;
  b.setAttribute('aria-pressed',String(dark));b.title='Switch to '+(dark?'light':'dark')+' mode (this device)';
  b.innerHTML=(dark?sun:moon)+'<span>'+(dark?'Light':'Dark')+'</span>';
 }
 const safeId=v=>/^\d+$/.test(String(v))&&Number(v)>0?String(v):'';
 const prettyState=v=>String(v||'Unknown').replaceAll('_',' ').replace(/^./,ch=>ch.toUpperCase());
 let noticeData=null,noticeController=null,noticeTimer=null,noticeGeneration=0;
 function records(){
  if(!session.user)return [];const source=noticeData||data;
  return [
   ...(source.announcements||[]).map(a=>({type:'announcements',title:'Workspace announcement',detail:String(a.body||''),when:String(a.created_at||''),route:'updates',dateLabel:'Published'})),
   ...(source.requests||[]).filter(a=>safeId(a.id)).map(a=>({type:'orders',title:'Order #'+safeId(a.id)+' · '+String(a.service_name||'Service'),detail:'Current status: '+prettyState(a.state),when:String(a.created_at||''),route:'request/'+safeId(a.id),dateLabel:'Created'})),
   ...(source.tickets||[]).filter(a=>safeId(a.id)).map(a=>({type:'support',title:'Ticket #'+safeId(a.id)+' · '+String(a.subject||'Support'),detail:'Current status: '+prettyState(a.state),when:String(a.created_at||''),route:'ticket/'+safeId(a.id),dateLabel:'Created'})),
   ...(source.deposits||[]).filter(a=>safeId(a.id)).map(a=>({type:'payments',title:'Payment reference #'+safeId(a.id),detail:'Current status: '+prettyState(a.state)+' · '+money(a.amount),when:String(a.created_at||''),route:'wallet',dateLabel:'Created'}))
  ].sort((a,b)=>b.when.localeCompare(a.when));
 }
 let filter='all';
 const tabs=[['all','All'],['announcements','Notes'],['orders','Orders'],['support','Support'],['payments','Payments']];
 const recordGlyph={announcements:'updates',orders:'orders',support:'tickets',payments:'wallet'};
 function paintRows(){
  const p=document.getElementById('air-notice-panel'),out=document.getElementById('air-notice-records'),summary=document.getElementById('air-notice-summary');if(!p||!out||!summary)return;
  const list=records(),matches=filter==='all'?list:list.filter(r=>r.type===filter),shown=matches.slice(0,20);
  for(const b of p.querySelectorAll('[data-air-notice-filter]'))b.setAttribute('aria-pressed',String(b.dataset.airNoticeFilter===filter));
  summary.textContent=session.user?(matches.length===0?'No records in this view.':'Showing '+shown.length+' of '+matches.length+' matching records · not an unread count.'):'Sign in to see your own workspace records.';
  if(!session.user){out.innerHTML='<p class="air-notice-empty">Your notifications and order status are private.</p><a class="button primary" href="#/login">Sign in</a>';return;}
  out.innerHTML=shown.length?shown.map(r=>'<a class="air-notice-row" href="#/'+esc(r.route)+'">'+iconTile(recordGlyph[r.type])+'<span class="air-notice-copy"><b>'+esc(r.title)+'</b><span>'+esc(r.detail)+'</span>'+(r.when?'<small>'+esc(r.dateLabel)+' · '+esc(r.when)+'</small>':'')+'</span><span class="air-notice-arrow" aria-hidden="true">›</span></a>').join(''):'<div class="air-notice-empty">'+icon('updates')+'<strong>No matching records yet.</strong><p>Announcements and your current record statuses appear here when available.</p></div>';
 }
 function stopNoticeRefresh(){noticeGeneration++;noticeController?.abort();noticeController=null;if(noticeTimer){clearInterval(noticeTimer);noticeTimer=null;}noticeData=null;}
 async function refreshNotifications(){
  const panel=$('#air-notice-panel'),btn=$('#air-notice-refresh'),state=$('#air-notice-refresh-status');if(!session.user||!panel||panel.hidden||document.hidden||noticeController)return;
  const identity=session.user.id,gen=noticeGeneration,controller=new AbortController();noticeController=controller;if(btn)btn.disabled=true;if(state)state.textContent='Refreshing saved records…';
  try{const snapshot=await api('dashboard',{}, {signal:controller.signal,background:true});if(controller.signal.aborted||gen!==noticeGeneration||session.user?.id!==identity||!panel.isConnected||panel.hidden)return;noticeData=snapshot;paintRows();if(state)state.textContent='Updated just now';}
  catch(e){if(!controller.signal.aborted&&gen===noticeGeneration&&state)state.textContent='Could not refresh; showing last saved records.';}
  finally{if(noticeController===controller){noticeController=null;if(btn?.isConnected)btn.disabled=false;}}
 }
 function startNoticeRefresh(){if(!session.user)return;refreshNotifications();noticeTimer=setInterval(refreshNotifications,60000);}
 function close(restoreFocus=false){
  const button=document.getElementById('air-topbar-notices'),panel=document.getElementById('air-notice-panel');
  if(!button||!panel)return false;
  const wasOpen=!panel.hidden;stopNoticeRefresh();panel.hidden=true;button.setAttribute('aria-expanded','false');
  if(wasOpen&&restoreFocus)button.focus();return wasOpen;
 }
 function open(){
  const button=document.getElementById('air-topbar-notices'),panel=document.getElementById('air-notice-panel');
  if(!button||!panel)return;
  if(!panel.hidden){close(true);return;}
  filter='all';paintRows();panel.hidden=false;button.setAttribute('aria-expanded','true');
  document.getElementById('air-notice-close')?.focus();startNoticeRefresh();
 }
 function render(){
  const head=document.getElementById('head');if(!head)return;
  stopNoticeRefresh();document.getElementById('air-topbar-controls')?.remove();
  const box=document.createElement('div');box.id='air-topbar-controls';box.className='air-topbar-controls';
  box.innerHTML='<button type="button" id="air-topbar-theme" class="air-topbar-button" aria-label="Dark mode (this device)" aria-pressed="false"></button><button type="button" id="air-topbar-notices" class="air-topbar-button" aria-label="Notifications" title="Notifications and current statuses" aria-expanded="false" aria-haspopup="dialog" aria-controls="air-notice-panel">'+bell+'<span>Notifications</span></button><section id="air-notice-panel" class="air-notice-panel" role="dialog" aria-modal="false" aria-labelledby="air-notice-title" hidden><div class="air-notice-head"><div><b id="air-notice-title">Notifications</b><small>Workspace notes &amp; current status</small></div><button type="button" class="air-notice-close" id="air-notice-close" aria-label="Close notifications">'+x+'</button></div>'+(session.user?'<div class="air-notice-filters" role="group" aria-label="Notification category">'+tabs.map(([id,label])=>'<button type="button" data-air-notice-filter="'+id+'" aria-pressed="false">'+esc(label)+'</button>').join('')+'</div>':'')+''+(session.user?'<div class="air-notice-refresh-row"><button type="button" id="air-notice-refresh">Refresh</button><small id="air-notice-refresh-status" role="status">Showing saved records</small></div>':'')+'<div id="air-notice-summary" class="air-notice-summary" aria-live="polite"></div><div id="air-notice-records" class="air-notice-records"></div>'+(session.user?'<div class="air-notice-footer"><a class="button" href="#/updates">All announcements</a><a class="button" href="#/activity">Workspace activity</a></div>':'')+'</section>';
  const account=head.querySelector('.head-account,.head-signout');if(account)head.insertBefore(box,account);else head.append(box);
  updateTheme();filter='all';
 }
 document.addEventListener('click',e=>{
  const target=e.target.closest?.('#air-topbar-theme,#air-topbar-notices,#air-notice-close,#air-theme-reset,#air-notice-refresh,[data-air-notice-filter]');
  if(target?.id==='air-topbar-theme'){close();saveOverride(resolvedTheme()==='dark'?'light':'dark');updateTheme();return;}
  if(target?.id==='air-topbar-notices'){open();return;}
  if(target?.id==='air-notice-close'){close(true);return;}if(target?.id==='air-notice-refresh'){refreshNotifications();return;}
  if(target?.id==='air-theme-reset'){clearOverride();updateTheme();toast('Account appearance restored on this device.');return;}
  if(target?.dataset.airNoticeFilter){filter=target.dataset.airNoticeFilter;paintRows();return;}
  const panel=document.getElementById('air-notice-panel');
  if(panel&&!panel.hidden&&(!panel.contains(e.target)||e.target.closest?.('a[href^="#/"]')))close(false);
 });
 document.addEventListener('keydown',e=>{
  if(e.key==='Escape'&&close(true)){e.preventDefault();e.stopImmediatePropagation();}
 },true);
 window.addEventListener('hashchange',()=>close(false));
 document.addEventListener('visibilitychange',()=>{const p=$('#air-notice-panel');if(document.hidden){if(p&&!p.hidden)stopNoticeRefresh();}else if(p&&!p.hidden){startNoticeRefresh();}});
 if(media.addEventListener)media.addEventListener('change',updateTheme);else media.addListener?.(updateTheme);
 return {render,clearOverride};
})();

function nav(){
 const u=session.user,r=route().split('/')[0],activeRoute=r==='request'?'orders':r==='ticket'?'tickets':r==='staff-request'?'staff-requests':r==='staff-ticket'?'staff-tickets':r;
 const n=(page,label)=>'<a href="#/'+page+'" data-page="'+page+'" '+(activeRoute===page?'class="active" aria-current="page"':'')+'>'+icon(page)+'<span>'+esc(label)+'</span></a>';
 const workspace='<h3>Workspace</h3>'+navItems.map(x=>n(...x)).join('')+(session.mode==='sandbox'&&u?.role==='customer'?n('rewards','Coupons & referrals'):'');
 const rail='<a class="rail-brand" href="#/home">'+iconTile('markI')+'<span>air <b>precision</b></span></a>';
 $('#nav').innerHTML=rail+(u?workspace:'<h3>Welcome</h3>'+[['home','Home'],['login','Sign in'],['register','Create account'],['reviews','Reviews'],['assistant','Concierge'],['help','Help']].map(x=>n(...x)).join(''));
 document.body.dataset.surface=u?'workspace':'public';document.body.dataset.route=r;if(u||r!=='home')landingAudio.pause();
 $('#page-title').textContent=(navItems.concat(staffItems).find(x=>x[0]===activeRoute)?.[1])||({home:'Air Precision',login:'Sign in',register:'Create account',forgot:'Reset password',resend:'Verify email'}[r]||'Air Precision');
 $('#head').innerHTML=u?'<a class="balance" href="#/wallet" aria-label="Wallet, PHP '+esc(money(data.balance))+'">'+iconTile('wallet','wallet-mark')+'<span><small>PHP<span class="balance-caption"> · Available</span></small><b>'+money(data.balance)+'</b></span>'+icon('downI')+'</a><a href="#/account" class="head-account" aria-label="Account">'+icon('account')+'</a>'+'<button type="button" class="head-signout" data-action="logout" aria-label="Sign out">'+icon('leftI')+'<span>Sign out</span></button>':(r==='home'?'<button type="button" class="music-toggle" id="music-toggle" aria-label="Turn music on" aria-pressed="false">♫ <span>Music off</span></button>':'')+link('login','Sign in','button');musicLabel();
 $('#dock').innerHTML=u?[['tickets','Tickets'],['wallet','Add funds'],['new-request','New order'],['orders','Orders'],['account','Account']].map(x=>n(...x)).join(''):'';
 airUpdateTicker();
 window.dispatchEvent(new Event('air:context'));document.body.dataset.theme=u?.theme==='dark'||(u?.theme==='system'&&matchMedia('(prefers-color-scheme:dark)').matches)?'dark':'light';airTopbar.render();
}
/* AIR ADMIN: presentation-only workspace boundary; server permissions unchanged. */
const adminGroups=[['Overview',['staff']],['Operations',['staff-ops-plus','staff-requests','staff-tickets','staff-performance']],['Catalog & delivery',['staff-catalog-plus','staff-catalog','staff-integrations','staff-providers','staff-rendering']],['Finance & governance',['staff-finance-plus','staff-payments','staff-reports','staff-accounts-plus','staff-users','staff-audit','staff-rewards-plus']],['Customer experience',['staff-brand-plus','staff-reviews','staff-faq','staff-settings']]];
const adminOperatorRoutes=new Set(['staff-ops-plus','staff','staff-requests','staff-tickets','staff-providers','staff-performance']);
function adminAllowed(page){return hasStaff()&&adminGroups.some(([,pages])=>pages.includes(page))&&(owner()||adminOperatorRoutes.has(page));}
function adminRouteLink(page,label,active,extra=''){
 const currentAdmin=document.body.dataset.entry==='admin',toAdmin=page.startsWith('staff');
 const href=(toAdmin===currentAdmin?'':toAdmin?'admin.html':'index.html')+'#/'+page;
 return '<a href="'+href+'" data-page="'+page+'" class="'+(active===page?'active ':'')+extra+'" '+(active===page?'aria-current="page"':'')+'>'+icon(page==='new-request'&&extra.includes('admin-')?'home':page)+'<span>'+esc(label)+'</span></a>';
}
function applyAdminWorkspace(){
 const r=route().split('/')[0],active=r==='staff-request'?'staff-requests':r==='staff-ticket'?'staff-tickets':r;
 const authorized=hasStaff(),isAdmin=authorized&&r.startsWith('staff')&&adminAllowed(active);
 document.body.dataset.workspaceMode=isAdmin?'admin':'customer';
 const navEl=$('#nav'),dockEl=$('#dock'),brand=$('.top .brand');
 if(brand){brand.href=isAdmin?'admin.html#/staff':'index.html#/home';brand.setAttribute('aria-label',isAdmin?'Air administration home':'Air Precision home');}
 navEl.setAttribute('aria-label',isAdmin?'Admin navigation':'Main navigation');dockEl.setAttribute('aria-label',isAdmin?'Admin quick navigation':'Workspace quick navigation');
 $('#workspace-switch')?.remove();if(!isAdmin)return;
 const names=Object.fromEntries(staffItems),switcher=document.createElement('div');switcher.id='workspace-switch';switcher.setAttribute('aria-label','Switch workspace');
 switcher.innerHTML='<div class="workspace-mode-label"><div><strong>'+(owner()?'Owner workspace':'Staff workspace')+'</strong></div></div><a class="workspace-switch-link" href="index.html#/new-request">'+icon('home')+'<span>Customer workspace</span><span aria-hidden="true">→</span></a>';
 $('.top').after(switcher);
 $('#page-title').textContent=names[active]||'Admin';
 navEl.innerHTML='<a class="rail-brand admin-rail-brand" href="admin.html#/staff">'+iconTile('staff')+'<span>air <b>admin</b></span></a><div class="admin-rail-cap"><strong>Management console</strong><small>'+(owner()?'Owner access':'Operator access')+'</small></div>'+adminGroups.map(([group,pages])=>{const valid=pages.filter(adminAllowed);return valid.length?'<h3>'+esc(group)+'</h3>'+valid.map(page=>adminRouteLink(page,names[page]||page,active)).join(''):'';}).join('');
 const shortcuts=owner()?[['staff','Admin'],['staff-requests','Orders'],['staff-catalog','Services'],['staff-tickets','Support'],['new-request','Workspace']]:[['staff','Admin'],['staff-requests','Orders'],['staff-tickets','Support'],['staff-performance','Reports'],['new-request','Workspace']];
 dockEl.innerHTML=shortcuts.map(([page,label])=>adminRouteLink(page,label,active,'admin-dock-link')).join('');
}
function adminWorkspaceOverview(d){
 const orders=d.requests||[],counts=d.counts||{};
 const items=[['staff-requests','Open orders',counts.open_orders,'View queue','Submitted, in progress and revision'],['staff-tickets','Open tickets',counts.open_tickets,'View tickets','Conversations awaiting attention'],...(owner()?[['staff-payments','Payment review',counts.pending_payments,'Review references','Pending payment references']]:[]),['staff-catalog','Catalog',counts.catalog,owner()?'Manage services':'View-only','Services in the workspace'],...(owner()?[['staff-users','Accounts',counts.accounts,'Manage access','All workspace accounts'],['staff-audit','Audit log',counts.audit_events,'Inspect activity','Recorded audit events']]:[])];
 const metrics=items.map(([page,label,value,action,detail])=>'<article class="admin-kpi">'+iconTile(page)+'<div class="admin-kpi-copy"><small>'+esc(label)+'</small><strong>'+esc(value)+'</strong><p>'+esc(detail)+'</p></div>'+(adminAllowed(page)?link(page,action,'admin-kpi-link'):'<span class="admin-view-only">Owner manages catalog.</span>')+'</article>').join('');
 const quickGroups=[['staff-integrations','Integrations','Review supported connector readiness and offline exercises.'],['staff-ops-plus','Operations desk','Filter, assign and review orders, tickets and tasks.'],['staff-accounts-plus','Accounts directory','Customer details, notes and secure access.'],['staff-catalog-plus','Catalog & pricing','Organize services and manage versioned rates.'],['staff-finance-plus','Finance & reconciliation','Review financial records and audit.'],['staff-brand-plus','Brand & broadcasts','Manage public identity and notices.'],['staff-rewards-plus','Promotions & referrals','Manage fictional promotional credits.'],['staff-requests','Manage orders','Review and fulfil submitted work.'],['staff-tickets','Support queue','Respond to customer questions.'],['staff-catalog','Service catalog','Publish services and clear pricing.'],['staff-payments','Payment review','Independently verify payment references.'],['staff-performance','Service performance','Review measured delivery insights.'],['staff-reports','Reports','Inspect aggregate operations.'],['staff-users','Team access','Manage authorised workspace roles.'],['staff-settings','Settings','Change permitted workspace preferences.'],['staff-providers','Provider catalog lab','Review isolated offline examples.'],['staff-rendering','Creative rendering','Review approved creative rendering.'],['staff-reviews','Review moderation','Manage consented customer reviews.'],['staff-faq','Support responses','Maintain approved help answers.']].filter(([page])=>adminAllowed(page)&&['staff-integrations','staff-ops-plus','staff-accounts-plus','staff-catalog-plus','staff-finance-plus','staff-brand-plus','staff-rewards-plus','staff-performance'].includes(page));
 return hero('Management console','Operations overview','Review orders, customer support and permitted workspace operations.')+'<section class="admin-section" aria-labelledby="admin-metrics-title"><div class="admin-section-heading"><div><h2 id="admin-metrics-title">At a glance</h2><p>Current records available to your role.</p></div><span class="admin-role">'+icon('staff')+(owner()?'Owner':'Operator')+'</span></div><div class="admin-kpi-grid">'+metrics+'</div></section><section class="admin-section" aria-labelledby="admin-tools-title"><div class="admin-section-heading"><div><h2 id="admin-tools-title">Workspace tools</h2><p>Open a management panel directly.</p></div></div><div class="admin-tools-grid">'+quickGroups.map(([page,label,detail])=>'<a class="admin-tool-card" href="#/'+page+'">'+iconTile(page)+'<div><strong>'+esc(label)+'</strong><small>'+esc(detail)+'</small></div><span aria-hidden="true">→</span></a>').join('')+'</div></section>'+card('Recent orders',airCompactOrders(owner()?orders:orders.map(order=>({...order,total:null})),true));
}

function home(){
 const services=session.public_services||[],signed=!!session.user;
 return '<div class="air-landing"><section class="landing-hero"><div class="landing-copy"><div class="eyebrow"><span class="live-dot"></span> Your creative workspace</div><h1>Make room for<br>better work.</h1><p>'+airBrandPublicText('description','Pick a service, review the cost, and keep the order, receipt and support in one place.')+'</p><div class="row landing-actions">'+link(signed?'new-request':'register',signed?'Open workspace':'Create account','button primary')+link(signed?'catalog':'help',signed?'Explore services':'See how it works')+'</div><a class="landing-tour" href="#/help">Walk through the order process →</a><p class="landing-meta">'+airBrandPublicText('tagline','Original creative work. Transparent pricing. Personal support.')+'</p><div class="landing-quick"><a href="#/assistant">Help &amp; tools</a><a href="#/reviews">Reviews &amp; feedback</a></div></div><div class="landing-product"><div class="product-top">'+iconTile('markI')+'<div><b>Air workspace</b><small>Clearer next steps</small></div><span class="badge">Preview</span></div><div class="product-inner"><div class="product-glyph">'+icon('new-request')+'</div><h2>New order</h2><p>Choose an eligible service and review your estimate before confirming.</p>'+(services.length?'<div class="product-slip"><small>'+esc(services[0].category)+'</small><strong>'+esc(services[0].name)+'</strong><div class="row between"><span>Per item</span><b>'+money(services[0].price)+'</b></div></div>':'<div class="notice">Browse the approved catalog after signing in.</div>')+link(signed?'new-request':'login',signed?'Place an order':'Open workspace','button primary')+'</div></div></section><section class="landing-steps"><div class="eyebrow">A simpler workflow</div><h2>Everything in its place.</h2><div class="grid three">'+[['listI','Find a service','Browse real published services and see clear scope.'],['receiptMobile','Review the estimate','Know the price before submitting your brief.'],['helpI','Stay connected','Track delivery and keep support in one place.']].map(([i,h,d])=>'<article class="card">'+iconTile(i)+'<h2>'+h+'</h2><p>'+d+'</p></article>').join('')+'</div></section>'+(services.length?card('Published services','<div class="grid three">'+services.slice(0,6).map(s=>card(s.name,'<span class="badge">'+esc(s.category_label||s.category)+'</span><p>'+esc(s.description)+'</p><b>'+money(s.price)+' / item</b><br>'+link(signed?'new-request/'+s.id:'login','View order options'))).join('')+'</div>'):'')+card('Verified customer reviews',(session.public_reviews||[]).length?reviewCards(session.public_reviews.slice(0,3))+link('reviews','All reviews'):'<p>No consented customer reviews have been published yet.</p>')+(session.mode==='sandbox'?'<div class="notice">Protected sandbox. Use fictional data and .test email addresses only.</div>':'')+'</div>';
}
function authPage(r){if(r==='login'&&document.body.dataset.entry==='admin')return hero('Air Administration','Sign in','Sign in with your authorised owner or operator account.')+card('Admin access',form('login',field('Email','email','email','autocomplete="email" required')+field('Password','password','password','autocomplete="current-password" required'),'Sign in')+'<div class="row">'+link('forgot','Forgot password?')+'<a class="button" href="index.html#/login">Customer sign in</a></div>');if(r==='login')return hero('Welcome back','Sign in','Access your account and your saved work.')+card('Your account',form('login',field('Email','email','email','autocomplete="email" required')+field('Password','password','password','autocomplete="current-password" required'),'Sign in')+'<div class="row">'+link('forgot','Forgot password?')+link('register','Create account')+link('resend','Resend verification')+'</div>');
 if(r==='register')return hero('Join Air','Create account','Start your private workspace.')+card('Registration',form('register',field('Display name','name','text','required maxlength="80" autocomplete="name"')+field('Email','email','email','required autocomplete="email"')+field('Password (12+ characters)','password','password','required minlength="12" maxlength="72" autocomplete="new-password"')+(session.mode==='sandbox'?'<p>Use a fictional .test email address, not your real password.</p>':'<div class="notice"><label class="consent"><input type="checkbox" name="terms" value="accepted" required> I accept the published terms and privacy notice.</label><p>'+link('help','View policies')+'</p></div>'),'Create account'));
 return hero('Account access',r==='forgot'?'Reset password':'Resend email verification','For eligible accounts, we send a secure single-use link.')+card('Email address',form(r,field('Email','email','email','required autocomplete="email"'),'Request link'));
}

// Support shortcuts are owner-approved public contact links. No prefill, no provider integration, no automatic network calls.
const contactChannels=[
 ['telegram','Telegram','https://t.me/your_handle'],
 ['facebook','Facebook','https://www.facebook.com/your.page'],
 ['messenger','Messenger','https://m.me/your.page']
];
function validContactHref(channel,value){
 if(typeof value!=='string'||value.length>240||!/^https:\/\/[A-Za-z0-9.-]+\/[A-Za-z0-9._/?=]+$/.test(value))return '';
 try{
  const u=new URL(value),p=u.pathname.replace(/\/+$/,''),h=u.hostname.toLowerCase(),q=u.search;
  if(u.protocol!=='https:'||u.username||u.password||u.port||u.hash)return '';
  let match=null;
  if(channel==='telegram'&&h==='t.me'&&!q){
   match=p.match(/^\/([A-Za-z][A-Za-z0-9_]{4,31})$/);
   if(match&&/^(share|login|proxy|socks|joinchat|addstickers|addemoji|confirmphone|iv|setlanguage|boost|bg|invoice|giftcode|contact|addtheme|premium_offer|business|passport|addlist|resolve|start|startapp|shareurl|forward)$/i.test(match[1]))return '';
   return match?value:'';
  }
  if(channel==='facebook'&&['facebook.com','www.facebook.com','m.facebook.com'].includes(h)){
   if(p==='/profile.php'&&/^\?id=[0-9]{5,30}$/.test(q))return value;
   if(!q)match=p.match(/^\/([A-Za-z0-9][A-Za-z0-9.]{1,99})$/);
  }
  if(channel==='messenger'&&!q){
   if(h==='m.me')match=p.match(/^\/([A-Za-z0-9][A-Za-z0-9.]{1,99})$/);
   if(['messenger.com','www.messenger.com'].includes(h))match=p.match(/^\/t\/([A-Za-z0-9][A-Za-z0-9.]{1,99})$/);
  }
  if(!match||/\.\.|\.$|\.php$/i.test(match[1])||/^(login|logout|share|sharer|redirect|help|support|home|watch|groups|marketplace|pages|events|search|dialog|oauth|settings|recover|recovery|checkpoint|privacy|terms|policies|messages|messenger|about|friends|gaming|reel|reels|story|stories|permalink|l|flx|connect|me)$/i.test(match[1]))return '';
  return value;
 }catch{return '';}
}
const contactIcons={
 telegram:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M21 3 2.6 10.5l7 2.7L12 21l9-18Z"/><path d="m9.6 13.2 6.8-5.6"/></svg>',
 facebook:'<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 22v-9h3l.5-4H14V7c0-1.2.4-2 2-2h2V2h-3c-3.4 0-5 2-5 5v2H7v4h3v9z"/></svg>',
 messenger:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.4c0 5.2-4.5 9.4-10 9.4-1.1 0-2.1-.1-3-.4L5 22v-4.2a9.2 9.2 0 0 1-3-6.4C2 6.2 6.5 2 12 2s10 4.2 10 9.4Z"/><path d="m6.8 14.2 4-4.5 2.8 2.7 3.6-4"/></svg>',
 tickets:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h4"/></svg>'
};
function supportButtons(compact=false){
 const contacts=session.support_contacts||{};
 const tiles=contactChannels.filter(([id])=>validContactHref(id,contacts[id])).map(([id,label])=>{
  const href=validContactHref(id,contacts[id]);
  const content='<span class="support-icon support-'+id+'">'+contactIcons[id]+'</span><span class="support-contact-label">'+esc(label)+'</span><small>'+(href?'Open chat':'Not configured')+'</small>';
  return href?'<a class="support-contact" href="'+esc(href)+'" target="_blank" rel="noopener noreferrer" aria-label="'+esc(label)+' support (opens external site)">'+content+'</a>':'<span class="support-contact support-disabled" aria-disabled="true" aria-label="'+esc(label)+' support not configured">'+content+'</span>';
 }).join('');
 const tickets='<a class="support-contact support-ticket" href="#/'+(session.user?'tickets':'login')+'" aria-label="'+(session.user?'Open support tickets':'Sign in for support tickets')+'"><span class="support-icon">'+contactIcons.tickets+'</span><span class="support-contact-label">Tickets</span><small>In Air</small></a>';
 return '<section class="card support-shortcuts '+(compact?'support-compact':'')+'" aria-label="Quick support"><div class="support-shortcuts-heading"><div><h2>Contact Air</h2><p>Choose the channel you prefer.</p></div><a href="#/help" class="support-all-link">Help center <span aria-hidden="true">›</span></a></div><div class="support-contact-grid">'+tickets+tiles+'</div></section>';
}
function supportSettingsCard(d){
 const contacts=d.support_contacts||{};
 return card('Official support contacts','<p>Set your own public business contact URLs. Blank fields leave shortcuts disabled. Only approved platform hosts and account paths are accepted; no accounts are created, no messages are sent automatically, and no private credentials are needed.</p>'+form('support_contacts_save',contactChannels.map(([id,label,placeholder])=>field(label+' support URL',id,'url','maxlength="240" placeholder="'+esc(placeholder)+'"',contacts[id]||'')).join(''),'Save support contacts'));
}

function customerQuickActions(r){
 if(!session.user||r!=='overview')return '';
 return '<section class="air-quick-actions" aria-label="Quick actions">'+[['new-request','New order'],['catalog','Services'],['wallet','Add funds'],['help','Support']].map(([routeName,label])=>'<a class="quick-link" href="#/'+routeName+'" '+(r===routeName?'aria-current="page"':'')+'>'+iconTile(routeName)+'<span>'+esc(label)+'</span></a>').join('')+'</section>';
}
function overview(){const open=(data.requests||[]).filter(x=>!['complete','cancelled'].includes(x.state)).length,tickets=(data.tickets||[]).filter(x=>x.state==='open').length;return hero('Customer workspace','Hello, '+session.user.name,'',link('new-request','New order','button primary')+link('catalog','Explore services'))+'<div class="air-overview-metrics">'+[['wallet','Available balance',money(data.balance),'PHP ledger'],['orders','Open orders',open,'In your order history'],['tickets','Open tickets',tickets,'Support conversations'],['receiptMobile','Committed orders',money((data.summary||[]).filter(x=>x.state!=='cancelled').reduce((a,x)=>a+Number(x.total||0),0)),'Recorded order value'],['checkI','Completed orders',Number((data.summary||[]).find(x=>x.state==='complete')?.count||0),'Completed work']].map(([i,l,v,d])=>'<div class="stat">'+iconTile(i)+'<div><small>'+esc(l)+'</small><strong>'+esc(v)+'</strong><small>'+esc(d)+'</small></div></div>').join('')+'</div><br>'+card('Recent orders',requestTable((data.requests||[]).slice(0,5)))+card('Latest notes',(data.announcements||[]).length?data.announcements.slice(0,3).map(x=>'<div class="event">'+esc(x.body)+'<br><small>'+esc(x.created_at)+'</small></div>').join(''):empty('No announcements.'))+supportButtons(true);}
async function catalog(){const d=await airRecordWindow('catalog');return hero('Service library','Find the right creative service','',link('new-request','Place an order','button primary'))+orderTabs('catalog')+airPlatformFilter(airListState('catalog').platform||'all','catalog')+airPagedCard('Browse services','catalog',d,airCatalogRows(d.rows))+suggestions();}
function catalogResults(){}
function categoryDisplay(key){return data.services?.find(x=>x.category===key)?.category_label||key;}
const orderTabs=active=>'<div class="air-worktabs" aria-label="Order options">'+[['new-request','New order'],['catalog','Services'],['batch','Batch']].map(([r,l])=>'<a class="button '+(active===r?'active':'')+'" href="#/'+r+'" '+(active===r?'aria-current="page"':'')+'>'+icon(r)+esc(l)+'</a>').join('')+'</div>';
/* Platform navigation reflects owner-assigned catalog metadata only. */
const AIR_PLATFORMS=[
 ['all','All','<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>'],
 ['general','Creators & agencies','<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1L3.2 9.4l6.1-.9z"/>'],
 ['instagram','Instagram','<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.7h.01" stroke-width="3"/>'],
 ['facebook','Facebook','<path d="M14 21v-8h3l.6-4H14V7c0-1.3.6-2 2-2h2V2h-3c-3.1 0-5 2-5 5v2H7v4h3v8z" fill="currentColor" stroke="none"/>'],
 ['tiktok','TikTok','<path d="M14 4v11a4 4 0 1 1-4-4M14 4c.5 3 2 5 5 5"/>'],
 ['youtube','YouTube','<rect x="3" y="5" width="18" height="14" rx="4" fill="currentColor" stroke="none"/><path d="m10 9 6 3-6 3z" fill="white" stroke="none"/>'],
 ['telegram','Telegram','<path d="m3 11 18-7-4 16-5-5-3 2-1-5-5-1z"/><path d="m8 12 9-5-5 8"/>'],
 ['x','X','<path d="M5 4h4l10 16h-4zM19 4 5 20"/>'],
 ['linkedin','LinkedIn','<path d="M5 9v10M5 5h.01M10 19V9m0 4c0-5 8-5 8 0v6" stroke-width="2.7"/>'],
 ['whatsapp','WhatsApp','<path d="M21 12a9 9 0 0 1-13 8l-5 1 1-5a9 9 0 1 1 17-4z"/><path d="M8 7c-1 4 3 8 7 9l2-2-3-2-1 1c-2-1-3-2-3-3l1-1-2-3z"/>'],
 ['snapchat','Snapchat','<path d="M12 3c-3.5 0-5 2.6-5 6v2l-2 1.5L3 14l3 1 1 3 3-1 2 2 2-2 3 1 1-3 3-1-2-1.5-2-1.5V9c0-3.4-1.5-6-5-6z"/>'],
 ['threads','Threads','<path d="M18 7c-3-5-11-4-13 2-2 6 1 12 7 12 5 0 8-3 8-6 0-4-3-6-7-6-5 0-6 7-1 7 4 0 4-5 2-7"/>'],
 ['spotify','Spotify','<circle cx="12" cy="12" r="9" fill="currentColor" stroke="none"/><path d="M6 10c4-1.5 8-1 12 .7M7 13c3-1 6-.7 10 .7M8 16c2-1 5-.5 8 .5" stroke="white"/>'],
 ['twitch','Twitch','<path d="M4 4h17v13l-4 4h-4l-4 3v-3H4zM10 8v5M16 8v5"/>'],
 ['shopee','Shopee','<path d="M5 8h14l2 13H3zM9 8V6a3 3 0 0 1 6 0v2"/><path d="M15 11c-4-2-6 2-2 3s2 5-3 3"/>']
];
function airPlatformKey(service){const k=String(service?.platform||'general').toLowerCase();return AIR_PLATFORMS.some(x=>x[0]===k&&k!=='all')?k:'general';}
function airCategoryKey(service){return String(service?.category_key||service?.category||'');}
function airOrderCategoryLabel(key){return data.services?.find(x=>airCategoryKey(x)===key)?.category_label||data.catalog_categories?.find(x=>String(x.category_key||x.category)===key)?.category_label||categoryDisplay(key);}
function airPlatformIcon(k){const p=AIR_PLATFORMS.find(x=>x[0]===k)||AIR_PLATFORMS[1];return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+p[2]+'</svg>';}
function airPlatformFilter(active='all',context='order'){
 const services=data.services||[];
 return '<div class="air-platform-shell"><div class="air-platform-nav" aria-label="Service platforms" role="group">'+AIR_PLATFORMS.map(([k,label])=>{const count=k==='all'?services.length:services.filter(s=>airPlatformKey(s)===k).length;return '<button type="button" class="air-platform-pill" data-'+context+'-platform="'+k+'" data-platform="'+k+'" aria-label="'+esc(label+' · '+count+' published services')+'" aria-pressed="'+String(active===k)+'">'+airPlatformIcon(k)+'<span>'+esc(label)+'</span></button>';}).join('')+'</div><div class="air-platform-progress" aria-hidden="true"><span></span></div></div>';
}
function airUpdatePlatformScroll(){document.querySelectorAll('.air-platform-nav').forEach(bar=>{const track=bar.parentElement.querySelector('.air-platform-progress'),thumb=track?.firstElementChild;if(!thumb||!bar.scrollWidth||!track.clientWidth)return;const ratio=Math.min(1,bar.clientWidth/bar.scrollWidth),width=Math.max(14,track.clientWidth*ratio),range=Math.max(0,track.clientWidth-width),max=bar.scrollWidth-bar.clientWidth;thumb.style.width=width+'px';thumb.style.transform='translateX('+(max>0?range*bar.scrollLeft/max:0)+'px)';track.hidden=max<=0;});}
document.addEventListener('scroll',e=>{if(e.target?.classList?.contains('air-platform-nav'))airUpdatePlatformScroll();},true);
window.addEventListener('resize',airUpdatePlatformScroll);
function airSelectedPlatform(){return $('.air-platform-pill[aria-pressed="true"]')?.dataset.orderPlatform||'all';}
function airOrderCategoryOptions(services,current='All'){
 const cats=[...new Set(services.map(airCategoryKey).filter(Boolean))];
 return ['All',...cats].map(c=>'<option value="'+esc(c)+'" '+(c===current?'selected':'')+'>'+esc(c==='All'?'All categories':airOrderCategoryLabel(c))+'</option>').join('');
}
document.addEventListener('click',e=>{
 const btn=e.target.closest('[data-order-platform]');if(!btn)return;
 const sel=$('#order-category');if(!sel)return;
 const platform=btn.dataset.orderPlatform;if(!AIR_PLATFORMS.some(p=>p[0]===platform))return;
 document.querySelectorAll('[data-order-platform]').forEach(x=>x.setAttribute('aria-pressed',String(x===btn)));
 airCategoryClose();airPickerClose();
 const services=data.services.filter(s=>platform==='all'||airPlatformKey(s)===platform);
 const current=services.some(s=>airCategoryKey(s)===sel.value)?sel.value:'All';
 sel.innerHTML=airOrderCategoryOptions(services,current);
 airCategoryRefresh();filterRequestServices();
 btn.scrollIntoView({block:'nearest',inline:'nearest',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
});
function newRequest(id){
 if(session.settings&&Number(session.settings.new_requests_open)===0)return hero('','New orders paused','Existing orders and support remain accessible.',link('orders','View orders'))+supportButtons(true);
 if(!(data.services||[]).length)return hero('','No services available','The catalog is not published yet.');
 const service=data.services.find(x=>Number(x.id)===Number(id))||data.services[0];
 const platform=id?airPlatformKey(service):'all',filtered=data.services.filter(x=>platform==='all'||airPlatformKey(x)===platform);
 const categoryKey=id?airCategoryKey(service):'All';
 const stats=typeof airOrderSummaryCards==='function'?airOrderSummaryCards():'';
 const assistance=typeof airOrderAssistanceBanner==='function'?airOrderAssistanceBanner():'';
 const rail=typeof airOrderSideRail==='function'?airOrderSideRail():'<aside class="order-rail"><section class="card support-card order-help-card"><h2>Need a hand?</h2><div class="row"><button type="button" data-concierge-open>Ask Ari</button>'+link('tickets','Open ticket')+'</div></section></aside>';
 const categoryPicker='<div class="air-service-field air-category-field"><label for="category-picker">Category</label><select id="order-category" class="air-native-service" tabindex="-1" aria-hidden="true" aria-label="Selected category">'+airOrderCategoryOptions(filtered,categoryKey)+'</select><button type="button" id="category-picker" class="air-service-picker" aria-haspopup="listbox" aria-expanded="false" aria-controls="category-picker-options"><span class="air-picker-copy"><span class="air-picker-glyph">'+icon('listI')+'</span><strong>'+esc(categoryKey==='All'?'All categories':airOrderCategoryLabel(categoryKey))+'</strong></span><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linejoin="round" stroke-linecap="round"/></svg></button><div id="category-popover" class="air-picker-popover" hidden><div class="air-category-search"><input id="category-query" type="search" aria-label="Search categories" placeholder="Search categories" autocomplete="off"></div><div role="listbox" id="category-picker-options" aria-label="Categories"></div></div></div>';
 const picker='<div class="air-service-field"><label for="service-picker">Service</label><select id="service" name="service" class="air-native-service" tabindex="-1" aria-hidden="true" aria-label="Selected service">'+filtered.filter(x=>categoryKey==='All'||airCategoryKey(x)===categoryKey).map(x=>'<option value="'+esc(x.id)+'" '+(String(x.id)===String(service.id)?'selected':'')+'>'+esc(x.name)+'</option>').join('')+'</select><button type="button" id="service-picker" class="air-service-picker" aria-haspopup="listbox" aria-expanded="false" aria-controls="service-picker-options"><span class="air-picker-copy"></span><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linejoin="round" stroke-linecap="round"/></svg></button><div class="air-picker-popover" id="service-picker-options" role="listbox" aria-label="Available services" hidden></div></div>';
 return hero('','Place an order','')+stats+'<div class="air-order"><div class="air-order-main">'+assistance+'<div class="card air-order-search-card"><div class="order-search"><label for="service-query" class="air-sr-status">Find a service</label><div class="search-control">'+icon('searchI')+'<input id="service-query" type="search" placeholder="Search services" autocomplete="off"></div></div></div>'+airPlatformFilter(platform)+'<section class="card order-form" id="order-workbench" tabindex="-1">'+orderTabs('new-request')+'<div class="air-order-form-heading">'+icon('new-request')+'<h2>Create an order</h2></div>'+categoryPicker+form('submit',picker+'<div id="quote" class="air-selected-slip" aria-live="polite"></div>'+field('Reference link (optional)','reference_url','url','maxlength="400" placeholder="https://..."')+'<div class="order-input-pair">'+field('Quantity (1–'+esc(session.settings?.max_items||10)+')','units','number','required min="1" max="'+(session.settings?.max_items||10)+'"','1')+'<div class="order-unit-price"><small>Per item</small><strong id="order-unit-price">—</strong></div></div>'+area('Order details','brief').replace('maxlength="2000"','minlength="10" maxlength="2000" placeholder="Describe the work (10+ characters)"')+'<input type="hidden" name="key" value="'+key()+'"><div class="order-total"><small>Charge</small><strong id="inline-estimate">—</strong></div>','Review order')+'</section></div>'+rail+'</div>';
}
function airCategoryRefresh(query=''){
 const sel=$('#order-category'),button=$('#category-picker'),list=$('#category-picker-options');
 if(!sel||!button||!list)return;
 const label=sel.selectedOptions[0]?.textContent||'All categories';
 button.querySelector('.air-picker-copy strong').textContent=label;
 const options=Array.from(sel.options).filter(o=>o.textContent.toLowerCase().includes(query.trim().toLowerCase()));
 list.innerHTML=options.length?options.map(o=>'<button type="button" role="option" tabindex="-1" aria-selected="'+String(o.value===sel.value)+'" data-order-category="'+esc(o.value)+'"><span class="air-picker-option-copy"><strong>'+esc(o.textContent)+'</strong></span><span class="air-picker-check" aria-hidden="true">'+(o.value===sel.value?'✓':'')+'</span></button>').join(''):'<p class="air-category-empty">No categories found</p>';
}
function airCategoryClose(focus=false){const b=$('#category-picker'),p=$('#category-popover');if(!b||!p)return;p.hidden=true;b.setAttribute('aria-expanded','false');if(focus)b.focus();}
function airCategoryOpen(){const b=$('#category-picker'),p=$('#category-popover');if(!b||!p)return;airPickerClose();p.hidden=false;b.setAttribute('aria-expanded','true');const q=$('#category-query');q.value='';airCategoryRefresh();q.focus({preventScroll:true});}
document.addEventListener('click',e=>{
 const b=e.target.closest('#category-picker'),option=e.target.closest('[data-order-category]'),pop=$('#category-popover');if(!pop)return;
 if(b){if(pop.hidden)airCategoryOpen();else airCategoryClose(true);return;}
 if(option&&pop.contains(option)){const native=$('#order-category');native.value=option.dataset.orderCategory;airCategoryClose(true);airCategoryRefresh();filterRequestServices();return;}
 if(!e.target.closest('.air-category-field')&&!pop.hidden)airCategoryClose();
});
document.addEventListener('input',e=>{if(e.target.id==='category-query')airCategoryRefresh(e.target.value);});
document.addEventListener('keydown',e=>{
 const b=$('#category-picker'),pop=$('#category-popover');if(!b||!pop||!e.target.closest('.air-category-field'))return;
 if(e.key==='Escape'){e.preventDefault();airCategoryClose(true);return;}if(e.key==='Tab'){airCategoryClose();return;}
 if(['ArrowDown','ArrowUp','Home','End'].includes(e.key)&&e.target.id!=='category-query'||['ArrowDown','ArrowUp'].includes(e.key)&&e.target.id==='category-query'){
  e.preventDefault();if(pop.hidden){airCategoryOpen();return;}const items=Array.from(pop.querySelectorAll('[role=option]'));if(!items.length)return;const idx=items.indexOf(document.activeElement),i=e.key==='Home'?0:e.key==='End'?items.length-1:idx<0?(e.key==='ArrowUp'?items.length-1:0):(idx+(e.key==='ArrowDown'?1:-1)+items.length)%items.length;items[i]?.focus();items[i]?.scrollIntoView({block:'nearest'});
 }
});
function airPickerRefresh(){
 const sel=$('#service'),btn=$('#service-picker'),list=$('#service-picker-options');if(!sel||!btn||!list)return;
 const selected=data.services.find(s=>String(s.id)===sel.value),copy=btn.querySelector('.air-picker-copy');
 btn.disabled=!selected;
 copy.innerHTML=selected?'<span class="air-picker-glyph air-service-platform" data-platform="'+airPlatformKey(selected)+'">'+(airPlatformKey(selected)==='general'?icon('markI'):airPlatformIcon(airPlatformKey(selected)))+'</span><span><strong>'+esc(selected.name)+'</strong><small>'+esc(airOrderCategoryLabel(airCategoryKey(selected)))+' · '+money(selected.price)+'</small></span>':'<span>No matching services</span>';
 list.innerHTML=Array.from(sel.options).filter(o=>o.value).map(o=>{const service=data.services.find(s=>String(s.id)===o.value);return '<button type="button" role="option" tabindex="-1" aria-selected="'+String(o.value===sel.value)+'" data-service-option="'+esc(o.value)+'"><span class="air-picker-option-copy"><strong>'+esc(o.textContent)+'</strong><small>'+esc(airOrderCategoryLabel(airCategoryKey(service)))+'</small></span><span class="air-picker-rate">'+money(service?.price)+'</span><span class="air-picker-check" aria-hidden="true">'+(o.value===sel.value?'✓':'')+'</span></button>'}).join('');
}
function airPickerClose(focus=false){const btn=$('#service-picker'),list=$('#service-picker-options');if(!btn||!list)return;btn.setAttribute('aria-expanded','false');list.hidden=true;if(focus)btn.focus();}
function airPickerOpen(){const btn=$('#service-picker'),list=$('#service-picker-options');if(!btn||!list||btn.disabled)return;airCategoryClose();list.hidden=false;btn.setAttribute('aria-expanded','true');const item=list.querySelector('[aria-selected=true]')||list.querySelector('[role=option]');item?.focus({preventScroll:true});item?.scrollIntoView({block:'nearest'});}
document.addEventListener('click',e=>{
 const picker=e.target.closest('#service-picker'),option=e.target.closest('[data-service-option]'),list=$('#service-picker-options');
 if(picker){if(picker.getAttribute('aria-expanded')==='true')airPickerClose(true);else airPickerOpen();return;}
 if(option&&list?.contains(option)){const sel=$('#service');sel.value=option.dataset.serviceOption;airPickerClose(true);sel.dispatchEvent(new Event('change',{bubbles:true}));return;}
 if(list&&!list.hidden&&!e.target.closest('.air-service-field'))airPickerClose();
});
document.addEventListener('keydown',e=>{
 const btn=$('#service-picker'),list=$('#service-picker-options');if(!btn||!list)return;
 const option=e.target.closest('[data-service-option]');if(e.target!==btn&&!option)return;
 if(e.key==='Escape'){e.preventDefault();airPickerClose(true);return;}if(e.key==='Tab'){airPickerClose();return;}
 if(['ArrowDown','ArrowUp','Home','End'].includes(e.key)){e.preventDefault();if(list.hidden){airPickerOpen();return;}const opts=Array.from(list.querySelectorAll('[role=option]')),idx=opts.indexOf(document.activeElement);const i=e.key==='Home'?0:e.key==='End'?opts.length-1:(idx+(e.key==='ArrowDown'?1:-1)+opts.length)%opts.length;opts[i]?.focus();opts[i]?.scrollIntoView({block:'nearest'});}
});
function quote(){
 const el=$('#quote'),selectEl=$('#service'),q=$('#inline-estimate'),unit=$('#order-unit-price');if(!el||!selectEl)return;const service=data.services.find(x=>String(x.id)===selectEl.value),u=Number($('#units').value),valid=Number.isInteger(u)&&u>=1&&u<=Number(session.settings?.max_items||10);
 const submit=$('#order-workbench button[type=submit]');if(submit)submit.disabled=!service;if(!service){el.innerHTML=empty('No published services match. Try another platform or category.');if(q)q.textContent='—';if(unit)unit.textContent='—';airPickerRefresh();airCategoryRefresh();return;}
 const total=valid?money(service.price*u):'—';if(q)q.textContent=total;if(unit)unit.textContent=money(service.price);
 const history=(session.insights?.services||[]).find(x=>String(x.id)===String(service.id)),measured=history?.median_minutes!==null&&history?.median_minutes!==undefined;
 el.innerHTML='<div class="air-slip-top"><span class="air-slip-kicker">'+icon('checkI')+' Description</span><span class="badge">'+esc(service.category_label||service.category)+'</span></div><p>'+esc(service.description)+'</p><div class="air-service-analytics"><span>Service analytics'+(session.mode==='sandbox'?' · sample':'')+'</span><strong>'+esc(measured?timeLabel(history.median_minutes)+' median':'Not enough history')+'</strong>'+(measured?'<small>'+esc(history.completed_count)+' completed · last 30 days</small>':'')+'</div>';
 airPickerRefresh();airCategoryRefresh();
}
function filterRequestServices(category){
 const input=$('#service-query'),sel=$('#service');if(!input||!sel)return;
 const categoryEl=$('#order-category');
 if(category!==undefined&&categoryEl)categoryEl.value=category;
 const c=categoryEl?.value||'All',platform=airSelectedPlatform(),q=input.value.trim().toLowerCase(),old=sel.value;
 const matches=data.services.filter(s=>(platform==='all'||airPlatformKey(s)===platform)&&(c==='All'||airCategoryKey(s)===c)&&(s.name+' '+s.description).toLowerCase().includes(q));
 airPickerClose();sel.innerHTML=matches.length?matches.map(s=>'<option value="'+esc(s.id)+'" '+(String(s.id)===old?'selected':'')+'>'+esc(s.name)+'</option>').join(''):'<option value="">No matches</option>';quote();
}
function batch(){if(session.settings&&Number(session.settings.new_requests_open)===0)return hero('Creative workbench','New orders paused','Existing records and support remain accessible.',link('orders','View orders'));const options=[['','Choose service'],...(data.services||[]).map(s=>[s.id,s.name])];return hero('Creative workbench','Bulk orders','Submit up to three services together.')+orderTabs('batch')+'<div class="grid">'+card('Bulk order work',form('batch',[1,2,3].map(i=>'<div class="card"><h3>Item '+i+'</h3>'+select('Service','batch-service-'+i,options)+field('Items','batch-units-'+i,'number','min="1" max="10"','1')+'<div><label for="batch-brief-'+i+'">Creative brief</label><textarea name="batch-brief-'+i+'" id="batch-brief-'+i+'" maxlength="2000"></textarea></div><input type="hidden" name="batch-key-'+i+'" value="'+key()+'"></div>').join(''),'Submit bulk order'))+card('Preflight','<div id="batch-estimate"></div><p>Each selected item needs its own brief. All orders succeed together or the transaction rolls back.</p>')+'</div>';}
function batchQuote(){if(!$('#batch-estimate'))return;let sum=0,ok=true,ids=[];for(let i=1;i<=3;i++){const s=data.services.find(x=>String(x.id)===$('#batch-service-'+i).value);if(!s)continue;const n=Number($('#batch-units-'+i).value);if(!Number.isInteger(n)||n<1||n>(session.settings?.max_items||10)||ids.includes(s.id)||$('#batch-brief-'+i).value.trim().length<10)ok=false;ids.push(s.id);sum+=s.price*n;}$('#batch-estimate').innerHTML='<div class="metric">'+money(sum)+'</div><p>Balance remaining: '+money(data.balance-sum)+'</p><div class="notice">'+(ids.length&&ok&&sum<=data.balance?'Ready to submit for server validation.':'Check distinct services, quantities, briefs and budget.')+'</div>';}
function compare(){return hero('Decision tools','Compare services','Compare price and scope.')+card('Service comparison',select('First service','compare-first',(data.services||[]).map(s=>[s.id,s.name]))+select('Second service','compare-second',(data.services||[]).map(s=>[s.id,s.name]),data.services?.[1]?.id)+field('Items','compare-units','number','min="1" max="10"','1')+'<br><div id="compare-result"></div>');}
function compareQuote(){if(!$('#compare-result'))return;let a=data.services.find(s=>String(s.id)===$('#compare-first').value),b=data.services.find(s=>String(s.id)===$('#compare-second').value),n=Number($('#compare-units').value);$('#compare-result').innerHTML=a&&b&&Number.isInteger(n)&&n>=1&&n<=10?'<div class="grid">'+[a,b].map(s=>card(s.name,'<p>'+esc(s.description)+'</p><div class="metric">'+money(s.price*n)+'</div>'+link('new-request/'+s.id,'Choose service'))).join('')+'</div>':empty('Choose two services and a valid item count.');}
function analytics(){const summary=data.summary||[];const active=summary.filter(x=>!['cancelled','complete'].includes(x.state)).reduce((s,x)=>s+Number(x.total),0),done=summary.filter(x=>x.state==='complete').reduce((s,x)=>s+Number(x.total),0);return hero('Workspace intelligence','Analytics','Your order activity.')+'<div class="grid three">'+card('Active estimates','<div class="metric">'+money(active)+'</div>')+card('Completed estimates','<div class="metric">'+money(done)+'</div>')+card('Available balance','<div class="metric">'+money(data.balance)+'</div>')+'</div><br>'+card('Order status breakdown',table(['Status','Count','Total'],summary.map(x=>[status(x.state),esc(x.count),money(x.total)])));}
function activity(){const rows=[...(data.requests||[]).map(x=>({date:x.created_at,title:x.service_name,detail:'Order #'+x.id+' · '+x.state,route:'request/'+x.id})),...(data.tickets||[]).map(x=>({date:x.created_at,title:x.subject,detail:'Ticket #'+x.id+' · '+x.state,route:'ticket/'+x.id})),...(data.ledger||[]).map(x=>({date:x.created_at,title:x.kind,detail:money(x.amount),route:'wallet'}))].sort((a,b)=>b.date.localeCompare(a.date)).slice(0,50);return hero('Workspace activity','Activity','')+card('Activity history',rows.length?rows.map(x=>'<div class="event"><b>'+esc(x.title)+'</b><br>'+esc(x.detail)+'<br><small>'+esc(x.date)+'</small> '+link(x.route,'View')+'</div>').join(''):empty('No activity yet.'));}
function requestTable(rows,staff=false){return table(['ID','Service','Estimate','Status',''],rows.map(x=>['#'+esc(x.id),esc(x.service_name),money(x.total),status(x.state),link((staff?'staff-request':'request')+'/'+x.id,'Details')]));}
async function orders(){const d=await airRecordWindow('orders');return hero('Order history','Your creative orders','',link('new-request','New order','button primary'))+airPagedCard('Orders','orders',d,airCompactOrders(d.rows));}
function orderResults(){}
async function wallet(){const [payments,ledger]=await Promise.all([airRecordWindow('deposits'),airRecordWindow('ledger')]);return hero('Financial workspace','Wallet & payment history',session.mode==='sandbox'?'Fictional sample balances. Never send actual money.':'Review your available balance and payment reconciliation status.')+'<div class="grid">'+card('Available balance','<div class="metric">'+money(data.balance)+'</div><p>Currency: PHP</p>')+card('Submit payment reference',session.manual_payment?'<div class="notice">'+esc(session.payment_instructions)+'</div>'+((session.finance_display||[]).length?'<p>Accepted reference labels: '+esc(session.finance_display.map(x=>x.label).join(' · '))+'</p>':'<p>No optional method labels configured. Use the private business instructions.</p>')+form('deposit',field('Amount (PHP, minimum ₱100)','amount','number','required min="100" max="100000" step="0.01"')+field('Payment reference','reference','text','required maxlength="80"'),'Submit for review'):'<div class="notice">Payments are not enabled.</div>')+'</div><br>'+airPagedCard('Payment requests','deposits',payments,airDepositRows(payments.rows))+airPagedCard('Ledger','ledger',ledger,airLedgerRows(ledger.rows))+(session.mode==='sandbox'&&session.user?.role==='customer'?card('Sample promotions',link('rewards','Coupons & referrals','button')):'');}
async function tickets(){const d=await airRecordWindow('tickets');return hero('Support center','Tickets','Keep questions, feedback and order context together.')+'<div class="grid">'+card('New ticket',form('ticket_create',field('Subject','subject','text','required minlength="3" maxlength="100"')+field('Linked order ID (optional)','request_id','number','min="1" step="1" placeholder="Order number"')+area('Message','body'),'Create ticket')+'<p class="detail">Find an order ID in your order history.</p>')+airPagedCard('Your tickets','tickets',d,airCompactTickets(d.rows))+'</div>';}
function ticketTable(rows,staff=false){return table(['ID','Subject','Status',''],rows.map(x=>['#'+esc(x.id),esc(x.subject),status(x.state),link((staff?'staff-ticket':'ticket')+'/'+x.id,'Open')]));}
function account(){return hero('Your workspace','Account settings','Keep your profile and security settings up to date.')+'<section class="card account-hero"><span class="account-avatar">'+esc((session.user.name||'U').trim().split(/\s+/).slice(0,2).map(x=>x[0]).join('').toUpperCase())+'</span><div class="account-identity"><div class="eyebrow">Customer workspace</div><h2>'+esc(session.user.name)+'</h2><p>'+esc(session.user.email)+'</p></div></section>'+'<div class="grid">'+card('Profile',form('profile',field('Name','name','text','required maxlength="80"',session.user.name)+field('Email','email','email','readonly',session.user.email)+select('Appearance','theme',[['system','System'],['light','Light'],['dark','Dark']],session.user.theme),'Save profile')+'<div class="air-theme-device-note"><small>Top-bar appearance is a device preference. Saving your profile restores your account setting.</small><button type="button" id="air-theme-reset">Use account appearance</button></div>')+card('Security',form('password',field('Current password','current','password','required autocomplete="current-password"')+field('New password','password','password','required minlength="12" maxlength="72" autocomplete="new-password"'),'Change password')+'<p>Changing your password invalidates other sessions and signs you out.</p>')+'</div>';}
function updates(){return hero('Air notes','Announcements','Updates from the workspace team.')+card('Timeline',(data.announcements||[]).map(x=>'<div class="event">'+esc(x.body)+'<br><small>'+esc(x.created_at)+'</small></div>').join('')||empty('No announcements yet.'));}
function help(){const b=session.branding||{};return (b.legal_name||b.public_email?card('Business information','<p>'+esc(b.legal_name||b.display_name||'Air Precision')+'</p>'+(b.public_email?'<p>Public business email: '+esc(b.public_email)+'</p>':'')):'')+hero('Help center','Here to help','A plain-language guide to using Air.')+supportButtons()+card('How orders work','<p>Choose a legitimate creative service. Supply your brief, review the estimate, and submit. Follow status changes, review delivered text, request a revision, or accept completed work.</p><p>Cancellation is available before fulfillment begins. Contact support about other concerns.</p>')+card('Privacy and payments','<p>Never share passwords or payment card details in a brief or ticket. Payment credits are granted only after verified reconciliation.</p>'+(safePolicy(session.policy_url)?'<p><a href="'+esc(session.policy_url)+'" rel="noopener">Terms of service</a></p>':'<p>Terms must be approved before publication.</p>')+(safePolicy(session.privacy_url)?'<p><a href="'+esc(session.privacy_url)+'" rel="noopener">Privacy notice</a></p>':'<p>Privacy policy must be approved before publication.</p>')+(session.user?link('tickets','Contact support','button primary'):link('login','Sign in for support')))+card('Brief helper','<p>Organize a draft locally. This tool extracts the first three distinct sentences; it is not an AI service and does not transmit the text.</p><label for="brief-helper">Draft text</label><textarea id="brief-helper" maxlength="3000" placeholder="Paste a non-confidential draft"></textarea><br>'+btn('Extract key sentences','summarize')+'<div id="summary-output" class="notice" aria-live="polite">Your extracted sentences appear here.</div>');}
async function requestDetail(id,staff){const d=await api('request',{id:Number(id),staff}),x=d.request;const transitions=staff?{submitted:['in_progress','cancelled'],in_progress:['delivered','cancelled'],revision:['delivered','cancelled']}:{submitted:['cancelled'],delivered:['revision','complete']};return hero('Order #'+x.id,x.service_name,'Status: '+x.state.replaceAll('_',' '),link(staff?'staff-requests':'orders','Back to orders'))+'<div class="grid">'+card('Order details','<p class="detail order-brief-text">'+esc(x.brief)+'</p><div class="metric">'+money(x.total)+'</div><p>'+esc(x.units)+' items × '+money(x.unit_price)+'</p>'+status(x.state)+(transitions[x.state]?.length?form('request_state',select('Next status','state',transitions[x.state].map(s=>[s,s.replaceAll('_',' ')]))+area('Note / delivery text','body')+'<input type="hidden" name="staff" value="'+staff+'">','Update status',id):''))+card('Timeline',d.events.map(e=>'<div class="event"><b>'+esc(e.kind)+'</b><br>'+esc(e.body)+'<br><small>'+esc(e.created_at)+'</small></div>').join(''))+'</div>'+(!staff&&d.creative_output&&/^https:\/\/cdn\.creatomate\.com\/renders\/[0-9a-f-]+\.(?:png|jpg)$/i.test(d.creative_output)?card('Approved creative artwork','<p>Reviewed by the Air team. Download the original image while the provider file is available.</p><a class="button primary" href="'+esc(d.creative_output)+'" target="_blank" rel="noopener noreferrer">Open artwork</a>'):'')+(!staff&&x.state==='complete'?reviewForm(x,d.review):'');}
async function ticketDetail(id,staff){const d=await api('ticket',{id:Number(id),staff}),x=d.ticket;return hero('Ticket #'+x.id,x.subject,'Status: '+x.state,link(staff?'staff-tickets':'tickets','Back to tickets'))+card('Conversation',d.messages.map(m=>'<div class="event"><b>'+esc(m.role==='customer'?'Customer':'Air team')+'</b><br>'+esc(m.body)+'<br><small>'+esc(m.created_at)+'</small></div>').join('')+(x.state==='open'?form('ticket_update',area('Reply','body')+'<input type="hidden" name="staff" value="'+staff+'"><input type="hidden" name="operation" value="reply">','Send reply',id)+btn('Close ticket',staff?'close-staff-ticket':'close-ticket',id):'<p>This ticket has been closed.</p>'));}
function settingsPage(d){return hero('Owner settings','Workspace settings','Control availability without changing existing order or payment histories.')+'<div class="grid">'+card('Storefront and order controls',form('settings_save',select('Public service catalog','public_catalog',[[1,'Visible'],[0,'Hidden']],d.settings.public_catalog)+select('New orders','new_requests_open',[[1,'Accept new orders'],[0,'Temporarily pause']],d.settings.new_requests_open)+field('Maximum creative items per order','max_items','number','required min="1" max="10"',d.settings.max_items),'Save settings'))+card('Runtime configuration','<div class="event"><b>Mode</b><br>'+esc(d.mode)+'</div><div class="event"><b>Identity</b><br>'+esc(d.identity)+'</div><div class="event"><b>Payment reference review</b><br>'+esc(d.payment_enabled?'Enabled for current mode':'Disabled')+'</div><p>Live payment credentials and domain configuration are not editable from the browser. They are configured privately on the approved host.</p>')+'</div>'+supportSettingsCard(d)+card('Integrations',link('staff-integrations','Connection settings and offline exercise'));}
function mirrorPanel(d){const m=d.mirror||{revision:0,rows:[]};const diff=mirrorPreview?.diff||[];return card('Catalog sync simulator','<div class="notice">Offline fictional mirror only. This is not a remote API, live service catalog, fulfillment or payment integration. No manual service record is modified.</div><div class="row between"><b>Local mirror version '+esc(m.revision)+'</b>'+status(m.revision?'available':'paused')+'</div><p>Current fictional rows: '+esc(m.rows.length)+'</p>'+table(['Example','Category','Scope','Sample estimate','State'],m.rows.map(x=>[esc(x.label),esc(x.category_label||x.category),esc(x.note),money(x.estimate),status(x.status)]))+ '<br>'+form('demo_sync_preview',select('Choose fictional snapshot','sync_scenario',[['baseline','Baseline catalog'],['revision','Changed example scope'],['unavailable','Unavailable example']],mirrorPreview?.scenario||'baseline'),'Preview differences')+(diff.length?'<br><h3>Preview only</h3>'+table(['Example','Scope','Previous estimate','Sample estimate','State','Difference'],diff.map(x=>[esc(x.label),esc(x.note),x.prior_estimate==null?'—':money(x.prior_estimate),money(x.estimate),status(x.status),status(x.difference)]))+(owner()?form('demo_sync_apply','<input type="hidden" name="scenario" value="'+esc(mirrorPreview.scenario)+'"><input type="hidden" name="expected_revision" value="'+esc(mirrorPreview.expected_revision)+'">','Apply to fictional mirror'): '<p>Owner approval required to save the local mirror.</p>'):'')+'<br><h3>Mirror history</h3>'+table(['Revision','Scenario','Changed','Time'],(d.mirror_history||[]).map(x=>[esc(x.id),esc(x.scenario),esc(x.changed_count),esc(x.created_at)]))); }
function providerPage(d){if(!d.enabled)return hero('Offline provider lab','Simulation disabled','Fictional provider records are only available in the protected sandbox.');
 const rows=demoLast?.rows||d.rows;return hero('Offline examples','Provider catalog review','Review three fixed fictional creative-service listings. No API, keys, external delivery or purchases.',link('staff-catalog','Manual service catalog'))+card('Simulated catalog',table(['Fictional source','Category','Scope','Sample estimate','State'],rows.map(x=>[esc(x.label),esc(x.category_label||x.category),esc(x.note),money(x.estimate),status(x.status)])))+'<div class="grid">'+card('Review scenario',owner()?form('demo_catalog_review',select('Scenario','scenario',[['baseline','Baseline'],['revision','Changed example scope'],['unavailable','Unavailable example']]),'Review fictional snapshot'):'<p>Only the owner runs sample catalog reviews.</p>')+card('Latest review','<p>Available examples: <b>'+esc(demoLast?.available??d.history?.[0]?.available??rows.filter(x=>x.status!=='paused').length)+'</b></p><p>Changed examples: <b>'+esc(demoLast?.changed??d.history?.[0]?.changed??0)+'</b></p><p>Fictional snapshots are isolated from customer records.</p>')+'</div><br>'+card('Review history',table(['Scenario','Available examples','Changed examples','Checked'],d.history.map(x=>[esc(x.scenario),esc(x.available),esc(x.changed),esc(x.checked_at)])))+card('Important boundary','<p>The fictional catalog never changes service prices, order statuses, balances or payments. To publish a real human-led service, use the manual catalog form and set its own scope and rate.</p>')+mirrorPanel(d);}
function reportsPage(d){reportData=d;return hero('Owner reporting','Operations reports','Server totals from all saved records, not just the current visible queue.',btn('Download aggregate CSV','export-report','', 'primary'))+'<div class="grid three">'+card('Available customer balance','<div class="metric">'+money(d.available_balance)+'</div><p>Current ledger total</p>')+card('Orders','<div class="metric">'+d.requests.reduce((s,x)=>s+Number(x.count),0)+'</div><p>All saved states</p>')+card('Support tickets','<div class="metric">'+d.tickets.reduce((s,x)=>s+Number(x.count),0)+'</div><p>All saved conversations</p>')+'</div><br><div class="grid">'+card('Order estimates',table(['Status','Count','Total'],d.requests.map(x=>[status(x.state),esc(x.count),money(x.total)])))+card('Payments by review status',table(['State','Count','Total'],d.payments.map(x=>[status(x.state),esc(x.count),money(x.total)])))+card('Ledger entries',table(['Type','Count','Amount'],d.ledger.map(x=>[esc(x.kind),esc(x.count),money(x.total)])))+card('Tickets',table(['State','Count'],d.tickets.map(x=>[status(x.state),esc(x.count)])))+card('Catalog availability',table(['Category','Availability','Count'],d.catalog.map(x=>[esc(x.category_label||x.category),esc(x.enabled?'Available':'Paused'),esc(x.count)])))+card('Accounts by role',table(['Role','State','Count'],d.accounts.map(x=>[esc(x.role),esc(x.active?'Active':'Suspended'),esc(x.count)])))+'</div>';}
function exportReport(){const rows=[['section','category','state','count','PHP cents']];for(const [name,list] of Object.entries(reportData)){if(!Array.isArray(list))continue;for(const x of list)rows.push([name,x.category||x.kind||x.role||'',x.state??x.enabled??x.active??'',x.count??'',x.total??'']);}rows.push(['ledger','available balance','','',reportData.available_balance]);const csv=rows.map(row=>row.map(v=>'"'+String(v).replaceAll('"','""')+'"').join(',')).join('\r\n');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download='air-aggregate-report.csv';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);toast('Aggregate report downloaded.');}
function queueFilter(){const el=$('#staff-search');if(!el)return;const q=el.value.trim().toLowerCase();for(const row of document.querySelectorAll('#staff-results tbody tr'))row.hidden=Boolean(q&&!row.innerText.toLowerCase().includes(q));}
function queueSearch(html){return '<div class="toolbar"><input type="search" id="staff-search" aria-label="Search recent records" placeholder="Search recent records"></div><p><small>Showing up to 200 recent records. Use aggregate Reports for full totals.</small></p><div id="staff-results">'+html+'</div>';}
function priceEstimator(){return '<div class="notice"><h3>Manual creative cost estimate</h3><p>Estimate internal labor/material cost and a target gross margin. Results never change a saved service rate.</p>'+field('Local estimated cost (PHP)','cost-estimate','number','min="0" step="0.01"','0')+field('Target gross margin (%)','margin-estimate','number','min="0" max="90" step="1"','20')+'<div id="price-estimate-result" class="metric">—</div></div>';}
function priceEstimate(){if(!$('#price-estimate-result'))return;const cost=Number($('#cost-estimate').value),margin=Number($('#margin-estimate').value);$('#price-estimate-result').textContent=Number.isFinite(cost)&&Number.isFinite(margin)&&cost>=0&&cost<=100000&&margin>=0&&margin<=90?money(Math.ceil(cost*100/(1-margin/100))):'—';}
async function staffPagedPage(r){
 const kind={'staff-requests':'staff_orders','staff-tickets':'staff_tickets','staff-catalog':'staff_catalog','staff-payments':'staff_deposits','staff-users':'staff_accounts','staff-audit':'staff_audit'}[r],d=await airRecordWindow(kind);
 if(r==='staff-requests')return hero('Operations','Order queue','Search all saved orders; use the operations desk to assign or batch eligible records.',link('staff-ops-plus','Operations desk'))+airPagedCard('All orders',kind,d,airCompactOrders(d.rows,true));
 if(r==='staff-tickets')return hero('Operations','Support queue','Search saved support conversations.',link('staff-ops-plus','Operations desk'))+airPagedCard('All tickets',kind,d,airCompactTickets(d.rows,true));
 if(r==='staff-catalog'){staffData={...staffData,services:d.rows,catalog_categories:d.catalog_categories||[]};return hero('Catalog administration','Manage services','Create genuine creative deliverables and transparent rates.',link('staff-catalog-plus','Catalog & pricing'))+airPagedCard('Catalog',kind,d,table(['Service','Category','Rate','Availability',''],d.rows.map(x=>[esc(x.name),esc(x.category_label||x.category),money(x.price),status(x.enabled?'approved':'pending'),btn('Edit','edit-service',x.id)])))+card('Add / edit service','<div id="service-editor">'+serviceForm({})+'</div>'+priceEstimator());}
 if(r==='staff-payments')return hero('Owner finance','Payment review','Verify actual merchant records independently. Sandbox references are fictional.',link('staff-finance-plus','Finance & reconciliation'))+airPagedCard('Pending and reviewed',kind,d,table(['Reference','Amount','State','Review'],d.rows.map(x=>[esc(x.payment_ref),money(x.amount),status(x.state),x.state==='pending'?btn('Approve','approve-deposit',x.id)+btn('Reject','reject-deposit',x.id,'danger'):'—'])));
 if(r==='staff-users')return hero('Owner security','Access management','Manage authorized roles and access.',link('staff-accounts-plus','Account directory'))+airPagedCard('Accounts',kind,d,table(['Name','Role','Active','Access'],d.rows.map(x=>[esc(x.name),esc(x.role),esc(x.active?'Yes':'No'),x.role==='owner'?'Protected':form('role',select('Role','role-'+x.id,[['customer','Customer'],['operator','Operator']],x.role)+select('Access','active-'+x.id,[[1,'Active'],[0,'Suspended']],x.active),'Apply',x.id)])));
 return hero('Owner oversight','Audit log','Review significant changes.',link('staff-finance-plus','Finance & reconciliation'))+airPagedCard('Activity',kind,d,table(['Actor','Action','Record','Date'],d.rows.map(x=>[esc(x.actor_id),esc(x.action),esc(x.entity)+' #'+esc(x.entity_id),esc(x.created_at)])));
}

function staffPage(r){const d=staffData;if(r==='staff')return adminWorkspaceOverview(d);
 if(r==='staff-requests')return hero('Operations','Order queue','Review submitted briefs, record delivery and manage permitted transitions.')+card('All orders',queueSearch(requestTable(d.requests,true)));
 if(r==='staff-tickets')return hero('Operations','Support queue','Open conversations and respond to customer questions.')+card('All tickets',queueSearch(ticketTable(d.tickets,true)));
 if(r==='staff-catalog'){const list=d.services.map(s=>[esc(s.name),esc(s.category_label||s.category),money(s.price),status(s.enabled?'approved':'pending'),btn('Edit','edit-service',s.id)]);return hero('Catalog administration','Manage services','Create genuine human creative deliverables and transparent rates.')+card('Catalog',table(['Service','Category','Rate','Availability',''],list))+card('Add / edit service','<div id="service-editor">'+serviceForm({})+'</div>'+priceEstimator())+card('Workspace announcement',form('announcement',field('Announcement','body','text','required maxlength="240"'),'Publish note'));}
 if(r==='staff-payments')return hero('Owner finance','Payment review','Verify actual merchant records independently before approving. Sandbox references are fictional.')+card('Pending and reviewed',table(['Reference','Amount','State','Review'],d.deposits.map(x=>[esc(x.payment_ref),money(x.amount),status(x.state),x.state==='pending'?btn('Approve','approve-deposit',x.id)+btn('Reject','reject-deposit',x.id,'danger'):'—'])));
 if(r==='staff-users')return hero('Owner security','Access management','Assign independent operator access and revoke sessions. Owner cannot be modified here.')+card('Accounts',table(['Name','Role','Active','Access'],d.users.map(x=>[esc(x.name),esc(x.role),esc(x.active?'Yes':'No'),x.role==='owner'?'Protected':form('role',select('Role','role-'+x.id,[['customer','Customer'],['operator','Operator']],x.role)+select('Access','active-'+x.id,[[1,'Active'],[0,'Suspended']],x.active),'Apply',x.id)])));
 return hero('Owner oversight','Audit log','Review significant application changes.')+card('Recent activity',table(['Actor','Action','Record','Date'],d.audit.map(x=>[esc(x.actor_id),esc(x.action),esc(x.entity)+' #'+esc(x.entity_id),esc(x.created_at)])));
}
function serviceForm(s){const categories=staffData.catalog_categories?.length?staffData.catalog_categories:['Content','Design','Strategy'].map(c=>({category_key:'base:'+c,category_label:c,platform:'general',category:c}));const names={general:'General',instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',youtube:'YouTube',telegram:'Telegram',x:'X',linkedin:'LinkedIn',whatsapp:'WhatsApp',snapchat:'Snapchat',threads:'Threads',spotify:'Spotify',twitch:'Twitch',shopee:'Shopee'};return form('service_save',field('Service name','name','text','required maxlength="80"',s.name)+select('Category and platform','category_key',categories.map(c=>[c.category_key,(names[c.platform]||c.platform)+' · '+c.category_label]),s.category_key||('base:'+(s.category||'Content'))) +'<div><label for="description">Description</label><textarea id="description" name="description" required maxlength="500">'+esc(s.description||'')+'</textarea></div>'+field('Rate in PHP','price','number','required min="1" step="0.01"',s.price?s.price/100:'')+select('Availability','enabled',[[0,'Paused'],[1,'Available']],s.enabled??0),'Save service',s.id||0);}
const privateRoutes=['overview','catalog','new-request','batch','compare','orders','request','wallet','tickets','ticket','account','updates','analytics','activity','rewards'];
async function renderContent(){const run=++renderId;nav();applyAdminWorkspace();window.airApplyBrandProfile?.(session.branding);let [r,id]=route().split('/');if(airRecovery?.kind==='verify'&&r==='resend'){if(airRecovery.busy)return;const recovery=airRecovery;recovery.busy=true;main.innerHTML=airLoadingView('Verifying email…');try{await api('verify',{token:recovery.token});toast('Email verified. You may sign in.');go('login');}catch(e){toast(e.message);go('login');}return;}if(r==='recovery'){if(airRecovery?.kind!=='reset'){main.innerHTML=hero('Account recovery','Request a new password link','Open your recovery email or request a new link.',link('forgot','Reset password','button primary'));return;}main.innerHTML=hero('Account recovery','Choose a new password','This link expires after 30 minutes.')+card('New password',form('reset',field('New password','password','password','required minlength="12" maxlength="72"')+'<input type="hidden" name="token" value="'+esc(airRecovery.token)+'">','Reset password'));return;}
 try {if(!session.user&&document.body.dataset.entry==='admin'&&r.startsWith('staff')){go('login');return;}if(document.body.dataset.entry==='admin'&&!r.startsWith('staff')&&!['login','forgot','resend'].includes(r)){location.replace(airPath(r+(id?'/'+id:''),false));return;}if(!session.user&&(privateRoutes.includes(r)||r.startsWith('staff'))){main.innerHTML=hero('Private workspace','Sign in required','This view is only available after login.',link('login','Sign in','button primary'));return;}
 let html;if(r==='home')html=home();else if(['login','register','forgot','resend'].includes(r))html=authPage(r);else if(r==='overview')html=overview();else if(r==='catalog')html=await catalog();else if(r==='new-request')html=newRequest(id);else if(r==='batch')html=batch();else if(r==='compare')html=compare();else if(r==='analytics')html=analytics();else if(r==='activity')html=activity();else if(r==='orders')html=await orders();else if(r==='wallet')html=await wallet();else if(r==='rewards')html=await customerRewardsPage();else if(r==='tickets')html=await tickets();else if(r==='account')html=account();else if(r==='updates')html=updates();else if(r==='help')html=help();else if(r==='assistant')html=assistantPage();else if(r==='reviews')html=reviewsPage();else if(r==='request')html=await requestDetail(id,false);else if(r==='ticket')html=await ticketDetail(id,false);else if(r.startsWith('staff')){if(!['staff-integrations','staff-accounts-plus','staff-ops-plus','staff-catalog-plus','staff-finance-plus','staff-brand-plus','staff-rewards-plus','staff','staff-requests','staff-tickets','staff-request','staff-ticket','staff-users','staff-catalog','staff-payments','staff-audit','staff-settings','staff-providers','staff-reports','staff-reviews','staff-performance','staff-faq','staff-rendering'].includes(r))throw Error('Page not found');if(!hasStaff()||(!owner()&&['staff-integrations','staff-accounts-plus','staff-catalog-plus','staff-finance-plus','staff-brand-plus','staff-rewards-plus','staff-users','staff-catalog','staff-payments','staff-audit','staff-settings','staff-reports','staff-reviews','staff-faq','staff-rendering'].includes(r)))throw Error('Not authorized');if(r==='staff-integrations')html=await integrationsPage();else if(r==='staff-accounts-plus')html=await adminAccountsPage();else if(r==='staff-ops-plus')html=await adminOperationsPage();else if(r==='staff-catalog-plus')html=await adminCatalogPage();else if(r==='staff-finance-plus')html=await adminFinancePage();else if(r==='staff-brand-plus')html=await adminBrandPage();else if(r==='staff-rewards-plus')html=await adminRewardsPage();else if(r==='staff-request')html=await requestDetail(id,true);else if(r==='staff-ticket')html=await ticketDetail(id,true);else if(r==='staff-settings')html=settingsPage(await api('settings_get'));else if(r==='staff-providers')html=providerPage(await api('demo_catalog'));else if(r==='staff-reports')html=reportsPage(await api('operations_report'));else if(r==='staff-reviews')html=reviewAdmin(await api('reviews_admin'));else if(r==='staff-performance')html=performancePage(await api('staff_performance'));else if(r==='staff-faq')html=faqAdmin(await api('faq_admin'));else if(r==='staff-rendering')html=renderingPage(await api('render_admin'));else if(['staff-requests','staff-tickets','staff-catalog','staff-payments','staff-users','staff-audit'].includes(r))html=await staffPagedPage(r);else{staffData=await api('staff');html=staffPage(r);}}else html=hero('Air','Page not found','Return to a known Air view.',link('home','Home'));
 if(run!==renderId)return;main.innerHTML=customerQuickActions(r)+html;if(r==='tickets'&&supportDraft){$('#subject').value='Support request from Concierge';$('#body').value=supportDraft.body;if(supportDraft.request_id&&$('#request_id'))$('#request_id').value=String(supportDraft.request_id);supportDraft=null;}catalogResults();orderResults();quote();batchQuote();compareQuote();priceEstimate();requestAnimationFrame(airUpdatePlatformScroll);}catch(e){if(run===renderId)main.innerHTML=hero('Air','Unable to open this view',e.message,document.body.dataset.entry==='admin'?'<a class="button" href="index.html#/home">Return to customer workspace</a>':link('home','Return home'));}}
document.addEventListener('input',e=>{if(e.target.id==='service-query')filterRequestServices();if(e.target.id.startsWith('catalog-'))catalogResults();if(e.target.id.startsWith('order-'))orderResults();if(['service','units'].includes(e.target.id))quote();if(e.target.id.startsWith('batch-'))batchQuote();if(e.target.id.startsWith('compare-'))compareQuote();if(e.target.id==='staff-search')queueFilter();if(['cost-estimate','margin-estimate'].includes(e.target.id))priceEstimate();});
document.addEventListener('change',e=>{if(e.target.id==='service-query')filterRequestServices();if(e.target.id.startsWith('catalog-'))catalogResults();if(e.target.id.startsWith('order-'))orderResults();if(['service','units'].includes(e.target.id))quote();if(e.target.id.startsWith('batch-'))batchQuote();if(e.target.id.startsWith('compare-'))compareQuote();if(e.target.id==='staff-search')queueFilter();if(['cost-estimate','margin-estimate'].includes(e.target.id))priceEstimate();});
/* Order review: presentation only; existing authorized submit action is unchanged. */
let reviewFormOwner=null,reviewIdentity=null;
function closeOrderReview(){const d=$('#order-review');if(d?.open)d.close();}
function reviewOrder(f){
 const values=Object.fromEntries(new FormData(f)),svc=data.services?.find(x=>String(x.id)===String(values.service)),units=Number(values.units),brief=String(values.brief||'').trim();
 if(!svc||!Number.isInteger(units)||units<1||units>Number(session.settings?.max_items||10)){toast('Choose an available service and valid quantity.');return;}
 if(brief.length<10||brief.length>2000){toast('Add a creative brief of 10–2,000 characters.');$('#brief')?.focus();return;}
 const reference=String(values.reference_url||'').trim();if(reference){try{const u=new URL(reference);if(!['http:','https:'].includes(u.protocol)||u.username||u.password||reference.length>400||brief.length+reference.length+13>2000)throw Error();}catch{toast('Enter a valid reference link within the order details limit.');$('#reference_url')?.focus();return;}}
 const amount=Number(svc.price)*units;
 if(amount>Number(data.balance)){toast('Insufficient available balance. Review your wallet or reduce quantity.');return;}
 let d=$('#order-review');if(!d){d=document.createElement('dialog');d.id='order-review';d.className='order-review-dialog';d.setAttribute('aria-labelledby','order-review-title');document.body.append(d);d.addEventListener('close',()=>{reviewFormOwner?.querySelector('button[type=submit]')?.focus();reviewFormOwner=null;reviewIdentity=null;});}
 reviewFormOwner=f;reviewIdentity=session.user?.id;
 d.innerHTML='<div class="review-head">'+iconTile('receiptMobile')+'<div><div class="eyebrow">One final check</div><h2 id="order-review-title">Review your order</h2></div><button type="button" id="order-review-close" aria-label="Close order review">'+icon('xI')+'</button></div><div class="review-slip"><h3>'+esc(svc.name)+'</h3>'+(reference?'<p class="review-reference"><b>Reference</b><br>'+esc(reference)+'</p>':'')+'<div class="slip-facts"><div><span>Quantity</span><strong>'+esc(units)+'</strong></div><div><span>Price per item</span><strong>'+money(svc.price)+'</strong></div><div><span>Available balance</span><strong>'+money(data.balance)+'</strong></div><div><span>Balance after order</span><strong>'+money(Number(data.balance)-amount)+'</strong></div></div><div class="order-total"><span>Order total</span><strong>'+money(amount)+'</strong></div></div><p class="notice">Price and balance are confirmed on submission.</p><div class="review-actions"><button type="button" id="order-review-back">Edit order</button><button type="button" class="primary" id="order-review-confirm">Confirm order</button></div>';
 d.querySelector('#order-review-close').onclick=()=>d.close();
 d.querySelector('#order-review-back').onclick=()=>d.close();
 d.querySelector('#order-review-confirm').onclick=()=>{const form=reviewFormOwner;const identity=reviewIdentity;if(!form?.isConnected||identity!==session.user?.id){d.close();return;}d.querySelector('#order-review-confirm').disabled=true;form.dataset.reviewConfirmed='1';d.close();form.requestSubmit();};
 d.showModal();d.querySelector('#order-review-back').focus();
}
document.addEventListener('submit',e=>{
 const f=e.target.closest('form[data-form="submit"]');if(!f)return;
 if(f.dataset.reviewConfirmed==='1'){delete f.dataset.reviewConfirmed;return;}
 e.preventDefault();e.stopImmediatePropagation();reviewOrder(f);
},true);
window.addEventListener('hashchange',closeOrderReview);
document.addEventListener('click',e=>{
 const a=e.target.closest('.quick-link[href="/new-order"],#dock a[data-page="new-request"]:not(.admin-dock-link)');
 if(!a||!(route()==='new-request'||route().startsWith('new-request/')))return;
 const form=$('#order-workbench');if(!form)return;e.preventDefault();
 form.scrollIntoView({block:'start',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});form.focus({preventScroll:true});
});


document.addEventListener('submit',async e=>{const f=e.target.closest('form[data-form]');if(!f)return;e.preventDefault();const a=f.dataset.form,b=f.querySelector('button[type=submit]');if(b.disabled)return;b.disabled=true;airBusyButton(b,true);const obj=Object.fromEntries(new FormData(f));try{
 if(a==='submit'){const s=data.services.find(x=>String(x.id)===obj.service);if(!s)throw Error('Choose an available service.');obj.service=Number(obj.service);obj.units=Number(obj.units);obj.version=Number(s.version);}
 if(a==='batch'){const items=[];for(let i=1;i<=3;i++){const svc=data.services.find(x=>String(x.id)===obj['batch-service-'+i]);if(!svc)continue;items.push({service:Number(svc.id),version:Number(svc.version),units:Number(obj['batch-units-'+i]),brief:obj['batch-brief-'+i],key:obj['batch-key-'+i]});}if(!items.length)throw Error('Select at least one service.');if(new Set(items.map(x=>x.service)).size!==items.length)throw Error('Select distinct services.');obj.items=items;}
 if(a==='deposit')obj.amount=Math.round(Number(obj.amount)*100);if(a==='ticket_create')obj.request_id=obj.request_id?Number(obj.request_id):null;
 if(['request_state','ticket_update'].includes(a)){obj.id=Number(f.dataset.id);obj.staff=obj.staff==='true';}
 if(a==='service_save'){obj.id=Number(f.dataset.id);obj.price=Math.round(Number(obj.price)*100);obj.enabled=Number(obj.enabled);}
 if(a==='review_submit'){obj.id=Number(f.dataset.id);obj.rating=Number(obj.rating);obj.consent=obj.consent==='1'?1:0;}if(a==='demo_sync_preview')obj.scenario=obj.sync_scenario;if(a==='demo_sync_apply')obj.expected_revision=Number(obj.expected_revision);if(a==='faq_save'){obj.id=Number(f.dataset.id);obj.enabled=Number(obj.enabled);}if(a==='render_create'){obj.id=Number(obj.id);if(!confirm('Create one approved image using the configured creative provider? This may consume provider credits.'))return;}if(a==='settings_save'){for(const k of ['public_catalog','new_requests_open','max_items'])obj[k]=Number(obj[k]);}if(a==='role'){obj.id=Number(f.dataset.id);obj.role=obj['role-'+obj.id];obj.active=Number(obj['active-'+obj.id]);}const result=await api(a,obj);if(a==='profile')airTopbar.clearOverride();if(a==='demo_catalog_review')demoLast=result;if(a==='demo_sync_preview')mirrorPreview={...result,scenario:obj.scenario};if(a==='demo_sync_apply')mirrorPreview=null;await sync();toast(result.message||'Saved.');
 if(a==='login')go(document.body.dataset.entry==='admin'?'staff':'new-request');else if(['register','reset','password'].includes(a))go('login');else if(a==='submit')go('request/'+result.id);else if(a==='ticket_create')go('ticket/'+result.id);else if(a==='batch')go('orders');else await render();
 }catch(err){toast(err.message);}finally{b.disabled=false;airBusyButton(b,false);}});
document.addEventListener('click',async e=>{const mt=e.target.closest('#music-toggle');if(mt){if(landingAudio.paused){try{await landingAudio.play();}catch{toast('Music unavailable on this device.');}}else landingAudio.pause();musicLabel();return;}const category=e.target.closest('.category-tab');if(category){filterRequestServices(category.dataset.category);return;}const b=e.target.closest('[data-action]');if(!b)return;const a=b.dataset.action,id=Number(b.dataset.id);if(a==='export-report'){exportReport();return;}if(a==='refresh-insights'){try{await window.AirRefreshInsights();await render();toast('Service analytics refreshed.');}catch(e){toast(e.message);}return;}if(a==='edit-faq'){$('#faq-editor').innerHTML=faqForm(faqData.find(x=>Number(x.id)===id));$('#faq-editor').scrollIntoView({block:'nearest'});return;}if(a==='summarize'){const lines=$('#brief-helper').value.trim().split(/(?<=[.!?])\s+|\n+/).map(x=>x.trim()).filter(Boolean);$('#summary-output').textContent=[...new Set(lines)].slice(0,3).join(' ')||'Add a draft first.';return;}if(a==='edit-service'){$('#service-editor').innerHTML=serviceForm(staffData.services.find(s=>Number(s.id)===id));$('#service-editor').scrollIntoView({block:'nearest'});return;}if(b.disabled)return;
 if(['approve-deposit','reject-deposit','close-ticket','close-staff-ticket'].includes(a)&&!confirm(a.includes('deposit')?'Confirm you have independently reviewed this payment reference.':'Close this ticket?'))return;
 b.disabled=true;airBusyButton(b,true);try{if(a==='logout'){demoLast=null;mirrorPreview=null;supportDraft=null;reportData={};await api('logout');await sync();const dest=document.body.dataset.entry==='admin'?'login':'home';if(route()===dest)await render();else go(dest);}else if(a.includes('deposit')){await api('deposit_review',{id,state:a==='approve-deposit'?'approved':'rejected'});await sync();await render();toast('Payment review saved.');}else if(a==='render-deliver'){if(!confirm('Confirm you reviewed the artwork, have rights to deliver it and want to share it with the customer.'))return;await api('render_deliver',{id,approve:'yes'});await sync();await render();toast('Reviewed image delivered.');}else if(a==='render-template-check'){await api('render_template_check');await render();toast('Approved template metadata verified.');}else if(a==='render-refresh'){await api('render_refresh',{id});await render();toast('Render status refreshed.');}else if(a==='review-withdraw'){await api('review_withdraw',{id});await sync();await render();toast('Review consent withdrawn.');}else if(a==='review-publish'||a==='review-hide'){await api('review_moderate',{id,state:a==='review-publish'?'published':'hidden'});await sync();await render();toast('Review moderation saved.');}else if(a.includes('ticket')){await api('ticket_update',{id,staff:a==='close-staff-ticket',operation:'close'});await sync();await render();toast('Ticket closed.');}}catch(err){toast(err.message);}finally{b.disabled=false;airBusyButton(b,false);}});
function closeNavigation(){ $('#nav').classList.remove('open');$('#nav-scrim').hidden=true;$('#menu').setAttribute('aria-expanded','false'); }
$('#menu').addEventListener('click',()=>{const open=$('#nav').classList.toggle('open');$('#nav-scrim').hidden=!open;$('#menu').setAttribute('aria-expanded',String(open));});
$('#nav').addEventListener('click',e=>{if(e.target.closest('a'))closeNavigation();});
$('#nav-scrim').addEventListener('click',()=>{closeNavigation();$('#menu').focus();});
/* AIR V6 NOTES: measured travel and manual reading */
let airTickerFrame=0;
const airTickerWindow=$('.ticker-window'),airTickerText=$('#marquee');
function airMeasureTicker(){
 cancelAnimationFrame(airTickerFrame);
 airTickerFrame=requestAnimationFrame(()=>{
  if(!airTickerWindow||!airTickerText)return;
  const travel=Math.max(0,Math.ceil(airTickerText.scrollWidth-airTickerWindow.clientWidth));
  airTickerWindow.classList.toggle('air-ticker-overflow',travel>1);
  airTickerText.style.setProperty('--air-notes-distance',(-travel)+'px');
  airTickerText.style.setProperty('--air-notes-time',Math.max(10,travel/36+5)+'s');
 });
}
function airUpdateTicker(){
 const notes=(data.announcements||[]).map(x=>String(x?.body??'').trim()).filter(Boolean).slice(0,3);
 const text=notes.length?notes.join('   •   '):'Browse services · Review an estimate · Follow your order status · Help via support tickets';
 if(airTickerText.textContent!==text)airTickerText.textContent=text;
 airTickerText.title=text;
 airMeasureTicker();
}
if(airTickerWindow&&airTickerText){
 if(typeof ResizeObserver==='function'){const notesObserver=new ResizeObserver(airMeasureTicker);notesObserver.observe(airTickerWindow);notesObserver.observe(airTickerText);}
 else window.addEventListener('resize',airMeasureTicker);
 if(document.fonts?.ready)document.fonts.ready.then(airMeasureTicker).catch(()=>{});
}

$('#ticker-toggle').addEventListener('click',e=>{
 const paused=e.currentTarget.getAttribute('aria-pressed')!=='true';
 e.currentTarget.setAttribute('aria-pressed',String(paused));
 e.currentTarget.setAttribute('aria-label',paused?'Resume announcements':'Pause announcements');
 e.currentTarget.textContent=paused?'▶':'Ⅱ';
 document.body.classList.toggle('ticker-paused',paused);
 if(!paused&&airTickerWindow)airTickerWindow.scrollLeft=0;
 airMeasureTicker();
});


document.addEventListener('keydown',e=>{if(e.key==='Escape'&&$('#nav').classList.contains('open')){closeNavigation();$('#menu').focus();}});
window.addEventListener('hashchange',()=>{closeNavigation();render();window.scrollTo(0,0);});
function airBrandSafeImage(value,kind){
 const cap=kind==='favicon'?4200:11000;
 return typeof value==='string'&&value.length<=cap&&/^data:image\/png;base64,[A-Za-z0-9+/]+={0,2}$/.test(value)?value:'';
}
/* Customer shell calls this after each render; custom branding is textContent/images only, never executable markup. */
const airBrandOriginal=new WeakMap();
window.airApplyBrandProfile=function(branding=session.branding||{}){
 const name=branding.display_name||'';
 if(document.body.dataset.workspaceMode!=='admin'&&document.body.dataset.entry!=='admin'){
  document.title=name||'Air Precision — Creative workspace';
  for(const anchor of document.querySelectorAll('.top .brand,#nav .rail-brand:not(.admin-rail-brand)')){
   if(!airBrandOriginal.has(anchor))airBrandOriginal.set(anchor,anchor.innerHTML);
   anchor.innerHTML=airBrandOriginal.get(anchor);
   if(name&&anchor.children[1])anchor.children[1].textContent=name;
   const logo=airBrandSafeImage(branding.logo,'logo');
   if(logo&&anchor.firstElementChild){const img=document.createElement('img');img.className='adm-brand-logo';img.alt='';img.src=logo;anchor.firstElementChild.replaceWith(img);}
   if(name)anchor.setAttribute('aria-label',name+' home');
  }
 }
 if(document.body.dataset.entry!=='admin'){
  for(const el of document.querySelectorAll('.mobile-brandmark')){
   if(!airBrandOriginal.has(el))airBrandOriginal.set(el,el.innerHTML);
   el.innerHTML=airBrandOriginal.get(el);
   const logo=airBrandSafeImage(branding.logo,'logo');
   if(logo){const img=document.createElement('img');img.className='adm-brand-mobile-logo';img.alt='';img.src=logo;el.replaceChildren(img);}
  }
 }
 const favicon=airBrandSafeImage(branding.favicon,'favicon');
 for(const icon of document.querySelectorAll('link[rel="icon"],link[rel="alternate icon"],link[rel="apple-touch-icon"]')){
  if(!icon.dataset.airBrandOriginalHref){icon.dataset.airBrandOriginalHref=icon.getAttribute('href')||'';icon.dataset.airBrandOriginalType=icon.getAttribute('type')||'';}
  icon.setAttribute('href',favicon||icon.dataset.airBrandOriginalHref);
  if(favicon)icon.setAttribute('type','image/png');
  else if(icon.dataset.airBrandOriginalType)icon.setAttribute('type',icon.dataset.airBrandOriginalType);
  else icon.removeAttribute('type');
 }
};
window.airBrandPublicText=function(key,fallback){return esc(session.branding?.[key]||fallback);};

/* Actual server-side record windows. All queries are authorized in App.php. */
let airListIdentity=null;const airLists=new Map();
function airListState(kind){
 const id=session.user?.id??null;if(airListIdentity!==id){airListIdentity=id;airLists.clear();}
 if(!airLists.has(kind))airLists.set(kind,{page:1,page_size:20,query:'',state:'all',platform:'all',from:'',to:''});
 return airLists.get(kind);
}
window.addEventListener('air:context',()=>{const id=session.user?.id??null;if(id!==airListIdentity){airListIdentity=id;airLists.clear();}});
const airListStatus={
 orders:['submitted','in_progress','delivered','revision','complete','cancelled'],tickets:['open','closed'],deposits:['pending','approved','rejected'],
 ledger:['sandbox_credit','manual_credit','reservation','release','refund'],catalog:['Content','Design','Strategy'],accounts:['customer','operator','owner'],audit:[]
};
const airListKind=k=>k.replace(/^staff_/,'');
function airPageOptions(kind,d){
 const t=airListKind(kind),st=airListState(kind),statuses=airListStatus[t]||[],categoryOptions=t==='catalog'?(d.catalog_categories||[]).filter(c=>!st.platform||st.platform==='all'||c.platform===st.platform).map(c=>[c.category_key,c.category_label]):[];
 return '<form class="air-record-filter" data-record-filter="'+esc(kind)+'"><div class="air-record-grid">'+field('Search','list-query-'+kind,'search','maxlength="120" placeholder="Search records or #ID"',st.query)+(statuses.length?select(t==='catalog'?'Category':t==='accounts'?'Role':'Status / type','list-state-'+kind,[['all','All'],...(t==='catalog'?categoryOptions:statuses.map(x=>[x,x.replaceAll('_',' ')]))],st.state):'')+(t==='catalog'&&kind==='staff_catalog'?select('Platform','list-platform-'+kind,AIR_PLATFORMS.map(p=>[p[0],p[1]]),st.platform||'all'):'')+select('Per page','list-size-'+kind,[[20,'20'],[50,'50'],[100,'100']],st.page_size)+'</div>'+(t==='catalog'?'':'<details class="air-record-advanced" '+(st.from||st.to?'open':'')+'><summary>Date range (optional)</summary><div class="air-record-dates">'+field('From (UTC)','list-from-'+kind,'date','',st.from)+field('To (UTC)','list-to-'+kind,'date','',st.to)+'</div></details>')+'<div class="row"><button type="submit" class="primary">Apply filters</button><button type="button" data-record-reset="'+esc(kind)+'">Reset</button></div></form>';
}
function airPageFooter(kind,d){
 const from=d.total?(d.page-1)*d.page_size+1:0,to=Math.min(d.total,d.page*d.page_size),items=[];
 for(const n of [1,d.page-1,d.page,d.page+1,d.pages])if(n>=1&&n<=d.pages&&!items.includes(n))items.push(n);
 items.sort((a,b)=>a-b);
 const button=(n,label,disabled=false)=>'<button type="button" data-record-page="'+esc(kind)+'" data-page-number="'+n+'" '+(disabled?'disabled':'')+(n===d.page?' aria-current="page" class="primary"':'')+'>'+esc(label)+'</button>';
 let nums='',last=0;for(const n of items){if(last&&n>last+1)nums+='<span aria-hidden="true">…</span>';nums+=button(n,n,n===d.page);last=n;}
 return '<div class="air-record-pager" role="navigation" aria-label="'+esc(kind.replaceAll('_',' '))+' pagination"><div class="air-page-count"><b>'+from+'–'+to+'</b> of '+esc(d.total)+' records <small>· Page '+esc(d.page)+' of '+esc(d.pages)+'</small></div><div class="air-page-buttons">'+button(d.page-1,'Previous',d.page<=1)+nums+button(d.page+1,'Next',d.page>=d.pages)+'</div></div>';
}
async function airRecordWindow(kind){
 const state=airListState(kind),who=session.user?.id,params={kind,...state};
 const d=await api('records_page',params);
 if(session.user?.id!==who)throw Error('Account changed. Open the list again.');
 state.page=d.page;return d;
}
function airPagedCard(title,kind,d,content){const from=d.total?(d.page-1)*d.page_size+1:0,to=Math.min(d.total,d.page*d.page_size);const top='<div class="air-record-summary"><span><b>'+from+'–'+to+'</b> of '+esc(d.total)+' records</span><div class="row"><button type="button" data-record-page="'+esc(kind)+'" data-page-number="'+(d.page-1)+'" '+(d.page<=1?'disabled':'')+'>Previous</button><button type="button" data-record-page="'+esc(kind)+'" data-page-number="'+(d.page+1)+'" '+(d.page>=d.pages?'disabled':'')+'>Next</button></div></div>';return card(title,airPageOptions(kind,d)+top+content+airPageFooter(kind,d));}
function airCompactOrders(rows,staff=false){return rows.length?'<div class="air-record-rows" role="list">'+rows.map(x=>'<article class="air-record-row" role="listitem"><div class="air-record-main"><small>ORDER #'+esc(x.id)+'</small><strong>'+esc(x.service_name)+'</strong></div><div class="air-record-meta">'+status(x.state)+(x.total===null?'':'<b>'+money(x.total)+'</b>')+'</div>'+link((staff?'staff-request':'request')+'/'+x.id,'Details','button air-row-open')+'</article>').join('')+'</div>':empty('Nothing here yet.');}
function airCompactTickets(rows,staff=false){return rows.length?'<div class="air-record-rows" role="list">'+rows.map(x=>'<article class="air-record-row" role="listitem"><div class="air-record-main"><small>TICKET #'+esc(x.id)+'</small><strong>'+esc(x.subject)+'</strong></div><div class="air-record-meta">'+status(x.state)+'</div>'+link((staff?'staff-ticket':'ticket')+'/'+x.id,'Open','button air-row-open')+'</article>').join('')+'</div>':empty('Nothing here yet.');}
document.addEventListener('submit',e=>{
 const f=e.target.closest('form[data-record-filter]');if(!f)return;e.preventDefault();
 const kind=f.dataset.recordFilter,s=airListState(kind),v=Object.fromEntries(new FormData(f));
 s.query=String(v['list-query-'+kind]||'').trim();if(kind==='staff_catalog')s.platform=String(v['list-platform-'+kind]||'all');s.state=String(v['list-state-'+kind]||'all');s.page_size=Number(v['list-size-'+kind]||20);s.from=String(v['list-from-'+kind]||'');s.to=String(v['list-to-'+kind]||'');s.page=1;render();
});
document.addEventListener('click',e=>{
 const b=e.target.closest('[data-record-page],[data-record-reset]');if(!b||b.disabled)return;
 if(b.dataset.recordReset){airLists.delete(b.dataset.recordReset);render();return;}
 const s=airListState(b.dataset.recordPage),n=Number(b.dataset.pageNumber);if(Number.isInteger(n)&&n>=1){s.page=n;render();}
});
document.addEventListener('click',e=>{const b=e.target.closest('[data-catalog-platform]');if(!b)return;const st=airListState('catalog');st.platform=b.dataset.catalogPlatform;st.state='all';st.page=1;render();});
function airCatalogRows(rows){return rows.length?'<div class="grid">'+rows.map(s=>card(s.name,'<span class="badge">'+esc(s.category_label||s.category)+'</span><p class="detail">'+esc(s.description)+'</p><div class="row between"><b>'+money(s.price)+' / item</b>'+link('new-request/'+s.id,'Select')+'</div>')).join('')+'</div>':empty('No matching services.');}
function airLedgerRows(rows){return table(['Entry','Amount','Reference','Date'],rows.map(x=>[esc(x.kind),money(x.amount),esc(x.reference),esc(x.created_at)]));}
function airDepositRows(rows){return table(['ID','Amount','Status','Date'],rows.map(x=>['#'+esc(x.id),money(x.amount),status(x.state),esc(x.created_at)]));}

(async()=>{try{await sync();await render();}catch(e){main.innerHTML=hero('Air Precision','Release not configured',e.message);}finally{main.removeAttribute('aria-busy');}})();

async function customerRewardsPage(){
 if(session.mode!=='sandbox'||session.user?.role!=='customer')return hero('Promotions','Rewards unavailable','Sample promotions are limited to fictional customer accounts.');
 const d=await api('rewards_status');
 return hero('Sample promotions','Coupons & referrals','Fictional credits only. No money can be transferred or withdrawn.')+
 card('Redeem sample credit',form('rewards_redeem',field('Promotional code','code','text','required minlength="5" maxlength="24"'),'Redeem code'))+
 card('Refer a customer',d.code?'<p>Your sample referral code</p><div class="metric">'+esc(d.code)+'</div><p>Share with a genuine creative-work customer. Rewards require owner review after completed work.</p>':form('rewards_code','<p>Create your own unique sample referral code.</p>','Generate code'))+
 card('Referral attribution',d.attributed?'<p>Referral: '+status(d.attributed)+'</p>':form('rewards_attribute','<div><label for="referral-code">Referral code</label><input id="referral-code" name="code" required minlength="5" maxlength="24"></div>','Record referral'))+
 card('Your referral totals',table(['State','Customers','Sample rewards'],d.referrals.map(r=>[status(r.state),esc(r.count),money(r.reward)])))+
 card('Your claimed coupons',table(['Code','Sample credit','Date'],d.claims.map(c=>[esc(c.code),money(c.amount),esc(c.created_at)])));
}
/* Navigation-only refinement. Keep the existing authenticated logout action and accessible labels. */
(()=>{
 const head=document.getElementById('head'),nav=document.getElementById('nav');
 if(!head||!nav)return;
 function repair(){
  const signed=document.body.dataset.surface==='workspace';
  const old=nav.querySelector('.air-nav-signout'),original=head.querySelector('.head-signout[data-action="logout"]');
  if(!signed){old?.remove();return;}
  if(original){old?.remove();original.classList.remove('head-signout');original.classList.add('air-nav-signout');nav.append(original);}
  else if(!old){ // The admin renderer can replace its own drawer without rebuilding the head.
   const button=document.createElement('button');button.type='button';button.className='air-nav-signout';button.dataset.action='logout';button.setAttribute('aria-label','Sign out');
   button.innerHTML='<svg class="ic" aria-hidden="true"><use href="#leftI"/></svg><span>Sign out</span>';nav.append(button);
  }
  const wallet=head.querySelector('.balance');if(wallet){const label=wallet.getAttribute('aria-label');if(label)wallet.title=label;}
 }
 const observe=new MutationObserver(repair);
 observe.observe(head,{childList:true});
 observe.observe(nav,{childList:true});
 observe.observe(document.body,{attributes:true,attributeFilter:['data-surface','data-workspace-mode']});
 repair();
})();
'use strict';
/* Above-form order dashboard essentials: all values come from the current
 * authenticated dashboard summary. No tier, discount or remote data is invented. */
function airOrderSummaryCards(){
 const complete=Array.isArray(data.summary), rows=complete?data.summary:[];
 const count=(r)=>Math.max(0,Number.isSafeInteger(Number(r.count))?Number(r.count):0);
 const charge=(r)=>Number.isSafeInteger(Number(r.total))?Number(r.total):0;
 const total=complete?rows.reduce((n,r)=>n+count(r),0):null;
 const committed=complete?rows.filter(r=>r.state!=='cancelled').reduce((n,r)=>n+charge(r),0):null;
 const done=complete?rows.filter(r=>r.state==='complete').reduce((n,r)=>n+count(r),0):null;
 const role=({owner:'Owner',operator:'Operator',customer:'Customer'})[session.user?.role]||'Member';
 const balance=data.balance!==undefined&&data.balance!==null&&Number.isFinite(Number(data.balance))?money(data.balance):'—';
 const cards=[
  ['diamondMobile','Account level',role,'Per-service rates','catalog'],
  ['wallet','Balance',balance,'Available funds','wallet'],
  ['receiptMobile','Net committed',committed===null?'—':money(committed),'Non-cancelled orders','orders'],
  ['orders','Total orders',total??'—','All recorded orders','orders'],
  ['checkI','Completed',done??'—','Completed orders','orders']
 ];
 return '<section class="air-order-summary-v12" aria-label="Account and order summary">'+cards.map(([i,label,value,detail,routeName])=>'<a class="air-order-metric-v12" href="'+esc(airPath(routeName))+'" title="'+esc(detail)+'">'+iconTile(i)+'<span class="air-order-metric-copy-v12"><small>'+esc(label)+'</small><strong>'+esc(value)+'</strong><span class="air-order-metric-detail-v12">'+esc(detail)+'</span></span></a>').join('')+'</section>';
}

/* Links appear only after the owner has configured an official support URL.
 * validContactHref uses the existing strict platform/account-path allowlist. */
function airOrderOfficialContacts(){
 const configured=session.support_contacts||{};
 const channels=[['telegram','Telegram'],['facebook','Facebook'],['messenger','Messenger']];
 const contacts=channels.map(([id,label])=>{
  const href=validContactHref(id,configured[id]);
  return href?'<a class="air-order-contact-v12" href="'+esc(href)+'" target="_blank" rel="noopener noreferrer" aria-label="'+esc(label)+' support (opens external site)"><span class="support-icon support-'+id+'">'+contactIcons[id]+'</span><span>'+esc(label)+'</span><span aria-hidden="true" class="air-order-contact-arrow-v12">↗</span></a>':'';
 }).filter(Boolean).join('');
 return contacts?'<div role="group" class="air-order-contact-row-v12" aria-label="Official support channels">'+contacts+'</div>':'';
}

function airOrderAssistanceBanner(){
 const contacts=airOrderOfficialContacts();
 return '<section aria-label="Volume orders and assistance" class="air-order-assist-v12"><div class="air-order-assist-inner-v12"><div class="air-order-assist-glyph-v12">'+iconTile('batch')+'</div><div class="air-order-assist-copy-v12"><h2>Ordering in volume?</h2><p>Build up to three orders together, or browse the catalog.</p></div><div class="air-order-assist-actions-v12">'+link('batch','Bulk orders','button primary')+link('catalog','Services')+'</div></div>'+contacts+'</section>';
}

/* The dashboard's announcement rows are already audience-filtered by the
 * server; additionally avoid showing a row whose signed-off expiry has passed
 * in the current tab. Render text only, never a third-party feed or embed. */
function airOrderActiveNotes(){
 const now=Math.floor(Date.now()/1000),notes=Array.isArray(data.announcements)?data.announcements:[];
 return notes.filter(n=>{
  if(!n||typeof n.body!=='string'||!n.body.trim())return false;
  if(n.state&&n.state!=='published')return false;
  const starts=n.starts_at==null?null:Number(n.starts_at),expires=n.expires_at==null?null:Number(n.expires_at);
  return (starts===null||Number.isFinite(starts)&&starts<=now)&&(expires===null||Number.isFinite(expires)&&expires>now);
 }).slice(0,3);
}
function airOrderSideRail(){
 const notes=airOrderActiveNotes();
 return '<aside class="order-rail air-order-side-v12" aria-label="Order assistance and updates">'+
 '<section class="card air-order-help-v12"><div class="air-order-side-heading-v12">'+iconTile('help')+'<div><h2>Need a hand?</h2><p>Ask Ari or reach support.</p></div></div><div class="air-order-side-actions-v12"><button type="button" class="primary" data-concierge-open>Ask Ari</button>'+link('tickets','Open ticket')+'</div></section>'+
 '<section class="card air-order-news-v12"><div class="air-order-side-heading-v12">'+iconTile('updates')+'<div><h2>Announcements</h2><p>Latest workspace notes</p></div></div>'+
 (notes.length?'<div class="air-order-note-list-v12">'+notes.map(n=>{
  const date=typeof n.created_at==='string'&&/^\d{4}-\d{2}-\d{2}/.test(n.created_at)?n.created_at.slice(0,10):'';
  return '<article class="air-order-note-v12">'+(n.title?'<h3>'+esc(n.title)+'</h3>':'')+'<p>'+esc(n.body)+'</p>'+(date?'<time datetime="'+esc(date)+'">'+esc(date)+'</time>':'')+'</article>';
 }).join('')+'</div>':'<p class="air-order-news-empty-v12">No active announcements.</p>')+
 '<a class="air-order-news-all-v12" href="'+esc(airPath('updates'))+'">View all updates <span aria-hidden="true">›</span></a></section></aside>';
}
