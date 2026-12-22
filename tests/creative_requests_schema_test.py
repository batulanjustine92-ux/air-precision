import re, sqlite3, unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class CreativeRequestTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.db.executescript((root/'backend/schema.sql').read_text())
        source=(root/'backend/CreativeRequests.php').read_text()
        schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS creative_requests .*?)"\);',source,re.S)[1]
        self.db.executescript(schema)
        self.db.executescript(schema) # Migrating existing lab twice must be harmless.
        self.db.execute("INSERT INTO account_preferences VALUES(1001,'system','PHP','en')")
        self.db.execute("INSERT INTO account_preferences VALUES(1002,'system','PHP','en')")
    def tearDown(self): self.db.close()
    def create(self,key='a',service='creative-review',units=3,unit=14900,quote=44700):
        return self.db.execute("INSERT INTO creative_requests(account_id,request_key,service_code,units,unit_cents,quote_cents,status) VALUES(1001,?,?,?,?,?,'requested')",(key,service,units,unit,quote)).lastrowid
    def test_quote_constraint(self):
        self.create()
        with self.assertRaises(sqlite3.IntegrityError): self.create('b',quote=1)
        with self.assertRaises(sqlite3.IntegrityError): self.create('c',units=11,quote=11*14900)
        with self.assertRaises(sqlite3.IntegrityError): self.create('d',service='unlisted')
    def test_request_key_unique_per_account(self):
        self.create()
        with self.assertRaises(sqlite3.IntegrityError): self.create()
    def test_isolated_report(self):
        i=self.create()
        self.create('b',service='caption-review',units=1,unit=9900,quote=9900)
        self.assertEqual(self.db.execute("UPDATE creative_requests SET status='cancelled' WHERE id=? AND account_id=? AND status='requested'",(i,1002)).rowcount,0)
        self.assertEqual(self.db.execute("UPDATE creative_requests SET status='cancelled' WHERE id=? AND account_id=? AND status='requested'",(i,1001)).rowcount,1)
        self.assertEqual(self.db.execute("SELECT COALESCE(SUM(quote_cents),0) FROM creative_requests WHERE account_id=? AND status!='cancelled'",(1001,)).fetchone()[0],9900)
        self.assertEqual(self.db.execute("SELECT count(*) FROM creative_requests WHERE account_id=1002").fetchone()[0],0)
    def test_artifact_is_synthetic(self):
        s=(root/'backend/CreativeRequests.php').read_text().lower()
        for token in ['curl_exec','http://','https://','mail(']: self.assertNotIn(token,s)
if __name__=='__main__': unittest.main()
