<?php
declare(strict_types=1);

require __DIR__ . '/../src/StockEvent.php';
require __DIR__ . '/../src/InventorySync.php';

use Demo\StockEvent;
use Demo\InventorySync;

try {
    $command = $argv[1] ?? '';
    if (!in_array($command, ['init', 'sync', 'inspect'], true) ||
        ($command === 'sync' && !isset($argv[2]))) {
        throw new InvalidArgumentException('Usage: php bin/sync.php init|inspect|sync path/to/event.json');
    }
    $db = new PDO(getenv('DB_DSN') ?: 'sqlite:' . __DIR__ . '/../demo.sqlite',
        getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $sync = new InventorySync($db);

    if ($command === 'init') {
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $schema = match ($driver) {
            'sqlite' => 'sqlite.sql', 'mysql' => 'mariadb.sql',
            default => throw new InvalidArgumentException('Unsupported database driver'),
        };
        foreach (explode(';', file_get_contents(__DIR__ . '/../database/' . $schema)) as $sql) {
            if (trim($sql) !== '') {
                $db->exec($sql);
            }
        }
        echo "Database initialized\n";
    } elseif ($command === 'sync') {
        $json = file_get_contents($argv[2]);
        if ($json === false) {
            throw new RuntimeException('Could not read input file');
        }
        $event = StockEvent::fromArray(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        echo $sync->apply($event) . "\n";
    } else {
        echo json_encode([
            'inventory' => $db->query('SELECT * FROM inventory ORDER BY supplier,sku')->fetchAll(PDO::FETCH_ASSOC),
            'pending_outbox' => $db->query('SELECT message_id,topic,payload FROM outbox WHERE delivered_at IS NULL ORDER BY created_at,message_id')->fetchAll(PDO::FETCH_ASSOC),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Operation failed: ' . ($error instanceof PDOException ? 'Database error' : $error->getMessage()) . "\n");
    exit(1);
}
