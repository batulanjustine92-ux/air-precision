PRAGMA foreign_keys=ON;
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,email TEXT NOT NULL UNIQUE COLLATE NOCASE,name TEXT NOT NULL CHECK(length(name) BETWEEN 1 AND 80),password_hash TEXT NOT NULL,role TEXT NOT NULL DEFAULT 'customer' CHECK(role IN ('customer','operator','owner')),active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),verified_at TEXT,terms_accepted_at TEXT,session_version INTEGER NOT NULL DEFAULT 1,theme TEXT NOT NULL DEFAULT 'system' CHECK(theme IN ('system','light','dark')),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS access_tokens(digest TEXT PRIMARY KEY,user_id INTEGER NOT NULL REFERENCES users(id),purpose TEXT NOT NULL CHECK(purpose IN ('verify','reset')),expires INTEGER NOT NULL,consumed INTEGER NOT NULL DEFAULT 0 CHECK(consumed IN (0,1)));
CREATE TABLE IF NOT EXISTS throttles(key TEXT PRIMARY KEY,count INTEGER NOT NULL,window INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY,name TEXT NOT NULL,description TEXT NOT NULL,category TEXT NOT NULL CHECK(category IN ('Content','Design','Strategy')),price INTEGER NOT NULL CHECK(price BETWEEN 100 AND 10000000),enabled INTEGER NOT NULL DEFAULT 0 CHECK(enabled IN (0,1)),version INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS ledger(id INTEGER PRIMARY KEY,user_id INTEGER NOT NULL REFERENCES users(id),kind TEXT NOT NULL CHECK(kind IN ('sandbox_credit','manual_credit','reservation','release','refund')),amount INTEGER NOT NULL CHECK(amount<>0),reference TEXT NOT NULL UNIQUE,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS requests(id INTEGER PRIMARY KEY,user_id INTEGER NOT NULL REFERENCES users(id),service_id INTEGER NOT NULL REFERENCES services(id),service_name TEXT NOT NULL,units INTEGER NOT NULL CHECK(units BETWEEN 1 AND 10),unit_price INTEGER NOT NULL CHECK(unit_price>0),total INTEGER NOT NULL CHECK(total=units*unit_price),brief TEXT NOT NULL CHECK(length(brief) BETWEEN 10 AND 2000),state TEXT NOT NULL DEFAULT 'submitted' CHECK(state IN ('submitted','in_progress','delivered','revision','complete','cancelled')),request_key TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,request_key));
CREATE TABLE IF NOT EXISTS request_events(id INTEGER PRIMARY KEY,request_id INTEGER NOT NULL REFERENCES requests(id),actor_id INTEGER NOT NULL REFERENCES users(id),kind TEXT NOT NULL,body TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS deposits(id INTEGER PRIMARY KEY,user_id INTEGER NOT NULL REFERENCES users(id),amount INTEGER NOT NULL CHECK(amount BETWEEN 10000 AND 10000000),payment_ref TEXT NOT NULL UNIQUE,state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','approved','rejected')),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,reviewed_by INTEGER REFERENCES users(id));
CREATE TABLE IF NOT EXISTS tickets(id INTEGER PRIMARY KEY,user_id INTEGER NOT NULL REFERENCES users(id),request_id INTEGER REFERENCES requests(id),subject TEXT NOT NULL CHECK(length(subject) BETWEEN 3 AND 100),state TEXT NOT NULL DEFAULT 'open' CHECK(state IN ('open','closed')),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS ticket_messages(id INTEGER PRIMARY KEY,ticket_id INTEGER NOT NULL REFERENCES tickets(id),actor_id INTEGER NOT NULL REFERENCES users(id),body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 2000),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS audit(id INTEGER PRIMARY KEY,actor_id INTEGER REFERENCES users(id),action TEXT NOT NULL,entity TEXT NOT NULL,entity_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS announcements(id INTEGER PRIMARY KEY,body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 240),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS requests_owner ON requests(user_id,id); CREATE INDEX IF NOT EXISTS ledger_owner ON ledger(user_id,id); CREATE INDEX IF NOT EXISTS tickets_owner ON tickets(user_id,id); CREATE INDEX IF NOT EXISTS request_events_owner ON request_events(request_id,id); CREATE INDEX IF NOT EXISTS messages_owner ON ticket_messages(ticket_id,id);
CREATE TABLE IF NOT EXISTS workspace_settings(
 id INTEGER PRIMARY KEY CHECK(id=1),
 public_catalog INTEGER NOT NULL DEFAULT 1 CHECK(public_catalog IN (0,1)),
 new_requests_open INTEGER NOT NULL DEFAULT 1 CHECK(new_requests_open IN (0,1)),
 max_items INTEGER NOT NULL DEFAULT 10 CHECK(max_items BETWEEN 1 AND 10),
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT OR IGNORE INTO workspace_settings(id) VALUES(1);
CREATE TABLE IF NOT EXISTS demo_catalog_reviews(
 id INTEGER PRIMARY KEY,
 actor_id INTEGER NOT NULL REFERENCES users(id),
 scenario TEXT NOT NULL CHECK(scenario IN ('baseline','revision','unavailable')),
 available INTEGER NOT NULL CHECK(available BETWEEN 0 AND 3),
 changed INTEGER NOT NULL CHECK(changed BETWEEN 0 AND 3),
 checked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS demo_mirror_snapshots(
 id INTEGER PRIMARY KEY,
 actor_id INTEGER NOT NULL REFERENCES users(id),
 scenario TEXT NOT NULL CHECK(scenario IN ('baseline','revision','unavailable')),
 digest TEXT NOT NULL,
 snapshot_json TEXT NOT NULL,
 changed_count INTEGER NOT NULL CHECK(changed_count BETWEEN 0 AND 3),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS reviews(
 id INTEGER PRIMARY KEY,
 request_id INTEGER NOT NULL UNIQUE REFERENCES requests(id),
 user_id INTEGER NOT NULL REFERENCES users(id),
 rating INTEGER NOT NULL CHECK(rating BETWEEN 1 AND 5),
 body TEXT NOT NULL CHECK(length(body) BETWEEN 10 AND 500),
 consent INTEGER NOT NULL CHECK(consent IN (0,1)),
 state TEXT NOT NULL CHECK(state IN ('private','pending','published','hidden')),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS reviews_owner ON reviews(user_id,id);

CREATE TABLE IF NOT EXISTS faq_entries(
 id INTEGER PRIMARY KEY,
 intent TEXT NOT NULL CHECK(intent IN ('services','wallet','track','account','guide','support','brief')),
 keyword TEXT NOT NULL CHECK(length(keyword) BETWEEN 3 AND 60),
 question TEXT NOT NULL CHECK(length(question) BETWEEN 3 AND 100),
 answer TEXT NOT NULL CHECK(length(answer) BETWEEN 10 AND 500),
 enabled INTEGER NOT NULL DEFAULT 0 CHECK(enabled IN (0,1)),
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS creative_render_jobs(
 id INTEGER PRIMARY KEY,
 request_id INTEGER NOT NULL UNIQUE REFERENCES requests(id),
 actor_id INTEGER NOT NULL REFERENCES users(id),
 nonce TEXT NOT NULL UNIQUE,
 provider_id TEXT UNIQUE,
 status TEXT NOT NULL CHECK(status IN ('dispatching','planned','waiting','transcribing','rendering','succeeded','failed','uncertain')),
 output_url TEXT,
 released INTEGER NOT NULL DEFAULT 0 CHECK(released IN (0,1)),
 checked_at INTEGER NOT NULL DEFAULT 0,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS renders_created ON creative_render_jobs(created_at);
CREATE INDEX IF NOT EXISTS delivery_metrics ON request_events(kind,request_id,created_at);

CREATE TABLE IF NOT EXISTS creative_provider_state(id INTEGER PRIMARY KEY CHECK(id=1),template_id TEXT NOT NULL,template_name TEXT NOT NULL,provider_updated_at TEXT NOT NULL,checked_at INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS support_contacts(
 channel TEXT PRIMARY KEY CHECK(channel IN ('telegram','facebook','messenger')),
 url TEXT NOT NULL CHECK(length(url) BETWEEN 1 AND 240)
);
PRAGMA user_version=4;
