import re,sqlite3,unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class IdentityTests(unittest.TestCase):
    def setUp(self):
        self.db=sqlite3.connect(':memory:')
        self.source=(root/'backend/DemoIdentity.php').read_text()
        schema=re.search(r'->exec\("(CREATE TABLE IF NOT EXISTS demo_identity .*?)"\);',self.source,re.S)[1]
        self.db.executescript(schema);self.db.executescript(schema)
    def tearDown(self):self.db.close()
    def test_unique_names_and_storage_keys(self):
        self.db.execute("INSERT INTO demo_identity(username,password_hash,db_key) VALUES('demo-alpha','placeholder-hash','a')")
        for name,key in [('demo-alpha','b'),('demo-beta','a')]:
            with self.assertRaises(sqlite3.IntegrityError):
                self.db.execute("INSERT INTO demo_identity(username,password_hash,db_key) VALUES(?,'placeholder-hash',?)",(name,key))
    def test_auth_storage_controls(self):
        for term in ['password_hash(', 'password_verify(', 'credential_version=credential_version+1','demo_auth_rate','random_bytes(24)']:
            self.assertIn(term,self.source)
        self.assertNotIn('http://',self.source)
    def test_api_session_and_storage_isolation(self):
        api=(root/'backend/lab/api-entry.php').read_text()
        for term in ['session_regenerate_id(true)','credential_version','identity_last','hash_equals','identity-','airLabAuthorized()','flock($lock,LOCK_EX)']:
            self.assertIn(term,api)
        self.assertNotIn("'password_hash'=>",api)
if __name__=='__main__':unittest.main()
