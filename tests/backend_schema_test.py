import sqlite3
import unittest
from pathlib import Path
root = Path(__file__).resolve().parents[1]

class SchemaTests(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(':memory:')
        self.db.executescript((root/'backend/schema.sql').read_text())
        self.db.execute("INSERT INTO account_preferences VALUES (1001,'system','PHP','en')")
        self.db.execute("INSERT INTO account_preferences VALUES (1002,'light','USD','en')")

    def tearDown(self):
        self.db.close()

    def test_constraints(self):
        with self.assertRaises(sqlite3.IntegrityError):
            self.db.execute("UPDATE account_preferences SET theme='invalid' WHERE account_id=1001")
        with self.assertRaises(sqlite3.IntegrityError):
            self.db.execute("INSERT INTO support_tickets (account_id,topic,status) VALUES (0,'creative-review','open')")
        with self.assertRaises(sqlite3.IntegrityError):
            self.db.execute("INSERT INTO support_tickets (account_id,topic,status) VALUES (1001,'unknown','open')")

    def test_ticket_and_event_constraints(self):
        row = self.db.execute("INSERT INTO support_tickets (account_id,topic,status) VALUES (1001,'creative-review','open')")
        ticket = row.lastrowid
        self.db.execute("INSERT INTO support_events (ticket_id,event_type) VALUES (?,'created')", (ticket,))
        self.db.execute("INSERT OR IGNORE INTO support_events (ticket_id,event_type) VALUES (?,'created')", (ticket,))
        self.assertEqual(self.db.execute("SELECT COUNT(*) FROM support_events WHERE ticket_id=?", (ticket,)).fetchone()[0],1)
        self.assertIsNone(self.db.execute("SELECT id FROM support_tickets WHERE id=? AND account_id=?", (ticket,1002)).fetchone())
        self.assertEqual(self.db.execute("UPDATE support_tickets SET status='closed' WHERE id=? AND account_id=? AND status='open'", (ticket,1002)).rowcount, 0)

    def test_no_external_transport(self):
        for filename in ('Store.php','selftest.php'):
            code=(root/'backend'/filename).read_text().lower()
            for banned in ('curl_exec','http://','https://','mail(','file_get_contents('):
                self.assertNotIn(banned,code)

if __name__=='__main__': unittest.main()
