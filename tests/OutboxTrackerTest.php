<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Outbox\Tests;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\DimensionAllowList;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;
use Rasuvaeff\AbTesting\Outbox\Tests\Support\FrozenClock;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\Outbox\InMemoryStorage;
use Rasuvaeff\Outbox\Outbox;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStatus;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
#[Covers(OutboxTracker::class)]
final class OutboxTrackerTest
{
    private InMemoryStorage $storage;

    private EventTracker $tracker;

    private AbTesting $abTesting;

    private DateTimeImmutable $paidAt;

    #[BeforeTest]
    public function setUp(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-29 10:20:30.123 UTC'));
        $this->storage = new InMemoryStorage();
        $this->tracker = new OutboxTracker(new Outbox($this->storage, $clock));
        $this->abTesting = new AbTesting(
            experiments: new ConfigExperimentProvider([
                'checkout' => ['variants' => ['control' => 0, 'green' => 1], 'fallbackVariant' => 'control'],
            ]),
            tracker: $this->tracker,
            dimensions: new DimensionAllowList('path'),
            clock: $clock,
        );
        $this->paidAt = new DateTimeImmutable('2026-12-29 10:19:00 UTC');
    }

    /**
     * The whole row of the contract, readable as it is: the exporter puts it into
     * a table without looking inside.
     */
    public function recordsAnExposure(): void
    {
        $exposure = $this->abTesting->expose(
            $this->abTesting->assign('checkout', 'Пётр/7', new AssignmentContext(attributes: ['path' => '/корзина'])),
        );
        $message = $this->message((string) $exposure?->eventId);

        Assert::same($message->getType(), 'ab.exposure.v1');
        Assert::same($message->getAggregateId(), 'checkout');
        Assert::same($message->getStatus(), OutboxStatus::Pending);
        Assert::string($message->getPayload())->contains('"subject_id":"Пётр/7"');
        Assert::same(json_decode($message->getPayload(), associative: true), [
            'v' => 1,
            'event_id' => $exposure?->eventId,
            'occurred_at' => '2026-12-29 10:20:30.123',
            'experiment' => 'checkout',
            'variant' => 'green',
            'subject_id' => 'Пётр/7',
            'decision_reason' => 'assigned',
            'assignment_source' => 'computed',
            'allocation_id' => $exposure?->allocationId,
            'variant_weight' => 1,
            'total_weight' => 1,
            'environment' => '',
            'dimensions' => '{"path":"/корзина"}',
        ]);
    }

    public function recordsAConversion(): void
    {
        $conversion = $this->abTesting->convert(
            source: $this->abTesting->assign('checkout', 'user-1'),
            goal: 'purchase',
            key: 'order/1',
            value: new ConversionValue(1999, 'EUR'),
            occurredAt: $this->paidAt,
        );
        $message = $this->message((string) $conversion?->eventId);

        Assert::same($message->getType(), 'ab.conversion.v1');
        Assert::same($message->getAggregateId(), 'checkout');
        Assert::string($message->getPayload())->contains('"conversion_key":"order/1","value_minor":1999,"currency":"EUR"');
    }

    /**
     * A refund names an order, not an experiment.
     */
    public function recordsARefund(): void
    {
        $refund = $this->abTesting->refund('order-1', 'refund-1', new ConversionValue(500, 'EUR'), $this->paidAt);
        $message = $this->message($refund->eventId);

        Assert::same($message->getType(), 'ab.refund.v1');
        Assert::null($message->getAggregateId());
        Assert::same(json_decode($message->getPayload(), associative: true), [
            'v' => 1,
            'event_id' => $refund->eventId,
            'occurred_at' => '2026-12-29 10:19:00.000',
            'conversion_key' => 'order-1',
            'value_minor' => 500,
            'currency' => 'EUR',
        ]);
    }

    public function anOrderReportedTwiceIsOneMessage(): void
    {
        foreach ([1, 2] as $_) {
            $this->abTesting->convert(
                source: $this->abTesting->assign('checkout', 'user-1'),
                goal: 'purchase',
                key: 'order-1',
                occurredAt: $this->paidAt,
            );
            $this->abTesting->refund('order-1', 'refund-1', new ConversionValue(500, 'EUR'), $this->paidAt);
        }

        Assert::same($this->storage->stats()->pending, 2);
    }

    public function answersWithTheRecordedExposure(): void
    {
        $exposure = $this->abTesting->expose($this->abTesting->assign('checkout', 'user-1'));

        Assert::notNull($exposure);
        Assert::same($this->tracker->trackExposure($exposure), $exposure);
    }

    private function message(string $id): OutboxMessage
    {
        $message = $this->storage->getById($id);
        Assert::notNull($message);

        return $message;
    }
}
