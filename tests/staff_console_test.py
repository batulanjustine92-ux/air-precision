import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class StaffConsoleTests(unittest.TestCase):
    def setUp(self):
        self.code=(root/'backend/StaffConsole.php').read_text()
        self.api=(root/'backend/lab/api-entry.php').read_text()
    def test_actor_scope(self):
        self.assertIn('if(!$operator)',self.code)
        self.assertIn('if($identity!==null)respond(403',self.api)
        self.assertIn('$this->identities->lookup($identity)',self.code)
        self.assertIn('flock($lock,LOCK_EX)',self.code)
        self.assertIn('identity-',self.code)
    def test_operator_event_uniqueness(self):
        schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS sample_staff_events .*?)"\);',self.code,re.S)[1]
        db=sqlite3.connect(':memory:');db.executescript(schema)
        db.execute("INSERT INTO sample_staff_events(action,record_id) VALUES('ticket-close',1)")
        db.execute("INSERT OR IGNORE INTO sample_staff_events(action,record_id) VALUES('ticket-close',1)")
        self.assertEqual(db.execute('SELECT count(*) FROM sample_staff_events').fetchone()[0],1)
        with self.assertRaises(sqlite3.IntegrityError):db.execute("INSERT INTO sample_staff_events(action,record_id) VALUES('unknown',1)")
        db.close()
    def test_no_password_or_outbound_operations_in_console(self):
        for term in ['password_hash','curl_exec','http://','https://','mail(']:self.assertNotIn(term,self.code)
        identity=(root/'backend/DemoIdentity.php').read_text()
        self.assertIn('SELECT id,username FROM demo_identity ORDER BY id LIMIT 3',identity)
if __name__=='__main__':unittest.main()
