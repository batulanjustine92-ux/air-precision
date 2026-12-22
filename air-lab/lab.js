(() => {
  'use strict';
  const endpoint='/air-lab/api.php';
  const topics={'creative-review':'Creative review','invoice-question':'Invoice question','account-help':'Account help'};
  const events={'created':'Ticket opened','sample-reply':'Sample response added','closed':'Ticket closed'};
  let state=null, loading=false, failure='', success='', mutation=false, pendingCreative=null, pendingCredit=null, pendingBatch=null, lastSaved=null, lastBatch=null, pendingSupportLink=null, historyFilter='all', historyQuery='';
  const money=cents=>new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(Number(cents)/100); 
  const panels=()=>[...document.querySelectorAll('[data-air-server-panel]')];
  function errorText(error){return error?.message||'Staging server unavailable.';}
  async function request(action){
    const headers={'Accept':'application/json'};
    const init={credentials:'same-origin',cache:'no-store',headers};
    if(action){Object.assign(init,{method:'POST',body:JSON.stringify(action)});headers['Content-Type']='application/json';headers['X-Air-CSRF']=state?.csrf||'';}
    const r=await fetch(endpoint,init);
    let data; try{data=await r.json();}catch{throw Error('Server returned an unexpected response.');}
    if(!r.ok||data.mode!=='synthetic-only')throw Error(data.error||'Staging request failed.');
    state=data;failure='';success=action?'Saved to staging.':'';if(action?.action==='creative-create'&&data.receipt)lastSaved=data.receipt;if(action?.action==='creative-batch'&&data.batch_receipt)lastBatch=data.batch_receipt;
    if(action?.action?.startsWith('identity-')){lastSaved=null;lastBatch=null;pendingCreative=null;pendingCredit=null;pendingBatch=null;pendingSupportLink=null;}
  }
  async function refresh(action){
    if(loading||mutation)return;success='';
    if(action){mutation=true;}else{loading=true;}
    renderAll();
    try{await request(action);if(action?.action==='creative-create')pendingCreative=null;if(action?.action==='sample-credit')pendingCredit=null;if(action?.action==='creative-batch')pendingBatch=null;if(action?.action==='create')pendingSupportLink=null;}catch(e){failure=errorText(e);}
    loading=false;mutation=false;renderAll();
  }
  function node(tag,text,cls){const e=document.createElement(tag);if(text!=null)e.textContent=text;if(cls)e.className=cls;return e;}
  function button(text,click,cls='secondary'){const b=node('button',text,cls);b.type='button';b.disabled=loading||mutation;b.onclick=click;return b;}
  function copyButton(label,value){
    const b=button(label,async()=>{try{await navigator.clipboard.writeText(String(value));b.textContent='Copied ✓';setTimeout(()=>{if(b.isConnected)b.textContent=label;},1500);}catch{b.textContent='Copy unavailable';}});return b;
  }
  function downloadText(filename,payload,type='text/plain;charset=utf-8'){
    const data=new Blob([payload],{type}),url=URL.createObjectURL(data),link=node('a');link.href=url;link.download=filename;link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
  function select(label,values,value){
    const wrapper=node('label',label),s=node('select',null,'control');
    for(const [key,name] of Object.entries(values)){const o=node('option',name);o.value=key;s.append(o);}
    s.value=value;wrapper.append(s);return [wrapper,s];
  }
  function render(panel){
    const mode=panel.dataset.airServerPanel;
    panel.replaceChildren();panel.setAttribute('aria-busy',String(loading||mutation));
    const heading=node('div',null,'account-card-head');
    heading.append(node('h3',({account:'Server-backed preferences',tickets:'Server-backed sample tickets',catalog:'Server-backed creative catalog',requests:'Server-backed creative requests',history:'Server-backed request history',report:'Server-backed reporting',bulk:'Batch requests',wallet:'Sample wallet and receipts',staff:'Staging operator console',inbox:'Recent sample activity'})[mode]),node('span','Staging test','account-badge'));
    panel.append(heading,node('p','Synthetic records only. This private test is separate from the public offline demo.'));
    const status=node('p',loading?'Loading…':mutation?'Saving…':failure||success||(!state?'Not connected yet.':'Connected to staging database.'),'account-status');
    status.setAttribute('role','status');panel.append(status);
    if(!state){panel.append(button('Connect to staging',()=>refresh()));return;}
    if(mode==='account'){
      const identity=node('section',null,'account-card');
      identity.append(node('h3','Demo sign-in'),node('p','Separate named workspaces keep sample requests and credits available across browser sessions. Use a fictional username and password only.'),node('small','Production email recovery and two-factor sign-in are not connected in this staging lab.'));
      function input(label,type,autocomplete){
        const wrap=node('label',label),el=node('input',null,'control');el.type=type;el.autocomplete=autocomplete;el.required=true;
        if(type==='password'){el.minLength=12;el.maxLength=72;}else{el.placeholder='demo-alex';el.maxLength=29;el.pattern='demo-[a-z0-9-]{3,24}';}
        wrap.append(el);return [wrap,el];
      }
      if(!state.identity){
        identity.append(node('p','Guest sample workspace · saved records stay in this browser session.'));
        const staffLink=node('a','Open staff console','secondary');staffLink.href='#/staff';identity.append(staffLink);
        const form=node('form');
        const [un,user]=input('Demo username','text','off'),[pw,pass]=input('Fictional password','password','current-password');
        function submit(mode){if(!form.reportValidity())return;const action={action:mode,username:user.value,password:pass.value};pass.value='';refresh(action);}
        form.append(un,pw,button('Sign in to demo account',()=>submit('identity-login'),'primary'),button('Create separate demo account',()=>submit('identity-register')));
        form.onsubmit=e=>{e.preventDefault();submit('identity-login');};identity.append(form);
      }else{
        identity.append(node('strong','Signed in as '+state.identity.name),node('p','Your guest sample records have not been moved or deleted.'));
        identity.append(button('Sign out to guest workspace',()=>refresh({action:'identity-logout'})));
        const form=node('form');
        const [a,current]=input('Current fictional password','password','current-password'),[b,next]=input('New fictional password','password','new-password');
        function change(){if(!form.reportValidity())return;const action={action:'identity-password',current:current.value,next:next.value};current.value=next.value='';refresh(action);}
        form.append(a,b,button('Change demo password',change));form.onsubmit=e=>{e.preventDefault();change();};identity.append(form);
      }
      panel.append(identity);
      const f=node('form');
      const [theme,ts]=select('Theme',{system:'System',light:'Porcelain',dark:'Midnight'},state.preferences.theme);
      const [currency,cs]=select('Currency',{PHP:'PHP',USD:'USD',EUR:'EUR',JPY:'JPY',TWD:'TWD'},state.preferences.currency);
      const [locale,ls]=select('Language',{en:'English',fil:'Filipino'},state.preferences.locale);
      f.append(theme,currency,locale,button('Save to server',()=>refresh({action:'preferences',theme:ts.value,currency:cs.value,locale:ls.value}),'primary'));
      f.onsubmit=e=>e.preventDefault();
      panel.append(f,button('Reload saved preferences',()=>refresh()));
    }else if(mode==='tickets'){
      const [label,topic]=select('Sample topic',topics,'creative-review');
      const requestOptions={'none':'No linked request'};
      for(const r of state.creative_requests||[])requestOptions[String(r.id)]='#'+r.id+' · '+(state.catalog_labels?.[r.service_code]?.label||state.catalog?.[r.service_code]?.label||'Creative feedback');
      const [linkedLabel,linked]=select('Link saved creative request',requestOptions,pendingSupportLink&&requestOptions[String(pendingSupportLink)]?String(pendingSupportLink):'none');
      panel.append(label,linkedLabel,button('Create sample ticket',()=>refresh({action:'create',topic:topic.value,request_id:linked.value==='none'?null:Number(linked.value)}),'primary'));
      if(!state.tickets.length)panel.append(node('p','No server-backed tickets yet.'));
      for(const ticket of state.tickets){
        const card=node('article',null,'account-card');
        card.append(node('h3','#'+ticket.id+' · '+(topics[ticket.topic]||'Sample ticket')),node('p',ticket.status==='open'?'Open':'Closed'));if(ticket.request_id)card.append(node('small','Linked creative request #'+ticket.request_id));
        const list=node('ul');
        for(const item of ticket.timeline)list.append(node('li',events[item.event_type]||'Ticket event'));
        card.append(list,copyButton('Copy ticket ID',ticket.id));
        if(ticket.status==='open'){
          card.append(button('Add sample reply',()=>refresh({action:'reply',id:Number(ticket.id)})),button('Close ticket',()=>refresh({action:'close',id:Number(ticket.id)})));
        }
        panel.append(card);
      }
    }else if(mode==='catalog'){
      for(const [code,item] of Object.entries(state.catalog||{})){
        const card=node('article',null,'account-card');
        card.append(node('h3',item.label),node('p',item.description),node('strong',money(item.unit_cents)+' / review'));
        panel.append(card);
      }
      panel.append(node('p','These sample quotes cover creative feedback, not engagement or distribution.'));
    }else if(mode==='requests'){
      const catalog=state.catalog||{};
      const choices=Object.fromEntries(Object.entries(catalog).map(([k,v])=>[k,v.label]));
      const [wrap,service]=select('Creative service',choices,Object.keys(choices)[0]);
      const summary=node('div',null,'air-lab-actions');
      summary.append(node('strong',String(state.creative_report?.total||0)+' sample requests'),node('strong',money(state.wallet?.balance_cents||0)+' sample credits'),node('strong',String((state.tickets||[]).filter(t=>t.status==='open').length)+' open tickets'));
      panel.append(summary);
      const [unitWrap,units]=select('Number of creative items',Object.fromEntries(Array.from({length:10},(_,i)=>[String(i+1),String(i+1)])),'1');
      const quote=node('p','','account-sample');quote.setAttribute('role','status');
      const show=()=>{const item=catalog[service.value];const estimate=item?Number(units.value)*Number(item.unit_cents):0;
        quote.textContent=item?'Estimated quote: '+money(estimate)+(estimate>Number(state.wallet?.balance_cents||0)?' · exceeds available sample credits (estimate only)':''):'No catalog available';};
      service.onchange=units.onchange=show;show();
      panel.append(wrap,unitWrap,quote,node('p','A request records an estimate only. No balance is charged and no work is sent externally.'));
      const submitRequest=button('Save sample request',()=>{
        const u=Number(units.value),svc=service.value;
        if(!catalog[svc])return;
        if(!pendingCreative||pendingCreative.service!==svc||pendingCreative.units!==u)pendingCreative={service:svc,units:u,key:crypto.randomUUID()};
        refresh({action:'creative-create',...pendingCreative,expected_unit_cents:Number(catalog[svc].unit_cents)});
      },'primary');
      if(!Object.keys(catalog).length){submitRequest.disabled=true;panel.append(node('p','All sample creative services are paused. Please refresh the catalog later.'));}
      panel.append(submitRequest);
      if(lastSaved){const saved=node('p','Saved to server · Request #'+lastSaved.id+' · '+money(lastSaved.quote_cents),'account-sample');saved.setAttribute('role','status');panel.append(saved);}
      const actions=node('div',null,'air-lab-actions');
      const history=node('a','View saved requests','secondary');history.href='#/orders';actions.append(history);
      const catalogLink=node('a','Browse service catalog','secondary');catalogLink.href='#/services';const batchLink=node('a','Batch creative requests','secondary');batchLink.href='#/massorder';actions.append(catalogLink,batchLink,button('Refresh catalog',()=>refresh()));
      panel.append(actions,node('p',String((state.creative_requests||[]).length)+' server-saved requests in this session.'));
    }else if(mode==='bulk'){
      const catalog=state.catalog||{},fields=[];
      panel.append(node('p','Build a batch of separate human creative-review tasks, with no external work sent. Each service can be selected once.'));
      for(const [code,item] of Object.entries(catalog)){
        const opts=Object.fromEntries(Array.from({length:11},(_,i)=>[String(i),String(i)]));
        const [label,units]=select(item.label+' · '+money(item.unit_cents)+' / item',opts,'0');
        fields.push({code,units,price:item.unit_cents});panel.append(label);
      }
      const total=node('p','','account-sample');total.setAttribute('role','status');
      const choices=()=>fields.filter(f=>Number(f.units.value)>0).map(f=>({service:f.code,units:Number(f.units.value),expected_unit_cents:Number(f.price)}));
      const action=button('Save sample batch',()=>{
        const rows=choices();if(!rows.length)return;
        const signature=JSON.stringify(rows);
        if(!pendingBatch||pendingBatch.signature!==signature)pendingBatch={signature,key:crypto.randomUUID()};
        refresh({action:'creative-batch',rows,key:pendingBatch.key});
      },'primary');
      function calculate(){const list=choices();const estimate=list.reduce((n,r)=>n+r.units*r.expected_unit_cents,0);total.textContent=list.length+' service(s) · '+money(estimate)+' estimated total'+(estimate>Number(state.wallet?.balance_cents||0)?' · exceeds sample credits (estimate only)':'');action.disabled=loading||mutation||!list.length;}
      for(const f of fields)f.units.onchange=calculate;calculate();
      panel.append(total,action);
      if(!fields.length)panel.append(node('p','All sample services are paused.'));
      if(lastBatch){panel.append(node('strong','Batch saved: '+lastBatch.map(x=>'#'+x.id).join(', ')));}
      const link=node('a','View saved requests','secondary');link.href='#/orders';panel.append(link,button('Refresh catalog',()=>refresh()));
    }else if(mode==='history'){
      const requests=state.creative_requests||[];
      const newRequest=node('a','Create request','primary');newRequest.href='#/new-order';panel.append(newRequest,button('Refresh saved requests',()=>refresh()));
      const [filterLabel,filter]=select('Status',{all:'All requests',requested:'Requested',reviewed:'Reviewed',cancelled:'Cancelled'},historyFilter);
      const searchLabel=node('label','Search requests'),search=node('input',null,'control');search.type='search';search.placeholder='Request ID or service';search.value=historyQuery;searchLabel.append(search);
      const results=node('div');panel.append(searchLabel,filterLabel,results);
      function draw(){
      historyFilter=filter.value;historyQuery=search.value.trim().toLowerCase();results.replaceChildren();
      const visible=requests.filter(item=>(historyFilter==='all'||item.status===historyFilter)&&('#'+item.id+' '+(state.catalog_labels?.[item.service_code]?.label||item.service_code)).toLowerCase().includes(historyQuery));
      if(!visible.length)results.append(node('p','No matching saved requests.'),button('Clear filters',()=>{filter.value='all';search.value='';draw();}));
      for(const item of visible){
        const card=node('article',null,'account-card');
        const service=state.catalog_labels?.[item.service_code]?.label||state.catalog?.[item.service_code]?.label||'Creative review';
        card.append(node('h3','#'+item.id+' · '+service),node('p',item.units+' creative item(s) · '+money(item.quote_cents)+' estimated'),node('strong',({requested:'Requested',reviewed:'Reviewed internally',cancelled:'Cancelled'})[item.status]||'Unknown'));
        const budget=state.wallet?.request_budget?.[item.id];
        card.append(node('p',budget==='reserved'?'Sample budget reserved':budget==='released'?'Sample budget released':'No sample budget reserved'));
        if(item.status==='requested'&&!budget)card.append(button('Reserve sample budget',()=>refresh({action:'sample-reserve',id:Number(item.id)})));
        if(budget==='reserved')card.append(button('Release sample budget',()=>refresh({action:'sample-release',id:Number(item.id)})));
        if(item.status==='requested')card.append(button('Mark internally reviewed',()=>refresh({action:'creative-transition',id:Number(item.id),status:'reviewed'})),button('Cancel sample request',()=>refresh({action:'creative-transition',id:Number(item.id),status:'cancelled'})));
        card.append(button('Get support for request',()=>{pendingSupportLink=Number(item.id);renderAll();location.hash='#/tickets';}),copyButton('Copy request ID',item.id),button('Download sample quote',()=>downloadText('air-sample-quote-'+item.id+'.txt','AIR SYNTHETIC QUOTE — NO CHARGE\nRequest #'+item.id+'\nCreative items: '+item.units+'\nEstimated amount: '+money(item.quote_cents)+'\nStatus: '+item.status)));
        results.append(card);
      }}
      filter.onchange=draw;search.oninput=draw;draw();
    }else if(mode==='wallet'){
      const wallet=state.wallet;
      if(!wallet){panel.append(node('p','Sample wallet data unavailable.'));return;}
      panel.append(node('p','Available sample credits · PHP'),node('h3',money(wallet.balance_cents),'account-sample'),node('p','These credits are fictional. They cannot be purchased, withdrawn or sent externally.'));
      const [label,amount]=select('Add fictional test credits',{'10000':'₱100','25000':'₱250','50000':'₱500'},'25000');
      panel.append(label,button('Add sample credits',()=>{
        const value=Number(amount.value);
        if(!pendingCredit||pendingCredit.amount!==value)pendingCredit={amount:value,key:crypto.randomUUID()};
        refresh({action:'sample-credit',...pendingCredit});
      },'primary'));
      panel.append(node('h3','Sample receipts'));
      for(const entry of wallet.entries){
        const card=node('article',null,'account-card');
        card.append(node('h3','#'+entry.id+' · '+({opening:'Opening sample balance',credit:'Sample credits added',reserve:'Sample budget reserved',release:'Sample budget released'})[entry.kind]),node('strong',money(entry.amount_cents)),node('p',entry.request_id?'Request #'+entry.request_id:'No linked request'),node('small',entry.created_at+' UTC'),copyButton('Copy receipt ID',entry.id),button('Download sample receipt',()=>downloadText('air-sample-receipt-'+entry.id+'.txt','AIR FICTIONAL CREDIT RECEIPT — NOT A PAYMENT\nReceipt #'+entry.id+'\nType: '+entry.kind+'\nSample amount: '+money(entry.amount_cents)+'\nLinked request: '+(entry.request_id||'None')+'\n'+entry.created_at+' UTC')));
        panel.append(card);
      }
      panel.append(button('Reload receipts',()=>refresh()));
    }else if(mode==='inbox'){
      const inbox=state.inbox;
      if(!inbox){panel.append(node('p','Recent sample activity is unavailable.'));return;}
      panel.append(node('h3',inbox.unread+' unread recent updates'),node('p','These updates come from your sample workspace. Nothing is emailed or sent externally.'));
      const toggles=node('form'),inputs={};
      for(const [key,label] of [['request_events','Request activity'],['ticket_events','Support activity'],['wallet_events','Sample wallet activity']]){
        const [wrap,setting]=select(label,{on:'Show',off:'Hide'},inbox.preferences[key]?'on':'off');toggles.append(wrap);inputs[key]=setting;
      }
      toggles.append(button('Save activity preferences',()=>refresh({action:'inbox-preferences',...Object.fromEntries(Object.entries(inputs).map(([k,v])=>[k,v.value==='on']))}),'primary'));toggles.onsubmit=e=>e.preventDefault();panel.append(toggles);
      if(!inbox.events.length)panel.append(node('p','No recent sample updates match your preferences.'));
      else panel.append(button('Mark all displayed updates read',()=>refresh({action:'inbox-mark'})));
      for(const event of inbox.events){
        const row=node('article',null,'account-card');row.append(node('h3',event.label),node('small',event.at+' UTC · '+(event.read?'Read':'Unread')));
        const a=node('a','Open related page','secondary');a.href=({request:'#/orders',ticket:'#/tickets',wallet:'#/addfunds'})[event.type];row.append(a);
        if(!event.read)row.append(button('Mark read',()=>refresh({action:'inbox-mark',key:event.key})));
        panel.append(row);
      }
    }else if(mode==='staff'){
      if(state.identity){
        panel.append(node('p','This named demo account cannot open other workspaces.'));
        const a=node('a','Return to Account to sign out','secondary');a.href='#/account';panel.append(a);return;
      }
      panel.append(node('p','Hosting-authenticated test operator · named sample workspaces only. This is not production staff access.'));
      const accountLink=node('a','Return to Account','secondary');accountLink.href='#/account';panel.append(accountLink);
      if(state.managed_catalog){
        const manage=node('section',null,'account-card');
        manage.append(node('h3','Manage sample catalog'),node('p','Prices and availability affect only new synthetic creative requests. Existing estimates keep their original price.'));
        for(const [code,item] of Object.entries(state.managed_catalog)){
          const row=node('div',null,'account-card'),label=node('label','Sample price (PHP)'),price=node('input',null,'control');
          price.type='number';price.min='50';price.max='1000';price.step='0.01';price.value=(item.unit_cents/100).toFixed(2);label.append(price);
          const [availability,enabled]=select('Availability',{on:'Available',off:'Paused'},item.enabled?'on':'off');
          row.append(node('h3',item.label),label,availability,button('Save sample catalog item',()=>{
            if(!price.reportValidity())return;const cents=Math.round(Number(price.value)*100);
            if(!Number.isInteger(cents)||cents<5000||cents>100000)return;
            refresh({action:'catalog-update',code,unit:cents,enabled:enabled.value==='on',revision:Number(item.revision)});
          }));
          manage.append(row);
        }
        if(state.notice){
          const [label,notice]=select('Workspace announcement',{none:'No announcement',maintenance:'Sample maintenance',hours:'Sample support hours',creative:'Creative review available'},state.notice.code);
          manage.append(node('h3','Announcement'),label,button('Save announcement',()=>refresh({action:'notice-update',code:notice.value,revision:Number(state.notice.revision)})));
        }
        panel.append(manage);
      }
      if(!state.staff){panel.append(button('Load sample accounts',()=>refresh({action:'staff-overview'}),'primary'));return;}
      const accounts=state.staff.accounts||[],selected=state.staff.selected;
      if(!accounts.length){panel.append(node('p','No named sample accounts yet.'),button('Reload accounts',()=>refresh({action:'staff-overview'})));return;}
      const opts=Object.fromEntries(accounts.map(a=>[String(a.id),a.username]));
      const [label,choice]=select('Sample account',opts,selected?String(selected.account.id):String(accounts[0].id));
      panel.append(label,button('Open selected workspace',()=>refresh({action:'staff-inspect',identity:Number(choice.value)}),'primary'));
      if(!selected)return;
      const id=Number(selected.account.id);
      const overview=node('article',null,'account-card');
      overview.append(node('h3',selected.account.name),node('strong',money(selected.wallet.balance_cents)+' fictional credits'),node('p',String(selected.report.total)+' requests · '+String(selected.report.reviewed)+' reviewed · '+String(selected.tickets.length)+' tickets'),node('p','Active estimate: '+money(selected.report.active_quote_cents)));
      panel.append(overview);
      const action=(operation,record)=>refresh({action:'staff-act',identity:id,operation,record:Number(record)});
      panel.append(node('h3','Creative requests'));
      if(!selected.requests.length)panel.append(node('p','No requests in this workspace.'));
      for(const item of selected.requests){
        const card=node('article',null,'account-card');card.append(node('h3','#'+item.id+' · '+(state.catalog_labels?.[item.service_code]?.label||state.catalog?.[item.service_code]?.label||'Creative feedback')),node('p',money(item.quote_cents)+' estimate · '+item.status));
        if(item.status==='requested')card.append(button('Mark reviewed',()=>action('request-review',item.id)),button('Cancel sample request',()=>action('request-cancel',item.id)));
        panel.append(card);
      }
      panel.append(node('h3','Support tickets'));
      if(!selected.tickets.length)panel.append(node('p','No tickets in this workspace.'));
      for(const item of selected.tickets){
        const card=node('article',null,'account-card');card.append(node('h3','#'+item.id+' · '+(topics[item.topic]||'Sample support')),node('p',item.status));if(item.request_id)card.append(node('small','Linked request #'+item.request_id));
        if(item.status==='open')card.append(button('Add sample reply',()=>action('ticket-reply',item.id)),button('Close sample ticket',()=>action('ticket-close',item.id)));
        panel.append(card);
      }
      panel.append(node('h3','Sample receipts'));
      for(const item of selected.wallet.entries){
        const row=node('div',null,'account-channel');row.append(node('strong','#'+item.id+' · '+item.kind),node('small',money(item.amount_cents)));panel.append(row);
      }
      panel.append(node('h3','Operator activity'));
      if(!selected.operator_events.length)panel.append(node('p','No operator actions recorded.'));
      for(const item of selected.operator_events)panel.append(node('p',item.action+' · #'+item.record_id+' · '+item.created_at+' UTC'));
      panel.append(button('Export sample summary CSV',()=>{
        const rows=[['Demo account','Requests','Reviewed','Cancelled','Sample credits PHP','Active estimates PHP'],[selected.account.name,selected.report.total,selected.report.reviewed,selected.report.cancelled,(selected.wallet.balance_cents/100).toFixed(2),(selected.report.active_quote_cents/100).toFixed(2)]];
        const quote=v=>'"'+String(v).replace(/"/g,'""')+'"';
        const blob=new Blob([rows.map(row=>row.map(quote).join(',')).join('\n')],{type:'text/csv;charset=utf-8'});
        const url=URL.createObjectURL(blob),link=node('a');link.href=url;link.download='air-sample-summary.csv';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
      }));
    }else if(mode==='report'){
      const report=state.creative_report||{};
      const labels=[['total','Total sample requests'],['requested','Awaiting review'],['reviewed','Reviewed internally'],['cancelled','Cancelled']];
      for(const [key,label] of labels){
        const row=node('div',null,'account-channel'),content=node('div');
        content.append(node('strong',label),node('small',String(report[key]||0)));
        row.append(content);panel.append(row);
      }
      panel.append(node('p','Active estimated value: '+money(report.active_quote_cents||0),'account-sample'),node('p','Estimated values are not revenue, wallet activity or completed external work.'));
      panel.append(button('Refresh report',()=>refresh()));
    }
  }
  function syncHeader(){
    const balance=document.querySelector('#balance'),label=document.querySelector('#skyCurrencyLabel'),trigger=document.querySelector('#skyWalletTrigger');
    const text=state?.wallet?money(state.wallet.balance_cents):'—';
    if(balance&&balance.textContent!==text)balance.textContent=text;
    if(label&&label.textContent!=='Sample PHP')label.textContent='Sample PHP';
    if(trigger&&!trigger.dataset.airWalletWired){
      trigger.dataset.airWalletWired='true';trigger.setAttribute('aria-label','Sample wallet, open receipts');
      trigger.addEventListener('click',e=>{e.preventDefault();e.stopImmediatePropagation();location.hash='#/addfunds';},true);
    }
  }
  function syncIdentity(){
    const name=document.querySelector('[data-account-name]'),mail=document.querySelector('#accountModule .account-address'),avatar=document.querySelector('#accountModule .account-avatar');
    const display=state?.identity?.name||'Guest workspace',description=state?.identity?'Named fictional account':'Private staging · sample session';
    if(name&&name.textContent!==display)name.textContent=display;
    if(mail&&mail.textContent!==description)mail.textContent=description;
    const initials=state?.identity?'DA':'GW';if(avatar&&avatar.textContent!==initials)avatar.textContent=initials;
  }
  function syncTheme(){
    if(!document.documentElement)return;
    const pref=state?.preferences?.theme;
    const dark=pref==='dark'||(pref==='system'&&typeof matchMedia==='function'&&matchMedia('(prefers-color-scheme: dark)').matches);
    if(pref&&document.documentElement.dataset.theme!==(dark?'dark':'light'))document.documentElement.dataset.theme=dark?'dark':'light';
    for(const id of ['theme','studioTheme','skyProfileTheme']){
      const control=document.querySelector('#'+id);if(!control)continue;
      if(pref)control.setAttribute('aria-pressed',String(dark));
      if(!control.dataset.airThemeWired){
        control.dataset.airThemeWired='true';
        control.addEventListener('click',e=>{e.preventDefault();e.stopImmediatePropagation();if(state?.preferences)refresh({action:'preferences',...state.preferences,theme:document.documentElement.dataset.theme==='dark'?'light':'dark'});},true);
      }
    }
  }
  function syncNotice(){
    const hero=document.querySelector('#hero');if(!hero)return;
    let notice=document.querySelector('#airLabNotice');
    if(!notice&&state?.notice?.text){notice=node('aside',null,'panel account-card');notice.id='airLabNotice';notice.setAttribute('role','status');hero.after(notice);}
    if(notice){const text=state?.notice?.text||'';if(notice.textContent!==text)notice.textContent=text;notice.hidden=!text;}
  }
  function renderAll(){panels().forEach(render);syncHeader();syncIdentity();syncTheme();syncNotice();}
  function mount(){
    syncHeader();syncIdentity();syncTheme();syncNotice();
    const a=document.querySelector('#accountModule');
    const s=document.querySelector('[data-screen="support"]');
    for(const [target,mode] of [[a,'account'],[s,'tickets'],[document.querySelector('[data-screen="services"]'),'catalog'],[document.querySelector('[data-screen="order"]'),'requests'],[document.querySelector('[data-screen="orders"]'),'history'],[document.querySelector('[data-screen="analytics"]'),'report'],[document.querySelector('[data-screen="bulk"]'),'bulk'],[document.querySelector('[data-screen="wallet"]'),'wallet'],[document.querySelector('[data-screen="admin"]'),'staff'],[document.querySelector('[data-screen="notifications"]'),'inbox']]){
      if(!target||target.hidden||target.querySelector('[data-air-server-panel]'))continue;
      const card=node('section',null,'account-card panel');
      card.dataset.airServerPanel=mode;card.setAttribute('aria-label','Server-backed staging test');
      card.style.marginBlock='16px';card.style.padding='16px';if(mode==='requests'||mode==='wallet')card.style.gridColumn='1 / -1';
      if(mode==='account'){
        const header=target.querySelector('.account-hero');
        header?header.after(card):target.prepend(card);
      } else {
        const header=target.querySelector('.rt-intro');header?header.after(card):target.prepend(card);
      }
      render(card);
    }
    if(!state&&!loading&&!failure)refresh();
  }
  let scheduled=false;
  const observer=new MutationObserver(()=>{if(scheduled)return;scheduled=true;queueMicrotask(()=>{scheduled=false;mount();});});
  observer.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['hidden']});
  window.addEventListener('hashchange',mount);if(typeof matchMedia==='function')matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change',syncTheme);mount();
})();
