const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
const host='https://air-staging.suavetaps.xyz';
test('legacy staff URL, guest/identity gate and operator buttons traverse canonical routes', async()=>{
  const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),args:['--no-sandbox']});
  try {
    let identity={name:'demo-alpha'},staff=null,requests=[{id:7,service_code:'creative-review',units:2,quote_cents:29800,status:'requested'}],tickets=[{id:8,topic:'account-help',status:'open',timeline:[{event_type:'created'}]}],events=[];
    const catalog={'creative-review':{label:'Creative review',description:'Sample human creative feedback',unit_cents:14900}};
    const wallet={balance_cents:125000,entries:[{id:1,kind:'opening',amount_cents:125000,request_id:null,created_at:'2026-12-22'}],request_budget:{}};
    const snapshot=()=>({account:{id:1,name:'demo-alpha'},requests,tickets,wallet,report:{total:1,reviewed:requests[0].status==='reviewed'?1:0,cancelled:0,requested:requests[0].status==='requested'?1:0,active_quote_cents:29800},operator_events:events});
    const base=fs.readFileSync('web/index.html','utf8');
    const entry=fs.readFileSync('backend/lab/index.php','utf8');
    const aliases=entry.match(/<script id="air-lab-route-aliases">[\s\S]*?<\/script>/)[0];
    const css=entry.match(/<style id="air-private-lab-style">[\s\S]*?<\/style>/)[0];
    const body=base.replace('</head>',css+aliases+'</head>').replace('</body>','<script src="/air-lab/lab.js?v=test" defer></script></body>');
    const page=await browser.newPage({viewport:{width:390,height:844}});
    await page.route('**/*',async route=>{
      const req=route.request(),url=new URL(req.url());
      if(url.origin!==host)return route.abort();
      if(url.pathname==='/air-lab/'&&req.method()==='GET')return route.fulfill({contentType:'text/html',body});
      if(url.pathname==='/air-lab/lab.js')return route.fulfill({contentType:'text/javascript',body:fs.readFileSync('backend/lab/lab.js','utf8')});
      if(url.pathname==='/air-lab/api.php'){
        staff=null;
        if(req.method()==='POST'){
          assert.equal(req.headers()['x-air-csrf'],'test-token');
          const a=req.postDataJSON();
          if(a.action==='identity-logout')identity=null;
          if(a.action.startsWith('staff-')){
            assert.equal(identity,null);
            staff={accounts:[{id:1,username:'demo-alpha'}],selected:null};
            if(a.action==='staff-inspect')staff.selected=snapshot();
            if(a.action==='staff-act'){
              assert.equal(a.identity,1);
              if(a.operation==='request-review')requests[0].status='reviewed';
              if(a.operation==='ticket-reply')tickets[0].timeline.push({event_type:'sample-reply'});
              if(a.operation==='ticket-close')tickets[0].status='closed';
              events.push({id:events.length+1,action:a.operation,record_id:a.record,created_at:'2026-12-22'});
              staff.selected=snapshot();
            }
          }
        }
        return route.fulfill({contentType:'application/json',body:JSON.stringify({mode:'synthetic-only',csrf:'test-token',identity,staff,catalog,wallet,preferences:{theme:'system',currency:'PHP',locale:'en'},tickets:[],creative_requests:[],creative_report:{total:0}})});
      }
      return route.abort();
    });
    await page.goto(host+'/air-lab/#/admin');
    const staffPanel=page.locator('[data-air-server-panel="staff"]');
    await staffPanel.getByText('This named demo account cannot open other workspaces.').waitFor({timeout:12000});
    assert.ok(page.url().endsWith('#/staff'));
    await staffPanel.getByRole('link',{name:'Return to Account to sign out'}).click();
    const account=page.locator('[data-air-server-panel="account"]');
    await account.getByRole('button',{name:'Sign out to guest workspace'}).click();
    await account.getByRole('link',{name:'Open staff console'}).click();
    await staffPanel.getByRole('button',{name:'Load sample accounts'}).click();
    await staffPanel.getByRole('button',{name:'Open selected workspace'}).click();
    await staffPanel.getByText('#7 · Creative review').waitFor();
    await staffPanel.getByRole('button',{name:'Mark reviewed'}).click();
    await staffPanel.getByText('₱298.00 estimate · reviewed').waitFor();
    await staffPanel.getByRole('button',{name:'Add sample reply'}).click();
    await staffPanel.getByText('ticket-reply · #8 · 2026-12-22 UTC').waitFor();
    await staffPanel.getByRole('button',{name:'Close sample ticket'}).click();
    await staffPanel.getByText('ticket-close · #8 · 2026-12-22 UTC').waitFor();
    assert.equal(requests[0].status,'reviewed');assert.equal(tickets[0].status,'closed');
    await page.locator('#skyWalletTrigger').click();
    await page.locator('[data-air-server-panel="wallet"]').getByText('Sample receipts').waitFor();
    assert.ok(page.url().endsWith('#/addfunds'));
  }finally{await browser.close();}
});
