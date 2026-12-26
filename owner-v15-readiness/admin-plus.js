/* Shared owner archive controls; server count/search/pagination, not client-side array slicing. */
let admWindowsIdentity=null;const admWindowsState=new Map();
function admWindowState(key){const uid=session.user?.id??null;if(uid!==admWindowsIdentity){admWindowsIdentity=uid;admWindowsState.clear();}if(!admWindowsState.has(key))admWindowsState.set(key,{query:'',page:1,size:20});return admWindowsState.get(key);}
window.addEventListener('air:context',()=>{const uid=session.user?.id??null;if(uid!==admWindowsIdentity){admWindowsIdentity=uid;admWindowsState.clear();}});
function admWindowsParams(keys){return {windows:Object.fromEntries(keys.map(k=>[k,admWindowState(k)]))};}
function admWindowControls(key,meta){
 if(!meta)return '';const st=admWindowState(key);st.page=meta.page;st.size=meta.size;
 const start=meta.total?(meta.page-1)*meta.size+1:0,end=Math.min(meta.total,meta.page*meta.size);
 return '<form class="air-record-filter" data-adm-window="'+esc(key)+'"><div class="air-record-grid">'+field('Search','aw-query-'+key,'search','maxlength="120" placeholder="Find record or ID"',meta.query)+select('Per page','aw-size-'+key,[[20,'20'],[50,'50'],[100,'100']],meta.size)+'</div><div class="row"><button type="submit" class="primary">Search</button><button type="button" data-adm-window-reset="'+esc(key)+'">Reset</button></div></form><div class="air-record-summary"><span><b>'+start+'–'+end+'</b> of '+esc(meta.total)+' records · page '+esc(meta.page)+' / '+esc(meta.pages)+'</span><div class="row"><button type="button" data-adm-window-page="'+esc(key)+'" data-page="'+(meta.page-1)+'" '+(meta.page<=1?'disabled':'')+'>Previous</button><button type="button" data-adm-window-page="'+esc(key)+'" data-page="'+(meta.page+1)+'" '+(meta.page>=meta.pages?'disabled':'')+'>Next</button></div></div>';
}
document.addEventListener('submit',e=>{const f=e.target.closest('form[data-adm-window]');if(!f)return;e.preventDefault();if(!owner())return;const k=f.dataset.admWindow,v=Object.fromEntries(new FormData(f)),s=admWindowState(k);s.query=String(v['aw-query-'+k]||'').trim();s.size=Number(v['aw-size-'+k]||20);s.page=1;render();});
document.addEventListener('click',e=>{const b=e.target.closest('[data-adm-window-page],[data-adm-window-reset]');if(!b||b.disabled||!owner())return;if(b.dataset.admWindowReset){admWindowsState.delete(b.dataset.admWindowReset);render();return;}const st=admWindowState(b.dataset.admWindowPage);st.page=Math.max(1,Number(b.dataset.page)||1);render();});

"use strict";
/* accounts */
const acctV8={identity:null,view:'list',id:null,section:'orders',detailPage:1,q:'',role:'all',status:'all',page:1,pageSize:20,busy:false,generation:0};
const acctSections=[['orders','Orders'],['tickets','Tickets'],['ledger','Ledger'],['notes','Internal notes'],['audit','Audit']];
function acctResetForOwner(){if(!owner())throw Error('Owner access required');const id=Number(session.user.id);if(acctV8.identity!==id)Object.assign(acctV8,{identity:id,view:'list',id:null,section:'orders',detailPage:1,q:'',role:'all',status:'all',page:1,pageSize:20,busy:false,generation:acctV8.generation+1});}
function acctStatus(a){return !Number(a.active)?'<span class="badge bad">Suspended</span>':a.verified_at?'<span class="badge good">Active</span>':'<span class="badge">Unverified</span>';}
function acctButton(label,action,value='',extra=''){return '<button type="button" class="'+esc(extra)+'" data-accounts-action="'+esc(action)+'" data-value="'+esc(value)+'">'+esc(label)+'</button>';}
function acctPager(p,kind){const start=p.total?(p.page-1)*p.size+1:0,end=Math.min(p.page*p.size,p.total);return '<div role="navigation" class="acct-pager" aria-label="'+(kind==='list'?'Account directory pagination':'Account history pagination')+'"><span>'+esc(start)+'–'+esc(end)+' of '+esc(p.total)+'</span><div class="row"><button type="button" data-accounts-action="'+kind+'-page" data-value="'+esc(p.page-1)+'" '+(p.page<=1?'disabled':'')+'>Previous</button><span>Page '+esc(p.page)+' / '+esc(p.pages)+'</span><button type="button" data-accounts-action="'+kind+'-page" data-value="'+esc(p.page+1)+'" '+(p.page>=p.pages?'disabled':'')+'>Next</button></div></div>';}
function acctHidden(name,value){return '<input type="hidden" name="'+esc(name)+'" value="'+esc(value)+'">';}
function acctForm(action,body,submit){return '<form class="form" data-accounts-form="'+esc(action)+'">'+body+'<div><button type="submit" class="primary">'+esc(submit)+'</button></div></form>';}
function acctListHTML(d){const rows=(d.rows||[]).map(a=>[esc(a.name)+'<small class="acct-subtext">#'+esc(a.id)+'</small>',esc(a.email),esc(a.role),acctStatus(a),esc(a.created_at),acctButton('View account','open',a.id)]);return card('Account directory',acctForm('search','<div class="acct-filter">'+field('Search name, email or ID','q','search','maxlength="120"',acctV8.q)+select('Role','role',[['all','All roles'],['customer','Customer'],['operator','Operator'],['owner','Owner']],acctV8.role)+select('Status','status',[['all','All statuses'],['active','Verified and active'],['suspended','Suspended'],['unverified','Unverified']],acctV8.status)+select('Per page','acct-size',[[20,'20'],[50,'50'],[100,'100']],acctV8.pageSize)+'</div>','Search accounts')+table(['Name','Email','Role','Status','Joined','Action'],rows)+acctPager(d.pagination,'list'));}
function acctHistoryHTML(d){const section=d.section,rows=d.rows||[];if(section==='orders')return table(['Order','Service','Units','Total','Status','Created',''],rows.map(x=>['#'+esc(x.id),esc(x.service_name),esc(x.units),esc(money(x.total)),status(x.state),esc(x.created_at),link('staff-request/'+Number(x.id),'Open order')]));if(section==='tickets')return table(['Ticket','Subject','Order','Status','Created',''],rows.map(x=>['#'+esc(x.id),esc(x.subject),x.request_id?'#'+esc(x.request_id):'—',status(x.state),esc(x.created_at),link('staff-ticket/'+Number(x.id),'Open ticket')]));if(section==='ledger')return table(['Record','Kind','Amount','Reference','Created'],rows.map(x=>['#'+esc(x.id),esc(x.kind.replaceAll('_',' ')),esc(money(x.amount)),esc(x.reference),esc(x.created_at)]));if(section==='audit')return table(['Actor ID','Action','Created'],rows.map(x=>['#'+esc(x.actor_id??'—'),esc(x.action),esc(x.created_at)]));const notes=rows.length?'<div class="acct-note-list">'+rows.map(x=>'<article class="acct-note"><div class="row between"><strong>'+esc(x.author)+' · #'+esc(x.author_id)+'</strong><small>'+esc(x.created_at)+'</small></div><div class="acct-note-body">'+esc(x.body)+'</div></article>').join('')+'</div>':empty('No internal notes yet.');return notes+(d.account.role==='owner'?'':acctForm('note',acctHidden('id',d.account.id)+'<p class="muted">Internal notes are private to account administrators. Do not include passwords, tokens, payment/card details or other secrets.</p><div><label for="acct-note">Internal note</label><textarea id="acct-note" name="body" required maxlength="1500"></textarea></div>','Add internal note'));}
function acctDetailHTML(d){const a=d.account,protectedOwner=a.role==='owner';const summary='<section class="card acct-detail-summary"><div class="row between"><div><small>Account #'+esc(a.id)+'</small><h2>'+esc(a.name)+'</h2><p class="acct-email">'+esc(a.email)+'</p></div><div>'+acctStatus(a)+' <span class="badge">'+esc(a.role)+'</span></div></div><div class="acct-facts"><div><small>Joined</small><strong>'+esc(a.created_at)+'</strong></div><div><small>Email verified</small><strong>'+esc(a.verified_at||'Not verified')+'</strong></div><div><small>Available ledger balance</small><strong>'+esc(money(d.balance))+'</strong></div><div><small>Appearance</small><strong>'+esc(a.theme)+'</strong></div></div></section>';const tabs='<div class="acct-tabs" aria-label="Account records">'+acctSections.map(([id,label])=>'<button type="button" data-accounts-action="section" data-value="'+esc(id)+'" aria-pressed="'+String(d.section===id)+'" class="'+(d.section===id?'primary':'')+'">'+esc(label)+' <span>'+esc(d.counts[id])+'</span></button>').join('')+'</div>';const profile=protectedOwner?card('Protected owner account','<p>For security, account-administration actions cannot change the owner’s identity, permissions or sessions. Use your own account settings to manage your password.</p>'):card('Display name correction',acctForm('name',acctHidden('id',a.id)+acctHidden('expected_name',a.name)+field('Display name','name','text','required maxlength="80"',a.name)+'<p class="muted">Email, verification and credentials are not editable here.</p>','Save correction'));const access=protectedOwner?'':card('Access and security',acctForm('access',acctHidden('id',a.id)+acctHidden('revision',a.revision)+select('Role','role',[['customer','Customer'],['operator','Operator']],a.role)+select('Account access','active',[[1,'Active'],[0,'Suspended']],String(a.active))+'<p class="muted">Role/access changes revoke existing sessions and unused reset links. Operators receive only the existing restricted role permissions. Owner promotion is not available.</p>','Save access')+'<hr>'+acctForm('revoke',acctHidden('id',a.id)+acctHidden('revision',a.revision)+'<p>End prior sessions and invalidate unused password-reset links without changing the password.</p>','Revoke prior sessions')+'<p class="muted">Current authentication is email and password. Multi-factor authentication is not configured.</p>');return '<div class="row acct-back">'+acctButton('← Back to accounts','back')+'<strong>Account details</strong></div>'+summary+card((acctSections.find(x=>x[0]===d.section)||[])[1]||'Account records',tabs+acctHistoryHTML(d)+acctPager(d.pagination,'detail'))+'<div class="grid two acct-security">'+profile+access+'</div>';}
async function acctLoadHTML(){acctResetForOwner();if(acctV8.view==='detail'){const d=await api('adm_accounts_detail',{id:Number(acctV8.id),section:acctV8.section,page:acctV8.detailPage,page_size:acctV8.pageSize});acctV8.detailPage=d.pagination.page;return acctDetailHTML(d);}const d=await api('adm_accounts_list',{q:acctV8.q,role:acctV8.role,status:acctV8.status,page:acctV8.page,page_size:acctV8.pageSize});acctV8.page=d.pagination.page;return acctListHTML(d);}
async function adminAccountsPage(){acctResetForOwner();acctV8.busy=false;acctV8.generation++;return hero('Owner security','Accounts & staff','Search accounts, inspect account-specific records, and manage approved access.')+'<section id="admin-accounts-module" aria-label="Account administration">'+await acctLoadHTML()+'</section>';}
async function acctRefresh(mount,task=null){if(acctV8.busy||!mount||!mount.isConnected||!owner())return;acctV8.busy=true;const generation=++acctV8.generation,identity=acctV8.identity;mount.setAttribute('aria-busy','true');const controls=[...mount.querySelectorAll('button,input,select,textarea')].filter(x=>!x.disabled);controls.forEach(x=>x.disabled=true);try{if(task){const result=await task();if(mount.isConnected&&generation===acctV8.generation&&identity===acctV8.identity)toast(result.message||'Saved.');}if(!mount.isConnected||generation!==acctV8.generation||identity!==acctV8.identity)return;const html=await acctLoadHTML();if(mount.isConnected&&generation===acctV8.generation&&identity===acctV8.identity&&route().split('/')[0]==='staff-accounts-plus')mount.innerHTML=html;}catch(e){if(mount.isConnected&&generation===acctV8.generation&&identity===acctV8.identity)toast(e.message);}finally{if(generation===acctV8.generation){acctV8.busy=false;if(mount.isConnected){mount.removeAttribute('aria-busy');controls.forEach(x=>{if(x.isConnected)x.disabled=false;});}}}}
document.addEventListener('click',e=>{const b=e.target.closest('[data-accounts-action]'),mount=b?.closest('#admin-accounts-module');if(!mount||b.disabled||acctV8.busy||!owner())return;const action=b.dataset.accountsAction,v=b.dataset.value;if(action==='open'){acctV8.view='detail';acctV8.id=Number(v);acctV8.section='orders';acctV8.detailPage=1;}else if(action==='back'){acctV8.view='list';acctV8.id=null;}else if(action==='section'&&acctSections.some(x=>x[0]===v)){acctV8.section=v;acctV8.detailPage=1;}else if(action==='list-page'){acctV8.page=Number(v);}else if(action==='detail-page'){acctV8.detailPage=Number(v);}else return;acctRefresh(mount);});
document.addEventListener('submit',e=>{const f=e.target.closest('form[data-accounts-form]'),mount=f?.closest('#admin-accounts-module');if(!mount)return;e.preventDefault();if(acctV8.busy||!owner())return;const action=f.dataset.accountsForm,p=Object.fromEntries(new FormData(f));if(action==='search'){acctV8.view='list';acctV8.q=String(p.q||'');acctV8.role=String(p.role);acctV8.status=String(p.status);acctV8.pageSize=Number(p['acct-size'])||20;acctV8.page=1;acctRefresh(mount);return;}const prompts={name:'Save this display-name correction? Email and credentials remain unchanged.',note:'Add this private internal note to the account?',access:'Change this account’s role or active access? Prior sessions and unused reset links will be revoked if access changes.',revoke:'Revoke prior sessions and unused password-reset links for this account?'};if(!Object.hasOwn(prompts,action)||!window.confirm(prompts[action]))return;p.id=Number(p.id);p.confirmed=true;if('active' in p)p.active=Number(p.active);if('revision' in p)p.revision=Number(p.revision);acctRefresh(mount,()=>api('adm_accounts_'+action,p));});

window.addEventListener('air:context',()=>{if(!owner()||Number(session.user?.id)!==acctV8.identity){Object.assign(acctV8,{identity:null,view:'list',id:null,q:'',role:'all',status:'all',page:1,detailPage:1,section:'orders',busy:false,generation:acctV8.generation+1});}});

/* operations */
/* Staff operations: saved order/ticket assignments, private notes, and internal
 * tasks. Uses only existing same-origin Air API. No provider/payment operations. */
'use strict';
let admOpsView=null,admOpsRows=new Map(),admOpsStaff=[],admOpsWorking=false,admOpsPageRun=0;
const admOpsStates={orders:['all','submitted','in_progress','delivered','revision','complete','cancelled'],tickets:['all','open','closed'],tasks:['all','todo','in_progress','done','cancelled']};
const admOpsRoot=()=>document.querySelector('#adm-ops-root');
const admOpsIdentity=()=>session.user?String(session.user.id)+':'+session.user.role:'';
const admOpsLabel=s=>({all:'All states',todo:'To do',in_progress:'In progress',done:'Done',cancelled:'Cancelled',submitted:'Submitted',delivered:'Delivered',revision:'Revision',complete:'Complete',open:'Open',closed:'Closed'}[s]||String(s));
const admOpsActive=()=>route().split('/')[0]==='staff-ops-plus'&&!!admOpsRoot();
// A new account/role must never inherit the previous staff member's cached rows.
window.addEventListener('air:context',()=>{if(admOpsView&&admOpsView.uid!==admOpsIdentity()){admOpsView=null;admOpsRows.clear();admOpsStaff=[];admOpsWorking=false;++admOpsPageRun;}});
function admOpsState(){
 const uid=admOpsIdentity();
 if(!admOpsView||admOpsView.uid!==uid)admOpsView={uid,kind:'orders',query:'',state:'all',assignee:'all',page:1,pageSize:20,note:null,notePage:1,task:null};
 return admOpsView;
}
function admOpsOption(value,text,current){
 return '<option value="'+esc(value)+'"'+(String(value)===String(current)?' selected':'')+'>'+esc(text)+'</option>';
}
function admOpsAssigneeOptions(current,record=null){
 const known=admOpsStaff.some(s=>Number(s.id)===Number(current));
 let out=admOpsOption('','Unassigned',current??'');
 if(current!=null&&!known)out+=admOpsOption(current,'Inactive staff · '+(record?.assignee_name||'Account #'+current),current);
 return out+admOpsStaff.map(s=>admOpsOption(s.id,s.name+' · '+s.role,current)).join('');
}
function admOpsFilterAssignees(current){
 return [['all','Everyone'],['unassigned','Unassigned'],['mine','Assigned to me']].map(([v,l])=>admOpsOption(v,l,current)).join('')+
   admOpsStaff.map(s=>admOpsOption(s.id,s.name+' · '+s.role,current)).join('');
}
function admOpsBadge(s){
 return '<span class="badge'+(['done','complete','delivered','closed'].includes(s)?' good':['cancelled','revision'].includes(s)?' bad':'')+'">'+esc(admOpsLabel(s))+'</span>';
}
function admOpsStaffName(r){
 if(r.assignee_id==null)return 'Unassigned';
 return esc(r.assignee_name||('Staff #'+r.assignee_id))+(Number(r.assignee_enabled)===1?'':' <span class="muted">(inactive)</span>');
}
function admOpsPagination(d,kind){
 return '<div class="adm-ops-pagination"><p class="muted" aria-live="polite">Page '+esc(d.page)+' of '+esc(d.pages)+' · '+esc(d.total)+' '+(kind==='notes'?'notes':'records')+'</p><div class="row"><button type="button" data-ops-click="'+kind+'-prev"'+(d.page<=1?' disabled':'')+'>Previous</button><button type="button" data-ops-click="'+kind+'-next"'+(d.page>=d.pages?' disabled':'')+'>Next</button></div></div>';
}
function admOpsFilters(v){
 return '<form class="adm-ops-filters form" data-ops-form="filters"><div><label for="ops-query">Search title or #ID</label><input id="ops-query" name="query" maxlength="100" value="'+esc(v.query)+'" placeholder="Search saved records"></div><div><label for="ops-state-filter">Status</label><select name="state" id="ops-state-filter">'+admOpsStates[v.kind].map(s=>admOpsOption(s,admOpsLabel(s),v.state)).join('')+'</select></div><div><label for="ops-assignee-filter">Assigned staff</label><select name="assignee" id="ops-assignee-filter">'+admOpsFilterAssignees(v.assignee)+'</select></div><div><label for="ops-page-size">Per page</label><select name="page_size" id="ops-page-size">'+[20,50,100].map(x=>admOpsOption(x,x,v.pageSize)).join('')+'</select></div><div class="row"><button type="submit" class="primary">Apply filters</button><button type="button" data-ops-click="reset">Reset</button></div></form>';
}
function admOpsAssignment(r,kind){
 const closed=['complete','cancelled','closed'].includes(r.state),id='ops-assign-'+r.id;
 return '<form class="adm-ops-assignment" data-ops-form="assign" data-ops-id="'+esc(r.id)+'" data-ops-expected="'+esc(r.assignee_id??'')+'"><label for="'+id+'">'+(closed?'Clear saved assignment':'Assign enabled staff')+'</label><div class="adm-ops-inline"><select id="'+id+'" name="assignee_id"'+(closed&&r.assignee_id==null?' disabled':'')+'>'+
 (closed?admOpsOption('','Unassigned',null):admOpsAssigneeOptions(r.assignee_id,r))+'</select><button type="submit"'+(closed&&r.assignee_id==null?' disabled':'')+'>Save</button></div></form>';
}
function admOpsRecordCard(r,kind){
 const eligible=kind==='orders'?r.state==='submitted':r.state==='open',noun=kind==='orders'?'Order':'Ticket',detail=kind==='orders'?'staff-request':'staff-ticket';
 return '<article class="card adm-ops-record"><div class="adm-ops-record-head"><div><p class="eyebrow">'+noun+' #'+esc(r.id)+'</p><h3>'+esc(r.title)+'</h3><p class="muted">Saved '+esc(r.created_at)+'</p></div>'+admOpsBadge(r.state)+'</div><p class="adm-ops-assigned">Assigned to: <strong>'+admOpsStaffName(r)+'</strong></p>'+admOpsAssignment(r,kind)+'<div class="row">'+link(detail+'/'+r.id,'Open details')+'<button type="button" data-ops-click="notes" data-ops-id="'+esc(r.id)+'">Private notes</button></div>'+
 (eligible?'<label class="adm-ops-select"><input type="checkbox" data-ops-select value="'+esc(r.id)+'"> Select '+noun.toLowerCase()+' #'+esc(r.id)+' for bulk '+(kind==='orders'?'start':'close')+'</label>':'<p class="muted adm-ops-ineligible">Not eligible for the safe bulk '+(kind==='orders'?'start':'close')+' action.</p>')+'</article>';
}
function admOpsBulkForm(kind){
 return '<section class="card adm-ops-bulk"><h3>Selected '+(kind==='orders'?'orders':'tickets')+'</h3><p>'+(kind==='orders'?'Start only submitted orders after confirming the work is ready to begin. The status note is visible to customers; no credits or balances change.':'Close only open support tickets you have reviewed. No customer message is sent.')+'</p><form class="form" data-ops-form="bulk"><div class="row"><button type="button" data-ops-click="select-all">Select eligible (visible page)</button><button type="button" data-ops-click="clear-selection">Clear selection</button><span id="ops-selection-count" class="muted" aria-live="polite">0 selected</span></div>'+
 (kind==='orders'?'<div><label for="ops-bulk-note">Customer-visible status note (required)</label><textarea id="ops-bulk-note" name="body" maxlength="2000" required placeholder="What customers should know as work begins"></textarea></div>':'')+'<button class="primary" type="submit" id="ops-bulk-submit" disabled>'+(kind==='orders'?'Start selected orders':'Close selected tickets')+'</button></form><p class="muted">Up to 25 records per action. The entire change is rejected if any selected record is no longer eligible.</p></section>';
}
function admOpsNotesPane(v,d){
 if(!v.note||!d)return '';
 return '<section class="card adm-ops-notes" id="ops-private-notes"><div class="row between"><div><p class="eyebrow">Staff-only record notes</p><h2>Private notes · '+(v.kind==='orders'?'Order':'Ticket')+' #'+esc(v.note)+'</h2></div><button type="button" data-ops-click="close-notes">Close notes</button></div><p>These notes are visible only to authorized Air staff, not customers. Never include login credentials, API keys, payment details, or unneeded personal information.</p>'+
 '<form class="form" data-ops-form="note"><div><label for="ops-note-body">New private note</label><textarea id="ops-note-body" name="body" required maxlength="2000" placeholder="Internal operational context"></textarea></div><button class="primary" type="submit">Add private note</button></form>'+
 '<div class="adm-ops-note-list">'+(d.notes.length?d.notes.map(n=>'<article class="adm-ops-note"><p><strong>'+esc(n.author_name)+'</strong> · <small>'+esc(n.created_at)+'</small></p><p class="detail">'+esc(n.body)+'</p></article>').join(''):'<p class="muted">No private notes yet.</p>')+'</div>'+admOpsPagination(d,'notes')+'</section>';
}
function admOpsTaskCard(r){
 return '<article class="card adm-ops-record"><div class="adm-ops-record-head"><div><p class="eyebrow">Internal task #'+esc(r.id)+'</p><h3>'+esc(r.title)+'</h3></div>'+admOpsBadge(r.state)+'</div><p class="detail">'+esc(r.details||'No task details.')+'</p><p>Due: <strong>'+esc(r.due_date||'Not scheduled')+'</strong></p><p>Assigned to: <strong>'+admOpsStaffName(r)+'</strong></p><div class="row"><button type="button" data-ops-click="edit-task" data-ops-id="'+esc(r.id)+'">Edit task</button></div><small>Updated '+esc(r.updated_at)+'</small></article>';
}
function admOpsTaskEditor(v){
 const t=v.task||null,states=t?['todo','in_progress','done','cancelled']:['todo','in_progress'];
 return '<section class="card adm-ops-task-editor" id="ops-task-editor"><h2>'+(t?'Edit internal task #'+esc(t.id):'Create internal task')+'</h2><p>For staff coordination only; no customer-facing order status, balance or messages change.</p><form class="form" data-ops-form="task"><div><label for="ops-task-title">Task title</label><input id="ops-task-title" name="title" maxlength="100" required value="'+esc(t?.title||'')+'"></div><div><label for="ops-task-details">Task details</label><textarea id="ops-task-details" name="details" maxlength="2000">'+esc(t?.details||'')+'</textarea></div><div class="adm-ops-task-fields"><div><label for="ops-task-due">Due date (calendar)</label><input id="ops-task-due" type="date" name="due_date" value="'+esc(t?.due_date||'')+'"></div><div><label for="ops-task-state">Status</label><select id="ops-task-state" name="state">'+states.map(s=>admOpsOption(s,admOpsLabel(s),t?.state||'todo')).join('')+'</select></div><div><label for="ops-task-assignee">Assigned staff</label><select id="ops-task-assignee" name="assignee_id">'+admOpsAssigneeOptions(t?.assignee_id??null,t)+'</select></div></div><div class="row"><button type="submit" class="primary">'+(t?'Save task':'Create task')+'</button>'+(t?'<button type="button" data-ops-click="cancel-task">Cancel edit</button>':'')+'</div></form></section>';
}
async function adminOperationsPage(){
 const run=++admOpsPageRun,v=admOpsState(),identity=v.uid,viewKind=v.kind;
 const d=await api('adm_operations_list',{kind:viewKind,query:v.query,state:v.state,assignee:v.assignee,page:v.page,page_size:v.pageSize});
 if(run!==admOpsPageRun||identity!==admOpsIdentity()||admOpsView!==v||v.kind!==viewKind)return '';
 admOpsStaff=d.staff||[];admOpsRows=new Map(d.rows.map(r=>[Number(r.id),r]));v.page=d.page;
 let notes=null;
 if(v.note&&viewKind!=='tasks'){
  notes=await api('adm_operations_notes',{kind:viewKind,id:v.note,page:v.notePage,page_size:20});
  if(run!==admOpsPageRun||identity!==admOpsIdentity()||admOpsView!==v||v.kind!==viewKind)return '';
  v.notePage=notes.page;
 }
 const noun={orders:'Orders',tickets:'Support tickets',tasks:'Internal tasks'}[viewKind],tabs=[['orders','Orders'],['tickets','Support tickets'],['tasks','Internal tasks']].map(([k,l])=>'<button type="button" data-ops-click="tab" data-ops-kind="'+k+'" aria-pressed="'+String(v.kind===k)+'">'+l+'</button>').join('');
 return '<div id="adm-ops-root">'+hero('Operations coordination','Order, support & task desk','Filter saved work, assign enabled staff, keep private notes and manage internal tasks. All actions are local to the Air workspace.')+
 '<div class="card adm-ops-tabs" aria-label="Operations queue">'+tabs+'</div><section class="card"><h2>'+noun+'</h2>'+admOpsFilters(v)+admOpsPagination(d,'list')+'</section>'+
 (viewKind==='tasks'?admOpsTaskEditor(v):'')+
 (viewKind==='tasks'?'':admOpsNotesPane(v,notes))+
 (d.rows.length?'<div class="adm-ops-record-grid">'+d.rows.map(r=>viewKind==='tasks'?admOpsTaskCard(r):admOpsRecordCard(r,viewKind)).join('')+'</div>':'<section class="card"><p class="muted">No records match these filters.</p></section>')+
 (d.rows.length?'<div class="card">'+admOpsPagination(d,'list')+'</div>':'')+
 (viewKind==='tasks'?'':admOpsBulkForm(viewKind))+'</div>';
}

function admOpsSelected(){
 return [...(admOpsRoot()?.querySelectorAll('input[data-ops-select]:checked')||[])].map(el=>Number(el.value));
}
function admOpsSelectionState(){
 const n=admOpsSelected().length,output=document.querySelector('#ops-selection-count'),submit=document.querySelector('#ops-bulk-submit');
 if(output)output.textContent=n+' selected';
 if(submit)submit.disabled=n===0||n>25||admOpsWorking;
}
function admOpsParseAssignee(s){return s===''?null:Number(s);}
function admOpsResetFilters(v){Object.assign(v,{query:'',state:'all',assignee:'all',page:1,pageSize:20,note:null,notePage:1,task:null});}
function admOpsCanRefresh(identity){return admOpsActive()&&admOpsIdentity()===identity;}
async function admOpsRefresh(identity,focusId=null){
 if(!admOpsCanRefresh(identity))return;
 await render();
 if(!admOpsCanRefresh(identity))return;
 if(focusId)document.getElementById(focusId)?.scrollIntoView({block:'nearest'});
}
function admOpsBusyControl(button,busy){
 if(!button)return;
 button.disabled=busy;
 if(typeof airBusyButton==='function')airBusyButton(button,busy);
}
document.addEventListener('change',e=>{
 if(!admOpsActive()||!e.target.closest('#adm-ops-root')||!e.target.matches('input[data-ops-select]'))return;
 admOpsSelectionState();
});
document.addEventListener('click',async e=>{
 const b=e.target.closest('#adm-ops-root [data-ops-click]');if(!b||!admOpsActive()||b.disabled||admOpsWorking)return;
 const v=admOpsState(),identity=v.uid,action=b.dataset.opsClick,id=Number(b.dataset.opsId);
 if(action==='select-all'||action==='clear-selection'){
  const boxes=admOpsRoot().querySelectorAll('input[data-ops-select]');boxes.forEach((el,i)=>el.checked=action==='select-all'&&i<25);admOpsSelectionState();return;
 }
 if(action==='tab'){if(!admOpsStates[b.dataset.opsKind])return;admOpsResetFilters(v);v.kind=b.dataset.opsKind;}
 else if(action==='reset')admOpsResetFilters(v);
 else if(action==='list-prev'||action==='list-next'){v.page=Math.max(1,v.page+(action==='list-next'?1:-1));v.note=null;v.notePage=1;v.task=null;}
 else if(action==='notes'){if(!admOpsRows.has(id))return;v.note=id;v.notePage=1;}
 else if(action==='close-notes'){v.note=null;v.notePage=1;}
 else if(action==='notes-prev'||action==='notes-next'){v.notePage=Math.max(1,v.notePage+(action==='notes-next'?1:-1));}
 else if(action==='edit-task'){if(!admOpsRows.has(id))return;v.task=admOpsRows.get(id);}
 else if(action==='cancel-task')v.task=null;
 else return;
 admOpsWorking=true;admOpsBusyControl(b,true);
 try{await admOpsRefresh(identity,action==='notes'||action.startsWith('notes-')?'ops-private-notes':action==='edit-task'?'ops-task-editor':null);}
 catch(err){if(admOpsCanRefresh(identity))toast(err.message);}
 finally{admOpsWorking=false;admOpsBusyControl(b,false);admOpsSelectionState();}
});
document.addEventListener('submit',async e=>{
 const f=e.target.closest('#adm-ops-root form[data-ops-form]');if(!f||!admOpsActive())return;
 e.preventDefault();if(admOpsWorking)return;
 const v=admOpsState(),identity=v.uid,kind=v.kind,formType=f.dataset.opsForm,values=Object.fromEntries(new FormData(f)),button=f.querySelector('button[type="submit"]');
 let payload,action,focus=null;
 if(formType==='filters'){
  v.query=values.query.trim();v.state=values.state;v.assignee=['all','mine','unassigned'].includes(values.assignee)?values.assignee:Number(values.assignee);v.pageSize=Number(values.page_size);v.page=1;v.note=null;v.notePage=1;v.task=null;
 }else if(formType==='assign'){
  action='adm_operations_assign';payload={kind,id:Number(f.dataset.opsId),assignee_id:admOpsParseAssignee(values.assignee_id),expected_assignee_id:admOpsParseAssignee(f.dataset.opsExpected)};
 }else if(formType==='note'){
  if(!v.note)return;
  action='adm_operations_note_add';payload={kind,id:v.note,body:values.body};focus='ops-private-notes';
 }else if(formType==='bulk'){
  const ids=admOpsSelected();if(ids.length<1||ids.length>25)return;
  if(kind==='orders'&&!confirm('Start '+ids.length+' selected submitted order(s) and save the customer-visible status note?'))return;
  if(kind==='tickets'&&!confirm('Close '+ids.length+' selected open support ticket(s)?'))return;
  action='adm_operations_bulk';payload={kind,ids,operation:kind==='orders'?'start':'close',body:values.body??'',confirmed:true};
 }else if(formType==='task'){
  const editing=v.task;
  action=editing?'adm_operations_task_update':'adm_operations_task_create';
  payload={title:values.title,details:values.details,state:values.state,due_date:values.due_date||null,assignee_id:admOpsParseAssignee(values.assignee_id)};
  if(editing)Object.assign(payload,{id:Number(editing.id),version:Number(editing.version)});
  focus='ops-task-editor';
 }else return;
 admOpsWorking=true;admOpsBusyControl(button,true);
 try{
  if(action){
   const result=await api(action,payload);
   if(!admOpsCanRefresh(identity))return;
   if(action==='adm_operations_note_add')v.notePage=1;
   if(formType==='task'){v.task=null;v.page=1;}
   toast(formType==='bulk'?(result.count+' records updated.'):'Saved.');
  }
  await admOpsRefresh(identity,focus);
 }catch(err){if(admOpsCanRefresh(identity))toast(err.message);}
 finally{admOpsWorking=false;admOpsBusyControl(button,false);admOpsSelectionState();}
});

/* catalog */
'use strict';
(() => {
 const PREFIX='adm_catalog_',page='staff-catalog-plus';
 const routeCurrent=()=>window.AirRoute().split('/')[0]===page;
 const safeNumber=(s,min,max)=>{const x=Number(s);if(s===''||!Number.isInteger(x)||x<min||x>max)throw Error('Enter a valid number.');return x;};
 const rate=(s)=>{if(!/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(s))throw Error('Enter a PHP rate with up to two decimal places.');return safeNumber(Math.round(Number(s)*100),100,10000000);};
 const input=(label,name,value,attrs='')=>'<label>'+esc(label)+'<input name="'+name+'" value="'+esc(value)+'" '+attrs+'></label>';
 const localForm=(op,body,label)=>'<form class="form" data-ac="'+op+'">'+body+'<button class="primary" type="submit">'+esc(label)+'</button></form>';
 const hidden=(name,value)=>'<input type="hidden" name="'+name+'" value="'+esc(value)+'">';
 const numberAttrs='type="number" min="0" max="9999" step="1" required';
 const categoriesView=rows=>rows.map(c=>card(c.category,localForm('category',hidden('category',c.category)+hidden('version',c.version)+input('Public display name','display_name',c.display_name,'required maxlength="60"')+input('Order (lower first)','sort_order',c.sort_order,numberAttrs),'Save category'))).join('');
 const platformNames={general:'General / all',instagram:'Instagram',facebook:'Facebook',tiktok:'TikTok',youtube:'YouTube',telegram:'Telegram',x:'X',linkedin:'LinkedIn',whatsapp:'WhatsApp',snapchat:'Snapchat',threads:'Threads',spotify:'Spotify',twitch:'Twitch',shopee:'Shopee'};
 const platformSelect=(label,name,opts,current)=>'<label>'+esc(label)+'<select name="'+esc(name)+'" required>'+opts.map(([v,l])=>'<option value="'+esc(v)+'" '+(String(v)===String(current)?'selected':'')+'>'+esc(l)+'</option>').join('')+'</select></label>';
 const platformCategoryForm=(c,platforms)=>localForm('platform-category',hidden('id',c.id??0)+hidden('version',c.version??0)+input('Public category name','display_name',c.display_name??'','required maxlength="60"')+platformSelect('Creative service platform','platform',platforms.map(p=>[p,platformNames[p]||p]),c.platform??'general')+platformSelect('Base creative classification','base_category',[['Content','Content'],['Design','Design'],['Strategy','Strategy']],c.base_category??'Content')+input('Order (lower first)','sort_order',c.sort_order??100,numberAttrs),c.id?'Save platform category':'Create platform category');
 const platformCategoriesView=d=>card('New platform category',platformCategoryForm({},d.platforms||[]))+'<div class="grid three">'+(d.platform_categories||[]).map(c=>card((platformNames[c.platform]||c.platform)+' · '+c.display_name,platformCategoryForm(c,d.platforms||[]))).join('')+'</div>';
 function serviceOrdering(rows){return rows.length?table(['Service','Category','Platform','Availability','Order'],rows.map(s=>[esc(s.name),esc(s.category_label),esc(platformNames[s.platform]||s.platform||'general'),status(s.enabled?'approved':'pending'),localForm('order',hidden('id',s.id)+hidden('version',s.order_version)+input('Position for '+s.name,'sort_order',s.sort_order,numberAttrs),'Save position')])):empty('No services yet. Add one in Manage services.');}
 function pricing(rows){const formRows=rows.map(s=>['<label><input type="checkbox" name="selected" value="'+esc(s.id)+'" data-ac-version="'+esc(s.version)+'"> Select '+esc(s.name)+'</label>',money(s.price),input('New rate for '+s.name,'rate-'+s.id,(s.price/100).toFixed(2),'type="number" min="1" max="100000" step=".01" required')+'<small>Version '+esc(s.version)+' · '+(s.enabled?'Available':'Paused')+'</small>']);return rows.length?localForm('price-preview', '<p>Select only services whose next rates you wish to change. Set exact PHP prices; no orders or balances are modified.</p>'+table(['Service','Current rate','New rate (PHP)'],formRows),'Preview selected changes')+'<div id="ac-price-preview" aria-live="polite"></div>':empty('No services to price.');}
 function history(rows){return table(['Service','Previous rate','New rate','Version','Changed (UTC)'],rows.map(h=>[esc(h.name),money(h.old_price),money(h.new_price),esc(h.service_version),esc(h.created_at)]));}
 function customerPricing(d){
   const opt=(label,name,rows)=>'<label>'+esc(label)+'<select name="'+name+'" required>'+rows.join('')+'</select></label>';
   const customerOpt=(d.customers||[]).map(c=>'<option value="'+esc(c.id)+'">'+esc(c.name)+' (#'+esc(c.id)+')</option>');
   const serviceOpt=d.services.map(s=>'<option value="'+esc(s.id)+'" data-ac-version="'+esc(s.version)+'">'+esc(s.name)+' · '+money(s.price)+'</option>');
   const approval='<label><input type="checkbox" name="confirm" value="1" required> Approve this customer-specific rate for future orders.</label>';
   return '<p>Private per-customer rates override the published rate for that verified customer only. Existing orders remain unchanged. Updating or clearing a rate invalidates prior unsubmitted quotes.</p>'+
   (customerOpt.length&&serviceOpt.length?localForm('customer-set',opt('Verified active customer','customer_id',customerOpt)+opt('Service','service_id',serviceOpt)+input('Exact new rate (PHP)','price','','type="number" min="1" max="100000" step=".01" required')+approval,'Save customer rate'):empty('An active verified customer and a service are required.'))+
   '<h3>Current custom rates</h3>'+admWindowControls('customer_rates',d.windows.customer_rates)+table(['Customer','Service','Private rate','Clear'],(d.customer_rates||[]).map(r=>[esc(r.customer_name)+' (#'+esc(r.user_id)+')',esc(r.service_name),money(r.price),localForm('customer-clear',hidden('customer_id',r.user_id)+hidden('service_id',r.service_id)+hidden('version',r.version)+'<label><input type="checkbox" name="confirm" value="1" required> Restore published rate</label>','Clear rate')]))+
   '<h3>Customer price history</h3>'+admWindowControls('customer_history',d.windows.customer_history)+table(['Customer ID','Service','Previous override','Next override','Date'],(d.customer_history||[]).map(r=>[esc(r.user_id),esc(r.service_name),r.old_price==null?'Published rate':money(r.old_price),r.new_price==null?'Published rate':money(r.new_price),esc(r.created_at)]));
 }
 let approved=null,activeTab='services',catalogIdentity=null;
 function renderPage(d){approved=null;
  if(catalogIdentity!==session.user?.id){catalogIdentity=session.user?.id;activeTab='services';}
  const tabList=[['services','Services & rates'],['categories','Categories'],['customer','Customer rates'],['history','Price history']];
  const tabs='<div class="air-admin-tabs" role="group" aria-label="Catalog management sections">'+tabList.map(([id,label])=>'<button type="button" data-ac-tab="'+id+'" aria-pressed="'+String(id===activeTab)+'" class="'+(id===activeTab?'primary':'')+'">'+esc(label)+'</button>').join('')+'</div>';
  let content='';
  if(activeTab==='categories')content=card('General category display names & sequence','<div class="grid three">'+categoriesView(d.categories)+'</div>')+card('Platform categories',platformCategoriesView(d));
  else if(activeTab==='services')content=card('Service ordering',admWindowControls('services',d.windows.services)+serviceOrdering(d.services))+card('Batch rate updates · current service page',pricing(d.services));
  else if(activeTab==='customer')content=card('Choose customers and services',admWindowControls('customers',d.windows.customers)+admWindowControls('services',d.windows.services)+customerPricing(d));
  else content=card('Price change history',admWindowControls('history',d.windows.history)+history(d.history));
  return hero('Owner catalog controls','Catalog organization & rates','Arrange services, preview price changes and review recorded history.',link('staff-catalog','Manage service details'))+'<div id="ac-panel"><p id="ac-notice" role="status" aria-live="polite"></p>'+tabs+content+'</div>';
 }
 window.adminCatalogPage=async()=>renderPage(await api(PREFIX+'get',admWindowsParams(['services','history','customers','customer_rates','customer_history'])));
 document.addEventListener('click',e=>{const b=e.target.closest('[data-ac-tab]');if(!b||!routeCurrent()||!owner())return;activeTab=b.dataset.acTab;approved=null;render();});
 function notice(msg){const n=document.getElementById('ac-notice');if(n)n.textContent=msg;}
 function stillHere(panel,identity){return routeCurrent()&&document.getElementById('ac-panel')===panel&&session.user?.role==='owner'&&session.user.id===identity;}
 function previewView(p){return '<div class="notice"><h3>Review proposed rate changes</h3>'+table(['Service','Current rate','New rate','Difference'],p.rows.map(r=>[esc(r.name),money(r.old_price),money(r.new_price),money(r.new_price-r.old_price)]))+localForm('price-apply','<label><input type="checkbox" name="confirm" value="1" required> I approve these exact new rates for future orders.</label>','Apply '+p.rows.length+' changes')+'<p>Changes apply atomically. If any service changed since review, nothing will be updated.</p></div>';}
 document.addEventListener('input',e=>{if(e.target.closest('form[data-ac="price-preview"]')){approved=null;const out=document.getElementById('ac-price-preview');if(out)out.replaceChildren();}});
 document.addEventListener('submit',async e=>{
   const f=e.target.closest('form[data-ac]');if(!f)return;e.preventDefault();
   const panel=f.closest('#ac-panel'),identity=session.user?.id;if(!panel||!stillHere(panel,identity))return;
   const button=f.querySelector('button[type=submit]');if(button.disabled)return;
   button.disabled=true;const op=f.dataset.ac,values=new FormData(f);
   try{
     if(op==='category')await api(PREFIX+op,{category:String(values.get('category')),display_name:String(values.get('display_name')).trim(),sort_order:safeNumber(values.get('sort_order'),0,9999),version:safeNumber(values.get('version'),1,Number.MAX_SAFE_INTEGER)});
     else if(op==='platform-category')await api(PREFIX+'platform_category',{id:safeNumber(values.get('id'),0,Number.MAX_SAFE_INTEGER),version:safeNumber(values.get('version'),0,Number.MAX_SAFE_INTEGER),display_name:String(values.get('display_name')).trim(),base_category:String(values.get('base_category')),platform:String(values.get('platform')),sort_order:safeNumber(values.get('sort_order'),0,9999)});
     else if(op==='order')await api(PREFIX+op,{id:safeNumber(values.get('id'),1,Number.MAX_SAFE_INTEGER),sort_order:safeNumber(values.get('sort_order'),0,9999),version:safeNumber(values.get('version'),0,Number.MAX_SAFE_INTEGER)});
     else if(op==='customer-set'||op==='customer-clear'){
       if(values.get('confirm')!=='1')throw Error('Approve the proposed rate first.');
       const set=op==='customer-set',version=set?f.querySelector('[name=service_id]').selectedOptions[0].dataset.acVersion:values.get('version');
       const payload={customer_id:safeNumber(values.get('customer_id'),1,Number.MAX_SAFE_INTEGER),service_id:safeNumber(values.get('service_id'),1,Number.MAX_SAFE_INTEGER),version:safeNumber(version,1,Number.MAX_SAFE_INTEGER),operation:set?'set':'clear'};
       if(set)payload.price=rate(String(values.get('price')));await api(PREFIX+'customer_rate',payload);
     }else if(op==='price-preview'){
       approved=null;const out=document.getElementById('ac-price-preview');out.replaceChildren();
       const items=Array.from(f.querySelectorAll('input[name=selected]:checked')).map(c=>({id:safeNumber(c.value,1,Number.MAX_SAFE_INTEGER),version:safeNumber(c.dataset.acVersion,1,Number.MAX_SAFE_INTEGER),price:rate(String(values.get('rate-'+c.value)))}));
       if(!items.length)throw Error('Select at least one changed service.');
       const p=await api(PREFIX+'price_preview',{items});
       if(stillHere(panel,identity)){approved={items,digest:p.digest,identity};out.innerHTML=previewView(p);notice('Preview ready. No saved rate has changed.');}return;
     }else if(op==='price-apply'){
       if(!approved||approved.identity!==identity||values.get('confirm')!=='1')throw Error('Prepare and approve a new preview first.');
       const snapshot=approved;approved=null;await api(PREFIX+'price_apply',{items:snapshot.items,digest:snapshot.digest});
     }else throw Error('Unknown catalog action.');
     if(stillHere(panel,identity)){await sync();if(stillHere(panel,identity))await render();if(routeCurrent())toast('Catalog saved.');}
   }catch(err){if(stillHere(panel,identity)){notice(err.message||'Unable to save catalog.');if(op==='price-apply'){approved=null;document.getElementById('ac-price-preview')?.replaceChildren();}}}
   finally{button.disabled=false;}
 });
})();

/* finance */
/* AIR ADMIN FINANCE — owner only. Field names are isolated from Air's generic form delegate. */
'use strict';
const airAdminFinance=(()=>{
 const sections=[['ledger','Transactions'],['payments','Payment reconciliation'],['orphans','Unmatched credits'],['audit','Audit log'],['adjustments','Demo adjustments']];
 const states=[['','All payment statuses'],['pending','Pending'],['approved','Approved'],['rejected','Rejected']];
 const kinds=[['','All ledger types'],['sandbox_credit','Sandbox credit'],['manual_credit','Manual credit'],['reservation','Reservation'],['release','Release'],['refund','Refund']];
 const reportLabels={ledger:'Transactions',payments:'Payment reconciliation',orphans:'Unmatched credits',audit:'Audit log',adjustments:'Demo adjustments'};
 const blank=()=>({account:0,actor:0,from:'',to:'',kind:'',state:'',reference:'',audit_action:'',section:'ledger',page:1,page_size:20});
 let filters=blank(),identity=null,version=0,attempt=null;
 function routeActive(){return window.AirRoute().split('/')[0]==='staff-finance-plus'&&owner();}
 function ensureIdentity(){if(identity!==session.user?.id){identity=session.user?.id;filters=blank();attempt=null;version++;}}
 function fmtState(v){return String(v||'—').replaceAll('_',' ').replace(/^./,x=>x.toUpperCase());}
 function reconBadge(v){const cls=v==='matched'?'good':v==='not_due'?'':'bad';return '<span class="badge '+cls+'">'+esc(fmtState(v))+'</span>';}
 function ids(v){return v==null?'—':'#'+esc(v);}
 function textOr(v){return v==null?'—':esc(v);}
 function controls(d){
  const f=d.scope;
  return '<form class="form af-filter-form" data-af-form="filters"><div class="af-filter-grid">'+
   field('Account ID (0 = all)','af-account','number','min="0" max="9007199254740991" step="1"',f.account||0)+
   field('Date from (UTC)','af-from','date','min="1970-01-01" max="2100-12-31"',f.from)+
   field('Date to (UTC)','af-to','date','min="1970-01-01" max="2100-12-31"',f.to)+
   select('Ledger type','af-kind',kinds,f.kind)+
   select('Payment status','af-state',states,f.state)+
   field('Transaction reference contains','af-reference','search','maxlength="80" placeholder="Deposit or ledger reference"',f.reference)+
   field('Audit actor ID (0 = all)','af-actor','number','min="0" max="9007199254740991" step="1"',f.actor||0)+
   field('Audit action contains','af-audit-action','search','maxlength="80"',f.audit_action)+select('Per page','af-page-size',[[20,'20'],[50,'50'],[100,'100']],f.page_size||20)+
   '</div><div class="row"><button type="submit" class="primary">Apply filters</button><button type="button" data-af-action="reset">Reset filters</button>'+link('staff-users','Find account IDs')+'</div><p class="muted af-note">Account/date filters scope transactions and payments; ledger type affects transactions and unmatched credits, payment status affects reconciliation, and audit actor/action only affect audit records. Dates use record creation time in UTC.</p></form>';
 }
 function metrics(d){
  const x=d.rollforward;
  const cards=[['Opening balance',money(x.opening),'Before selected start date'],['Credits',money(x.credits),'Positive posted amounts'],['Debits',money(x.debits),'Absolute negative posted amounts'],['Closing balance',money(x.closing),'Opening plus net period change']];
  return '<div class="af-metrics">'+cards.map(([name,val,note])=>'<section class="card af-metric-card"><span class="eyebrow">'+esc(name)+'</span><div class="metric">'+esc(val)+'</div><small>'+esc(note)+'</small></section>').join('')+'</div><small class="af-note">Rollforward uses the selected account and date period, including all ledger types. It is not a bank settlement, gateway report, or revenue statement.</small>';
 }
 function reconciliation(d){
  return card('Reconciliation summary',table(['Credit relation','Payments','Reference total'],(d.reconciliation.states||[]).map(r=>[reconBadge(r.reconciliation),esc(r.count),money(r.amount)]))+
   '<div class="notice"><b>'+esc(d.reconciliation.orphans.count)+' unmatched deposit credit(s)</b> · '+money(d.reconciliation.orphans.total)+' posted. An approved payment should have one matching credit; pending/rejected payments should have none. Corresponding ledger entries are checked regardless of when the payment was reviewed.</div>');
 }
 function recordsTable(d){
  if(d.section==='ledger')return table(['ID','Account','Type','Amount','Reference','Posted UTC'],d.rows.map(r=>[ids(r.id),ids(r.user_id),r.entry_class==='demo_adjustment'?'<span class="badge">Demo adjustment</span>':esc(fmtState(r.kind)),money(r.amount),esc(r.reference),esc(r.created_at)]));
  if(d.section==='payments')return table(['Payment ID','Account','Amount','Status','Credit entry','Reconciliation','Submitted UTC'],d.rows.map(r=>[ids(r.id),ids(r.user_id),money(r.amount),status(r.state),r.ledger_id==null?'—':ids(r.ledger_id)+' · '+money(r.ledger_amount),reconBadge(r.reconciliation),esc(r.created_at)]));
  if(d.section==='orphans')return table(['Ledger ID','Account','Type','Amount','Reference','Posted UTC'],d.rows.map(r=>[ids(r.id),ids(r.user_id),esc(fmtState(r.kind)),money(r.amount),esc(r.reference),esc(r.created_at)]));
  if(d.section==='audit')return table(['ID','Actor','Action','Entity','Record ID','Logged UTC'],d.rows.map(r=>[ids(r.id),ids(r.actor_id),esc(r.action),esc(r.entity),ids(r.entity_id),esc(r.created_at)]));
  return table(['Adjustment','Owner','Customer','Demo amount','Reason','Ledger ID','UTC'],d.rows.map(r=>[ids(r.id),ids(r.actor_id),ids(r.user_id),money(r.amount),esc(r.reason),ids(r.ledger_id),esc(r.created_at)]));
 }
 function methodSettings(d){
  return card('Payment-method display settings','<p>Show only labels you have independently configured and verified. These labels do not activate any payment gateway, change the payment reference review policy, or store account numbers or credentials.</p><div class="notice">'+(d.payment_enabled?'Existing payment-reference gate is enabled for this mode.':'Existing payment-reference gate is disabled. Display settings cannot enable it.')+'</div>'+
   '<form class="form" data-af-form="methods">'+d.methods.map(m=>'<label class="af-toggle-row"><input type="checkbox" name="'+esc(m.method)+'" value="1" '+(m.visible?'checked':'')+'> <span>'+esc(m.label)+'</span></label>').join('')+'<div><button type="submit" class="primary">Save display settings</button></div></form>');
 }
 function adjustment(d){
  if(d.mode!=='sandbox')return card('Demo adjustment','<div class="notice">Disabled outside the protected sandbox. There is no production balance adjustment, refund, withdrawal, or transfer action in this module.</div>');
  return card('Append a sandbox-only adjustment','<div class="notice"><b>Fictional credits only.</b> This appends a signed demo entry and immutable reason record. It does not edit previous ledger rows. Owner approval required; verified fictional customer accounts only. Max ₱1,000 per adjustment.</div>'+
   '<form class="form" data-af-form="demo">'+field('Customer account ID','af-demo-account','number','required min="1" max="9007199254740991" step="1"')+
   field('Signed demo amount (PHP)','af-demo-amount','number','required min="-1000" max="1000" step="0.01" placeholder="Example: -10.00 or 50.00"')+
   field('Reason (no credentials or financial account details)','af-demo-reason','text','required minlength="8" maxlength="300"')+
   '<label class="af-toggle-row"><input type="checkbox" name="approve" value="yes" required><span>I confirm this is a fictional sandbox adjustment, not actual money.</span></label><div class="row"><button type="submit" class="primary">Append demo adjustment</button><button type="button" data-af-action="clear-attempt" '+(attempt?'':'hidden')+'>Clear unresolved attempt</button></div><small>If a request times out, retry the exact same values. Check adjustment history before starting another operation.</small></form>');
 }
 function body(d){
  const page=Number(d.scope.page),pages=Math.max(1,Math.ceil(d.total/d.page_size));
  const tabs='<div class="af-tabs" role="group" aria-label="Finance report views">'+sections.map(([id,name])=>'<button type="button" data-af-section="'+id+'" aria-pressed="'+String(d.section===id)+'">'+esc(name)+'</button>').join('')+'</div>';
  return card('Report filters',controls(d))+metrics(d)+reconciliation(d)+
   card(reportLabels[d.section],tabs+'<div class="row between af-record-header"><p><b>'+esc(d.total)+'</b> matching records · page '+page+' of '+pages+'</p><button type="button" data-af-action="export">Export filtered CSV</button></div>'+recordsTable(d)+
   '<div class="row between af-pager"><button type="button" data-af-action="previous" '+(page<=1?'disabled':'')+'>Previous page</button><span>Up to '+esc(d.page_size)+' per page</span><button type="button" data-af-action="next" '+(page>=pages?'disabled':'')+'>Next page</button></div><small>Exports include at most 1,000 matching records and omit private payment-reference values and credentials. Narrow dates or accounts for bigger reports. Amounts are integer PHP cents.</small>')+
   '<div class="grid af-admin-settings">'+methodSettings(d)+adjustment(d)+'</div>';
 }
 async function page(){
  ensureIdentity();const d=await api('adm_finance_query',filters);
  return hero('Owner finance & audit','Finance & reconciliation','Monitor posted ledger amounts, payment reference review, and audited owner actions. No external payments are initiated.')+'<div id="air-admin-finance" aria-live="polite">'+body(d)+'</div>';
 }
 async function refresh(){
  const v=++version,i=identity;const d=await api('adm_finance_query',filters);
  const mount=document.getElementById('air-admin-finance');
  if(v!==version||i!==session.user?.id||!routeActive()||!mount)return;
  mount.innerHTML=body(d);
 }
 function filtersFrom(f){
  const x=new FormData(f),n=k=>Number(x.get(k)||0),s=k=>String(x.get(k)||'').trim();
  return {account:n('af-account'),actor:n('af-actor'),from:s('af-from'),to:s('af-to'),kind:s('af-kind'),state:s('af-state'),reference:s('af-reference'),audit_action:s('af-audit-action'),page:1,page_size:n('af-page-size')||20,section:filters.section};
 }
 function download(csv,section){const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download='air-finance-'+section+'.csv';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);}
 document.addEventListener('click',async e=>{
  const b=e.target.closest?.('[data-af-section],[data-af-action]');if(!b||!routeActive()||!b.closest('#air-admin-finance')||b.disabled)return;
  const action=b.dataset.afAction;if(!action&&!b.dataset.afSection)return;
  b.disabled=true;
  try{
   if(b.dataset.afSection){filters={...filters,section:b.dataset.afSection,page:1};await refresh();}
   else if(action==='reset'){filters={...blank(),section:filters.section};await refresh();}
   else if(action==='previous'){filters={...filters,page:Math.max(1,filters.page-1)};await refresh();}
   else if(action==='next'){filters={...filters,page:filters.page+1};await refresh();}
   else if(action==='export'){
    const snapshot={...filters};const d=await api('adm_finance_export',snapshot);
    if(routeActive()&&identity===session.user?.id){download(d.csv,snapshot.section);toast('Exported '+d.count+' matching records.');}
   }else if(action==='clear-attempt'&&confirm('Only clear this attempt after checking the adjustment history for any saved entry. Continue?')){
    attempt=null;b.hidden=true;toast('Unresolved attempt cleared after confirmation.');
   }
  }catch(err){toast(err.message);}finally{b.disabled=false;}
 });
 document.addEventListener('submit',async e=>{
  const f=e.target.closest?.('form[data-af-form]');if(!f||!routeActive()||!f.closest('#air-admin-finance'))return;
  e.preventDefault();const b=f.querySelector('button[type=submit]');if(!b||b.disabled)return;b.disabled=true;
  try{
   const a=f.dataset.afForm,x=Object.fromEntries(new FormData(f));
   if(a==='filters'){filters=filtersFrom(f);await refresh();}
   else if(a==='methods'){
    await api('adm_finance_methods_save',{manual_reference:x.manual_reference?1:0,bank_transfer:x.bank_transfer?1:0,mobile_wallet:x.mobile_wallet?1:0});await sync();await refresh();toast('Payment display labels saved.');
   }else if(a==='demo'){
    const account=Number(x['af-demo-account']),raw=String(x['af-demo-amount']||''),reason=String(x['af-demo-reason']||'').trim();
    if(!/^[-+]?\d+(?:\.\d{1,2})?$/.test(raw)||!Number.isSafeInteger(account)||account<1)throw Error('Enter a valid customer ID and signed PHP amount (max two decimals).');
    const amount=Math.round(Number(raw)*100);
    if(!Number.isInteger(amount)||amount===0||Math.abs(amount)>100000||x.approve!=='yes')throw Error('Confirm a nonzero fictional amount within ₱1,000.');
    const fingerprint=JSON.stringify({account,amount,reason});
    if(attempt&&attempt.fingerprint!==fingerprint)throw Error('An earlier adjustment is unresolved; check history before clearing or changing its values.');
    if(!confirm('Append a fictional '+money(amount)+' adjustment for customer #'+account+'? No actual money is involved.'))return;
    if(!attempt)attempt={fingerprint,nonce:key()};
    const clear=f.querySelector('[data-af-action="clear-attempt"]');if(clear)clear.hidden=false;
    const result=await api('adm_finance_demo_adjust',{account,amount,reason,nonce:attempt.nonce,approve:'yes'});
    attempt=null;filters={...blank(),account,section:'adjustments'};await sync();await refresh();
    toast(result.replayed?'Previous adjustment confirmed; no duplicate entry added.':'Fictional adjustment appended and recorded.');
   }
  }catch(err){toast(err.message);}finally{b.disabled=false;}
 });
 return {page};
})();
async function adminFinancePage(){return airAdminFinance.page();}

/* brand */
'use strict';
/* Air owner-managed public identity and audience-scoped announcements. No remote assets or outbound message delivery. */
const airBrandAudience=[['everyone','Everyone, including guests'],['members','All signed-in members'],['customers','Customers only'],['staff','Owners and operators only']];
const airBrandDate=(seconds)=>Number.isFinite(Number(seconds))&&seconds!==null?new Date(Number(seconds)*1000).toISOString().slice(0,16):'';
const airBrandDisplayDate=(seconds)=>seconds===null?'No expiry':airBrandDate(seconds).replace('T',' ')+' UTC';
const airBrandDefaultDate=()=>new Date().toISOString().slice(0,16);
let airBrandDraft=null;
let airBrandIdentity=null;
window.addEventListener('air:context',()=>{const id=owner()?session.user?.id:null;if(id!==airBrandIdentity){airBrandDraft=null;airBrandIdentity=id;}});
/* Use browser canvas to convert a selected local raster image; SVG, remote file URL and opaque DOM inputs are never used. */
async function airBrandPrepareRaster(file,kind){
 if(!file||!['image/png','image/jpeg','image/webp'].includes(file.type)||file.size>4*1024*1024)throw Error('Choose a PNG, JPEG or WebP image under 4 MB.');
 const bitmap=await createImageBitmap(file);
 try{
  if(bitmap.width<1||bitmap.height<1||bitmap.width>4096||bitmap.height>4096)throw Error('Use an image with dimensions up to 4096 × 4096.');
  const sizes=kind==='logo'?[[256,128],[192,96],[144,72],[108,54],[80,40],[64,32]]:[[64,64],[48,48],[36,36],[32,32],[24,24],[16,16]];
  const limit=kind==='logo'?8192:3072;
  for(const [w,h] of sizes){
   const scale=Math.min(w/bitmap.width,h/bitmap.height,1);
   const cw=kind==='favicon'?w:Math.max(1,Math.floor(bitmap.width*scale));
   const ch=kind==='favicon'?h:Math.max(1,Math.floor(bitmap.height*scale));
   const drawW=Math.max(1,Math.round(bitmap.width*scale)),drawH=Math.max(1,Math.round(bitmap.height*scale));
   const canvas=document.createElement('canvas');canvas.width=cw;canvas.height=ch;
   const ctx=canvas.getContext('2d',{alpha:true});if(!ctx)throw Error('Image preparation unavailable in this browser.');
   ctx.drawImage(bitmap,Math.floor((cw-drawW)/2),Math.floor((ch-drawH)/2),drawW,drawH);
   const data=canvas.toDataURL('image/png');
   if(airBrandSafeImage(data,kind)&&atob(data.split(',')[1]).length<=limit)return data;
  }
  throw Error('Graphic is too detailed for a small icon. Try a simpler flat-color logo.');
 }finally{bitmap.close();}
}
function airBrandAssetCard(branding,kind){
 const label=kind==='logo'?'Header logo':'Browser favicon',image=airBrandSafeImage(branding[kind],kind);
 return card(label,'<div class="adm-brand-preview">'+(image?'<img src="'+esc(image)+'" alt="Current '+esc(label)+'">':'<span>Default Air graphic</span>')+'</div><form class="form" data-brand-form="asset" data-kind="'+kind+'"><div><label for="adm-brand-file-'+kind+'">Choose local raster image</label><input type="file" id="adm-brand-file-'+kind+'" name="file" accept="image/png,image/jpeg,image/webp" required></div><small>'+(kind==='logo'?'Converted to compact PNG, up to 256 × 128 pixels and 8 KB.':'Converted to a square compact PNG, up to 64 pixels and 3 KB.')+' No remote URLs or SVG files.</small><button type="submit" class="primary">Save '+label.toLowerCase()+'</button></form><div class="row"><button type="button" data-brand-action="reset-asset" data-kind="'+kind+'"'+(image?'':' disabled')+'>Restore default</button></div>');
}
function airBrandDraftForm(s={}){
 const starts=s.starts_at!=null?airBrandDate(s.starts_at):airBrandDefaultDate(),expiry=airBrandDate(s.expires_at??null);
 return '<form class="form" data-brand-form="draft" data-id="'+esc(s.id||0)+'">'+field('Title','adm-brand-title','text','maxlength="80" required',s.title||'')+'<div><label for="adm-brand-body">Announcement message (up to 240 characters)</label><textarea id="adm-brand-body" maxlength="240" required>'+esc(s.body||'')+'</textarea></div>'+select('Audience','adm-brand-audience',airBrandAudience,s.audience||'members')+field('Starts at (UTC)','adm-brand-start','datetime-local','required',starts)+field('Expires at (UTC, optional)','adm-brand-expiry','datetime-local','',expiry)+'<small>Times use UTC. Saving a draft is private; publish explicitly when ready.</small><div class="row"><button type="submit" class="primary">Save draft</button>'+(s.id?'<button type="button" data-brand-action="new">New draft</button>':'')+'<button type="button" data-brand-action="preview-local">Preview text</button></div></form><div id="adm-brand-live-preview" aria-live="polite"></div>';
}
function airBrandBroadcastRows(rows){
 return rows.length?'<div class="adm-brand-broadcast-list">'+rows.map(r=>{
  const audience=Object.fromEntries(airBrandAudience)[r.audience]||r.audience;
  return '<article class="adm-brand-broadcast"><div class="row between"><strong>'+esc(r.title)+'</strong><span class="badge '+(r.visibility==='live'?'good':'')+'">'+esc(r.visibility)+'</span></div><p class="detail">'+esc(r.body)+'</p><small>'+esc(audience)+' · '+esc(airBrandDisplayDate(r.starts_at))+' → '+esc(airBrandDisplayDate(r.expires_at))+'</small><div class="row"><button type="button" data-brand-action="preview" data-id="'+r.id+'">Preview</button>'+(r.state==='draft'?'<button type="button" data-brand-action="edit" data-id="'+r.id+'">Edit draft</button><button type="button" class="primary" data-brand-action="publish" data-id="'+r.id+'">Publish / schedule</button>':'')+(r.state!=='archived'?'<button type="button" data-brand-action="archive" data-id="'+r.id+'">Archive</button>':'')+'</div><div id="adm-brand-preview-'+r.id+'" aria-live="polite"></div></article>';
 }).join('')+'</div>':empty('No announcements yet.');
}
async function adminBrandPage(){
 const identity=session.user?.id??null;if(identity!==airBrandIdentity){airBrandDraft=null;airBrandIdentity=identity;}
 const d=await api('adm_brand_get',admWindowsParams(['broadcasts'])),b=d.branding||{};
 // Draft edit state may only target a draft visible to the owner on the loaded page.
 const draft=d.broadcasts.find(r=>r.id===airBrandDraft&&r.state==='draft')||{};
 return hero('Owner customization','Brand & announcements','Manage public business identity, verified raster graphics, draft announcements and audience-based schedules.')+
 card('Business profile','<p>These fields are public to visitors. Leave blank to keep the original Air name and wording; only enter public business contact details.</p><form class="form" data-brand-form="profile">'+field('Display name','adm-brand-name','text','maxlength="60"',b.display_name||'')+field('Landing headline / tagline','adm-brand-tagline','text','maxlength="80"',b.tagline||'')+'<div><label for="adm-brand-description">Business description</label><textarea id="adm-brand-description" maxlength="240">'+esc(b.description||'')+'</textarea></div>'+field('Legal business name (optional)','adm-brand-legal','text','maxlength="120"',b.legal_name||'')+field('Public contact email (optional)','adm-brand-email','email','maxlength="254"',b.public_email||'')+'<button class="primary" type="submit">Save business profile</button></form>')+
 '<div class="grid">'+airBrandAssetCard(b,'logo')+airBrandAssetCard(b,'favicon')+'</div><br>'+
 card('Announcement editor',airBrandDraftForm(draft))+
 card('Announcement library','<p>Scheduled announcements activate automatically when their start time arrives; expiry and audience rules are checked server-side. Nothing is emailed or sent externally.</p>'+admWindowControls('broadcasts',d.windows.broadcasts)+airBrandBroadcastRows(d.broadcasts||[]));
}
const airBrandControlValue=id=>document.getElementById(id)?.value||'';
function airBrandSeconds(value,optional=false){if(!value&&optional)return null;const n=Date.parse(value+':00Z')/1000;if(!Number.isInteger(n))throw Error('Choose a valid UTC date and time.');return n;}
function airBrandDraftPayload(id=0){return {id,title:airBrandControlValue('adm-brand-title'),body:airBrandControlValue('adm-brand-body'),audience:airBrandControlValue('adm-brand-audience'),starts_at:airBrandSeconds(airBrandControlValue('adm-brand-start')),expires_at:airBrandSeconds(airBrandControlValue('adm-brand-expiry'),true)};}
function airBrandPreviewMarkup(r){return '<div class="notice adm-brand-notice"><span class="badge">Preview only</span><h3>'+esc(r.title||'Untitled announcement')+'</h3><p>'+esc(r.body||'Message is empty.')+'</p><small>'+esc(Object.fromEntries(airBrandAudience)[r.audience]||'Unknown audience')+' · '+esc(airBrandDisplayDate(r.starts_at))+'</small></div>';}
function airBrandCurrent(){return owner()&&route().split('/')[0]==='staff-brand-plus';}
async function airBrandMutation(action,p){const result=await api(action,p);await sync();if(airBrandCurrent())await render();toast(result.message||'Saved.');return result;}
document.addEventListener('submit',async e=>{
 const f=e.target.closest('form[data-brand-form]');if(!f)return;e.preventDefault();
 if(!airBrandCurrent())return;
 const b=f.querySelector('button[type=submit]');if(!b||b.disabled)return;
 b.disabled=true;airBusyButton(b,true);
 try{
  const kind=f.dataset.brandForm;
  if(kind==='profile')await airBrandMutation('adm_brand_save',{display_name:airBrandControlValue('adm-brand-name'),tagline:airBrandControlValue('adm-brand-tagline'),description:airBrandControlValue('adm-brand-description'),legal_name:airBrandControlValue('adm-brand-legal'),public_email:airBrandControlValue('adm-brand-email')});
  else if(kind==='asset'){
   const asset=f.dataset.kind,file=f.querySelector('input[type=file]').files[0],image=await airBrandPrepareRaster(file,asset);
   if(!airBrandCurrent())return;
   await airBrandMutation('adm_brand_asset',{kind:asset,image});
  }else if(kind==='draft'){const p=airBrandDraftPayload(Number(f.dataset.id)||0);airBrandDraft=null;await airBrandMutation('adm_brand_draft',p);}
 }catch(err){toast(err.message);}finally{b.disabled=false;airBusyButton(b,false);}
});
document.addEventListener('click',async e=>{
 const b=e.target.closest('[data-brand-action]');if(!b||!airBrandCurrent()||b.disabled)return;
 const a=b.dataset.brandAction,id=Number(b.dataset.id);
 try{
  if(a==='new'){airBrandDraft=null;await render();return;}
  if(a==='preview-local'){const out=$('#adm-brand-live-preview');if(out)out.innerHTML=airBrandPreviewMarkup(airBrandDraftPayload());return;}
  if(a==='edit'){airBrandDraft=id;await render();$('#adm-brand-title')?.focus();return;}
  if(a==='preview'){const v=await api('adm_brand_preview',{id});if(!airBrandCurrent())return;const out=$('#adm-brand-preview-'+id);if(out)out.innerHTML=airBrandPreviewMarkup(v.broadcast);return;}
  if(a==='publish'&&!confirm('Publish this announcement to its configured audience at its scheduled time? No email or external messages will be sent.'))return;
  if(a==='archive'&&!confirm('Archive this announcement? It will no longer be visible to its audience.'))return;
  if(a==='reset-asset'&&!confirm('Restore the default Air graphic?'))return;
  b.disabled=true;airBusyButton(b,true);
  if(a==='publish'||a==='archive'){airBrandDraft=null;await airBrandMutation(a==='publish'?'adm_brand_publish':'adm_brand_archive',{id});}
  if(a==='reset-asset')await airBrandMutation('adm_brand_asset',{kind:b.dataset.kind,image:''});
 }catch(err){toast(err.message);}finally{b.disabled=false;airBusyButton(b,false);}
});

/* rewards */
function adminRewardsPage(){
 if(session.mode!=='sandbox')return Promise.resolve(hero('Owner promotion controls','Promotions & referrals','Promotional credits are disabled outside the fictional sandbox.'));
 return api('adm_rewards_list',admWindowsParams(['coupons','referrals'])).then(d=>hero('Owner promotion controls','Promotions & referrals','Sample credits only. No real rewards, transfers or external payouts.')+
 card('Create a promotional code','<form data-v8-reward="adm_rewards_create">'+field('Code','code','text','required minlength="5" maxlength="24" pattern="[A-Za-z0-9-]+"')+field('Sample credit (PHP)','amount','number','required min="1" max="1000" step=".01"')+field('Redemption limit','usage_limit','number','required min="1" max="1000" step="1"','10')+field('Expires at end of UTC day','expires_at','date','required')+'<button class="primary" type="submit">Create draft code</button></form>')+
 card('Promotional code register',admWindowControls('coupons',d.windows.coupons)+table(['Code','Credit','Used / limit','Expires (UTC)','Status','Action'],d.coupons.map(c=>[esc(c.code),money(c.amount),esc(c.redeemed+' / '+c.usage_limit),esc(c.expires_at),status(c.enabled?'available':'paused'),'<form data-v8-reward="adm_rewards_toggle" data-id="'+esc(c.id)+'" data-enabled="'+(c.enabled?0:1)+'"><button type="submit">'+(c.enabled?'Pause':'Enable')+'</button></form>'])))+
 card('Referral review',admWindowControls('referrals',d.windows.referrals)+table(['Referrer','New customer','Completed work','State','Review'],d.referrals.map(r=>[esc(r.referrer_name),esc(r.customer_name),r.completed?'Yes':'No',status(r.state),r.state==='pending'?'<form data-v8-reward="adm_rewards_decide" data-id="'+esc(r.id)+'"><label>Decision<select name="state"><option value="rejected">Reject</option>'+(r.completed?'<option value="approved">Approve sample reward</option>':'')+'</select></label><label>Credit (PHP)<input type="number" name="reward" min="0" max="1000" step=".01" value="0" required></label><label>Reason<input name="note" minlength="3" maxlength="240" required></label><button type="submit">Save review</button></form>':money(r.reward)+'<br>'+esc(r.decision_note)]))));
}
document.addEventListener('submit',async e=>{
 const f=e.target.closest('form[data-v8-reward]');if(!f)return;e.preventDefault();
 const b=f.querySelector('button[type=submit]'),who=session.user?.id;if(b.disabled)return;b.disabled=true;airBusyButton(b,true);
 const obj=Object.fromEntries(new FormData(f));const a=f.dataset.v8Reward;
 if(a==='adm_rewards_create'){obj.amount=Math.round(Number(obj.amount)*100);obj.usage_limit=Number(obj.usage_limit);}
 if(a==='adm_rewards_toggle'){obj.id=Number(f.dataset.id);obj.enabled=Number(f.dataset.enabled);}
 if(a==='adm_rewards_decide'){obj.id=Number(f.dataset.id);obj.reward=Math.round(Number(obj.reward)*100);}
 try{await api(a,obj);if(session.user?.id===who){await sync();await render();toast('Saved sample promotion.');}}catch(x){toast(x.message);}finally{b.disabled=false;airBusyButton(b,false);}
});

/* Owner-only integration directory and fictional exercise. No external transport, endpoint entry, or credentials. */
let airExercise={page:1,limit:20,identity:null,nonce:null,signature:null,busy:false,journalPage:1,eventJob:null,eventPage:1};
function exerciseState(){const uid=session.user?.id??null;if(uid!==airExercise.identity)airExercise={page:1,limit:20,identity:uid,nonce:null,signature:null,busy:false,journalPage:1,eventJob:null,eventPage:1};return airExercise;}
window.addEventListener('air:context',()=>{if(!owner()||session.user?.id!==airExercise.identity)airExercise={page:1,limit:20,identity:null,nonce:null,signature:null,busy:false,journalPage:1,eventJob:null,eventPage:1};});
function exerciseCred(n){return Number(n).toLocaleString('en-US')+' sample credits';}
function exercisePaginator(d,key){const pages=Math.max(1,Math.ceil(d.total/d.limit));return '<div class="air-record-pager"><span>'+esc(d.total)+' fictional records · Page '+esc(d.page)+' / '+pages+'</span><div class="row"><button type="button" data-exercise-page="'+key+'" data-value="'+(d.page-1)+'" '+(d.page<=1?'disabled':'')+'>Previous</button><button type="button" data-exercise-page="'+key+'" data-value="'+(d.page+1)+'" '+(d.page>=pages?'disabled':'')+'>Next</button></div></div>';}
function exerciseAction(id,state){return '<button type="button" data-exercise-transition="'+esc(id)+'" data-state="'+esc(state)+'">'+esc(state==='working'?'Start':state==='fulfilled'?'Mark fulfilled':state==='failed'?'Mark failed':'Cancel sample')+'</button>';}
function exerciseJobTable(d){return table(['Job','Fictional service','Units','Snapshot','Sample charge','Status','Actions'],d.jobs.map(x=>['#'+esc(x.id),esc(x.service),esc(x.units),esc(x.revision),esc(exerciseCred(x.charge)),status(x.state),'<div class="row"><button type="button" data-exercise-events="'+esc(x.id)+'">Events</button>'+(x.state==='queued'?exerciseAction(x.id,'working')+exerciseAction(x.id,'canceled'):x.state==='working'?exerciseAction(x.id,'fulfilled')+exerciseAction(x.id,'failed')+exerciseAction(x.id,'canceled'):'')+'</div>']));}
function ownerObserverCard(d){
 const c=d?.catalog, p=d?.pilot;
 if(!c)return card('Hourly provider observation','<div class="notice" role="status"><b>Snapshot unavailable</b><p>Private observer data is not available to this protected workspace. Customer dispatch remains disabled. No provider request was made.</p></div>');
 const fresh=d.state==='fresh',delta=c.latest_nonempty_delta;
 const freshness=fresh?'Fresh snapshot':'Stale snapshot — use last-known evidence only';
 const stats='<div class="row between"><strong>Read-only provider catalog</strong><span class="badge '+(fresh?'good':'')+'">'+freshness+'</span></div>'+
 '<p>Last successful check: '+esc(c.last_success_utc)+' · Last attempt: '+esc(c.last_checked_utc)+'<br>Age: '+esc(Math.floor(c.age_seconds/60))+' min · Consecutive failed reads: '+esc(c.consecutive_failures)+'</p>'+
 '<div class="air-owner-metrics"><div class="notice"><small>Observed services</small><b>'+esc(c.service_count)+'</b></div><div class="notice"><small>Default basis classified</small><b>'+esc(c.standard_basis_classified)+'</b></div><div class="notice"><small>Unverified rate basis</small><b>'+esc(c.nonstandard_basis_unverified)+'</b></div></div>'+
 '<p>Observed provider-side balance: USD '+esc(c.observed_balance_usd)+' (dummy account, not the customer wallet). Classified rates are not independently price-verified.</p>'+
 (delta?'<p><b>'+(delta.baseline_created?'Initial baseline':'Latest nonempty catalog change')+'</b><br>'+esc(delta.observed_at_utc)+' · Added '+esc(delta.added)+' · Removed '+esc(delta.removed)+' · Changed '+esc(delta.changed)+'</p>':'<p>No validated change summary available.</p>')+
 (p?'<p><b>Saved pilot:</b> '+esc(p.provider_reported_status)+' · Remaining '+esc(p.remaining??'Unknown')+' · Observed '+esc(p.observed_at_utc)+'. Provider completion is not independent delivery or final settlement verification.</p>':'')+
 '<p class="detail">Reads stored evidence only. This is not an audit history or proof the scheduler is still installed. No customer imports, pricing changes, or automated orders.</p>';
 return card('Hourly provider observation',stats);
}
let airOwnerReview={identity:null,query:'',basis:'all',review:'all',change:'all',page:1,limit:20,busy:false};
function ownerReviewState(){
 const id=session.user?.id??null;
 if(airOwnerReview.identity!==id)airOwnerReview={identity:id,query:'',basis:'all',review:'all',change:'all',page:1,limit:20,busy:false};
 return airOwnerReview;
}
window.addEventListener('air:context',()=>{if(!owner()||session.user?.id!==airOwnerReview.identity)airOwnerReview={identity:null,query:'',basis:'all',review:'all',change:'all',page:1,limit:20,busy:false};});
function ownerReviewParams(){const a=ownerReviewState();return {query:a.query,basis:a.basis,review:a.review,change:a.change,page:a.page,limit:a.limit};}
function ownerReviewStateLabel(v){return ({unreviewed:'Not reviewed',reviewed:'Metadata reviewed',hold:'On hold',changed_since_review:'Changed since review'})[v]||'Unknown';}
function ownerReviewFlag(v){return v===true?'Reported yes':v===false?'Reported no':'Not reported';}
function ownerReviewRow(r,canEdit){
 const basis=r.rate_basis_units===1000?'USD per 1,000 (classified)':'Rate basis unverified';
 const controls=canEdit?'<div class="air-review-actions"><button type="button" data-owner-review-mark="reviewed" data-id="'+esc(r.service_id)+'" data-fingerprint="'+esc(r.fingerprint)+'" data-revision="'+esc(r.review_revision??'')+'" '+(r.review_state==='reviewed'?'disabled':'')+'>Mark reviewed</button><button type="button" data-owner-review-mark="hold" data-id="'+esc(r.service_id)+'" data-fingerprint="'+esc(r.fingerprint)+'" data-revision="'+esc(r.review_revision??'')+'" '+(r.review_state==='hold'?'disabled':'')+'>Hold</button></div>':'<small>Review editing is paused until the next successful refresh.</small>';
 return '<article class="air-review-item"><div class="air-review-head"><div><p class="detail">#'+esc(r.service_id)+' · '+esc(r.category)+'</p><h3>'+esc(r.name)+'</h3></div><span class="badge">'+esc(ownerReviewStateLabel(r.review_state))+'</span></div>'+
 '<div class="air-review-facts"><div><small>Reported rate</small><strong>USD '+esc(r.reported_rate_usd)+'</strong><small>'+esc(basis)+'</small></div><div><small>Limits</small><strong>'+esc(r.min)+' – '+esc(r.max)+'</strong><small>'+esc(r.type)+'</small></div></div>'+
 '<p class="detail">Refill: '+esc(ownerReviewFlag(r.refill))+' · Cancel: '+esc(ownerReviewFlag(r.cancel))+(r.latest_change?' · Latest change: '+esc(r.latest_change):'')+(r.reviewed_at_utc?' · Reviewed '+esc(r.reviewed_at_utc):'')+'</p>'+controls+'</article>';
}
function ownerReviewPanel(d){
 if(!d)return card('Private catalog review','<p class="notice" role="status">Review queue is unavailable. Existing application tools remain available.</p>');
 const s=ownerReviewState(),fresh=d.snapshot_freshness==='fresh',c=d.review_counts||{};
 const counts='<div class="air-owner-metrics air-review-counts">'+[['unreviewed','Not reviewed',c.unreviewed],['reviewed','Metadata reviewed',c.reviewed],['hold','On hold',c.hold],['changed_since_review','Changed since review',c.changed_since_review]].map(([key,label,n])=>'<button type="button" class="notice air-review-quick" data-owner-review-quick="'+key+'" aria-pressed="'+(s.review===key)+'"><small>'+esc(label)+'</small><b>'+esc(n??0)+'</b></button>').join('')+'</div>';
 const filters='<form data-owner-review-filter class="form air-review-filters">'+field('Search private catalog','review-query','search','maxlength="120" placeholder="ID, name, category or type"',s.query)+
 select('Rate basis','review-basis',[['all','All'],['classified','Default classified'],['unverified','Unverified']],s.basis)+
 select('Review status','review-status',[['all','All'],['unreviewed','Not reviewed'],['reviewed','Metadata reviewed'],['hold','On hold'],['changed_since_review','Changed since review']],s.review)+
 select('Catalog changes','review-change',[['all','All'],['latest','Latest added/changed']],s.change)+
 '<div class="air-review-actions"><button class="primary" type="submit">Apply filters</button><button type="button" data-owner-review-reset>Reset</button><button type="button" data-owner-review-refresh>Refresh saved data</button></div></form>';
 const pager='<div class="air-record-pager"><span>'+esc(d.total)+' matching · Page '+esc(d.page)+' of '+esc(d.pages)+'</span><div class="row"><button type="button" data-owner-review-page="'+esc(d.page-1)+'" '+(d.page<=1?'disabled':'')+'>Previous</button><button type="button" data-owner-review-page="'+esc(d.page+1)+'" '+(d.page>=d.pages?'disabled':'')+'>Next</button></div></div>';
 return card('Private catalog review','<div class="air-owner-review"><p>Review metadata and flag concerns without publishing, importing, approving purchases or setting customer prices. Records are bound to the observed service: a changed row returns for review.</p>'+
 (!fresh?'<div class="notice" role="status"><b>Stale data.</b> You can inspect the last good snapshot; review editing is paused.</div>':'')+
 counts+'<div class="row air-review-actions"><button type="button" data-owner-review-quick="unverified">Unverified basis</button><button type="button" data-owner-review-quick="latest">Latest changes</button></div>'+filters+'<div id="owner-review-results" tabindex="-1">'+pager+(d.rows.length?d.rows.map(r=>ownerReviewRow(r,fresh)).join(''):'<p class="empty">No matching records. Try another filter.</p>')+pager+'</div></div>');
}
function airSampleAmount(v,places,max){
 if(typeof v!=='string'||!/^(0|[1-9][0-9]{0,6})(\.[0-9]+)?$/.test(v))throw Error('Use a positive decimal or zero.');
 const [w,frac='']=v.split('.');if(frac.length>places)throw Error('Too many decimal places.');
 const value=BigInt(w)*10n**BigInt(places)+BigInt(frac.padEnd(places,'0')||'0');if(value>max)throw Error('Sample input is outside the allowed range.');return value;
}
function airSamplePricing({cost,fx,fee,price}){
 const usd=airSampleAmount(cost,4,100000000n), rate=airSampleAmount(fx,4,10000000n), fees=airSampleAmount(fee,2,10000000n),sale=airSampleAmount(price,2,10000000n);
 if(rate===0n)throw Error('Enter a nonzero sample exchange rate.');
 // Cost USD x PHP/USD in cents, rounded upward to a cent, then sample fixed fees.
 const costC=(usd*rate+999999n)/1000000n+fees,profit=sale-costC;
 const pct=sale>0n?(profit*10000n/sale):null;
 const fmt=(n)=>{const a=n<0n?-n:n;return (n<0n?'-':'')+(a/100n).toString()+'.'+(a%100n).toString().padStart(2,'0');};
 return {breakEven:fmt(costC),profit:fmt(profit),margin:pct===null?'Not applicable':fmt(pct)+'%'};
}
function ownerSamplePricingCard(){
 return card('Fictional pricing sandbox','<p>Use sample cost, a manually chosen test exchange rate and sample fees to check the arithmetic. This calculator is not connected to the provider catalog or a live exchange rate. Nothing is saved or applied to customer prices.</p>'+
 '<form class="form air-review-filters" data-owner-sample-pricing>'+field('Fictional USD cost','cost','text','inputmode="decimal" required','1.0000')+field('Sample PHP per USD','fx','text','inputmode="decimal" required','58.0000')+field('Fictional fees (PHP)','fee','text','inputmode="decimal" required','5.00')+field('Fictional selling price (PHP)','price','text','inputmode="decimal" required','80.00')+'<div><button type="submit" class="primary">Calculate sample</button></div><div class="notice" data-owner-sample-result role="status">Break-even and sample margin will appear here.</div></form>');
}
function ownerLaunchCard(){
 return card('Launch readiness','<p>Review current protected staging consistency before any customer launch. This check reads aggregate local records only; it never places an order, changes a balance, or enables a service.</p><div class="row"><button type="button" class="primary" data-owner-launch-check>Run staging checks</button>'+link('staff-catalog-plus','Manual catalog')+link('staff-finance-plus','Finance review')+'</div><div id="air-launch-results" role="status" aria-live="polite"><p class="detail">Production readiness is not verified. Run checks when needed.</p></div>');
}
function ownerLaunchResult(d,plans){
 if(!d||!Array.isArray(d.checks)||!Array.isArray(d.manual_gates))return '<p class="notice" role="status">Staging readiness unavailable. No changes made.</p>';
 const c=d.sample_counts||{};
 const checks='<div class="air-launch-checks">'+d.checks.map(x=>'<div class="air-launch-check"><strong>'+esc(x.label)+'</strong><span class="badge '+(x.state==='pass'?'good':'')+'">'+(x.state==='pass'?'Pass':'Review')+'</span><p>'+esc(x.finding)+'</p></div>').join('')+'</div>';
 const manual='<h3>Required before a real launch</h3><div class="air-launch-checks">'+d.manual_gates.map(x=>'<div class="air-launch-check"><strong>'+esc(x.label)+'</strong><span class="badge">Not verified</span><p>'+esc(x.detail)+'</p></div>').join('')+'</div>';
 const sample=Array.isArray(plans?.plans)?'<h3>Fictional manual service plans</h3><p>Original creative deliverables only. These are not imported provider services, approved prices or live mappings.</p><div class="air-launch-checks">'+plans.plans.map(x=>'<div class="air-launch-check"><strong>'+esc(x.offer)+'</strong><span class="badge">Sample</span><p>'+esc(x.scope)+'</p><p>'+esc(x.delivery)+'</p><p>Unit: '+esc(x.unit_label)+' · Sample '+money(x.sample_php_cents)+'</p></div>').join('')+'</div>':'';
 return '<div class="notice"><b>'+esc(d.passed)+' / '+esc(d.total)+' protected staging checks passed</b><p>Checked '+esc(d.checked_at_utc)+' UTC. Production launch is not verified, regardless of this result.</p></div>'+
 '<div class="air-owner-metrics"><div class="notice"><small>Local sample listings</small><b>'+esc(c.enabled_local_services??0)+'</b></div><div class="notice"><small>Sample orders</small><b>'+esc(c.sample_orders??0)+'</b></div><div class="notice"><small>Sample payment references</small><b>'+esc(c.sample_deposits??0)+'</b></div></div>'+
 checks+manual+sample+'<p class="detail">This is an on-demand, read-only check. No production release, actual price or customer provider mapping can be activated here.</p>';
}
function ownerQuickReviewLinks(){
 return card('Owner shortcuts','<div class="air-owner-shortcuts">'+link('staff-ops-plus','Operations desk')+link('staff-catalog-plus','Catalog & pricing')+link('staff-finance-plus','Finance review')+link('staff-audit','Audit log')+'</div>');
}
async function integrationsPage(){
 if(!owner())throw Error('Owner access required');
 const [renderer,ari,smm,observer,reviewQueue]=await Promise.all([api('render_admin'),api('ari_ai_status'),api('smm_status').catch(()=>null),api('owner_observer_summary').catch(()=>null),session.mode==='sandbox'?api('owner_review_page',ownerReviewParams()).catch(()=>null):Promise.resolve(null)]);
 const connected=card('Approved creative connector','<div class="row between"><strong>Creatomate · original artwork</strong><span class="badge '+(renderer.ready?'good':'')+'">'+(renderer.ready?'Configured on private host':'Not configured')+'</span></div><p>Private host configuration contains the supported template, approved genuine Design service and daily cap. No key is displayed or stored from this page. Nothing is contacted simply by opening this area.</p>'+link('staff-rendering','Connector details','button')+'<p class="detail">For an independently verified genuine service, use its official contract. Keep any real API credential in private host configuration. No arbitrary endpoint or live purchase switch is present here.</p>');
 const ariCard=card('Ari AI guidance','<div class="row between"><strong>Groq · selected help topics only</strong><span class="badge '+(ari.ready?'good':'')+'">'+(ari.ready?'Configured on private host':'Not configured')+'</span></div><p>Model: '+esc(ari.model)+'</p><p>Only fixed help topics or anonymous public delivery statistics are sent when a signed-in customer chooses AI guidance. Private chat, orders, accounts and payments remain local.</p><p>Usage caps: '+esc(ari.limits.per_user_minute)+' per minute / '+esc(ari.limits.per_user_day)+' per day per account; '+esc(ari.limits.global_minute)+' per minute / '+esc(ari.limits.global_day)+' per day total. Status is configuration-only, not a live connection test.</p><small>Key and enablement are managed privately on the approved host. No secrets can be entered or viewed here.</small>');
 const smmJobs=Array.isArray(smm?.jobs)?smm.jobs:[];
 const smmRows=smmJobs.length?table(['Request','Provider','Status','Remote ID','Updated'],smmJobs.map(j=>['#'+esc(j.request_id),esc(j.provider_key),esc(j.status),esc(j.provider_order_id??'—'),esc(j.updated_at)])):'<p class="detail">No provider dispatch jobs recorded.</p>';
 const smmCard=card('Provider adapter','<div class="row between"><strong>SMM World · review only</strong><span class="badge">'+(smm?'Disabled (offline)':'Status unavailable')+'</span></div><p>This review release cannot contact the provider, dispatch orders or use real funds. No key can be entered or viewed here.</p>'+(smm?smmRows:'<p class="notice" role="status">Provider status could not be loaded. Other integrations remain available.</p>'));
 const intro=hero('Owner integration settings','Integrations','Manage supported connection readiness and rehearse integrations without contacting a provider.');
 if(session.mode!=='sandbox')return intro+connected+ariCard+smmCard+card('Offline exercise','<div class="notice">Fictional workflow is disabled outside the protected sandbox.</div>');
 const state=exerciseState(),[catalog,jobs,journal,recon]=await Promise.all([api('exercise_catalog'),api('exercise_jobs',{page:state.page,limit:state.limit}),api('exercise_journal',{page:state.journalPage,limit:state.limit}),api('exercise_reconcile')]);
 const events=state.eventJob?await api('exercise_events',{id:state.eventJob,page:state.eventPage,limit:state.limit}):null;
 return intro+ownerQuickReviewLinks()+ownerLaunchCard()+'<div id="owner-observer-card">'+ownerObserverCard(observer)+'</div><div id="owner-review-panel">'+ownerReviewPanel(reviewQueue)+'</div>'+ownerSamplePricingCard()+connected+ariCard+smmCard+card('Fictional integration exercise','<div class="notice"><b>Offline only.</b> Fixed sample original creative services, no external API, customer orders, funds, or actual fulfillment. Sample credits cannot be transferred or spent anywhere.</div><div class="grid three"><div class="notice"><small>Snapshot revision</small><b>'+esc(catalog.revision)+'</b></div><div class="notice"><small>Separate sample balance</small><b>'+esc(exerciseCred(catalog.balance))+'</b></div><div class="notice"><small>Reconciliation</small><b>'+esc(recon.consistent?'Consistent':'Review discrepancy')+'</b></div></div>'+table(['Fixed fictional service','Rate'],catalog.services.map(x=>[esc(x.title),esc(exerciseCred(x.rate))]))+'<div class="row"><button type="button" data-exercise-sync>Advance fictional catalog snapshot</button>'+link('staff-providers','Earlier offline catalog lab')+'</div>')+
 card('Create fictional exercise job','<form data-exercise="submit">'+select('Fictional creative service','exercise-service',catalog.services.map(x=>[x.service,x.title+' · '+exerciseCred(x.rate)]))+field('Units (1–5)','exercise-units','number','required min="1" max="5" step="1"','1')+'<input type="hidden" name="revision" value="'+esc(catalog.revision)+'"><p>This is a local sample job; review the displayed sample rate and no external order is sent.</p><button class="primary" type="submit">Record fictional job</button></form>')+
 card('Exercise jobs',exerciseJobTable(jobs)+exercisePaginator(jobs,'page'))+
 (events?card('Events for sample job #'+state.eventJob,table(['Event','State','Recorded UTC'],events.events.map(x=>[esc(x.id),status(x.state),esc(x.created_at)]))+exercisePaginator(events,'eventPage')):'')+
 card('Separate sample-credit journal',table(['Entry','Sample job','Kind','Signed sample credits','Recorded UTC'],journal.entries.map(x=>[esc(x.id),esc(x.job_id??'—'),esc(x.kind),esc(x.amount),esc(x.created_at)]))+exercisePaginator(journal,'journalPage'))+
 card('Reconciliation detail',table(['Opening','Charged','Refunded','Balance','Expected charge','Expected refund','Job events'],[[esc(recon.opening),esc(recon.charged),esc(recon.refunded),esc(recon.balance),esc(recon.expected_charged),esc(recon.expected_refunded),esc(recon.jobs)]]));
}
async function exerciseMutation(action,p,b){
 const st=exerciseState(),uid=st.identity;if(st.busy||!owner()||session.mode!=='sandbox')return;st.busy=true;if(b)b.disabled=true;try{const r=await api(action,p);if(action==='exercise_submit'&&st===airExercise){st.nonce=null;st.signature=null;st.page=1;st.journalPage=1;}if(session.user?.id===uid&&route().split('/')[0]==='staff-integrations'){await render();toast(r.changed===false?'No change needed.':'Offline exercise saved.');}}catch(e){if(session.user?.id===uid)toast(e.message);}finally{st.busy=false;if(b)b.disabled=false;}
}
document.addEventListener('submit',e=>{const f=e.target.closest('form[data-exercise]');if(!f)return;e.preventDefault();const st=exerciseState(),v=Object.fromEntries(new FormData(f));if(st.busy)return;
 const p={service:String(v['exercise-service']),units:Number(v['exercise-units']),revision:Number(v.revision)};const sig=JSON.stringify(p);if(st.signature!==sig){st.signature=sig;st.nonce=key();}p.key=st.nonce;exerciseMutation('exercise_submit',p,f.querySelector('button[type=submit]'));
});
document.addEventListener('click',e=>{const b=e.target.closest('[data-exercise-sync],[data-exercise-transition],[data-exercise-page],[data-exercise-events]');if(!b||b.disabled||!owner()||route().split('/')[0]!=='staff-integrations')return;const st=exerciseState();if(b.hasAttribute('data-exercise-sync'))exerciseMutation('exercise_sync',{},b);else if(b.hasAttribute('data-exercise-transition'))exerciseMutation('exercise_transition',{id:Number(b.dataset.exerciseTransition),state:b.dataset.state},b);else if(b.hasAttribute('data-exercise-events')){st.eventJob=Number(b.dataset.exerciseEvents);st.eventPage=1;render();}else if(['page','journalPage','eventPage'].includes(b.dataset.exercisePage)){st[b.dataset.exercisePage]=Math.max(1,Number(b.dataset.value));render();}});

function ownerReviewActive(){return owner()&&session.mode==='sandbox'&&route().split('/')[0]==='staff-integrations';}
async function ownerReviewRerender(refreshSummary=false){
 const a=ownerReviewState(),panel=document.getElementById('owner-review-panel');
 if(!panel||!ownerReviewActive())return;
 const run=(a.sequence??0)+1;a.sequence=run;panel.setAttribute('aria-busy','true');
 try{
   const [d,summary]=await Promise.all([api('owner_review_page',ownerReviewParams(),{background:true}),refreshSummary?api('owner_observer_summary',{}, {background:true}).catch(()=>null):Promise.resolve(undefined)]);
   if(!ownerReviewActive()||a!==airOwnerReview||a.sequence!==run||!panel.isConnected)return;
   panel.innerHTML=ownerReviewPanel(d);
   if(summary!==undefined){const c=document.getElementById('owner-observer-card');if(c)c.innerHTML=ownerObserverCard(summary);}
   document.getElementById('owner-review-results')?.focus();
 }catch(err){if(ownerReviewActive()&&a===airOwnerReview&&a.sequence===run)toast(err.message);}
 finally{if(a===airOwnerReview&&a.sequence===run)panel.removeAttribute('aria-busy');}
}
document.addEventListener('submit',async e=>{
 const f=e.target.closest('form[data-owner-review-filter],form[data-owner-sample-pricing]');if(!f)return;e.preventDefault();if(!ownerReviewActive())return;
 const a=ownerReviewState(),v=Object.fromEntries(new FormData(f));
 if(f.matches('[data-owner-sample-pricing]')){const out=f.querySelector('[data-owner-sample-result]');try{const r=airSamplePricing(v);out.textContent='Sample break-even PHP '+r.breakEven+' · Sample profit PHP '+r.profit+' · Sample margin '+r.margin;}catch(err){out.textContent=err.message;}return;}
 if(a.busy)return;a.query=String(v['review-query']||'').slice(0,120);a.basis=String(v['review-basis']);a.review=String(v['review-status']);a.change=String(v['review-change']);a.page=1;await ownerReviewRerender();
});
document.addEventListener('click',async e=>{
 const b=e.target.closest('[data-owner-review-mark],[data-owner-review-page],[data-owner-review-reset],[data-owner-review-refresh],[data-owner-review-quick]');
 if(!b||b.disabled||!ownerReviewActive())return;const a=ownerReviewState();if(a.busy)return;
 if(b.hasAttribute('data-owner-review-quick')){const k=b.dataset.ownerReviewQuick;
   Object.assign(a,{query:'',basis:'all',review:'all',change:'all',page:1});
   if(k==='unverified')a.basis='unverified';else if(k==='latest')a.change='latest';else if(['unreviewed','reviewed','hold','changed_since_review'].includes(k))a.review=k;else return;
   await ownerReviewRerender();return;
 }
 if(b.hasAttribute('data-owner-review-page')){a.page=Math.max(1,Number(b.dataset.ownerReviewPage));await ownerReviewRerender();return;}
 if(b.hasAttribute('data-owner-review-reset')){Object.assign(a,{query:'',basis:'all',review:'all',change:'all',page:1});await ownerReviewRerender();return;}
 if(b.hasAttribute('data-owner-review-refresh')){await ownerReviewRerender(true);return;}
 const who=a.identity;a.busy=true;b.disabled=true;
 try{await api('owner_review_mark',{service_id:Number(b.dataset.id),fingerprint:b.dataset.fingerprint,review_revision:b.dataset.revision||null,decision:b.dataset.ownerReviewMark});if(ownerReviewActive()&&session.user?.id===who){await ownerReviewRerender();toast('Private metadata review saved. Nothing published.');}}
 catch(err){if(ownerReviewActive()&&session.user?.id===who)toast(err.message);}finally{a.busy=false;b.disabled=false;}
});

document.addEventListener('click',async e=>{
 const b=e.target.closest('[data-owner-launch-check]');if(!b||b.disabled||!ownerReviewActive())return;
 const target=document.getElementById('air-launch-results'),who=session.user?.id;if(!target)return;
 b.disabled=true;target.setAttribute('aria-busy','true');target.innerHTML='<p class="detail">Checking protected staging records…</p>';
 try{const [d,p]=await Promise.all([api('owner_launch_readiness',{}, {background:true}),api('owner_launch_sample_plans',{}, {background:true}).catch(()=>null)]);
 if(ownerReviewActive()&&session.user?.id===who&&target.isConnected)target.innerHTML=ownerLaunchResult(d,p);}
 catch(err){if(ownerReviewActive()&&session.user?.id===who&&target.isConnected)target.innerHTML='<p class="notice">'+esc(err.message)+'</p>';}
 finally{b.disabled=false;target.removeAttribute('aria-busy');}
});
