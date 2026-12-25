CREATE TABLE IF NOT EXISTS provider_service_map (
    service_id          INTEGER PRIMARY KEY REFERENCES services(id),
    provider_key        TEXT NOT NULL DEFAULT 'smmworld',
    provider_service_id INTEGER NOT NULL,
    provider_rate_usd   REAL NOT NULL,
    min_qty             INTEGER NOT NULL DEFAULT 1 CHECK(min_qty >= 1),
    max_qty             INTEGER NOT NULL DEFAULT 10 CHECK(max_qty >= min_qty),
    supports_refill     INTEGER NOT NULL DEFAULT 0 CHECK(supports_refill IN (0,1)),
    supports_cancel     INTEGER NOT NULL DEFAULT 0 CHECK(supports_cancel IN (0,1)),
    synced_at           TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(provider_key, provider_service_id)
);

CREATE TABLE IF NOT EXISTS provider_dispatch_jobs (
    id                INTEGER PRIMARY KEY,
    request_id        INTEGER NOT NULL UNIQUE REFERENCES requests(id),
    actor_id          INTEGER NOT NULL REFERENCES users(id),
    provider_key      TEXT NOT NULL DEFAULT 'smmworld',
    nonce             TEXT NOT NULL UNIQUE,
    provider_order_id TEXT,
    status            TEXT NOT NULL CHECK(status IN ('dispatching','pending','in_progress','completed','partial','cancelled','failed','uncertain')),
    last_error        TEXT,
    checked_at        INTEGER NOT NULL DEFAULT 0,
    created_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_provider_dispatch_status ON provider_dispatch_jobs(status, checked_at);

CREATE TABLE IF NOT EXISTS provider_refills (
    id                 INTEGER PRIMARY KEY,
    dispatch_job_id    INTEGER NOT NULL REFERENCES provider_dispatch_jobs(id),
    actor_id           INTEGER NOT NULL REFERENCES users(id),
    provider_refill_id TEXT UNIQUE,
    status             TEXT NOT NULL CHECK(status IN ('pending','in_progress','completed','rejected','uncertain')),
    last_error         TEXT,
    created_at         TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
