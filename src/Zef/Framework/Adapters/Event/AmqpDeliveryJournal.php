<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Zef\Framework\Event\DrainTrace;
use Zef\Framework\Event\DrainTraceEncoder;

/**
 * The AMQP-backed delivery store's drain journal: one record per
 * completed pass, appended to the journal queue in the order the
 * passes completed -- the Event lane's own encoder spelling the
 * record, the same bytes the file journal writes and the Redis
 * list carries, so the trace is the trace either side of the store
 * choice. The lane is the operator's to consume: a queue an
 * operator's own tooling reads, exactly the way the broker's own
 * dead-letter exchanges spell their operator lanes.
 */
final readonly class AmqpDeliveryJournal
{
    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryTransaction $amqpDeliveryTransaction,
        private DrainTraceEncoder $drainTraceEncoder,
    ) {
    }

    /**
     * Appends one completed pass's trace to the journal lane -- a
     * pass that did not complete writes no trace, the caller's own
     * discipline the port's docblock spells.
     */
    public function recordDrainOutcome(DrainTrace $drainTrace): void
    {
        $drainsQueue = $this->amqpDeliveryQueues->drains();
        $this->amqpQueueDeclaration->ensure($drainsQueue);
        $this->amqpDeliveryTransaction->carryOne(
            $drainsQueue,
            $this->drainTraceEncoder->encode($drainTrace),
        );
    }
}
