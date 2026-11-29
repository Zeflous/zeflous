<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpFrameAwaiter;
use Zef\Framework\Adapters\Amqp\AmqpFrameReader;
use Zef\Framework\Adapters\Amqp\AmqpFrameWriter;
use Zef\Framework\Adapters\Amqp\AmqpHandshake;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;
use Zef\Framework\Adapters\Amqp\AmqpMethodEncoder;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the handshake fold's whole conversation over the socket
 * boundary's function doubles: the protocol header the wire opens
 * with, the PLAIN credentials the introduction answers with, the
 * negotiated ceilings the tune answers with -- the channel ceiling
 * the lower of the broker's and the client's own bound, the frame
 * ceiling the same lower-of spelling with the protocol's own floor
 * held under both, the broker's zero spellings the client's own
 * bounds answer -- and the broker whose frame ceiling sits below
 * the protocol's own floor refused at the handshake, the floor
 * spelled. Every frame the client writes is pinned in its exact
 * bytes, so the negotiation's arithmetic is observable on the wire
 * itself.
 *
 * @internal
 */
#[CoversClass(AmqpFrameAwaiter::class)]
#[CoversClass(AmqpFrameReader::class)]
#[CoversClass(AmqpFrameWriter::class)]
#[CoversClass(AmqpHandshake::class)]
#[CoversClass(AmqpMethodDecoder::class)]
#[CoversClass(AmqpMethodEncoder::class)]
#[CoversClass(AmqpSocket::class)]
final class AmqpHandshakeTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        AmqpSocketDoubleState::reset();
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
    }

    #[Override]
    protected function tearDown(): void
    {
        AmqpSocketDoubleState::reset();
    }

    public function testTheWholeConversationIsSpelledInItsExactBytes(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x02\x00\x00\x00\x03"),
            $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $this->handshake()->run('user', 'pass', '/vhost');

        self::assertSame(64, $channelMax);
        self::assertSame(131072, $frameMax);
        self::assertSame(
            [
                "AMQP\x00\x00\x09\x01",
                $this->frame(
                    0,
                    "\x00\x0a\x00\x0b"
                    . "\x00\x00\x00\x3f"
                    . "\x07productS\x00\x00\x00\x21ZEF Framework AMQP delivery store"
                    . "\x08platformS\x00\x00\x00\x03PHP"
                    . "\x05PLAIN"
                    . "\x00\x00\x00\x0a\x00user\x00pass"
                    . "\x05en_US",
                ),
                $this->frame(
                    0,
                    "\x00\x0a\x00\x1f\x00\x40\x00\x02\x00\x00\x00\x00",
                ),
                $this->frame(0, "\x00\x0a\x00\x28\x06/vhost\x00\x00"),
            ],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testTheBrokersZeroSpellingsAreAnsweredWithTheClientsOwnBounds(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x00\x00\x00\x00\x00\x00\x00\x00"),
            $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $this->handshake()->run('user', 'pass', '/');

        self::assertSame(64, $channelMax);
        self::assertSame(131072, $frameMax);
    }

    public function testTheBrokersLowerChannelCeilingWins(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x00\x08\x00\x00\x20\x00\x00\x00"),
            $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $this->handshake()->run('user', 'pass', '/');

        self::assertSame(8, $channelMax);
        self::assertSame(8192, $frameMax);
        self::assertSame(
            $this->frame(
                0,
                "\x00\x0a\x00\x1f\x00\x08\x00\x00\x20\x00\x00\x00",
            ),
            AmqpSocketDoubleState::$writtenChunks[2],
        );
    }

    public function testTheBrokersFrameFloorIsHeld(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x00\x10\x00\x00\x00"),
            $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $this->handshake()->run('user', 'pass', '/');

        self::assertSame(64, $channelMax);
        self::assertSame(4096, $frameMax);
    }

    public function testTheBrokersWideFrameCeilingIsCappedAtTheClientsOwn(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(
                0,
                "\x00\x0a\x00\x1e\x00\x40\x00\x03\x0d\x40\x00\x00",
            ),
            $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $this->handshake()->run('user', 'pass', '/');

        self::assertSame(64, $channelMax);
        self::assertSame(131072, $frameMax);
    }

    public function testABrokerBelowTheProtocolsOwnFloorIsRefusedWithTheFloorSpelled(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x00\x0f\xff\x00\x00"),
        );

        try {
            $this->handshake()->run('user', 'pass', '/');
            self::fail('The below-floor broker was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP broker's frame ceiling of 4095 is below the"
                . " protocol's own floor of 4096 -- the frames the wire spells"
                . ' could not ride it.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnUnexpectedAnswerAtTheIntroductionIsRefusedWithTheContextSpelled(): void
    {
        $this->reads($this->frame(0, "\x00\x3c\x00\x47"));

        try {
            $this->handshake()->run('user', 'pass', '/');
            self::fail('The unexpected introduction answer was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered basic.get-ok while connection.start'
                . ' was awaited.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnUnexpectedAnswerAtTheNegotiationIsRefusedWithTheContextSpelled(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x3c\x00\x47"),
        );

        try {
            $this->handshake()->run('user', 'pass', '/');
            self::fail('The unexpected negotiation answer was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered basic.get-ok while connection.tune'
                . ' was awaited.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnUnexpectedAnswerAtTheOpeningIsRefusedWithTheContextSpelled(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x02\x00\x00\x00\x03"),
            $this->frame(0, "\x00\x3c\x00\x47"),
        );

        try {
            $this->handshake()->run('user', 'pass', '/');
            self::fail('The unexpected opening answer was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered basic.get-ok while'
                . ' connection.open-ok was awaited.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheOpenOkFrameTheBrokerAnswersIsAwaitedAndConsumed(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x02\x00\x00\x00\x03"),
            $this->frame(0, "\x00\x0a\x00\x29"),
            $this->frame(0, "\x00\x0a\x00\x0a"),
        );

        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        $amqpHandshake = new AmqpHandshake(
            $amqpSocket,
            new AmqpFrameWriter($amqpSocket),
            new AmqpFrameAwaiter(
                new AmqpFrameReader($amqpSocket),
                new AmqpMethodDecoder(),
            ),
            new AmqpMethodEncoder(),
        );

        $amqpHandshake->run('user', 'pass', '/');

        $amqpFrame = new AmqpFrameReader($amqpSocket)->frame();

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame('connection.start', $amqpFrame->method()->spelling());
    }

    /**
     * Arms the scripted chunks the corridor will read.
     *
     * @param string ...$chunks the chunks the engine will deliver, in order
     */
    private function reads(string ...$chunks): void
    {
        AmqpSocketDoubleState::$readChunks = array_values($chunks);
    }

    private function handshake(): AmqpHandshake
    {
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        return new AmqpHandshake(
            $amqpSocket,
            new AmqpFrameWriter($amqpSocket),
            new AmqpFrameAwaiter(
                new AmqpFrameReader($amqpSocket),
                new AmqpMethodDecoder(),
            ),
            new AmqpMethodEncoder(),
        );
    }

    /**
     * One whole method frame the scripted broker carries: the
     * method type, the connection's own channel, the payload's own
     * size, the payload itself, and the end byte.
     */
    private function frame(int $channel, string $payload): string
    {
        return "\x01"
            . pack('n', $channel)
            . pack('N', mb_strlen($payload, '8bit'))
            . $payload
            . "\xce";
    }
}
