const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const base=fs.readFileSync('web/index.html','utf8');
const routeText=base.match(/const routePaths=(\{[^}]+\});/)[1];
const routes=vm.runInNewContext('('+routeText+')');
const valid=new Set(Object.values(routes).map(x=>'#'+x));
test('every lab navigation points at a real Air route',()=>{
  const lab=fs.readFileSync('backend/lab/lab.js','utf8');
  const links=[...lab.matchAll(/(?:\.href|location\.hash)\s*=\s*'(#\/[^']+)'/g)].map(m=>m[1]);
  assert.ok(links.length>=7);
  for(const link of links)assert.ok(valid.has(link),'Unknown route '+link);
  assert.equal(routes.admin,'/staff');assert.equal(routes.order,'/new-order');assert.equal(routes.wallet,'/addfunds');assert.equal(routes.support,'/tickets');
});
test('old direct links normalize before route initialization',()=>{
  const php=fs.readFileSync('backend/lab/index.php','utf8');
  const script=php.match(/<script id="air-lab-route-aliases">([\s\S]*?)<\/script>/)[1];
  for(const [old,correct] of Object.entries({'#/admin':'#/staff','#/order':'#/new-order','#/wallet':'#/addfunds','#/support':'#/tickets','#/bulk':'#/massorder'})){
    const location={hash:old};const handlers={};
    vm.runInNewContext(script,{location,history:{state:null,replaceState(_,__,value){location.hash=value;}},window:{addEventListener(k,fn){handlers[k]=fn;}}});
    assert.equal(location.hash,correct);
    location.hash=old;handlers.hashchange();assert.equal(location.hash,correct);
    assert.ok(valid.has(correct));
  }
});
