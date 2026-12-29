<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Outbox\Benchmarks;

use DateTimeImmutable;
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;
use Rasuvaeff\AbTesting\SystemClock;
use Rasuvaeff\Outbox\InMemoryStorage;
use Rasuvaeff\Outbox\Outbox;
use Testo\Bench;

/**
 * What an event costs on its way to the storage, next to the choice of the
 * variant that comes before it.
 */
final class OutboxTrackerBench
{
    #[Bench(callables: ['assignAndConvert' => [self::class, 'assignAndConvert']], calls: 1_000, iterations: 10)]
    public static function assign(): string
    {
        return self::abTesting()->assign('checkout', 'user-42')->variant;
    }

    public static function assignAndConvert(): ?string
    {
        // one key: the storage stays the same size
        return self::abTesting()->convert(
            source: self::abTesting()->assign('checkout', 'user-42'),
            goal: 'purchase',
            key: 'order-1',
            occurredAt: new DateTimeImmutable('2026-12-29 UTC'),
        )?->eventId;
    }

    private static function abTesting(): AbTesting
    {
        static $abTesting = null;

        return $abTesting ??= new AbTesting(
            experiments: new ConfigExperimentProvider([
                'checkout' => ['variants' => ['control' => 50, 'green' => 50], 'fallbackVariant' => 'control'],
            ]),
            tracker: new OutboxTracker(new Outbox(new InMemoryStorage(), new SystemClock())),
        );
    }
}
