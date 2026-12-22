'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
class Element {
  constructor(tag){this.tagName=tag;this.children=[];this.dataset={};this.listeners={};this.value='';this._text='';}
  set textContent(v){this._text=String(v);this.children=[];}
  get textContent(){return this._text+this.children.map(e=>e.textContent).join('');}
  append(...nodes){for(const n of nodes){n.parent=this;this.children.push(n);}}
  replaceChildren(...nodes){this.children=[];this.append(...nodes);}
  remove(){this.parent.children=this.parent.children.filter(n=>n!==this);}
  get firstElementChild(){return this.children[0];}
  setAttribute(k,v){this[k]=v;} focus(){}
  addEventListener(k,v){(this.listeners[k]||=[]).push(v);}
  fire(k,e={}){for(const f of this.listeners[k]||[])f({target:this,preventDefault(){},...e});}
  closest(s){return s==='[data-topic]'&&this.dataset.topic?this:null;}
  find(pred){if(pred(this))return this;for(const n of this.children){const found=n.find(pred);if(found)return found;}return null;}
}
(async()=>{
 const document=new Element('document');document.body=new Element('body');document.createElement=tag=>new Element(tag);document.visibilityState='visible';document.querySelector=()=>null;
 const window=new Element('window'),location={hash:''};let timers=new Map(),next=0,calls=[],drafts=[];
 let c={identity:1,balance:85000,requests:[],tickets:[],deposits:[],paused:false,services:[{id:1},{id:2},{id:3},{id:4,enabled:0}],insights:{as_of:new Date().toISOString(),window_days:30,min_samples:3,services:[{id:1,name:'Design review',median_minutes:120,completed_count:4},{id:2,name:'Caption writing',median_minutes:30,completed_count:5},{id:3,name:'Sparse sample',median_minutes:1,completed_count:1},{id:4,name:'Disabled service',median_minutes:1,completed_count:9},{id:5,name:'Hidden service',median_minutes:1,completed_count:9}]},faq:[{intent:'guide',question:'What is the revision policy?',keyword:'revision policy',answer:'Review the delivered draft before accepting.'}]};
 window.AirContext=()=>c;window.AirRefreshInsights=({signal})=>{calls.push(signal);return new Promise(()=>{});};window.AirDraftSupport=(body,id)=>drafts.push({body,id});
 vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/concierge.js'),'utf8'),{window,document,location,Intl,Date,AbortController,setInterval:f=>{timers.set(++next,f);return next;},clearInterval:id=>timers.delete(id)});
 const find=pred=>document.body.find(pred),launch=find(e=>e.className==='concierge-launch'),close=find(e=>e['aria-label']==='Close Air Concierge'),input=find(e=>e.id==='concierge-message'),form=find(e=>e.className==='concierge-composer'),messages=find(e=>e.id==='concierge-messages');
 const send=text=>{input.value=text;form.fire('submit');return messages.children.at(-1).textContent;};
 launch.fire('click');assert.equal(timers.size,1);
 const fast=send('Which creative service is fastest?');assert.ok(fast.indexOf('Caption writing · 30 min median · 5 completed')<fast.indexOf('Design review · 2 hr median · 4 completed'));assert.match(fast,/Data as of/);assert.match(fast,/not a promised turnaround/);assert.doesNotMatch(fast,/Sparse sample|Disabled service|Hidden service/);
 assert.equal(calls.length,0);assert.match(send('What is the revision policy?'),/Review the delivered draft before accepting/);assert.match(send('My wallet balance'),/₱850\.00/);
 c.insights={...c.insights,services:[c.insights.services[2]]};assert.match(send('Recommend fast services'),/isn’t enough measured delivery history/);
 c.insights={...c.insights,as_of:new Date(Date.now()-900000).toISOString()};assert.match(send('fast services'),/out of date/);
 c.paused=true;assert.match(send('turnaround'),/currently paused/);c.paused=false;
 for(const tick of timers.values())tick();await Promise.resolve();assert.equal(calls.length,1);document.visibilityState='hidden';document.fire('visibilitychange');assert.ok(calls[0].aborted);for(const tick of timers.values())tick();await Promise.resolve();assert.equal(calls.length,1);
 document.visibilityState='visible';document.fire('visibilitychange');await Promise.resolve();assert.equal(calls.length,2);close.fire('click');assert.ok(calls[1].aborted);assert.equal(timers.size,0);
 launch.fire('click');await Promise.resolve();assert.equal(calls.length,3);c.identity=null;window.fire('air:context');assert.equal(timers.size,0);assert.ok(calls[2].aborted);assert.doesNotMatch(messages.textContent,/₱850/);
 launch.fire('click');assert.match(send('Track request #1'),/Sign in before checking/);assert.equal(drafts.length,0);close.fire('click');
 console.log('Concierge intelligence: ranking, freshness, FAQ, no automatic send, visibility, abort, identity reset passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
