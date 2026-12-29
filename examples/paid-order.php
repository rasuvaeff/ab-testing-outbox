<?php

declare(strict_types=1);

/*
 * An order and its purchase in one transaction, on an in-memory SQLite database.
 */

use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;
use Rasuvaeff\AbTesting\SystemClock;
use Rasuvaeff\Outbox\Outbox;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\Processor;
use Rasuvaeff\Outbox\PublisherInterface;
use Rasuvaeff\Outbox\RetryPolicy;
use Rasuvaeff\OutboxPdo\OutboxSchema;
use Rasuvaeff\OutboxPdo\PdoOutboxStorage;

require __DIR__ . '/../vendor/autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE orders (number TEXT PRIMARY KEY, total INTEGER NOT NULL, paid_at TEXT)');
$pdo->exec("INSERT INTO orders (number, total) VALUES ('order-1', 4990), ('order-2', 1500)");
OutboxSchema::create($pdo);

$clock = new SystemClock();
$storage = new PdoOutboxStorage($pdo);
$abTesting = new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
    ]),
    tracker: new OutboxTracker(new Outbox($storage, $clock)),
);

$markPaid = static function (string $number, string $paidAt, bool $fail = false) use ($pdo, $abTesting): void {
    $pdo->beginTransaction();

    try {
        $pdo->prepare('UPDATE orders SET paid_at = ? WHERE number = ?')->execute([$paidAt, $number]);
        $order = $pdo->query("SELECT total FROM orders WHERE number = '{$number}'")->fetch(PDO::FETCH_ASSOC);

        // a real shop keeps the receipt of the exposure with the order
        $abTesting->convert(
            source: $abTesting->assign('checkout', 'user-42'),
            goal: 'purchase',
            key: $number,
            value: new ConversionValue(minor: $order['total'], currency: 'EUR'),
            occurredAt: new DateTimeImmutable($paidAt),
        );

        if ($fail) {
            throw new RuntimeException('no such payment');
        }

        $pdo->commit();
        echo "{$number}: paid\n";
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        echo "{$number}: rolled back, {$e->getMessage()}\n";
    }
};

$markPaid('order-1', '2026-12-29 10:00:00');
$markPaid('order-1', '2026-12-29 10:00:00'); // the webhook came again
$markPaid('order-2', '2026-12-29 10:05:00', fail: true);

printf("waiting: %d\n", $storage->stats()->pending);

$publisher = new class implements PublisherInterface {
    #[\Override]
    public function publish(OutboxMessage $message): void
    {
        printf("delivered %s %s\n", $message->getType(), $message->getPayload());
    }
};

(new Processor($storage, $publisher, new RetryPolicy(), $clock))->process();
