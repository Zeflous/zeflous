<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Event\DeliveryEntryId;
use Zef\Framework\Event\ListenerIdentity;

/**
 * The AMQP-backed delivery store's attribution book: one message
 * per attributed entry, published to the listener's own
 * attribution queue, the body the entry's own identity -- so the
 * at-least-once re-attribution of a crashed pass appends a
 * duplicate the COUNT never reads twice. The count is a walk over
 * the book the broker holds: the queue's messages got and held,
 * every DISTINCT entry identity counted once, then every message
 * restored as one unit over the transactional channel -- the
 * broker's own atomicity answering the restore -- before the held
 * originals finish. The restore's own crash window (the commit
 * landed, the acks not) duplicates the book's members rather than
 * losing them, and a duplicate is inert to the distinct count by
 * construction: the threshold the count feeds can defer a
 * crossing one pass at the very worst, never miss it.
 */
final readonly class AmqpDeliveryAttribution
{
    public function __construct(
        private AmqpQueueDeclaration $amqpQueueDeclaration,
        private AmqpDeliveryQueues $amqpDeliveryQueues,
        private AmqpDeliveryGet $amqpDeliveryGet,
        private AmqpDeliveryTransaction $amqpDeliveryTransaction,
        private AmqpDeliveryAck $amqpDeliveryAck,
    ) {
    }

    /**
     * Attributes one spent entry's death to the listener's
     * identity -- one record landed as its own unit on the
     * listener's own book. The attribution moment is deliberately
     * not the book's to carry: the dead record the same entry
     * wrote carries the whole of that story, and the count the
     * threshold reads never needed the when to do its arithmetic.
     */
    public function recordAttributedDeath(
        DeliveryEntryId $deliveryEntryId,
        ListenerIdentity $listenerIdentity,
    ): void {
        $attributionQueue = $this->amqpDeliveryQueues->attributed($listenerIdentity);
        $this->amqpQueueDeclaration->ensure($attributionQueue);
        $this->amqpDeliveryTransaction->carryOne(
            $attributionQueue,
            $deliveryEntryId->spelling(),
        );
    }

    /**
     * How many DISTINCT entries' deaths the book attributes to the
     * listener's identity -- the count the quarantine threshold
     * reads.
     */
    public function deadLettersAttributedTo(ListenerIdentity $listenerIdentity): int
    {
        $attributionQueue = $this->amqpDeliveryQueues->attributed($listenerIdentity);
        $walkBound = $this->amqpQueueDeclaration->ensure($attributionQueue)->messageCount();
        $held = [];

        for ($walked = 0; $walked < $walkBound; ++$walked) {
            $amqpDelivery = $this->amqpDeliveryGet->next($attributionQueue);

            if (!$amqpDelivery instanceof AmqpDelivery) {
                break;
            }

            $held[] = $amqpDelivery;
        }

        return $this->restore($attributionQueue, $held);
    }

    /**
     * Restores the walked book as one unit -- every held record
     * republished over the transactional channel, the one commit
     * the broker answers all-or-nothing, the held originals
     * finished after -- then answers the distinct-entry count the
     * restored book attributes.
     *
     * @param list<AmqpDelivery> $held the deliveries the walk held
     *
     * @return int the distinct entry identities the book carries
     */
    private function restore(string $attributionQueue, array $held): int
    {
        $identities = [];

        foreach ($held as $amqpDelivery) {
            $identities[] = $amqpDelivery->body();
        }

        $this->amqpDeliveryTransaction->carryAll($attributionQueue, $identities);

        $counted = [];
        $distinct = 0;

        foreach ($identities as $identity) {
            if (isset($counted[$identity])) {
                continue;
            }

            $counted[$identity] = true;
            ++$distinct;
        }

        foreach ($held as $amqpDelivery) {
            $this->amqpDeliveryAck->ack($amqpDelivery->deliveryTag());
        }

        return $distinct;
    }
}
