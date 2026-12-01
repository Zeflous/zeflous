<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpDeclareOk;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;

/**
 * The AMQP-backed delivery store's queue-ensure fold: one queue
 * declared idempotently on the claim channel -- the store's own
 * ensures posture, never an existence probe (the wire family's
 * own doctrine: the declare's passive flag is always false,
 * because the family spells one posture alone), the declare-ok
 * the broker answers carrying the queue's own name and the two
 * counts the store's judgments read: the message count the
 * capacity judgment, the claim walk's bound and the pending lane
 * answer, and the consumer count the grammar always carries and
 * the store never consults.
 *
 * An absent queue declared is a queue created -- durable,
 * non-exclusive, non-auto-deleting, the standing lane the
 * `queueDeclare` encoder spells -- and a queue already standing
 * is answered, not disturbed: the ensure is idempotent by the
 * protocol's own promise, so every verb's first step may spell it
 * without cost, and the read that answers the count may itself
 * create the empty book it then answers zero for -- the
 * ensures posture's own honest shape, recorded rather than
 * papered over.
 */
final readonly class AmqpQueueDeclaration
{
    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
    ) {
    }

    /**
     * Ensures one queue stands, answering the counts it held at
     * the declare.
     *
     * @param string $queue the queue's own name, the vocabulary fold's spelling
     *
     * @throws InvalidArgumentException when the broker refuses the declare
     */
    public function ensure(string $queue): AmqpDeclareOk
    {
        $this->amqpDeliveryConnection->writeMethod(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            $this->amqpDeliveryConnection->methodEncoder()->queueDeclare($queue, true),
        );

        [, $declareOkArguments] = $this->amqpDeliveryConnection->awaitMethod(
            AmqpDeliveryConnection::CHANNEL_CLAIM,
            "the queue '{$queue}' was ensured",
            AmqpMethod::of('queue.declare-ok'),
        );

        return new AmqpMethodDecoder()->queueDeclareOk(
            $declareOkArguments,
        );
    }
}
