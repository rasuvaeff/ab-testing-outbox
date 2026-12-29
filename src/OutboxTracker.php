<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Outbox;

use Rasuvaeff\AbTesting\Event\ConversionEvent;
use Rasuvaeff\AbTesting\Event\EventSerializer;
use Rasuvaeff\AbTesting\Event\EventType;
use Rasuvaeff\AbTesting\Event\ExposureEvent;
use Rasuvaeff\AbTesting\Event\RefundEvent;
use Rasuvaeff\AbTesting\Tracking\EventTracker;
use Rasuvaeff\Outbox\Outbox;

/**
 * Records every event as a message of the outbox. Inside a transaction the event
 * and the order it belongs to are saved together or not at all.
 *
 * The id of the message is the id of the event. An order reported twice is one
 * message: the second replaces the first, which does not break the transaction,
 * and if the first is already delivered, it is delivered once more under the same
 * event id.
 *
 * @api
 */
final readonly class OutboxTracker implements EventTracker
{
    private EventSerializer $serializer;

    public function __construct(
        private Outbox $outbox,
    ) {
        $this->serializer = new EventSerializer();
    }

    #[\Override]
    public function trackExposure(ExposureEvent $event): ExposureEvent
    {
        $this->record(EventType::Exposure, $this->serializer->exposure($event), $event->experiment);

        return $event;
    }

    #[\Override]
    public function trackConversion(ConversionEvent $event): void
    {
        $this->record(EventType::Conversion, $this->serializer->conversion($event), $event->experiment);
    }

    #[\Override]
    public function trackRefund(RefundEvent $event): void
    {
        $this->record(EventType::Refund, $this->serializer->refund($event), aggregateId: null);
    }

    /**
     * @param array{event_id: non-empty-string, ...<string, scalar|null>} $row
     */
    private function record(EventType $type, array $row, ?string $aggregateId): void
    {
        $this->outbox->record(
            type: $type->value,
            payload: json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            aggregateId: $aggregateId,
            id: $row['event_id'],
        );
    }
}
