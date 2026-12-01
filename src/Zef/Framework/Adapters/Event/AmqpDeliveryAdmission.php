<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;

/**
 * The AMQP-backed delivery store's admission fold: how a batch of
 * envelopes becomes pending messages -- the capacity backpressure
 * read from the pending queue's own truth (the declare-ok's
 * message count -- the ready messages -- plus the holds this
 * channel still carries, the whole batch or none, the counts
 * spelled, the in-process arm's own doctrine), then the batch
 * landed as ONE unit over the broker's own transaction (the
 * Redis answer's optimistic compensation retired: the commit is
 * the broker's own all-or-nothing, and a batch the broker cannot
 * hold whole lands none of its records).
 *
 * The capacity's occupied half is the store's honest count: the
 * ready messages the broker answers plus the holds this channel
 * carries -- a deployment with several drainers reads another
 * drainer's in-flight holds only through the broker's own session
 * boundary, the requeue the wire's end spells returning them to
 * the ready count, so the judgment is exact for the single-drainer
 * deployment and honest-conservative for the fleet (the recorded
 * divergence, the same shape the pending count spells).
 */
final readonly class AmqpDeliveryAdmission
{
    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryTransaction $amqpDeliveryTransaction,
        private AmqpDeliveryHolds $amqpDeliveryHolds,
        private DeliveryEnvelopeEncoder $deliveryEnvelopeEncoder,
        private int $capacity,
    ) {
        if ($this->capacity < 1) {
            throw new InvalidArgumentException(
                "A delivery store's capacity must be at least one, got "
                . $this->capacity . '.',
            );
        }
    }

    /**
     * Admits a batch of entries as one unit.
     *
     * @param DeliveryEnvelope ...$envelopes the entries one durable defer produced
     *
     * @throws InvalidArgumentException when the batch would push the
     *                                  store past its capacity, or the broker cannot hold it whole
     */
    public function admit(DeliveryEnvelope ...$envelopes): void
    {
        $demanded = \count($envelopes);
        $occupied = $this->amqpQueueDeclaration->ensure(
            $this->amqpDeliveryQueues->pending(),
        )->messageCount() + $this->amqpDeliveryHolds->count();

        if ($occupied + $demanded > $this->capacity) {
            throw new InvalidArgumentException(
                'The delivery store is full: capacity ' . $this->capacity
                . ', occupied ' . $occupied . ', demanded ' . $demanded
                . ' -- drain before deferring more.',
            );
        }

        $this->amqpDeliveryTransaction->carryAll(
            $this->amqpDeliveryQueues->pending(),
            $this->records(...$envelopes),
        );
    }

    /**
     * Writes one retry entry -- the answer a failed delivery
     * became. Not an admission: no capacity is demanded, because
     * the work the retry continues is work the store already
     * answered for.
     *
     * @throws InvalidArgumentException when the broker cannot hold the entry
     */
    public function requeue(DeliveryEnvelope $deliveryEnvelope): void
    {
        $this->amqpDeliveryTransaction->carryOne(
            $this->amqpDeliveryQueues->pending(),
            $this->deliveryEnvelopeEncoder->encode($deliveryEnvelope),
        );
    }

    /**
     * The batch's own records, in batch order.
     *
     * @param DeliveryEnvelope ...$envelopes the entries one durable defer produced
     *
     * @return list<string> the envelopes' JSON records
     */
    private function records(DeliveryEnvelope ...$envelopes): array
    {
        $records = [];

        foreach ($envelopes as $envelope) {
            $records[] = $this->deliveryEnvelopeEncoder->encode($envelope);
        }

        return $records;
    }
}
