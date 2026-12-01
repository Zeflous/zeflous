<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Zef\Framework\Event\DeliveryEntryId;

/**
 * The AMQP-backed delivery store's held-delivery book: the
 * channel-scoped delivery tags the claim walk's holds spell, keyed
 * by the entries' own identities -- the session state the settle
 * walks. A tag minted by a get on the claim channel lives only as
 * long as the wire that minted it: the broker requeues every held
 * delivery the wire's end spells, so the book is deliberately the
 * channel's own memory and nothing wider -- a fresh store starts
 * with no holds, and the entries the dead wire requeued are the
 * next drainer's to claim again, never this book's to remember.
 *
 * The book keys the entry's own identity, never the tag: the
 * settle call arrives as the envelope the drain spent, and the
 * store's answer is the tag that envelope's hold carries -- a
 * settle for an entry the book does not hold is the idempotent
 * no-op the port's own doctrine already assumes, spelled here as
 * the absence the settle walk skips quietly.
 */
final class AmqpDeliveryHolds
{
    /** @var array<string, int> the held tags, keyed by the entries' own identities */
    private array $holds = [];

    /**
     * Records one hold -- the tag the claim's get minted for the
     * entry.
     */
    public function hold(DeliveryEntryId $deliveryEntryId, int $deliveryTag): void
    {
        $this->holds[$deliveryEntryId->spelling()] = $deliveryTag;
    }

    /**
     * The tag one entry's hold carries -- null the entry this book
     * does not hold, the settle walk's own no-op arm.
     */
    public function tagOf(DeliveryEntryId $deliveryEntryId): ?int
    {
        return $this->holds[$deliveryEntryId->spelling()] ?? null;
    }

    /**
     * Releases one hold -- the settle's own bookkeeping, the tag
     * spent on the ack the broker answered.
     */
    public function release(DeliveryEntryId $deliveryEntryId): void
    {
        unset($this->holds[$deliveryEntryId->spelling()]);
    }

    /**
     * How many entries this channel holds -- the pending lane's
     * own half of the count the capacity judgment and the pending
     * count read.
     */
    public function count(): int
    {
        return \count($this->holds);
    }
}
