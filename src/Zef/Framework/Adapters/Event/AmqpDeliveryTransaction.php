<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpMethod;

/**
 * The AMQP-backed delivery store's write unit: one record, or a
 * whole batch, landed on the transactional channel as ONE unit
 * -- the publish frames buffered, the tx.commit that flushes them
 * awaited, so a batch the broker cannot hold whole lands none of
 * its records. The Redis answer spelled the same doctrine
 * optimistically (a refused mid-write batch compensated whole,
 * the compensation itself refusing when it strands); the broker's
 * own transaction answers it natively -- the commit is the
 * broker's own all-or-nothing, the compensation retired, the
 * honest improvement recorded rather than carried over.
 *
 * The commit is one per unit: the admission's whole batch rides
 * one commit, a single record rides its own, and an empty batch
 * demands none -- a commit that flushes nothing is a round trip
 * the store never spends.
 */
final readonly class AmqpDeliveryTransaction
{
    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
        private AmqpDeliveryPublish $amqpDeliveryPublish,
    ) {
    }

    /**
     * Lands one record as its own unit.
     *
     * @param string $queue the queue's own name
     * @param string $body  the record's own bytes
     *
     * @throws InvalidArgumentException when the broker refuses the
     *                                  commit
     */
    public function carryOne(string $queue, string $body): void
    {
        $this->amqpDeliveryPublish->carry(
            AmqpDeliveryConnection::CHANNEL_TRANSACTIONAL,
            $queue,
            $body,
        );
        $this->commit();
    }

    /**
     * Lands a whole batch as one unit -- every record buffered,
     * the one commit the broker answers all-or-nothing.
     *
     * @param string       $queue  the queue's own name
     * @param list<string> $bodies the batch's records, in order
     *
     * @throws InvalidArgumentException when the broker refuses the
     *                                  commit
     */
    public function carryAll(string $queue, array $bodies): void
    {
        if ($bodies === []) {
            return;
        }

        foreach ($bodies as $body) {
            $this->amqpDeliveryPublish->carry(
                AmqpDeliveryConnection::CHANNEL_TRANSACTIONAL,
                $queue,
                $body,
            );
        }

        $this->commit();
    }

    /**
     * Flushes the buffered publishes -- the broker's own
     * all-or-nothing answer.
     *
     * @throws InvalidArgumentException when the broker refuses the commit
     */
    private function commit(): void
    {
        $this->amqpDeliveryConnection->writeMethod(
            AmqpDeliveryConnection::CHANNEL_TRANSACTIONAL,
            $this->amqpDeliveryConnection->methodEncoder()->txCommit(),
        );
        $this->amqpDeliveryConnection->awaitMethod(
            AmqpDeliveryConnection::CHANNEL_TRANSACTIONAL,
            'the transactional commit was awaited',
            AmqpMethod::of('tx.commit-ok'),
        );
    }
}
