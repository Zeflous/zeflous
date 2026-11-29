<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Zef\Framework\Event\ListenerIdentity;

/**
 * The AMQP-backed delivery store's containment book: one
 * quarantine queue per listener identity, the containment act a
 * sentinel message landed on it, the membership the queue's own
 * holding of at least one message. The act is idempotent in
 * effect: an already-quarantined identity's queue holds the
 * sentinel, and one more sentinel appended by an at-least-once
 * duplicate changes nothing the membership reads -- the duplicate
 * is inert to a count that only ever asks whether the lane is
 * held at all, the same honest shape the attribution book's
 * duplicate answers with a distinct count.
 *
 * The sentinel's body carries the quarantined-at moment the port
 * hands in -- the one story the operator reads from the lane the
 * membership is spelled on (the Redis answer's set carries no
 * value to carry it with; a queue message is a body the operator
 * reads for free). The containment itself stays the membership
 * alone: restoring a listener is the operator's own judgment,
 * the queue is theirs to drain, never the regime's to lift.
 */
final readonly class AmqpDeliveryQuarantine
{
    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryTransaction $amqpDeliveryTransaction,
    ) {
    }

    /**
     * Records the containment act -- the sentinel landed on the
     * identity's own quarantine queue, as one unit.
     */
    public function quarantineListener(
        ListenerIdentity $listenerIdentity,
        int $quarantinedAt,
    ): void {
        $quarantineQueue = $this->amqpDeliveryQueues->quarantined($listenerIdentity);
        $this->amqpQueueDeclaration->ensure($quarantineQueue);
        $this->amqpDeliveryTransaction->carryOne(
            $quarantineQueue,
            (string) $quarantinedAt,
        );
    }

    /**
     * Whether the identity is quarantined -- the filter every
     * future defer reads. The read spells the queue's own ensure
     * posture (the declare is never a probe, the wire family's own
     * doctrine): a read of a book no containment ever wrote
     * creates the empty queue and answers zero -- the membership
     * the containment's own absence spells, honestly.
     */
    public function isListenerQuarantined(ListenerIdentity $listenerIdentity): bool
    {
        return $this->amqpQueueDeclaration->ensure(
            $this->amqpDeliveryQueues->quarantined($listenerIdentity),
        )->messageCount() >= 1;
    }
}
