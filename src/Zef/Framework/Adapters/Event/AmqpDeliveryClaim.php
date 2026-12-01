<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Event\DeliveryEnvelope;

/**
 * The AMQP-backed delivery store's claim walk: the due entries
 * THIS drainer holds exclusively, at the given now -- the unacked
 * holds the broker minted, the exclusivity the port's
 * cross-process answer owns (a message held by one channel is
 * invisible to every other drainer's get, and the broker's own
 * session boundary -- the requeue the wire's end spells -- is
 * the visibility timeout: no knob spells it, the broker owns it,
 * the recorded answer to the claim-timeout question the database
 * word's knob answers).
 *
 * The walk is bounded by the queue's own truth -- the message
 * count the declare answered at the walk's opening -- and each
 * get is judged by the record it carries ({@see
 * AmqpDeliveryCycle}): the envelope's own ready-at, read from the
 * body the broker held. The order the walk answers is the
 * queue's own -- the recorded divergence the DU9 doctrine answers
 * honestly over a broker whose only index is admission order: the
 * ready-at judgment rides the payload, and the identity tiebreak
 * is the broker's own, never a second index the family's declare
 * deliberately does not spell.
 */
final readonly class AmqpDeliveryClaim
{
    private AmqpDeliveryCycle $amqpDeliveryCycle;

    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryGet $amqpDeliveryGet,
        AmqpDeliveryPublish $amqpDeliveryPublish,
        AmqpDeliveryAck $amqpDeliveryAck,
        private AmqpDeliveryHolds $amqpDeliveryHolds,
    ) {
        $this->amqpDeliveryCycle = new AmqpDeliveryCycle(
            $this->amqpDeliveryQueues,
            $amqpDeliveryPublish,
            $amqpDeliveryAck,
        );
    }

    /**
     * The due entries this drainer holds exclusively at the given
     * now -- a READ, never a removal: the entries stay held until
     * they are settled, which is what makes a crash between
     * taking and answering a redelivery instead of a loss.
     *
     * @return list<DeliveryEnvelope> the due envelopes, the queue's own order
     *
     * @throws InvalidArgumentException when the broker refuses the
     *                                  walk, or a record the queue held refuses to decode
     */
    public function takeDue(int $now): array
    {
        $walkBound = $this->amqpQueueDeclaration->ensure(
            $this->amqpDeliveryQueues->pending(),
        )->messageCount();
        $envelopes = [];

        for ($walked = 0; $walked < $walkBound; ++$walked) {
            $amqpDelivery = $this->amqpDeliveryGet->next(
                $this->amqpDeliveryQueues->pending(),
            );

            if (!$amqpDelivery instanceof AmqpDelivery) {
                break;
            }

            $deliveryEnvelope = $this->amqpDeliveryCycle->decode($amqpDelivery);

            if (!$this->amqpDeliveryCycle->isDue($deliveryEnvelope, $now)) {
                $this->amqpDeliveryCycle->cycle($deliveryEnvelope, $amqpDelivery->deliveryTag());

                continue;
            }

            $this->amqpDeliveryHolds->hold(
                $deliveryEnvelope->entryId(),
                $amqpDelivery->deliveryTag(),
            );
            $envelopes[] = $deliveryEnvelope;
        }

        return $envelopes;
    }
}
