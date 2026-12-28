<?php
declare(strict_types=1);

require __DIR__ . '/../src/StockEvent.php';
require __DIR__ . '/../src/InventorySync.php';

use Demo\StockEvent;
use Demo\InventorySync;

function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
}

function event(array $changes = []): StockEvent {
    return StockEvent::fromArray(array_replace([
        'supplier'=>'demo', 'event_id'=>'e1', 'sku'=>'SKU-1', 'revision'=>1,
        'quantity'=>8, 'unit_price_cents'=>999,
    ], $changes));
}

function expectException(callable $action, string $class, string $message): void {
    try { $action(); } catch (Throwable $error) {
        check($error instanceof $class, $message);
        return;
    }
    throw new RuntimeException("Expected exception: $message");
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$sync = new InventorySync($db);
$db->exec(file_get_contents(__DIR__ . '/../database/sqlite.sql'));
check($sync->apply(event()) === 'applied', 'new snapshot applied');
check($sync->apply(event()) === 'duplicate', 'replayed event is idempotent');
check((int)$db->query('SELECT COUNT(*) FROM outbox')->fetchColumn() === 1, 'replay does not create duplicate outbox messages');
expectException(fn() => $sync->apply(event(['quantity'=>5])), DomainException::class, 'event ID collision rejected');
check($sync->apply(event(['event_id'=>'e2','revision'=>5,'quantity'=>0])) === 'applied', 'newer snapshot can set zero stock');
check($sync->apply(event(['event_id'=>'late','revision'=>3,'quantity'=>20])) === 'stale', 'late snapshot cannot overwrite newer inventory');
check((int)$db->query('SELECT quantity FROM inventory')->fetchColumn() === 0, 'stock remains correct after stale update');
check($sync->apply(event(['event_id'=>'same','revision'=>5,'quantity'=>0])) === 'stale', 'same revision with equivalent state is harmless');
expectException(fn() => $sync->apply(event(['event_id'=>'conflict','revision'=>5,'quantity'=>7])), DomainException::class, 'same revision with conflicting values rejected');
expectException(fn() => event(['quantity'=>-1]), InvalidArgumentException::class, 'negative stock rejected');
expectException(fn() => event(['unit_price_cents'=>1.5]), InvalidArgumentException::class, 'fractional minor units rejected');
expectException(fn() => event(['sku'=>"SKU\n"]), InvalidArgumentException::class, 'invalid identifier rejected');
check($sync->apply(event(['supplier'=>'other','event_id'=>'e1','quantity'=>15])) === 'applied', 'supplier-scoped event IDs and inventory');
check((int)$db->query('SELECT COUNT(*) FROM inventory')->fetchColumn() === 2, 'same SKU may exist across suppliers');
$db->exec("CREATE TRIGGER fail_outbox BEFORE INSERT ON outbox WHEN NEW.event_id='e-fail' BEGIN SELECT RAISE(ABORT,'simulated failure'); END");
expectException(fn() => $sync->apply(event(['event_id'=>'e-fail','revision'=>6,'quantity'=>12])), PDOException::class, 'outbox failure surfaces');
check((int)$db->query("SELECT quantity FROM inventory WHERE supplier='demo'")->fetchColumn() === 0, 'failed outbox transaction rolls back inventory');
check((int)$db->query("SELECT COUNT(*) FROM received_events WHERE event_id='e-fail'")->fetchColumn() === 0, 'failed transaction leaves no processed event marker');
$db->exec('DROP TRIGGER fail_outbox');
check($sync->apply(event(['event_id'=>'e-fail','revision'=>6,'quantity'=>12])) === 'applied', 'failed transaction can be safely replayed');
check((int)$db->query('SELECT COUNT(*) FROM outbox')->fetchColumn() === 4, 'exactly one outbox record per applied snapshot');
echo "All checks passed.\n";
