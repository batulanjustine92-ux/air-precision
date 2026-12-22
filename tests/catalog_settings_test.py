import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class CatalogSettingsTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.code=(root/'backend/CatalogSettings.php').read_text()
        schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS catalog_settings .*?)"\);',self.code,re.S)[1]
        self.db.executescript(schema);self.db.executescript(schema)
        self.db.execute("INSERT INTO catalog_settings VALUES('creative-review',14900,1,1)")
        self.db.execute("INSERT INTO notice_settings VALUES(1,'none',1)")
    def tearDown(self):self.db.close()
    def test_revision_and_availability(self):
        self.assertEqual(self.db.execute("UPDATE catalog_settings SET unit_cents=19900,enabled=0,revision=revision+1 WHERE service_code='creative-review' AND revision=1").rowcount,1)
        self.assertEqual(self.db.execute("UPDATE catalog_settings SET enabled=1,revision=revision+1 WHERE service_code='creative-review' AND revision=1").rowcount,0)
        self.assertEqual(self.db.execute("SELECT count(*) FROM catalog_settings WHERE enabled=1").fetchone()[0],0)
    def test_guardrails(self):
        with self.assertRaises(sqlite3.IntegrityError):self.db.execute("UPDATE catalog_settings SET unit_cents=1")
        with self.assertRaises(sqlite3.IntegrityError):self.db.execute("INSERT INTO catalog_settings VALUES('unknown',14900,1,1)")
        with self.assertRaises(sqlite3.IntegrityError):self.db.execute("UPDATE notice_settings SET notice_code='unknown'")
    def test_operator_gate_and_quote_snapshot(self):
        self.assertIn('if(!$operator)',self.code)
        api=(root/'backend/lab/api-entry.php').read_text()
        for term in ['Named demo accounts cannot change the catalog','Named demo accounts cannot change announcements','expected_unit_cents']:self.assertIn(term,api)
        req=(root/'backend/CreativeRequests.php').read_text()
        self.assertIn('$price!==$expectedUnitCents',req)
        self.assertIn('$price*$units',req)
if __name__=='__main__':unittest.main()
