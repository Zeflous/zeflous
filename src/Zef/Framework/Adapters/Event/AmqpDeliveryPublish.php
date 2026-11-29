<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Generator;
use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpContentHeader;
use Zef\Framework\Adapters\Amqp\AmqpFrame;

/**
 * The AMQP-backed delivery store's content carriage's writing
 * half: one record carried onto a queue, whole -- the basic.publish
 * method frame (the default exchange's empty spelling, the routing
 * key the queue's own name), the content header that announces
 * the record's body size and the one property the family spells
 * (the persistent delivery mode -- every record the store
 * publishes survives the broker's own restart, the durability the
 * port promises), and the body frames the negotiated ceiling
 * demands -- one whole frame's worth of bytes at a time, at least
 * one frame, never a zero-length carriage: an empty body is
 * refused at the fold's own boundary, because every record the
 * store publishes carries bytes (the envelope's JSON record, the
 * attribution's entry identity, the quarantine's sentinel, the
 * trace's record, the dead lane's story), and a carriage that
 * announced zero bytes would be a queue member no reader could
 * ever tell from a torn write.
 *
 * The channel the carriage rides is the caller's own word: the
 * transactional channel buffers the publish until a commit
 * answers, the claim channel carries it in the open.
 */
final readonly class AmqpDeliveryPublish
{
    /** The frame's own overhead the ceiling spells -- seven header bytes and the end byte. */
    private const int FRAME_OVERHEAD = 8;

    public function __construct(
        private AmqpDeliveryConnection $amqpDeliveryConnection,
    ) {
    }

    /**
     * Carries one record onto a queue.
     *
     * @param int    $channel the channel the carriage rides
     * @param string $queue   the queue's own name, the routing key the default exchange answers
     * @param string $body    the record's own bytes, never empty
     *
     * @throws InvalidArgumentException when the body is empty, or
     *                                  the engine refuses the write
     */
    public function carry(int $channel, string $queue, string $body): void
    {
        if ($body === '') {
            throw new InvalidArgumentException(
                'A published delivery record must carry bytes -- the empty'
                . ' body is refused, because every record the store publishes'
                . ' is a record a reader must be able to tell from a torn'
                . ' write.',
            );
        }

        $this->amqpDeliveryConnection->writeMethod(
            $channel,
            $this->amqpDeliveryConnection->methodEncoder()->basicPublish('', $queue),
        );
        $this->amqpDeliveryConnection->writeFrame(
            new AmqpFrame(
                AmqpFrame::TYPE_CONTENT_HEADER,
                $channel,
                new AmqpContentHeader()->encode(mb_strlen($body, '8bit')),
            ),
        );

        foreach ($this->segments($body) as $segment) {
            $this->amqpDeliveryConnection->writeFrame(
                new AmqpFrame(AmqpFrame::TYPE_CONTENT_BODY, $channel, $segment),
            );
        }
    }

    /**
     * The body's own segments -- whole frame payloads at a time,
     * each at most the ceiling the handshake negotiated minus the
     * frame's own overhead, at least one segment always.
     *
     * @return Generator<int, string> the segments, in body order
     */
    private function segments(string $body): Generator
    {
        $ceiling = $this->amqpDeliveryConnection->frameCeiling() - self::FRAME_OVERHEAD;
        $offset = 0;

        do {
            $segment = mb_substr($body, $offset, $ceiling, '8bit');
            $offset += mb_strlen($segment, '8bit');

            yield $segment;
        } while ($offset < mb_strlen($body, '8bit'));
    }
}
