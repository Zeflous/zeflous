<?php

declare(strict_types=1);

namespace Zef\Test\Support\Adapters\Amqp;

use Zef\Framework\Adapters\Amqp\AmqpUnpack;

/**
 * The AMQP mock broker's one conversation: the dispatch every
 * frame the client carries answers, over the model's own truth
 * ({@see AmqpMockBroker}) -- the handshake's opening, the channel
 * and transaction posture, the queue declare answered with the
 * queue's own count, the publish routed by its content carriage,
 * the get answered with the held delivery's own identity, and the
 * ack releasing the hold. The frame bytes are hand-rolled on
 * purpose, independent of the client's wire family's codec -- the
 * oracle doctrine the Redis mock server spells: a client codec
 * bug the server shares is a bug no test can catch.
 *
 * The transactional posture is per-connection, the way the real
 * broker spells it: the channel the tx.select armed buffers every
 * publish on it until the commit flushes, and the acks land
 * immediately either way (the client's own two-channel doctrine
 * mirrored from the broker's own grammar).
 *
 * @internal
 */
final class AmqpMockConversation
{
    private string $answers = '';

    /** @var array<int, bool> the transactional posture, keyed by channel -- the protocol's own grammar */
    private array $armed = [];

    /** @var array<int, list<array{string, string}>> the buffered publishes per channel, one [queue, body] each */
    private array $txBuffer = [];

    /** @var null|array{string, int, string} the carriage in flight: queue, body size, body */
    private ?array $publishing = null;

    public function __construct(
        private readonly AmqpMockBroker $amqpMockBroker,
    ) {
    }

    /**
     * The conversation's own opening -- the connection.start the
     * protocol header the client carried answers.
     */
    public function begin(): string
    {
        return $this->frame(1, 0, "\x00\x0a\x00\x0a");
    }

    /**
     * The bytes the broker carries back after the frames it
     * consumed -- the answers the dispatch spelled, drained once.
     */
    public function drainAnswers(): string
    {
        $answers = $this->answers;
        $this->answers = '';

        return $answers;
    }

    /**
     * Dispatches one frame the client carried.
     *
     * @param int    $type    the frame's type: 1 method, 2 content header, 3 content body
     * @param int    $channel the channel the frame rides
     * @param string $payload the frame's own payload bytes
     */
    public function apply(int $type, int $channel, string $payload): void
    {
        if ($type === 2) {
            $this->contentHeader($payload);

            return;
        }

        if ($type === 3) {
            $this->contentBody($channel, $payload);

            return;
        }

        $classId = \ord($payload[0]) * 256 + \ord($payload[1]);
        $methodId = \ord($payload[2]) * 256 + \ord($payload[3]);
        $arguments = mb_substr($payload, 4, null, '8bit');

        if ($classId === 10 && $methodId === 11) {
            $this->answers .= $this->frame(1, 0, "\x00\x0a\x00\x1e\x00\x00\x00\x00\x00\x00\x00\x00");

            return;
        }

        if ($classId === 10 && $methodId === 40) {
            $this->answers .= $this->frame(1, 0, "\x00\x0a\x00\x29");

            return;
        }

        if ($classId === 20 && $methodId === 10) {
            $this->answers .= $this->frame(1, $channel, "\x00\x14\x00\x0b");

            return;
        }

        if ($classId === 90 && $methodId === 10) {
            $this->armed[$channel] = true;
            $this->txBuffer[$channel] = [];
            $this->answers .= $this->frame(1, $channel, "\x00\x5a\x00\x0b");

            return;
        }

        if ($classId === 90 && $methodId === 20) {
            foreach ($this->txBuffer[$channel] ?? [] as [$queue, $body]) {
                $this->amqpMockBroker->land($queue, $body);
            }

            $this->txBuffer[$channel] = [];
            $this->answers .= $this->frame(1, $channel, "\x00\x5a\x00\x15");

            return;
        }

        if ($classId === 50 && $methodId === 10) {
            $queue = $this->shortstrAt($arguments, 2);
            $this->answers .= $this->frame(
                1,
                $channel,
                "\x00\x32\x00\x0b" . $this->shortstr($queue)
                . pack('N', $this->amqpMockBroker->queueCount($queue)) . "\x00\x00\x00\x00",
            );

            return;
        }

        if ($classId === 60 && $methodId === 40) {
            $exchange = $this->shortstrAt($arguments, 2);
            $queue = $this->shortstrAt($arguments, 3 + mb_strlen($exchange));
            $this->publishing = [$queue, 0, ''];

            return;
        }

        if ($classId === 60 && $methodId === 70) {
            $queue = $this->shortstrAt($arguments, 2);
            $taken = $this->amqpMockBroker->take($queue);

            if ($taken === null) {
                $this->answers .= $this->frame(1, $channel, "\x00\x3c\x00\x48\x00");

                return;
            }

            [$deliveryTag, $body] = $taken;
            $this->answers .= $this->frame(
                1,
                $channel,
                "\x00\x3c\x00\x47" . pack('J', $deliveryTag) . "\x00"
                . $this->shortstr('') . $this->shortstr($queue)
                . pack('N', $this->amqpMockBroker->queueCount($queue)),
            );
            $this->answers .= $this->frame(
                2,
                $channel,
                pack('n', 60) . pack('n', 0) . pack('J', mb_strlen($body)) . pack('n', 0x1000) . "\x02",
            );
            $this->answers .= $this->frame(3, $channel, $body);

            return;
        }

        if ($classId !== 60 || $methodId !== 80) {
            return;
        }

        $this->amqpMockBroker->release(
            AmqpUnpack::integer('J', mb_substr($arguments, 0, 8, '8bit')),
        );
    }

    /**
     * The content header of a publish in flight -- the body size
     * the body frames must reassemble to.
     */
    private function contentHeader(string $payload): void
    {
        if ($this->publishing === null) {
            return;
        }

        $this->publishing[1] = AmqpUnpack::integer('J', mb_substr($payload, 4, 8, '8bit'));
    }

    /**
     * One content body segment of a publish in flight -- the body
     * complete when the announced size has reassembled, the
     * completed record routed by the channel's own posture.
     */
    private function contentBody(int $channel, string $payload): void
    {
        if ($this->publishing === null) {
            return;
        }

        $this->publishing[2] .= $payload;

        if (mb_strlen($this->publishing[2], '8bit') < $this->publishing[1]) {
            return;
        }

        [$queue, , $body] = $this->publishing;
        $this->publishing = null;

        if ($this->armed[$channel] ?? false) {
            $this->txBuffer[$channel] ??= [];
            $this->txBuffer[$channel][] = [$queue, $body];

            return;
        }

        $this->amqpMockBroker->land($queue, $body);
    }

    /**
     * One whole frame's bytes -- the broker's own spelling,
     * hand-rolled against the client's writer.
     */
    private function frame(int $type, int $channel, string $payload): string
    {
        return pack('C', $type) . pack('n', $channel) . pack('N', mb_strlen($payload)) . $payload . "\xce";
    }

    /**
     * One length-prefixed string's bytes -- the broker's own
     * spelling of what the client's shortstr carries.
     */
    private function shortstr(string $value): string
    {
        return pack('C', mb_strlen($value)) . $value;
    }

    /**
     * One length-prefixed string read from an argument list, at
     * the byte offset the string's length prefix spells.
     */
    private function shortstrAt(string $arguments, int $offset): string
    {
        $length = \ord($arguments[$offset]);

        return mb_substr($arguments, $offset + 1, $length, '8bit');
    }
}
