<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeDecoder;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;

/**
 * The AMQP-backed delivery store's claim judgment fold: the
 * per-delivery half of the claim walk -- the record the broker
 * held decoded into the envelope it spelled (a corrupt or foreign
 * body refused by the tag it held at), the due judgment the
 * envelope's own ready-at answers, and the not-yet-due cycle the
 * judgment's other arm spells: the record republished to the
 * queue's own tail over the immediate claim channel, then the
 * held original finished -- the answer written first, the question
 * settled second, the duplicate-on-crash the at-least-once
 * doctrine owns. Split from the walk the same ceiling every
 * slice's folds answer (the EA11a doctrine).
 */
final readonly class AmqpDeliveryCycle
{
    private DeliveryEnvelopeEncoder $deliveryEnvelopeEncoder;

    private DeliveryEnvelopeDecoder $deliveryEnvelopeDecoder;

    public function __construct(
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryPublish $amqpDeliveryPublish,
        private AmqpDeliveryAck $amqpDeliveryAck,
    ) {
        $this->deliveryEnvelopeEncoder = new DeliveryEnvelopeEncoder();
        $this->deliveryEnvelopeDecoder = new DeliveryEnvelopeDecoder();
    }

    /**
     * Whether one walked record's own ready-at moment has arrived
     * at the walk's now.
     */
    public function isDue(DeliveryEnvelope $deliveryEnvelope, int $now): bool
    {
        return $deliveryEnvelope->readyAt() <= $now;
    }

    /**
     * Cycles one not-yet-due entry -- the record republished to the
     * queue's own tail, then the held original finished.
     */
    public function cycle(DeliveryEnvelope $deliveryEnvelope, int $deliveryTag): void
    {
        $this->amqpDeliveryPublish->carry(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            $this->amqpDeliveryQueues->pending(),
            $this->deliveryEnvelopeEncoder->encode($deliveryEnvelope),
        );
        $this->amqpDeliveryAck->ack($deliveryTag);
    }

    /**
     * Decodes one held record into the envelope it spelled,
     * refusing the corrupt or foreign body by the tag the broker
     * held it at -- the hold stays held, the queue's own member
     * until the wire's end requeues it and the operator drains the
     * record deliberately.
     *
     * @throws InvalidArgumentException when the record refuses to decode
     */
    public function decode(AmqpDelivery $amqpDelivery): DeliveryEnvelope
    {
        try {
            return $this->deliveryEnvelopeDecoder->decode($amqpDelivery->body());
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw new InvalidArgumentException(
                'The delivery record the broker held at delivery tag '
                . $amqpDelivery->deliveryTag() . ' is refused: '
                . $invalidArgumentException->getMessage(),
                0,
                $invalidArgumentException,
            );
        }
    }
}
