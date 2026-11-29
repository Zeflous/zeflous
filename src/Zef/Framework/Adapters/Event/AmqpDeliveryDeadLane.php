<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;

/**
 * The AMQP-backed delivery store's dead lane: one queue per spent
 * entry, keyed by the entry's own identity -- the operator's lane
 * for the entry's whole story, the way the broker's own
 * dead-letter exchanges spell theirs. The story is written
 * through a rewrite walk: the lane's every held story consumed
 * first, the new story landed as its own unit, then the held
 * originals finished -- so the lane holds exactly the LATEST
 * story, and the same entry dead-lettered twice (the at-least-once
 * duplicate's own shape) rewrites the story rather than doubling
 * it. The walk's own crash window -- the new story landed, the
 * originals not yet finished -- costs a duplicate the operator
 * reads past, never a lost story: the answer-first ordering, the
 * same ordering the claim walk's cycle spells.
 */
final readonly class AmqpDeliveryDeadLane
{
    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryGet $amqpDeliveryGet,
        private AmqpDeliveryTransaction $amqpDeliveryTransaction,
        private AmqpDeliveryAck $amqpDeliveryAck,
        private DeliveryEnvelopeEncoder $deliveryEnvelopeEncoder,
    ) {
    }

    /**
     * Records the spent entry's whole story on the entry's own
     * dead lane -- the entry's record, the failure's class and
     * message, and the dead-at moment.
     *
     * @throws InvalidArgumentException when the broker refuses the walk
     */
    public function deadLetter(
        DeliveryEnvelope $deliveryEnvelope,
        string $failureClass,
        string $failureMessage,
        int $deadAt,
    ): void {
        $deadQueue = $this->amqpDeliveryQueues->dead(
            $deliveryEnvelope->entryId(),
        );
        $walkBound = $this->amqpQueueDeclaration->ensure($deadQueue)->messageCount();
        $held = [];

        for ($walked = 0; $walked < $walkBound; ++$walked) {
            $amqpDelivery = $this->amqpDeliveryGet->next($deadQueue);

            if (!$amqpDelivery instanceof AmqpDelivery) {
                break;
            }

            $held[] = $amqpDelivery;
        }

        $this->amqpDeliveryTransaction->carryOne(
            $deadQueue,
            $this->deliveryEnvelopeEncoder->encodeDeadLetter(
                $deliveryEnvelope,
                $failureClass,
                $failureMessage,
                $deadAt,
            ),
        );

        foreach ($held as $amqpDelivery) {
            $this->amqpDeliveryAck->ack($amqpDelivery->deliveryTag());
        }
    }
}
