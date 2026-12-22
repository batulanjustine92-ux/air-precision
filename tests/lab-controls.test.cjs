const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
class Element {
  constructor(tag){this.tagName=tag;this.dataset={};this.style={};this.children=[];this.hidden=false;this.attributes={};this.handlers={};this.textContent='';this.value='';}
  append(...nodes){for(const n of nodes){n.parent=this;this.children.push(n);}}
  prepend(n){n.parent=this;this.children.unshift(n);}
  after(n){n.parent=this.parent;this.parent.children.splice(this.parent.children.indexOf(this)+1,0,n);}
  replaceChildren(...nodes){this.children=[];this.append(...nodes);}
  setAttribute(k,v){this.attributes[k]=v;}
  addEventListener(k,fn){this.handlers[k]=fn;}
  reportValidity(){return true;}
  matches(q){if(q.startsWith('#'))return this.id===q.slice(1);if(q.startsWith('.'))return (this.className||'').split(' ').includes(q.slice(1));if(q==='[data-air-server-panel]')return !!this.dataset.airServerPanel;const m=q.match(/^\[data-screen="([^"]+)"\]$/);return m&&this.dataset.screen===m[1];}
  querySelectorAll(q){return this.children.flatMap(n=>[...(n.matches(q)?[n]:[]),...n.querySelectorAll(q)]);}
  querySelector(q){return this.querySelectorAll(q)[0]||null;}
}
const walk=e=>[e,...e.children.flatMap(walk)];
const find=(e,tag,label)=>walk(e).find(n=>n.tagName===tag&&n.textContent===label);
const tick=()=>new Promise(resolve=>setImmediate(resolve));
test('actual lab handlers mount staff, sign out, inspect and mutate selected sample records',async()=>{
 const body=new Element('body'),routes={};for(const screen of ['admin','account','order','orders','wallet','support','services','analytics','bulk','notifications']){
   const e=new Element('section');e.dataset.screen=screen;e.hidden=screen!=='admin';if(screen==='account')e.id='accountModule';routes[screen]=e;body.append(e);
 }
 const hero=new Element('header');hero.id='hero';body.append(hero);
 const header=new Element('button');header.id='skyWalletTrigger';const balance=new Element('span');balance.id='balance';const label=new Element('span');label.id='skyCurrencyLabel';body.append(header,balance,label);
 const document={body,documentElement:new Element('html'),createElement:tag=>new Element(tag),querySelector:q=>body.querySelector(q),querySelectorAll:q=>body.querySelectorAll(q)};
 const handlers={},location={hash:'#/staff'},calls=[];
 let identity={name:'demo-alpha'},stage=null,requests=[{id:7,service_code:'creative-review',units:2,quote_cents:29800,status:'requested'}],tickets=[{id:8,topic:'account-help',status:'open',timeline:[]}],events=[];
 const wallet={balance_cents:125000,entries:[],request_budget:{}};
 let guestRequests=[],guestTickets=[],guestPrefs={theme:'system',currency:'PHP',locale:'en'},receipt=null,batchReceipt=null,price=14900,revision=1,enabled=true,notice={code:'none',text:null,revision:1},inbox={preferences:{request_events:true,ticket_events:true,wallet_events:true},events:[{key:'wallet-1',type:'wallet',id:1,label:'Sample receipt #1 · opening',at:'test',read:false}],unread:1};
 const details=()=>({account:{id:1,name:'demo-alpha'},requests,tickets,wallet,report:{total:1,reviewed:requests[0].status==='reviewed'?1:0,cancelled:0,active_quote_cents:29800},operator_events:events});
 const fetch=async(url,init)=>{assert.equal(url,'/air-lab/api.php');stage=null;receipt=null;batchReceipt=null;if(init.method==='POST'){const a=JSON.parse(init.body);calls.push(a.action);assert.equal(init.headers['X-Air-CSRF'],'mock-token');if(a.action==='identity-logout')identity=null;
 if(a.action==='catalog-update'){assert.equal(identity,null);assert.equal(a.revision,revision);price=a.unit;enabled=a.enabled;revision++;}
 if(a.action==='notice-update'){assert.equal(identity,null);notice={code:a.code,text:a.code==='maintenance'?'Sample maintenance notice':null,revision:notice.revision+1};}
 if(a.action==='inbox-mark'){inbox.events[0].read=true;inbox.unread=0;}
 if(a.action==='inbox-preferences')inbox.preferences={request_events:a.request_events,ticket_events:a.ticket_events,wallet_events:a.wallet_events};
 if(a.action==='preferences')guestPrefs={theme:a.theme,currency:a.currency,locale:a.locale};
 if(a.action==='sample-credit'){wallet.balance_cents+=a.amount;wallet.entries.push({id:1,kind:'credit',amount_cents:a.amount,request_id:null,created_at:'test'});}
 if(a.action==='creative-create'){const r={id:9,service_code:a.service,units:a.units,quote_cents:a.units*price,status:'requested'};guestRequests.push(r);receipt=r;}
 if(a.action==='creative-batch'){batchReceipt=a.rows.map((r,i)=>({id:20+i,service_code:r.service,units:r.units,quote_cents:r.units*price,status:'requested'}));guestRequests.push(...batchReceipt);}
 if(a.action==='sample-reserve'){wallet.balance_cents-=guestRequests[0].quote_cents;wallet.request_budget[9]='reserved';}
 if(a.action==='sample-release'){wallet.balance_cents+=guestRequests[0].quote_cents;wallet.request_budget[9]='released';}
 if(a.action==='create')guestTickets.push({id:10,topic:a.topic,status:'open',request_id:a.request_id,timeline:[{event_type:'created'}]});
 if(a.action==='reply')guestTickets[0].timeline.push({event_type:'sample-reply'});
 if(a.action==='close'){guestTickets[0].status='closed';guestTickets[0].timeline.push({event_type:'closed'});}
 if(a.action.startsWith('staff-')){assert.equal(identity,null);stage={accounts:[{id:1,username:'demo-alpha'}],selected:null};if(a.action==='staff-inspect')stage.selected=details();if(a.action==='staff-act'){assert.equal(a.identity,1);if(a.operation==='request-review')requests[0].status='reviewed';if(a.operation==='ticket-close')tickets[0].status='closed';events.push({action:a.operation,record_id:a.record,created_at:'test'});stage.selected=details();}}}
 return {ok:true,json:async()=>({csrf:'mock-token',mode:'synthetic-only',identity,staff:stage,preferences:guestPrefs,tickets:guestTickets,catalog:enabled?{'creative-review':{label:'Creative review',unit_cents:price}}:{},managed_catalog:identity?null:{'creative-review':{label:'Creative review',unit_cents:price,enabled,revision}},notice,inbox,creative_requests:guestRequests,creative_report:{total:guestRequests.length},receipt,batch_receipt:batchReceipt,wallet})};};
 const context={document,window:{addEventListener:(k,f)=>handlers[k]=f},location,fetch,Intl,queueMicrotask,MutationObserver:class{observe(){}},crypto:{randomUUID:()=> '11111111-1111-4111-8111-111111111111'}};
 vm.runInNewContext(fs.readFileSync('backend/lab/lab.js','utf8'),context);
 await tick();await tick();
 const panel=screen=>routes[screen].querySelector('[data-air-server-panel]');
 const go=screen=>{Object.entries(routes).forEach(([k,v])=>v.hidden=k!==screen);handlers.hashchange();};
 const click=async(screen,text)=>{const b=find(panel(screen),'button',text);assert.ok(b,'Missing button: '+text);assert.equal(b.disabled,false);await b.onclick();await tick();};
 assert.equal(find(panel('admin'),'a','Return to Account to sign out').href,'#/account');
 go('account');await click('account','Sign out to guest workspace');
 assert.equal(find(panel('account'),'a','Open staff console').href,'#/staff');
 go('admin');await click('admin','Load sample accounts');await click('admin','Open selected workspace');await click('admin','Mark reviewed');await click('admin','Add sample reply');await click('admin','Close sample ticket');
 assert.deepEqual(calls,['identity-logout','staff-overview','staff-inspect','staff-act','staff-act','staff-act']);
 assert.equal(requests[0].status,'reviewed');assert.equal(tickets[0].status,'closed');assert.equal(events.length,3);
 const priceField=walk(panel('admin')).find(n=>n.tagName==='input'&&n.type==='number');priceField.value='159.00';
 await click('admin','Save sample catalog item');assert.equal(price,15900);assert.equal(revision,2);
 const noticeField=walk(panel('admin')).find(n=>n.tagName==='select'&&n.children.some(o=>o.value==='maintenance'));noticeField.value='maintenance';
 await click('admin','Save announcement');assert.equal(notice.code,'maintenance');assert.equal(document.querySelector('#airLabNotice').textContent,'Sample maintenance notice');
 let prevented=false;header.handlers.click({preventDefault(){prevented=true;},stopImmediatePropagation(){}});
 assert.equal(location.hash,'#/addfunds');assert.equal(prevented,true);
 go('wallet');assert.ok(find(panel('wallet'),'h3','Sample receipts'));assert.equal(balance.textContent,'₱1,250.00');
 await click('wallet','Add sample credits');assert.equal(balance.textContent,'₱1,500.00');
 go('order');await click('order','Save sample request');assert.equal(find(panel('order'),'a','View saved requests').href,'#/orders');assert.ok(walk(panel('order')).some(n=>n.textContent.includes('Saved to server · Request #9')));
 go('orders');await click('orders','Reserve sample budget');assert.equal(balance.textContent,'₱1,341.00');await click('orders','Release sample budget');assert.equal(balance.textContent,'₱1,500.00');
 await click('orders','Get support for request');assert.equal(location.hash,'#/tickets');
 go('support');await click('support','Create sample ticket');assert.equal(guestTickets[0].request_id,9);await click('support','Add sample reply');await click('support','Close ticket');assert.equal(guestTickets[0].status,'closed');
 go('bulk');assert.equal(find(panel('bulk'),'button','Save sample batch').disabled,true);const quantity=walk(panel('bulk')).find(n=>n.tagName==='select');quantity.value='2';quantity.onchange();assert.equal(find(panel('bulk'),'button','Save sample batch').disabled,false);await click('bulk','Save sample batch');assert.ok(walk(panel('bulk')).some(n=>n.textContent.includes('Batch saved: #20')));
 go('account');const themeSelect=walk(panel('account')).find(n=>n.tagName==='select'&&n.children.some(o=>o.value==='dark'));themeSelect.value='dark';await click('account','Save to server');assert.ok(calls.includes('preferences'));assert.equal(document.documentElement.dataset.theme,'dark');
 go('notifications');await click('notifications','Mark read');assert.equal(inbox.unread,0);await click('notifications','Save activity preferences');assert.ok(calls.includes('inbox-preferences'));
 go('admin');const availability=walk(panel('admin')).find(n=>n.tagName==='select'&&n.children.some(o=>o.value==='off'));availability.value='off';await click('admin','Save sample catalog item');
 go('order');assert.equal(find(panel('order'),'button','Save sample request').disabled,true);assert.ok(walk(panel('order')).some(n=>n.textContent.includes('All sample creative services are paused')));
});
