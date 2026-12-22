import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class InboxTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:');self.db.executescript((root/'backend/schema.sql').read_text())
        self.db.execute("INSERT INTO account_preferences VALUES(1001,'system','PHP','en')")
        self.db.execute("INSERT INTO account_preferences VALUES(1002,'system','PHP','en')")
        self.code=(root/'backend/WorkspaceInbox.php').read_text()
        schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS inbox_preferences .*?)"\);',self.code,re.S)[1]
        self.db.executescript(schema);self.db.executescript(schema)
    def tearDown(self):self.db.close()
    def test_preferences_separate(self):
        self.db.execute("INSERT INTO inbox_preferences(account_id) VALUES(1001),(1002)")
        self.db.execute("UPDATE inbox_preferences SET ticket_events=0 WHERE account_id=1001")
        self.assertEqual(self.db.execute('SELECT ticket_events FROM inbox_preferences WHERE account_id=1002').fetchone()[0],1)
    def test_read_marker_idempotent(self):
        self.db.execute("INSERT OR IGNORE INTO inbox_read VALUES(1001,'ticket-1-created')")
        self.db.execute("INSERT OR IGNORE INTO inbox_read VALUES(1001,'ticket-1-created')")
        self.assertEqual(self.db.execute("SELECT count(*) FROM inbox_read WHERE account_id=1001").fetchone()[0],1)
        self.assertEqual(self.db.execute("SELECT count(*) FROM inbox_read WHERE account_id=1002").fetchone()[0],0)
    def test_internal_only(self):
        for banned in ['curl_exec','http://','https://','mail(']:self.assertNotIn(banned,self.code)
        self.assertIn('in_array($key,$keys,true)',self.code)
if __name__=='__main__':unittest.main()
