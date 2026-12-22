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
