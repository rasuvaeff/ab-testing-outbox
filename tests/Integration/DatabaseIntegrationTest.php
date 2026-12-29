<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Outbox\Tests\Integration;

use DateTimeImmutable;
use PDO;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;
use Rasuvaeff\AbTesting\Outbox\Tests\Support\RecordingPublisher;
use Rasuvaeff\AbTesting\SystemClock;
use Rasuvaeff\Outbox\Outbox;
use Rasuvaeff\Outbox\Processor;
use Rasuvaeff\Outbox\RetryPolicy;
use Rasuvaeff\OutboxPdo\OutboxSchema;
use Rasuvaeff\OutboxPdo\PdoOutboxStorage;
use Testo\Assert;
use Testo\Codecov\CoversNothing;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

/**
 * The tracker inside a transaction of a live database. `AB_TESTING_DB_DSN`
 * (with `_USER` and `_PASSWORD`) selects it; without it the suite runs on SQLite.
 *
 * PostgreSQL matters most: after any failed statement it refuses the rest of the
 * transaction, so a repeated event must not be a failed insert.
 */
#[Test]
#[CoversNothing]
final class DatabaseIntegrationTest
{
    private PDO $pdo;

    private PdoOutboxStorage $storage;

    private AbTesting $abTesting;

    private DateTimeImmutable $paidAt;

    #[BeforeTest]
    public function setUp(): void
    {
        $this->pdo = new PDO(
            getenv('AB_TESTING_DB_DSN') ?: 'sqlite::memory:',
            getenv('AB_TESTING_DB_USER') ?: null,
            getenv('AB_TESTING_DB_PASSWORD') ?: null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->pdo->exec('DROP TABLE IF EXISTS ab_testing_outbox');
        $this->pdo->exec('DROP TABLE IF EXISTS ab_testing_orders');
        $this->pdo->exec('CREATE TABLE ab_testing_orders (id VARCHAR(64) PRIMARY KEY, attempts INT NOT NULL)');
        OutboxSchema::create($this->pdo, 'ab_testing_outbox');

        $this->storage = new PdoOutboxStorage(pdo: $this->pdo, table: 'ab_testing_outbox', requireTransaction: true);
        $this->abTesting = new AbTesting(
            experiments: new ConfigExperimentProvider([
                'checkout' => ['variants' => ['control' => 1, 'green' => 1], 'fallbackVariant' => 'control'],
            ]),
            tracker: new OutboxTracker(new Outbox($this->storage, new SystemClock())),
        );
        $this->paidAt = new DateTimeImmutable('2026-12-29 10:19:00 UTC');
    }

    public function aRepeatDoesNotBreakTheTransaction(): void
    {
        $this->pdo->beginTransaction();
        $this->pdo->exec("INSERT INTO ab_testing_orders (id, attempts) VALUES ('order-1', 1)");
        $first = $this->pay();
        $second = $this->pay();
        $this->pdo->exec("UPDATE ab_testing_orders SET attempts = 2 WHERE id = 'order-1'");
        $this->pdo->commit();

        Assert::same($second, $first);
        Assert::same((int) $this->pdo->query('SELECT attempts FROM ab_testing_orders')->fetchColumn(), 2);
        Assert::same($this->storage->stats()->pending, 1);
    }

    /**
     * The payment provider calls again after the event has left.
     */
    public function aRepeatAfterDeliveryIsDeliveredOnceMoreUnderTheSameId(): void
    {
        $publisher = new RecordingPublisher();
        $worker = new Processor($this->storage, $publisher, new RetryPolicy(), new SystemClock());

        $id = $this->inTransaction($this->pay(...));
        $worker->process();
        $worker->process();

        Assert::same(\count($publisher->published), 1);

        $this->inTransaction($this->pay(...));
        $worker->process();
        [$first, $again] = $publisher->published;

        Assert::same([$first->getId(), $again->getId()], [$id, $id]);
        Assert::same(json_decode($again->getPayload(), associative: true), json_decode($first->getPayload(), associative: true));
    }

    public function anEventGoesAwayWithTheOrder(): void
    {
        $this->pdo->beginTransaction();
        $this->pdo->exec("INSERT INTO ab_testing_orders (id, attempts) VALUES ('order-1', 1)");
        $id = $this->pay();
        $this->pdo->rollBack();

        Assert::null($this->storage->getById($id));
    }

    private function pay(): string
    {
        return (string) $this->abTesting->convert(
            source: $this->abTesting->assign('checkout', 'Пётр/7'),
            goal: 'purchase',
            key: 'order-1',
            value: new ConversionValue(1999, 'EUR'),
            occurredAt: $this->paidAt,
        )?->eventId;
    }

    /**
     * @param callable(): string $work
     */
    private function inTransaction(callable $work): string
    {
        $this->pdo->beginTransaction();
        $result = $work();
        $this->pdo->commit();

        return $result;
    }
}
