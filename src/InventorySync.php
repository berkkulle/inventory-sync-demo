<?php
declare(strict_types=1);

namespace Demo;

use DomainException;
use PDO;
use PDOException;
use Throwable;

/**
 * Applies absolute supplier stock snapshots in a transaction.
 * One supplier owns each stock record; revisions are monotonic per supplier/SKU.
 * The outbox is an intent to notify another system, not a claim of delivery.
 */
final class InventorySync
{
    public function __construct(private readonly PDO $db)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $db->exec('PRAGMA busy_timeout = 3000');
            $db->exec('PRAGMA foreign_keys = ON');
        }
    }

    public function apply(StockEvent $event): string
    {
        // Bounded retry for a deadlock/serialization failure or competing insert.
        // Each failed attempt is rolled back before the next starts.
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->db->beginTransaction();
                $result = $this->applyInTransaction($event);
                $this->db->commit();
                return $result;
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                if ($attempt >= 3 || !$this->isRetryable($error)) {
                    throw $error;
                }
                usleep(15_000 * $attempt);
            }
        }
    }

    private function applyInTransaction(StockEvent $event): string
    {
        $params = [$event->supplier, $event->eventId];
        $existing = $this->fetch(
            'SELECT fingerprint FROM received_events WHERE supplier = ? AND event_id = ?',
            $params
        );
        if ($existing !== false) {
            if (!hash_equals($existing['fingerprint'], $event->fingerprint())) {
                throw new DomainException('Event ID reused with a different payload');
            }
            return 'duplicate';
        }

        $lock = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $current = $this->fetch(
            'SELECT revision, quantity, unit_price_cents FROM inventory WHERE supplier = ? AND sku = ?' . $lock,
            [$event->supplier, $event->sku]
        );

        $status = 'applied';
        if ($current !== false && (int)$current['revision'] >= $event->revision) {
            if ((int)$current['revision'] === $event->revision &&
                ((int)$current['quantity'] !== $event->quantity ||
                 (int)$current['unit_price_cents'] !== $event->unitPriceCents)) {
                throw new DomainException('Conflicting stock snapshots at the same revision');
            }
            $status = 'stale';
        }

        $this->execute(
            'INSERT INTO received_events (supplier,event_id,fingerprint,result) VALUES (?,?,?,?)',
            [$event->supplier, $event->eventId, $event->fingerprint(), $status]
        );
        if ($status === 'stale') {
            return $status;
        }

        if ($current === false) {
            $this->execute(
                'INSERT INTO inventory (supplier,sku,revision,quantity,unit_price_cents) VALUES (?,?,?,?,?)',
                [$event->supplier, $event->sku, $event->revision, $event->quantity, $event->unitPriceCents]
            );
        } else {
            $this->execute(
                'UPDATE inventory SET revision=?,quantity=?,unit_price_cents=? WHERE supplier=? AND sku=?',
                [$event->revision, $event->quantity, $event->unitPriceCents, $event->supplier, $event->sku]
            );
        }

        // A downstream marketplace/fulfilment worker can consume this message.
        // A stable message ID and revision let receivers deduplicate/reject stale updates.
        $this->execute(
            'INSERT INTO outbox (message_id, supplier, event_id, topic, payload) VALUES (?,?,?,?,?)',
            [hash('sha256', $event->supplier . "\0" . $event->eventId), $event->supplier,
             $event->eventId, 'inventory.updated', json_encode($event->payload(), JSON_THROW_ON_ERROR)]
        );
        return $status;
    }

    private function fetch(string $sql, array $params): array|false
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function execute(string $sql, array $params): void
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }

    private function isRetryable(Throwable $error): bool
    {
        if (!$error instanceof PDOException) {
            return false;
        }
        $driverCode = (int)($error->errorInfo[1] ?? 0);
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return in_array($driverCode & 0xff, [5, 6], true);
        }
        return $error->getCode() === '40001' || in_array($driverCode, [1062, 1205, 1213], true);
    }
}
