<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Override;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Event\DeferredDeliveryStore;
use Zef\Framework\Event\DeliveryEntryId;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;
use Zef\Framework\Event\DrainTrace;
use Zef\Framework\Event\ListenerIdentity;

/**
 * The deferred delivery store's RabbitMQ answer: the AMQP 0-9-1
 * wire family's second half over the same persistence port -- the
 * queue declare, the publish over the content carriage, the
 * get-hold-ack claim walk and the tx select/commit admission the
 * wire family's own KDD named as this slice's composition, over
 * the corridor, the grammar and the conversation #950 landed. The
 * record is the same JSON the Event lane's encoder spells either
 * side of the store choice; the exclusivity is the broker's own
 * unacked hold (a message held by one channel is invisible to
 * every other drainer's get, and the broker's session boundary --
 * the requeue the wire's end spells -- is the visibility timeout
 * the at-least-once doctrine owns); the admission's whole-batch
 * doctrine rides the broker's own transaction (the commit's
 * all-or-nothing, the compensation the Redis answer spelled
 * optimistically retired); the BOOKS ride their own queues behind
 * their own composition fold ({@see AmqpDeliveryBooks}): the
 * per-identity attribution book whose distinct-entry count never
 * reads the same death twice, the per-identity quarantine lane
 * whose held sentinel IS the containment, the per-entry dead lane
 * the rewrite walk keeps at exactly the latest story, and the
 * journal an operator's own tooling consumes.
 *
 * Two channels, one lifetime: the transactional channel (every
 * publish on it buffers until a commit answers) and the claim
 * channel (the declares, the gets, the acks and the immediate
 * republishes, never buffered -- an ack the broker held back
 * would strand a settled entry's hold past the verb that settled
 * it). One connection, one lifetime, the wire family's own
 * doctrine: the reconnect policy belongs to the deployment's own
 * glue, and the drainer token the Redis answer mints is
 * deliberately absent -- the broker's own session IS the claim's
 * identity.
 */
final readonly class AmqpDeliveryStore implements DeferredDeliveryStore
{
    private AmqpDeliveryQueues $amqpDeliveryQueues;

    private AmqpQueueDeclaration $amqpQueueDeclaration;

    private AmqpDeliveryAdmission $amqpDeliveryAdmission;

    private AmqpDeliveryClaim $amqpDeliveryClaim;

    private AmqpDeliveryHolds $amqpDeliveryHolds;

    private AmqpDeliveryAck $amqpDeliveryAck;

    private AmqpDeliveryBooks $amqpDeliveryBooks;

    /**
     * @param AmqpAddress $amqpAddress the broker's own address -- hostname, port, connect
     *                                 deadline, each refused once at the construction boundary
     * @param string      $username    the PLAIN credentials' username half
     * @param string      $password    the PLAIN credentials' password half
     * @param string      $virtualHost the virtual host the connection rides
     * @param int         $capacity    the pending bound (>= 1)
     * @param string      $prefix      the store's queue namespace inside the shared broker
     *
     * @throws InvalidArgumentException when the capacity is below one, the prefix refuses,
     *                                  or the engine or the broker refuses the connection
     */
    public function __construct(
        AmqpAddress $amqpAddress,
        string $username,
        string $password,
        string $virtualHost,
        int $capacity,
        string $prefix,
    ) {
        $this->amqpDeliveryQueues = new AmqpDeliveryQueues($prefix);
        $amqpDeliveryConnection = new AmqpDeliveryConnection(
            $amqpAddress,
            $username,
            $password,
            $virtualHost,
        );
        $this->amqpQueueDeclaration = new AmqpQueueDeclaration($amqpDeliveryConnection);
        $amqpDeliveryPublish = new AmqpDeliveryPublish($amqpDeliveryConnection);
        $amqpDeliveryTransaction = new AmqpDeliveryTransaction(
            $amqpDeliveryConnection,
            $amqpDeliveryPublish,
        );
        $this->amqpDeliveryHolds = new AmqpDeliveryHolds();
        $amqpDeliveryGet = new AmqpDeliveryGet(
            $amqpDeliveryConnection,
            new AmqpDeliveryContent($amqpDeliveryConnection),
        );
        $this->amqpDeliveryAdmission = new AmqpDeliveryAdmission(
            $this->amqpQueueDeclaration,
            $this->amqpDeliveryQueues,
            $amqpDeliveryTransaction,
            $this->amqpDeliveryHolds,
            new DeliveryEnvelopeEncoder(),
            $capacity,
        );
        $this->amqpDeliveryAck = new AmqpDeliveryAck($amqpDeliveryConnection);
        $this->amqpDeliveryClaim = new AmqpDeliveryClaim(
            $this->amqpQueueDeclaration,
            $this->amqpDeliveryQueues,
            $amqpDeliveryGet,
            $amqpDeliveryPublish,
            $this->amqpDeliveryAck,
            $this->amqpDeliveryHolds,
        );
        $this->amqpDeliveryBooks = new AmqpDeliveryBooks(
            $this->amqpQueueDeclaration,
            $this->amqpDeliveryQueues,
            $amqpDeliveryGet,
            $amqpDeliveryTransaction,
            $this->amqpDeliveryAck,
        );
    }

    #[Override]
    public function save(DeliveryEnvelope ...$envelopes): void
    {
        $this->amqpDeliveryAdmission->admit(...$envelopes);
    }

    #[Override]
    public function requeue(DeliveryEnvelope $deliveryEnvelope): void
    {
        $this->amqpDeliveryAdmission->requeue($deliveryEnvelope);
    }

    #[Override]
    public function takeDue(int $now): array
    {
        return $this->amqpDeliveryClaim->takeDue($now);
    }

    #[Override]
    public function settle(DeliveryEnvelope ...$envelopes): void
    {
        foreach ($envelopes as $envelope) {
            $deliveryTag = $this->amqpDeliveryHolds->tagOf(
                $envelope->entryId(),
            );

            if ($deliveryTag === null) {
                continue;
            }

            $this->amqpDeliveryAck->ack($deliveryTag);
            $this->amqpDeliveryHolds->release($envelope->entryId());
        }
    }

    #[Override]
    public function deadLetter(
        DeliveryEnvelope $deliveryEnvelope,
        string $failureClass,
        string $failureMessage,
        int $deadAt,
    ): void {
        $this->amqpDeliveryBooks->deadLetter(
            $deliveryEnvelope,
            $failureClass,
            $failureMessage,
            $deadAt,
        );
    }

    #[Override]
    public function pendingCount(): int
    {
        return $this->amqpQueueDeclaration->ensure(
            $this->amqpDeliveryQueues->pending(),
        )->messageCount() + $this->amqpDeliveryHolds->count();
    }

    #[Override]
    public function recordAttributedDeath(
        DeliveryEntryId $deliveryEntryId,
        ListenerIdentity $listenerIdentity,
        int $attributedAt,
    ): void {
        $this->amqpDeliveryBooks->recordAttributedDeath($deliveryEntryId, $listenerIdentity);
    }

    #[Override]
    public function deadLettersAttributedTo(ListenerIdentity $listenerIdentity): int
    {
        return $this->amqpDeliveryBooks->deadLettersAttributedTo($listenerIdentity);
    }

    #[Override]
    public function quarantineListener(
        ListenerIdentity $listenerIdentity,
        int $quarantinedAt,
    ): void {
        $this->amqpDeliveryBooks->quarantineListener($listenerIdentity, $quarantinedAt);
    }

    #[Override]
    public function isListenerQuarantined(ListenerIdentity $listenerIdentity): bool
    {
        return $this->amqpDeliveryBooks->isListenerQuarantined($listenerIdentity);
    }

    #[Override]
    public function recordDrainOutcome(DrainTrace $drainTrace): void
    {
        $this->amqpDeliveryBooks->recordDrainOutcome($drainTrace);
    }
}
