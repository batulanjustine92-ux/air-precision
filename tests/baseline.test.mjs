import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const html=readFileSync(new URL('../web/index.html',import.meta.url),'utf8');
test('standalone document and scripts are present',()=>{
 assert.match(html, /<!doctype html>/i);
 const scripts=[...html.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/gi)];
 assert.ok(scripts.length);
 for(const [i,s] of scripts.entries()) new vm.Script(s[1],{filename:'inline-'+i+'.js'});
});
test('core demo surfaces exist',()=>{
 for(const id of ['historyFilter','historyQuery','catalogQuery','skyWalletTrigger','accountModule','routeWallet','adminModule','studioAnalytics','batchDialog','orderReceipt']) assert.match(html,new RegExp('id=["\']'+id+'["\']'),id);
});
test('no live external fetch, payment or provider transport',()=>{
 const js=[...html.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/gi)].map(x=>x[1]).join('\n');
 assert.doesNotMatch(js,/\b(?:fetch\s*\(|XMLHttpRequest\s*\(|WebSocket\s*\(|sendBeacon\s*\()/);
});
test('precision baseline is retained',()=>{
 assert.match(html,/--air-control-h:52px/);
 assert.match(html,/--air-control-h:48px/);
 assert.match(html,/par-orders-tools/);
});
