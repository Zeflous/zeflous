<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

/**
 * The AMQP-backed delivery store's finished-hold fold: one held
 * delivery tag acked on the claim channel that minted it -- the
 * settle's whole verb, the ack the broker answers with no reply of
 * its own. The multiple flag stays false always (the ack spells
 * one tag at a time, exactly the way the encoder's own docblock
 * records), and the ack rides the claim channel alone: a tag is
 * channel-scoped by the protocol's own grammar, so the channel
 * that minted the hold is the only channel whose ack can finish
 * it.
 */
final readonly class AmqpDeliveryAck
{
    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
    ) {
    }

    /**
     * Finishes one held delivery -- the tag the broker minted for
     * the get whose hold the settle spends.
     *
     * @param int $deliveryTag the held delivery's own tag
     */
    public function ack(int $deliveryTag): void
    {
        $this->amqpDeliveryConnection->writeMethod(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            $this->amqpDeliveryConnection->methodEncoder()->basicAck($deliveryTag),
        );
    }
}
