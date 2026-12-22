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
