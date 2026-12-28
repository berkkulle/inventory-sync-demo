# Inventory Sync Demo

A small, framework-free PHP 8.2+ example of a reliable inbound stock integration for an e-commerce or fulfilment platform. It consumes synthetic supplier snapshots, persists inventory, and records a durable downstream notification intent. It is an independent, AI-assisted portfolio exercise prepared for candidate review, not code from an employer or client. All product identifiers and values are fictional.

## Run locally

Requirements: PHP 8.2 or newer with PDO and pdo_sqlite. No Composer packages, API keys, or external services are required.

```sh
php bin/sync.php init
php bin/sync.php sync fixtures/snapshot.json       # applied
php bin/sync.php sync fixtures/snapshot.json       # duplicate
php bin/sync.php sync fixtures/older-snapshot.json # stale
php bin/sync.php inspect
php tests/run.php
```

The final inventory quantity is 42 at revision 12; exactly one notification is pending. To repeat from a clean database, set DB_DSN to a new SQLite file path instead of deleting an existing database.

## Design

- StockEvent validates external data at the boundary. Money uses integer cents; negative quantities and invalid identifiers are rejected.
- InventorySync uses parameterized PDO statements and a single transaction for stock updates, the received-event record, and the outbox message.
- The event ID is unique per supplier; a canonical SHA-256 payload fingerprint distinguishes a replay from an incorrectly reused event ID.
- Revisions are monotonic per supplier and SKU. Late events cannot overwrite newer stock; inconsistent data at the same revision is rejected.
- The outbox is committed atomically with the stock update, so a database failure cannot leave stock changed without the corresponding notification intent. A stable message ID and revision are available for downstream deduplication.
- Retry attempts are bounded for recognized database concurrency errors. Other errors surface immediately.

## MariaDB deployment option

The schema in database/mariadb.sql uses InnoDB, composite keys, binary comparison for identifiers and a JSON outbox. Set DB_DSN to a **dedicated test database**, DB_USER and DB_PASSWORD to its credentials, and install pdo_mysql. No credentials belong in the repository. For instance:

```sh
export DB_DSN='mysql:host=127.0.0.1;dbname=inventory_demo;charset=utf8mb4'
# Set DB_USER and DB_PASSWORD using your local environment or secret store.
php bin/sync.php init
php bin/sync.php sync fixtures/snapshot.json
```

The same service uses row locks on MariaDB/MySQL. The SQLite suite was executed; live MariaDB integration was not verified because the test environment did not permit opening a local database socket. The MariaDB adapter is therefore a proposed port, not a verified production deployment.

## Verification and boundaries

The 19 executable assertions cover validation, replay/collision, out-of-order and equal-revision events, zero stock, supplier isolation, and a deliberately failed outbox insert followed by rollback and retry. The CLI init, apply, replay, stale and inspect flow was exercised using PHP 8.4.29 and SQLite.

This intentionally small exercise does not send real API requests or create orders. In production a separate worker would claim pending outbox records, publish to marketplace/order systems, retry transient failures with backoff, and mark acknowledged deliveries. Consumers must be idempotent because the outbox provides durable notification intent, not exactly-once network delivery. A stock snapshot is not an order reservation; a reservation model would be a separate business transaction. Production work also needs authenticated transport, secret management, monitoring, migrations, and a concurrent-load test on the target database.

## Contribution / authorship

This new demonstration was prepared with AI assistance and is provided for Berk Kulle to inspect, modify, and present honestly. It must not be represented as historical client work or as code the candidate personally authored without AI. The applicant should be prepared to explain and critique the design in their own words.
