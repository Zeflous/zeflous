<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpFrameReader;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the buffered frame walk over the socket boundary's function
 * doubles: the whole frame one chunk carries, the frame the engine
 * delivers in pieces reassembled whole through the buffer, the two
 * frames one chunk carried answered one at a time with the tail
 * left buffered, the heartbeat frame the reader itself carries
 * (skipping being the awaiting fold's own judgment, never the
 * reader's), the size-zero frame the grammar itself allows, and the
 * two refusals the protocol's own frame grammar owns -- the type the
 * protocol does not spell, and the end byte that is not the one
 * after every frame.
 *
 * @internal
 */
#[CoversClass(AmqpFrame::class)]
#[CoversClass(AmqpFrameReader::class)]
#[CoversClass(AmqpSocket::class)]
#[CoversClass(AmqpUnpack::class)]
final class AmqpFrameReaderTest extends TestCase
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

    public function testAWholeFrameOneChunkCarriesIsAnswered(): void
    {
        $this->reads(
            "\x01\x00\x00\x00\x00\x00\x04"
            . "\x00\x0a\x00\x0a"
            . "\xce",
        );

        $amqpFrame = $this->reader()->frame();

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame(0, $amqpFrame->channel());
        self::assertSame("\x00\x0a\x00\x0a", $amqpFrame->payload());
    }

    public function testAFrameDeliveredInPiecesIsReassembledWhole(): void
    {
        $this->reads(
            "\x01\x00",
            "\x00\x00\x00",
            "\x00\x04",
            "\x00\x0a",
            "\x00\x0a\xce",
        );

        $amqpFrame = $this->reader()->frame();

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame(0, $amqpFrame->channel());
        self::assertSame("\x00\x0a\x00\x0a", $amqpFrame->payload());
        self::assertSame('connection.start', $amqpFrame->method()->spelling());
    }

    public function testTwoFramesOneChunkCarriedAreAnsweredOneAtATime(): void
    {
        $this->reads(
            "\x04\x00\x00\x00\x00\x00\x00\xce"
            . "\x01\x00\x00\x00\x00\x00\x04\x00\x0a\x00\x0a\xce",
        );

        $amqpFrameReader = $this->reader();

        $heartbeat = $amqpFrameReader->frame();
        self::assertSame(AmqpFrame::TYPE_HEARTBEAT, $heartbeat->type());
        self::assertSame('', $heartbeat->payload());

        $method = $amqpFrameReader->frame();
        self::assertSame(AmqpFrame::TYPE_METHOD, $method->type());
        self::assertSame("\x00\x0a\x00\x0a", $method->payload());
    }

    public function testAContentHeaderFrameIsAnsweredOnItsOwnChannel(): void
    {
        $this->reads(
            "\x02\x00\x07\x00\x00\x00\x0e"
            . "\x00\x3c\x00\x00\x00\x00\x00\x00\x00\x00\x02\x10\x00\x02"
            . "\xce",
        );

        $amqpFrame = $this->reader()->frame();

        self::assertSame(AmqpFrame::TYPE_CONTENT_HEADER, $amqpFrame->type());
        self::assertSame(7, $amqpFrame->channel());
        self::assertSame(
            "\x00\x3c\x00\x00\x00\x00\x00\x00\x00\x00\x02\x10\x00\x02",
            $amqpFrame->payload(),
        );
    }

    public function testAFrameTypeTheProtocolDoesNotSpellIsRefused(): void
    {
        $this->reads("\x05\x00\x00\x00\x00\x00\x00\xce");

        try {
            $this->reader()->frame();
            self::fail('The unspelled frame type was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP frame is refused: the frame type 5 is not one the'
                . ' protocol spells (1 method, 2 content header, 3 content'
                . ' body, 4 heartbeat).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheZeroTypeIsNotOneTheProtocolSpells(): void
    {
        $this->reads("\x00\x00\x00\x00\x00\x00\x00\xce");

        try {
            $this->reader()->frame();
            self::fail('The zero frame type was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP frame is refused: the frame type 0 is not one the'
                . ' protocol spells (1 method, 2 content header, 3 content'
                . ' body, 4 heartbeat).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnEndByteTheProtocolDoesNotDemandIsRefused(): void
    {
        $this->reads(
            "\x01\x00\x00\x00\x00\x00\x04"
            . "\x00\x0a\x00\x0a"
            . "\xde",
        );

        try {
            $this->reader()->frame();
            self::fail('The wrong end byte was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP frame is refused: the end byte is not the 0xce the'
                . ' protocol demands after every frame.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAStreamThatEndsMidFrameIsRefused(): void
    {
        $this->reads("\x01\x00\x00\x00\x00\x00\x04\x00\x0a");

        try {
            $this->reader()->frame();
            self::fail('The stream that ended mid-frame was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection ended before the frame was complete.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAContentBodyFrameIsAnsweredWithItsOwnBytes(): void
    {
        $this->reads(
            "\x03\x00\x02\x00\x00\x00\x02ok\xce",
        );

        $amqpFrame = $this->reader()->frame();

        self::assertSame(AmqpFrame::TYPE_CONTENT_BODY, $amqpFrame->type());
        self::assertSame(2, $amqpFrame->channel());
        self::assertSame('ok', $amqpFrame->payload());
    }

    public function testASizeZeroFrameIsTheEmptyFrameTheGrammarAllows(): void
    {
        $this->reads("\x04\x00\x00\x00\x00\x00\x00\xce");

        $amqpFrame = $this->reader()->frame();

        self::assertSame(AmqpFrame::TYPE_HEARTBEAT, $amqpFrame->type());
        self::assertSame('', $amqpFrame->payload());
        self::assertSame(0, $amqpFrame->channel());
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

    private function reader(): AmqpFrameReader
    {
        return new AmqpFrameReader(
            new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0)),
        );
    }
}
