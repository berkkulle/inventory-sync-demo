CREATE TABLE IF NOT EXISTS inventory (
    supplier TEXT NOT NULL, sku TEXT NOT NULL,
    revision INTEGER NOT NULL CHECK(revision > 0),
    quantity INTEGER NOT NULL CHECK(quantity >= 0),
    unit_price_cents INTEGER NOT NULL CHECK(unit_price_cents >= 0),
    PRIMARY KEY (supplier,sku)
);
CREATE TABLE IF NOT EXISTS received_events (
    supplier TEXT NOT NULL, event_id TEXT NOT NULL, fingerprint TEXT NOT NULL,
    result TEXT NOT NULL CHECK(result IN ('applied','stale')),
    PRIMARY KEY (supplier,event_id)
);
CREATE TABLE IF NOT EXISTS outbox (
    message_id TEXT PRIMARY KEY, supplier TEXT NOT NULL, event_id TEXT NOT NULL,
    topic TEXT NOT NULL, payload TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, delivered_at TEXT,
    FOREIGN KEY (supplier,event_id) REFERENCES received_events(supplier,event_id),
    UNIQUE (supplier,event_id)
);
CREATE INDEX IF NOT EXISTS outbox_pending_idx ON outbox(delivered_at,created_at);
