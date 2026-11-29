<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpFrameAwaiter;
use Zef\Framework\Adapters\Amqp\AmqpFrameReader;
use Zef\Framework\Adapters\Amqp\AmqpFrameWriter;
use Zef\Framework\Adapters\Amqp\AmqpHandshake;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;
use Zef\Framework\Adapters\Amqp\AmqpMethodEncoder;
use Zef\Framework\Adapters\Amqp\AmqpSocket;

/**
 * The AMQP-backed delivery store's conversation: the socket the
 * engine answered for the broker, the handshake that opened it
 * (the protocol header, the PLAIN credentials, the negotiated
 * ceilings, the virtual host), and the TWO channels the store's
 * whole grammar rides -- the transactional channel, armed with
 * tx.select once at the opening so every publish on it buffers
 * until a commit answers (the all-or-nothing admission's own
 * machinery, the broker's own atomicity), and the claim channel,
 * where the declares, the gets, the acks and the immediate
 * republishes ride in the open, never buffered, because an ack
 * the broker held back would strand a settled entry's hold past
 * the verb that settled it.
 *
 * One connection, one lifetime -- the wire family's own doctrine
 * (AW2, the Redis answer's carried verbatim): the reconnect policy
 * belongs to the deployment's own glue, a dead wire is a refusal
 * every later verb answers, and the broker's own session boundary
 * -- the requeue of every held delivery the wire's end spells --
 * is the crash window the claim doctrine already owns. The
 * drainer token the Redis answer mints is deliberately absent:
 * the broker's own session IS the claim's identity, and no store
 * spelling ever needs to know another drainer's name.
 */
final class AmqpDeliveryConnection
{
    /** The transactional channel -- every publish on it buffers until a commit answers. */
    public const int CHANNEL_TRANSACTIONAL = 1;

    /** The claim channel -- the declares, the gets, the acks and the immediate republishes. */
    public const int CHANNEL_CLAIM = 2;

    private readonly AmqpFrameWriter $amqpFrameWriter;

    private readonly AmqpFrameAwaiter $amqpFrameAwaiter;

    private readonly AmqpMethodEncoder $amqpMethodEncoder;

    private int $frameCeiling;

    /**
     * @param string $username    the PLAIN credentials' username half
     * @param string $password    the PLAIN credentials' password half
     * @param string $virtualHost the virtual host the connection rides
     *
     * @throws InvalidArgumentException when the engine refuses the
     *                                  connection, the broker refuses any step of the handshake, or
     *                                  either channel's opening refuses
     */
    public function __construct(
        AmqpAddress $amqpAddress,
        string $username,
        string $password,
        string $virtualHost,
    ) {
        $amqpSocket = new AmqpSocket($amqpAddress);
        $this->amqpFrameWriter = new AmqpFrameWriter($amqpSocket);
        $this->amqpFrameAwaiter = new AmqpFrameAwaiter(
            new AmqpFrameReader($amqpSocket),
            new AmqpMethodDecoder(),
        );
        $this->amqpMethodEncoder = new AmqpMethodEncoder();
        [, $this->frameCeiling] = new AmqpHandshake(
            $amqpSocket,
            $this->amqpFrameWriter,
            $this->amqpFrameAwaiter,
            $this->amqpMethodEncoder,
        )->run($username, $password, $virtualHost);

        $this->openChannel(self::CHANNEL_TRANSACTIONAL, 'the transactional channel was opened');
        $this->openChannel(self::CHANNEL_CLAIM, 'the claim channel was opened');
        $this->writeMethod(
            self::CHANNEL_TRANSACTIONAL,
            $this->amqpMethodEncoder->txSelect(),
        );
        $this->awaitMethod(
            self::CHANNEL_TRANSACTIONAL,
            'the transactional posture was armed',
            AmqpMethod::of('tx.select-ok'),
        );
    }

    /**
     * The frame ceiling the handshake negotiated -- the bound the
     * publish segmentation segments under, the protocol's own 4096
     * floor held under it by the negotiation's own fold.
     */
    public function frameCeiling(): int
    {
        return $this->frameCeiling;
    }

    /**
     * Carries one method frame on a channel -- the ask every verb
     * spells.
     *
     * @param int    $channel the channel the method rides
     * @param string $payload the method's own argument bytes, the
     *                        class and method ids already spelled ahead of them
     */
    public function writeMethod(int $channel, string $payload): void
    {
        $this->writeFrame(new AmqpFrame(AmqpFrame::TYPE_METHOD, $channel, $payload));
    }

    /**
     * Carries one frame whole -- the content carriage's own verb,
     * the method spelling above composed over it.
     */
    public function writeFrame(AmqpFrame $amqpFrame): void
    {
        $this->amqpFrameWriter->frame($amqpFrame);
    }

    /**
     * Awaits one of the named methods on a channel, the answer's
     * argument bytes handed back -- the await discipline the wire
     * family owns, carried whole ({@see AmqpFrameAwaiter}).
     *
     * @param AmqpMethod ...$expected the methods the caller awaited, one of which must answer
     *
     * @return array{AmqpMethod, string} the method that answered and its argument bytes
     *
     * @throws InvalidArgumentException when the broker closed the
     *                                  channel, answered an unexpected method, or the wire refuses
     */
    public function awaitMethod(int $channel, string $context, AmqpMethod ...$expected): array
    {
        return $this->amqpFrameAwaiter->awaitMethod($channel, $context, ...$expected);
    }

    /**
     * Awaits the next frame on a channel -- the content carriage's
     * reading half, the frame type judged by the caller that knows
     * what was awaited.
     *
     * @throws InvalidArgumentException when the broker closed the
     *                                  connection or the wire refuses
     */
    public function awaitFrame(int $channel, string $context): AmqpFrame
    {
        return $this->amqpFrameAwaiter->awaitFrame($channel, $context);
    }

    /**
     * The method encoder the conversation carries -- the verbs the
     * folds above this connection spell.
     */
    public function methodEncoder(): AmqpMethodEncoder
    {
        return $this->amqpMethodEncoder;
    }

    /**
     * One channel's own opening -- the reserved out-of-band flag
     * the grammar carries, always false, answered with the
     * open-ok every channel's grammar demands.
     *
     * @throws InvalidArgumentException when the broker refuses the opening
     */
    private function openChannel(int $channel, string $context): void
    {
        $this->writeMethod($channel, $this->amqpMethodEncoder->channelOpen());
        $this->awaitMethod($channel, $context, AmqpMethod::of('channel.open-ok'));
    }
}
