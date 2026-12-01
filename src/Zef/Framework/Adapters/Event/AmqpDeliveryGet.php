<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;

/**
 * The AMQP-backed delivery store's get fold: one basic.get
 * answered -- the ask carried with the no-ack flag always false
 * (the unacked hold IS the claim, the exclusivity the port's
 * cross-process answer owns), and the answer one of two shapes:
 * the get-ok whose held delivery identity the ack will echo, the
 * content frames after it reassembled into the record the Event
 * lane's decoder spells, or the get-empty the queue's own end
 * answers. The get-ok's redelivered flag rides into the delivery
 * record the way the wire family carries it -- spelled by the
 * engine, never consulted by the claim: the record the body
 * carries is the authority, and a redelivery the broker spells is
 * the at-least-once duplicate's own mark.
 */
final readonly class AmqpDeliveryGet
{
    private const string AWAITED_CONTEXT = 'the held delivery was awaited';

    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
        private AmqpDeliveryContent $amqpDeliveryContent,
    ) {
    }

    /**
     * The next delivery one queue holds -- null when the queue's
     * ready lane is empty.
     *
     * @param string $queue the queue's own name
     *
     * @throws InvalidArgumentException when the broker refuses the
     *                                  ask, or the content the answer carried refuses
     */
    public function next(string $queue): ?AmqpDelivery
    {
        $this->amqpDeliveryConnection->writeMethod(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            $this->amqpDeliveryConnection->methodEncoder()->basicGet($queue),
        );

        [$amqpMethod, $answerArguments] = $this->amqpDeliveryConnection->awaitMethod(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            self::AWAITED_CONTEXT,
            AmqpMethod::of('basic.get-ok'),
            AmqpMethod::of('basic.get-empty'),
        );

        if ($amqpMethod->equals(AmqpMethod::of('basic.get-empty'))) {
            return null;
        }

        $amqpGetOk = new AmqpMethodDecoder()->basicGetOk($answerArguments);

        return new AmqpDelivery(
            $amqpGetOk->deliveryTag(),
            $amqpGetOk->redelivered(),
            $this->amqpDeliveryContent->body(
                AmqpDeliveryConnection::CHANNEL_CLAIM,
                self::AWAITED_CONTEXT,
            ),
        );
    }
}
