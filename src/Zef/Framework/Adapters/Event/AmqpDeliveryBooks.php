<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Event\DeliveryEntryId;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;
use Zef\Framework\Event\DrainTrace;
use Zef\Framework\Event\DrainTraceEncoder;
use Zef\Framework\Event\ListenerIdentity;

/**
 * The AMQP-backed delivery store's books' composition fold: the
 * regime's whole book family -- the attribution, the containment,
 * the journal and the per-entry dead lane -- composed once and
 * answered as one unit, the same composition the Redis answer's
 * own books fold spells ({@see RedisDeliveryBooks}). Each inner
 * fold keeps its own question; this fold owns only the
 * composition, the way the difficulty ceiling's own EA11a
 * doctrine demands -- the store facade above it composes the
 * entry lifecycle and this fold alone, never the ten
 * constructions the facade's own ceiling refused.
 */
final readonly class AmqpDeliveryBooks
{
    private AmqpDeliveryAttribution $amqpDeliveryAttribution;

    private AmqpDeliveryQuarantine $amqpDeliveryQuarantine;

    private AmqpDeliveryJournal $amqpDeliveryJournal;

    private AmqpDeliveryDeadLane $amqpDeliveryDeadLane;

    public function __construct(
        AmqpQueueDeclaration $amqpQueueDeclaration,
        AmqpDeliveryQueues $amqpDeliveryQueues,
        AmqpDeliveryGet $amqpDeliveryGet,
        AmqpDeliveryTransaction $amqpDeliveryTransaction,
        AmqpDeliveryAck $amqpDeliveryAck,
    ) {
        $this->amqpDeliveryAttribution = new AmqpDeliveryAttribution(
            $amqpQueueDeclaration,
            $amqpDeliveryQueues,
            $amqpDeliveryGet,
            $amqpDeliveryTransaction,
            $amqpDeliveryAck,
        );
        $this->amqpDeliveryQuarantine = new AmqpDeliveryQuarantine(
            $amqpQueueDeclaration,
            $amqpDeliveryQueues,
            $amqpDeliveryTransaction,
        );
        $this->amqpDeliveryJournal = new AmqpDeliveryJournal(
            $amqpQueueDeclaration,
            $amqpDeliveryQueues,
            $amqpDeliveryTransaction,
            new DrainTraceEncoder(),
        );
        $this->amqpDeliveryDeadLane = new AmqpDeliveryDeadLane(
            $amqpQueueDeclaration,
            $amqpDeliveryQueues,
            $amqpDeliveryGet,
            $amqpDeliveryTransaction,
            $amqpDeliveryAck,
            new DeliveryEnvelopeEncoder(),
        );
    }

    /**
     * Records the spent entry's whole story on the entry's own dead
     * lane -- the rewrite walk keeping the lane at exactly the
     * latest story.
     *
     * @throws InvalidArgumentException when the broker refuses the walk
     */
    public function deadLetter(
        DeliveryEnvelope $deliveryEnvelope,
        string $failureClass,
        string $failureMessage,
        int $deadAt,
    ): void {
        $this->amqpDeliveryDeadLane->deadLetter(
            $deliveryEnvelope,
            $failureClass,
            $failureMessage,
            $deadAt,
        );
    }

    /**
     * Attributes one spent entry's death to the listener's
     * identity.
     */
    public function recordAttributedDeath(
        DeliveryEntryId $deliveryEntryId,
        ListenerIdentity $listenerIdentity,
    ): void {
        $this->amqpDeliveryAttribution->recordAttributedDeath(
            $deliveryEntryId,
            $listenerIdentity,
        );
    }

    /**
     * How many DISTINCT entries' deaths the book attributes to the
     * listener's identity.
     */
    public function deadLettersAttributedTo(ListenerIdentity $listenerIdentity): int
    {
        return $this->amqpDeliveryAttribution->deadLettersAttributedTo($listenerIdentity);
    }

    /**
     * Records the containment act -- the sentinel landed on the
     * identity's own quarantine lane.
     */
    public function quarantineListener(
        ListenerIdentity $listenerIdentity,
        int $quarantinedAt,
    ): void {
        $this->amqpDeliveryQuarantine->quarantineListener($listenerIdentity, $quarantinedAt);
    }

    /**
     * Whether the identity is quarantined -- the filter every
     * future defer reads.
     */
    public function isListenerQuarantined(ListenerIdentity $listenerIdentity): bool
    {
        return $this->amqpDeliveryQuarantine->isListenerQuarantined($listenerIdentity);
    }

    /**
     * Appends one completed pass's trace to the journal lane.
     */
    public function recordDrainOutcome(DrainTrace $drainTrace): void
    {
        $this->amqpDeliveryJournal->recordDrainOutcome($drainTrace);
    }
}
