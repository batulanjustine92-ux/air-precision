import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class BatchSupportTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.db.executescript((root/'backend/schema.sql').read_text())
        requests=(root/'backend/CreativeRequests.php').read_text()
        self.requests=requests
        store=(root/'backend/Store.php').read_text();self.store=store
        for table in ['creative_requests','creative_batches']:
            self.db.executescript(re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS '+table+r' .*?)"\);',requests,re.S)[1])
        self.db.executescript(re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS ticket_request_links .*?)"\);',store,re.S)[1])
        self.db.execute("INSERT INTO account_preferences VALUES (1001,'system','PHP','en')")
        self.db.execute("INSERT INTO account_preferences VALUES (1002,'system','PHP','en')")
    def tearDown(self):self.db.close()
    def test_batch_key_unique_per_account(self):
        self.db.execute("INSERT INTO creative_batches(account_id,batch_key,signature,request_ids) VALUES(1001,'a','signature','[1,2]')")
        with self.assertRaises(sqlite3.IntegrityError):self.db.execute("INSERT INTO creative_batches(account_id,batch_key,signature,request_ids) VALUES(1001,'a','different','[3]')")
        self.db.execute("INSERT INTO creative_batches(account_id,batch_key,signature,request_ids) VALUES(1002,'a','signature','[4]')")
    def test_link_foreign_keys(self):
        rid=self.db.execute("INSERT INTO creative_requests(account_id,request_key,service_code,units,unit_cents,quote_cents,status) VALUES(1001,'a','creative-review',2,14900,29800,'requested')").lastrowid
        tid=self.db.execute("INSERT INTO support_tickets(account_id,topic,status) VALUES(1001,'creative-review','open')").lastrowid
        self.db.execute('INSERT INTO ticket_request_links VALUES(?,?)',(tid,rid))
        with self.assertRaises(sqlite3.IntegrityError):self.db.execute('INSERT INTO ticket_request_links VALUES(?,?)',(tid,999))
        self.assertIn('SELECT id FROM creative_requests WHERE id=? AND account_id=?',self.store)
    def test_atomic_batch_contract(self):
        for term in ['createWithinTransaction','beginTransaction','rollBack','hash_equals','ksort($normalized)','Duplicate or invalid sample service']:self.assertIn(term,self.requests)
        self.assertIn('expected_unit_cents',self.requests)
if __name__=='__main__':unittest.main()
