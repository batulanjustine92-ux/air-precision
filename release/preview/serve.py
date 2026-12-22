"""Local-only visual fixture. Never included in release packages."""
import json, http.server, pathlib
from urllib.parse import urlsplit
ROOT=pathlib.Path(__file__).resolve().parents[1]/'public'
USER={'id':1,'email':'operator@example.test','name':'Demo operator','role':'owner','theme':'light'}
SERVICES=[{'id':1,'name':'Caption writing','category':'Content','description':'One original caption with a clear call to action.','price':15000,'version':1,'enabled':1},{'id':2,'name':'Creative review','category':'Strategy','description':'Human review of one draft campaign with actionable notes.','price':25000,'version':1,'enabled':1},{'id':3,'name':'Social graphic concept','category':'Design','description':'One original visual concept and creative direction.','price':35000,'version':1,'enabled':1}]
REQ=[{'id':1,'user_id':1,'service_name':'Caption writing','total':15000,'state':'delivered','units':1,'unit_price':15000,'brief':'Draft a friendly seasonal announcement for a fictional studio.','created_at':'2026-12-22 08:10'}]
TICK=[{'id':1,'user_id':1,'subject':'Review delivery details','state':'open','request_id':1,'created_at':'2026-12-22 08:20'}]
DEP=[{'id':1,'user_id':1,'payment_ref':'DEMO-12345','amount':50000,'state':'pending','created_at':'2026-12-22 08:11'}]
D={'balance':125000,'requests':REQ,'services':SERVICES,'tickets':TICK,'deposits':DEP,'ledger':[{'kind':'sandbox_credit','amount':140000,'reference':'deposit:0','created_at':'2026-12-22 08:00'},{'kind':'reservation','amount':-15000,'reference':'request:1','created_at':'2026-12-22 08:10'}],'announcements':[{'id':1,'body':'Fictional visual preview · All data is sample-only.','created_at':'2026-12-22'}]}
class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self,*a,**kw):super().__init__(*a,directory=str(ROOT),**kw)
    def do_POST(self):
        n=int(self.headers.get('Content-Length',0));p=json.loads(self.rfile.read(n));a=p.get('action');r={}
        if a=='session':r={'csrf':'visual-fixture','user':USER,'mode':'sandbox','manual_payment':True,'payment_instructions':'Fictional references only. Do not send money.','policy_url':'','privacy_url':''}
        elif a=='dashboard':r=D
        elif a=='request':r={'request':REQ[0],'events':[{'kind':'submitted','body':'Request received','created_at':'2026-12-22'},{'kind':'delivered','body':'Sample delivery text for review.','created_at':'2026-12-22'}]}
        elif a=='ticket':r={'ticket':TICK[0],'messages':[{'role':'customer','body':'Can I review the draft?','created_at':'2026-12-22'},{'role':'operator','body':'Yes, the draft is ready.','created_at':'2026-12-22'}]}
        elif a=='staff':r={'services':SERVICES,'requests':REQ,'tickets':TICK,'deposits':DEP,'users':[{'id':1,'name':'Demo owner','role':'owner','active':1},{'id':2,'name':'Demo customer','role':'customer','active':1}],'audit':[{'actor_id':1,'action':'submit','entity':'request','entity_id':1,'created_at':'2026-12-22'}]}
        else:r={'ok':True,'id':1,'message':'Visual fixture only; no record written.'}
        payload=json.dumps(r).encode();self.send_response(200);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(payload)));self.end_headers();self.wfile.write(payload)
if __name__=='__main__':http.server.ThreadingHTTPServer(('127.0.0.1',4173),Handler).serve_forever()
