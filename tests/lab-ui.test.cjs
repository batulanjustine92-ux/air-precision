const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const origin='https://air-staging.suavetaps.xyz';
test('lab bridge saves and reloads sample state without replacing public preview',async()=>{
  const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),args:['--no-sandbox']});
  try{
    let prefs={theme:'system',currency:'PHP',locale:'en'},tickets=[];
    const data=()=>({csrf:'fixture-only',preferences:prefs,tickets,mode:'synthetic-only'});
    const page=await browser.newPage({viewport:{width:390,height:844}});
    await page.route('**/*',async route=>{
      const req=route.request(),url=new URL(req.url());
      if(url.origin!==origin)return route.abort();
      if(url.pathname==='/air-lab/'&&req.method()==='GET'){
        const base=fs.readFileSync('web/index.html','utf8');
        return route.fulfill({contentType:'text/html',body:base.replace('</body>','<script src="/air-lab/lab.js" defer></script></body>')});
      }
      if(url.pathname==='/air-lab/lab.js')return route.fulfill({contentType:'text/javascript',body:fs.readFileSync('backend/lab/lab.js','utf8')});
      if(url.pathname==='/air-lab/api.php'){
        if(req.method()==='POST'){
          assert.equal(req.headers()['x-air-csrf'],'fixture-only');
          const item=req.postDataJSON();
          if(item.action==='preferences')prefs={theme:item.theme,currency:item.currency,locale:item.locale};
          else if(item.action==='create')tickets.push({id:1,topic:item.topic,status:'open',timeline:[{event_type:'created'}]});
          else if(item.action==='reply')tickets[0].timeline.push({event_type:'sample-reply'});
          else if(item.action==='close'){tickets[0].status='closed';tickets[0].timeline.push({event_type:'closed'});}
        }
        return route.fulfill({contentType:'application/json',body:JSON.stringify(data())});
      }
      return route.abort();
    });
    await page.goto(origin+'/air-lab/#/account');
    const account=page.locator('[data-air-server-panel="account"]');
    await account.getByText('Connected to staging database.').waitFor({timeout:12000});
    await account.getByLabel('Theme').selectOption('dark');await account.getByLabel('Currency').selectOption('USD');
    await account.getByRole('button',{name:'Save to server'}).click();
    await account.getByText('Connected to staging database.').waitFor();
    assert.equal(prefs.currency,'USD');
    await page.reload();
    await account.getByText('Connected to staging database.').waitFor();
    assert.equal(await account.getByLabel('Currency').inputValue(),'USD');
    await page.evaluate(()=>location.hash='#/tickets');
    const support=page.locator('[data-air-server-panel="tickets"]');
    await support.getByText('Connected to staging database.').waitFor();
    await support.getByRole('button',{name:'Create sample ticket'}).click();
    await support.getByText('#1 · Creative review').waitFor();
    await support.getByRole('button',{name:'Add sample reply'}).click();
    await support.getByText('Sample response added').waitFor();
    await support.getByRole('button',{name:'Close ticket'}).click();
    await support.getByText('Ticket closed').waitFor();
    await page.reload(); await support.getByText('Ticket closed').waitFor();
    assert.equal(tickets[0].status,'closed');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  }finally{await browser.close();}
});
