PRAGMA foreign_keys = ON;
CREATE TABLE account_preferences (
    account_id INTEGER PRIMARY KEY CHECK (account_id > 0),
    theme TEXT NOT NULL CHECK (theme IN ('light','dark','system')),
    currency TEXT NOT NULL CHECK (currency IN ('PHP','USD','EUR','JPY','TWD')),
    locale TEXT NOT NULL CHECK (locale IN ('en','fil'))
);
CREATE TABLE support_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
    topic TEXT NOT NULL CHECK (topic IN ('creative-review','invoice-question','account-help')),
    status TEXT NOT NULL CHECK (status IN ('open','closed')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE support_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_id INTEGER NOT NULL REFERENCES support_tickets(id),
    event_type TEXT NOT NULL CHECK (event_type IN ('created','sample-reply','closed')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(ticket_id,event_type)
);
