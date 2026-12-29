<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Outbox\Tests\Support;

use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\PublisherInterface;

final class RecordingPublisher implements PublisherInterface
{
    /** @var list<OutboxMessage> */
    public array $published = [];

    #[\Override]
    public function publish(OutboxMessage $message): void
    {
        $this->published[] = $message;
    }
}
