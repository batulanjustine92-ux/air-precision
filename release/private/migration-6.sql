-- Optional offline fiction-only exercise schema. No link to real customers,
-- fulfillment, orders, service records, or credit ledger.
CREATE TABLE IF NOT EXISTS exercise_catalog (
    revision INTEGER NOT NULL CHECK(revision IN (1,2)),
    service TEXT NOT NULL CHECK(service IN ('illustration','caption','review')),
    title TEXT NOT NULL,
    rate INTEGER NOT NULL CHECK(rate BETWEEN 1 AND 100000),
    PRIMARY KEY(revision,service)
);
INSERT OR IGNORE INTO exercise_catalog VALUES
    (1,'illustration','Sample original illustration',1500),
    (1,'caption','Sample original caption draft',400),
    (1,'review','Sample creative review',600),
    (2,'illustration','Sample original illustration',1700),
    (2,'caption','Sample original caption draft',450),
    (2,'review','Sample creative review',550);
CREATE TABLE IF NOT EXISTS exercise_snapshot (
    singleton INTEGER PRIMARY KEY CHECK(singleton=1),
    revision INTEGER NOT NULL CHECK(revision IN (1,2))
);
INSERT OR IGNORE INTO exercise_snapshot VALUES (1,1);
CREATE TABLE IF NOT EXISTS exercise_jobs (
    id INTEGER PRIMARY KEY,
    request_key TEXT NOT NULL UNIQUE,
    service TEXT NOT NULL,
    revision INTEGER NOT NULL,
    units INTEGER NOT NULL CHECK(units BETWEEN 1 AND 5),
    rate INTEGER NOT NULL CHECK(rate BETWEEN 1 AND 100000),
    charge INTEGER NOT NULL CHECK(charge=units*rate),
    state TEXT NOT NULL CHECK(state IN ('queued','working','fulfilled','failed','canceled')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(revision,service) REFERENCES exercise_catalog(revision,service)
);
CREATE TABLE IF NOT EXISTS exercise_events (
    id INTEGER PRIMARY KEY,
    job_id INTEGER NOT NULL REFERENCES exercise_jobs(id),
    state TEXT NOT NULL CHECK(state IN ('queued','working','fulfilled','failed','canceled')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(job_id,state)
);
CREATE TABLE IF NOT EXISTS exercise_journal (
    id INTEGER PRIMARY KEY,
    job_id INTEGER REFERENCES exercise_jobs(id),
    kind TEXT NOT NULL CHECK(kind IN ('opening','charge','refund')),
    amount INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK((kind='opening' AND job_id IS NULL AND amount=10000) OR
          (kind='charge' AND job_id IS NOT NULL AND amount<0) OR
          (kind='refund' AND job_id IS NOT NULL AND amount>0)),
    UNIQUE(job_id,kind)
);
CREATE UNIQUE INDEX IF NOT EXISTS exercise_opening_once ON exercise_journal(kind) WHERE kind='opening';
INSERT OR IGNORE INTO exercise_journal(job_id,kind,amount) VALUES(NULL,'opening',10000);
