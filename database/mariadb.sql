CREATE TABLE IF NOT EXISTS inventory (
    supplier VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sku VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT NOT NULL CHECK(revision > 0), quantity INT NOT NULL CHECK(quantity >= 0),
    unit_price_cents INT NOT NULL CHECK(unit_price_cents >= 0),
    PRIMARY KEY (supplier,sku)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS received_events (
    supplier VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fingerprint CHAR(64) NOT NULL, result VARCHAR(16) NOT NULL CHECK(result IN ('applied','stale')),
    PRIMARY KEY (supplier,event_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS outbox (
    message_id CHAR(64) PRIMARY KEY,
    supplier VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    topic VARCHAR(80) NOT NULL, payload JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, delivered_at TIMESTAMP NULL,
    FOREIGN KEY (supplier,event_id) REFERENCES received_events(supplier,event_id),
    UNIQUE (supplier,event_id), INDEX outbox_pending_idx(delivered_at,created_at)
) ENGINE=InnoDB;
