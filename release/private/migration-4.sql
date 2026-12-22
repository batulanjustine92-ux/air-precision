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
CREATE TABLE IF NOT EXISTS creative_provider_state(
 id INTEGER PRIMARY KEY CHECK(id=1),
 template_id TEXT NOT NULL,
 template_name TEXT NOT NULL,
 provider_updated_at TEXT NOT NULL,
 checked_at INTEGER NOT NULL
);
