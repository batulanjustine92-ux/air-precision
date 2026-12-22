(() => {
  'use strict';
  const endpoint='/air-lab/api.php';
  const topics={'creative-review':'Creative review','invoice-question':'Invoice question','account-help':'Account help'};
  const events={'created':'Ticket opened','sample-reply':'Sample response added','closed':'Ticket closed'};
  let state=null, loading=false, failure='', mutation=false; 
  const panels=()=>[...document.querySelectorAll('[data-air-server-panel]')];
  function errorText(error){return error?.message||'Staging server unavailable.';}
  async function request(action){
    const headers={'Accept':'application/json'};
    const init={credentials:'same-origin',cache:'no-store',headers};
    if(action){Object.assign(init,{method:'POST',body:JSON.stringify(action)});headers['Content-Type']='application/json';headers['X-Air-CSRF']=state?.csrf||'';}
    const r=await fetch(endpoint,init);
    let data; try{data=await r.json();}catch{throw Error('Server returned an unexpected response.');}
    if(!r.ok||data.mode!=='synthetic-only')throw Error(data.error||'Staging request failed.');
    state=data;failure='';
  }
  async function refresh(action){
    if(loading||mutation)return;
    if(action){mutation=true;}else{loading=true;}
    renderAll();
    try{await request(action);}catch(e){failure=errorText(e);}
    loading=false;mutation=false;renderAll();
  }
  function node(tag,text,cls){const e=document.createElement(tag);if(text!=null)e.textContent=text;if(cls)e.className=cls;return e;}
  function button(text,click,cls='secondary'){const b=node('button',text,cls);b.type='button';b.disabled=loading||mutation;b.onclick=click;return b;}
  function select(label,values,value){
    const wrapper=node('label',label),s=node('select',null,'control');
    for(const [key,name] of Object.entries(values)){const o=node('option',name);o.value=key;s.append(o);}
    s.value=value;wrapper.append(s);return [wrapper,s];
  }
  function render(panel){
    const mode=panel.dataset.airServerPanel;
    panel.replaceChildren();
    const heading=node('div',null,'account-card-head');
    heading.append(node('h3',mode==='account'?'Server-backed preferences':'Server-backed sample tickets'),node('span','Staging test','account-badge'));
    panel.append(heading,node('p','Synthetic records only. This private test is separate from the public offline demo.'));
    const status=node('p',loading?'Loading…':mutation?'Saving…':failure||(!state?'Not connected yet.':'Connected to staging database.'),'account-status');
    status.setAttribute('role','status');panel.append(status);
    if(!state){panel.append(button('Connect to staging',()=>refresh()));return;}
    if(mode==='account'){
      const f=node('form');
      const [theme,ts]=select('Theme',{system:'System',light:'Porcelain',dark:'Midnight'},state.preferences.theme);
      const [currency,cs]=select('Currency',{PHP:'PHP',USD:'USD',EUR:'EUR',JPY:'JPY',TWD:'TWD'},state.preferences.currency);
      const [locale,ls]=select('Language',{en:'English',fil:'Filipino'},state.preferences.locale);
      f.append(theme,currency,locale,button('Save to server',()=>refresh({action:'preferences',theme:ts.value,currency:cs.value,locale:ls.value}),'primary'));
      f.onsubmit=e=>e.preventDefault();
      panel.append(f,button('Reload saved preferences',()=>refresh()));
    }else{
      const [label,topic]=select('Sample topic',topics,'creative-review');
      panel.append(label,button('Create sample ticket',()=>refresh({action:'create',topic:topic.value}),'primary'));
      if(!state.tickets.length)panel.append(node('p','No server-backed tickets yet.'));
      for(const ticket of state.tickets){
        const card=node('article',null,'account-card');
        card.append(node('h3','#'+ticket.id+' · '+(topics[ticket.topic]||'Sample ticket')),node('p',ticket.status==='open'?'Open':'Closed'));
        const list=node('ul');
        for(const item of ticket.timeline)list.append(node('li',events[item.event_type]||'Ticket event'));
        card.append(list);
        if(ticket.status==='open'){
          card.append(button('Add sample reply',()=>refresh({action:'reply',id:Number(ticket.id)})),button('Close ticket',()=>refresh({action:'close',id:Number(ticket.id)})));
        }
        panel.append(card);
      }
    }
  }
  function renderAll(){panels().forEach(render);}
  function mount(){
    const a=document.querySelector('#accountModule');
    const s=document.querySelector('[data-screen="support"]');
    for(const [target,mode] of [[a,'account'],[s,'tickets']]){
      if(!target||target.hidden||target.querySelector('[data-air-server-panel]'))continue;
      const card=node('section',null,'account-card panel');
      card.dataset.airServerPanel=mode;card.setAttribute('aria-label','Server-backed staging test');
      card.style.marginBlock='16px';card.style.padding='16px';
      if(mode==='account'){
        const header=target.querySelector('.account-hero');
        header?header.after(card):target.prepend(card);
      } else {
        const header=target.querySelector('.rt-intro');header?header.after(card):target.prepend(card);
      }
      render(card);
    }
    if(panels().some(p=>!p.closest('[hidden]'))&&!state&&!loading&&!failure)refresh();
  }
  let scheduled=false;
  const observer=new MutationObserver(()=>{if(scheduled)return;scheduled=true;queueMicrotask(()=>{scheduled=false;mount();});});
  observer.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['hidden']});
  window.addEventListener('hashchange',mount);mount();
})();
