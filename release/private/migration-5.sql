-- Accounts
CREATE TABLE IF NOT EXISTS admin_account_notes(id INTEGER PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES users(id),author_id INTEGER NOT NULL REFERENCES users(id),body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 1500),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS admin_account_notes_owner ON admin_account_notes(account_id,id);
CREATE INDEX IF NOT EXISTS admin_account_audit_scope ON audit(entity,entity_id,id);

-- Operations
-- Additive staff operations metadata. Customer-visible order/ticket histories and
-- ledger remain in original tables; internal notes never enter public events.
CREATE TABLE IF NOT EXISTS adm_ops_order_assignments(
    request_id INTEGER PRIMARY KEY REFERENCES requests(id),
    assignee_id INTEGER REFERENCES users(id),
    updated_by INTEGER NOT NULL REFERENCES users(id),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS adm_ops_ticket_assignments(
    ticket_id INTEGER PRIMARY KEY REFERENCES tickets(id),
    assignee_id INTEGER REFERENCES users(id),
    updated_by INTEGER NOT NULL REFERENCES users(id),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS adm_ops_order_assignee_idx ON adm_ops_order_assignments(assignee_id,request_id);
CREATE INDEX IF NOT EXISTS adm_ops_ticket_assignee_idx ON adm_ops_ticket_assignments(assignee_id,ticket_id);
CREATE TABLE IF NOT EXISTS adm_ops_private_notes(
    id INTEGER PRIMARY KEY,
    request_id INTEGER REFERENCES requests(id),
    ticket_id INTEGER REFERENCES tickets(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 2000),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK((request_id IS NOT NULL)+(ticket_id IS NOT NULL)=1)
);
CREATE INDEX IF NOT EXISTS adm_ops_order_notes_idx ON adm_ops_private_notes(request_id,id);
CREATE INDEX IF NOT EXISTS adm_ops_ticket_notes_idx ON adm_ops_private_notes(ticket_id,id);
CREATE TABLE IF NOT EXISTS adm_ops_tasks(
    id INTEGER PRIMARY KEY,
    title TEXT NOT NULL CHECK(length(title) BETWEEN 1 AND 100),
    details TEXT NOT NULL DEFAULT '' CHECK(length(details)<=2000),
    state TEXT NOT NULL DEFAULT 'todo' CHECK(state IN ('todo','in_progress','done','cancelled')),
    due_date TEXT CHECK(due_date IS NULL OR length(due_date)=10),
    assignee_id INTEGER REFERENCES users(id),
    created_by INTEGER NOT NULL REFERENCES users(id),
    updated_by INTEGER NOT NULL REFERENCES users(id),
    version INTEGER NOT NULL DEFAULT 1 CHECK(version>0),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS adm_ops_tasks_queue_idx ON adm_ops_tasks(state,due_date,id);
CREATE INDEX IF NOT EXISTS adm_ops_tasks_assignee_idx ON adm_ops_tasks(assignee_id,state,id);

-- Catalog
-- Additive catalog organization and price history. Category keys remain fixed.
CREATE TABLE IF NOT EXISTS catalog_categories(
 category TEXT PRIMARY KEY CHECK(category IN ('Content','Design','Strategy')),
 display_name TEXT NOT NULL CHECK(length(display_name) BETWEEN 1 AND 60),
 sort_order INTEGER NOT NULL CHECK(sort_order BETWEEN 0 AND 9999),
 version INTEGER NOT NULL DEFAULT 1
);
INSERT OR IGNORE INTO catalog_categories(category,display_name,sort_order) VALUES
 ('Content','Content',10),('Design','Design',20),('Strategy','Strategy',30);
CREATE TABLE IF NOT EXISTS catalog_service_order(
 service_id INTEGER PRIMARY KEY REFERENCES services(id),
 sort_order INTEGER NOT NULL DEFAULT 100 CHECK(sort_order BETWEEN 0 AND 9999),
 version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS catalog_price_history(
 id INTEGER PRIMARY KEY,
 service_id INTEGER NOT NULL REFERENCES services(id),
 old_price INTEGER NOT NULL CHECK(old_price BETWEEN 100 AND 10000000),
 new_price INTEGER NOT NULL CHECK(new_price BETWEEN 100 AND 10000000),
 service_version INTEGER NOT NULL,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS catalog_price_history_service ON catalog_price_history(service_id,id);
CREATE TRIGGER IF NOT EXISTS catalog_price_history_update AFTER UPDATE OF price ON services
 WHEN OLD.price<>NEW.price
 BEGIN
 INSERT INTO catalog_price_history(service_id,old_price,new_price,service_version)
 VALUES(NEW.id,OLD.price,NEW.price,NEW.version);
 END;
CREATE TABLE IF NOT EXISTS catalog_customer_rates(
 user_id INTEGER NOT NULL REFERENCES users(id),
 service_id INTEGER NOT NULL REFERENCES services(id),
 price INTEGER NOT NULL CHECK(price BETWEEN 100 AND 10000000),
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,service_id)
);
CREATE TABLE IF NOT EXISTS catalog_customer_rate_history(
 id INTEGER PRIMARY KEY,
 user_id INTEGER NOT NULL REFERENCES users(id),
 service_id INTEGER NOT NULL REFERENCES services(id),
 actor_id INTEGER NOT NULL REFERENCES users(id),
 old_price INTEGER CHECK(old_price BETWEEN 100 AND 10000000),
 new_price INTEGER CHECK(new_price BETWEEN 100 AND 10000000),
 service_version INTEGER NOT NULL,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS catalog_customer_rate_history_lookup ON catalog_customer_rate_history(user_id,service_id,id);

-- Finance
-- Finance metadata and sandbox-only adjustments; no existing ledger rows are altered.
CREATE TABLE IF NOT EXISTS admin_finance_methods(
 method TEXT PRIMARY KEY CHECK(method IN ('manual_reference','bank_transfer','mobile_wallet')),
 visible INTEGER NOT NULL CHECK(visible IN (0,1))
);
INSERT OR IGNORE INTO admin_finance_methods(method,visible) VALUES('manual_reference',1),('bank_transfer',0),('mobile_wallet',0);
CREATE TABLE IF NOT EXISTS admin_finance_adjustments(
 id INTEGER PRIMARY KEY,
 actor_id INTEGER NOT NULL REFERENCES users(id),
 user_id INTEGER NOT NULL REFERENCES users(id),
 amount INTEGER NOT NULL CHECK(amount BETWEEN -100000 AND 100000 AND amount<>0),
 reason TEXT NOT NULL CHECK(length(reason) BETWEEN 8 AND 300),
 nonce TEXT NOT NULL UNIQUE CHECK(length(nonce) BETWEEN 32 AND 64),
 ledger_id INTEGER NOT NULL UNIQUE REFERENCES ledger(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TRIGGER IF NOT EXISTS admin_finance_adjustment_immutable_update BEFORE UPDATE ON admin_finance_adjustments BEGIN SELECT RAISE(ABORT,'Demo adjustments are append only'); END;
CREATE TRIGGER IF NOT EXISTS admin_finance_adjustment_immutable_delete BEFORE DELETE ON admin_finance_adjustments BEGIN SELECT RAISE(ABORT,'Demo adjustments are append only'); END;
CREATE INDEX IF NOT EXISTS adm_finance_ledger_date ON ledger(created_at,id);
CREATE INDEX IF NOT EXISTS adm_finance_deposit_date ON deposits(created_at,id);
CREATE INDEX IF NOT EXISTS adm_finance_audit_date ON audit(created_at,id);
CREATE INDEX IF NOT EXISTS adm_finance_audit_actor ON audit(actor_id,id);
CREATE INDEX IF NOT EXISTS adm_finance_adjustment_account ON admin_finance_adjustments(user_id,id);

-- Brand
CREATE TABLE IF NOT EXISTS adm_brand_profile(
 id INTEGER PRIMARY KEY CHECK(id=1),
 display_name TEXT NOT NULL DEFAULT '' CHECK(length(display_name)<=60),
 tagline TEXT NOT NULL DEFAULT '' CHECK(length(tagline)<=80),
 description TEXT NOT NULL DEFAULT '' CHECK(length(description)<=240),
 legal_name TEXT NOT NULL DEFAULT '' CHECK(length(legal_name)<=120),
 public_email TEXT NOT NULL DEFAULT '' CHECK(length(public_email)<=254),
 logo TEXT NOT NULL DEFAULT '' CHECK(length(logo)<=11000),
 favicon TEXT NOT NULL DEFAULT '' CHECK(length(favicon)<=4200),
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT OR IGNORE INTO adm_brand_profile(id) VALUES(1);
CREATE TABLE IF NOT EXISTS adm_broadcasts(
 id INTEGER PRIMARY KEY,
 legacy_id INTEGER UNIQUE REFERENCES announcements(id),
 title TEXT NOT NULL CHECK(length(title) BETWEEN 1 AND 80),
 body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 240),
 state TEXT NOT NULL DEFAULT 'draft' CHECK(state IN ('draft','published','archived')),
 audience TEXT NOT NULL CHECK(audience IN ('everyone','members','customers','staff')),
 starts_at INTEGER NOT NULL CHECK(starts_at>=0),
 expires_at INTEGER CHECK(expires_at IS NULL OR expires_at>starts_at),
 created_by INTEGER REFERENCES users(id),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS adm_broadcasts_live ON adm_broadcasts(state,starts_at,expires_at,audience);
-- Idempotent copy of the previously members-only immediate announcements.
INSERT OR IGNORE INTO adm_broadcasts(legacy_id,title,body,state,audience,starts_at,created_at,updated_at)
SELECT id,'Announcement',body,'published','members',COALESCE(CAST(strftime('%s',created_at) AS INTEGER),0),created_at,created_at FROM announcements;

-- Rewards
CREATE TABLE IF NOT EXISTS air_coupons(
 id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE COLLATE NOCASE, amount INTEGER NOT NULL CHECK(amount BETWEEN 100 AND 100000),
 usage_limit INTEGER NOT NULL CHECK(usage_limit BETWEEN 1 AND 1000), expires_at TEXT NOT NULL,
 enabled INTEGER NOT NULL DEFAULT 0 CHECK(enabled IN(0,1)), actor_id INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS air_coupon_claims(
 id INTEGER PRIMARY KEY, coupon_id INTEGER NOT NULL REFERENCES air_coupons(id), user_id INTEGER NOT NULL REFERENCES users(id),
 amount INTEGER NOT NULL CHECK(amount>0), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(coupon_id,user_id)
);
CREATE TABLE IF NOT EXISTS air_referral_codes(
 user_id INTEGER PRIMARY KEY REFERENCES users(id), code TEXT NOT NULL UNIQUE COLLATE NOCASE, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS air_referrals(
 id INTEGER PRIMARY KEY, referrer_id INTEGER NOT NULL REFERENCES users(id), customer_id INTEGER NOT NULL UNIQUE REFERENCES users(id),
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN('pending','approved','rejected')),
 reward INTEGER NOT NULL DEFAULT 0 CHECK(reward BETWEEN 0 AND 100000), decision_actor INTEGER REFERENCES users(id),
 decision_note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CHECK(referrer_id<>customer_id)
);

CREATE TABLE IF NOT EXISTS support_contacts(channel TEXT PRIMARY KEY CHECK(channel IN ('telegram','facebook','messenger')),url TEXT NOT NULL CHECK(length(url) BETWEEN 1 AND 240));
