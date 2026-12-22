import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class LedgerTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.db.executescript((root/'backend/schema.sql').read_text())
        for cls,table in [('CreativeRequests','creative_requests'),('SampleLedger','sample_ledger')]:
            content=(root/'backend'/f'{cls}.php').read_text()
            schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS '+table+r' .*?)"\);',content,re.S)[1]
            self.db.executescript(schema);self.db.executescript(schema)
        self.db.execute("INSERT INTO account_preferences VALUES(1001,'system','PHP','en')")
        self.db.execute("INSERT INTO account_preferences VALUES(1002,'system','PHP','en')")
        self.db.execute("INSERT INTO creative_requests(account_id,request_key,service_code,units,unit_cents,quote_cents,status) VALUES(1001,'r','creative-review',2,14900,29800,'requested')")
    def tearDown(self): self.db.close()
    def event(self,account,key,kind,amount,request=None):
        self.db.execute('INSERT INTO sample_ledger(account_id,event_key,kind,amount_cents,request_id) VALUES(?,?,?,?,?)',(account,key,kind,amount,request))
    def balance(self,account):
        return self.db.execute('SELECT COALESCE(SUM(amount_cents),0) FROM sample_ledger WHERE account_id=?',(account,)).fetchone()[0]
    def test_sign_constraints(self):
        for key,kind,amount,req in [('a','credit',-1,None),('b','reserve',1,1),('c','release',-1,1),('d','reserve',-1,None),('e','opening',100,1)]:
            with self.subTest(kind=kind,amount=amount),self.assertRaises(sqlite3.IntegrityError): self.event(1001,key,kind,amount,req)
    def test_idempotency_constraint(self):
        self.event(1001,'opening','opening',125000)
        with self.assertRaises(sqlite3.IntegrityError): self.event(1001,'opening','opening',125000)
    def test_integer_ledger_reconciliation(self):
        self.event(1001,'opening','opening',125000)
        self.event(1002,'opening','opening',125000)
        self.event(1001,'credit-a','credit',25000)
        self.event(1001,'reserve-1','reserve',-29800,1)
        self.assertEqual(self.balance(1001),120200)
        self.event(1001,'release-1','release',29800,1)
        self.assertEqual(self.balance(1001),150000)
        self.assertEqual(self.balance(1002),125000)
    def test_no_external_transport(self):
        s=(root/'backend/SampleLedger.php').read_text().lower()
        for banned in ('curl_exec','http://','https://','mail('): self.assertNotIn(banned,s)
if __name__=='__main__': unittest.main()
