<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpFrameWriter;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the frame writer's own spelling over the socket boundary's
 * function doubles: the seven header bytes (the type, the channel,
 * the size), the payload, and the end byte the protocol demands
 * after every frame -- carried whole, exactly once, the bytes
 * themselves the observable.
 *
 * @internal
 */
#[CoversClass(AmqpFrame::class)]
#[CoversClass(AmqpFrameWriter::class)]
#[CoversClass(AmqpSocket::class)]
final class AmqpFrameWriterTest extends TestCase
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

    public function testAMethodFrameIsSpelledInItsWholeBytes(): void
    {
        $this->writer()->frame(
            new AmqpFrame(AmqpFrame::TYPE_METHOD, 0, "\x00\x0a\x00\x0a"),
        );

        self::assertSame(
            ["\x01\x00\x00\x00\x00\x00\x04\x00\x0a\x00\x0a\xce"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testAFrameOnItsOwnChannelIsSpelledWithThatChannel(): void
    {
        $this->writer()->frame(
            new AmqpFrame(AmqpFrame::TYPE_CONTENT_HEADER, 258, 'xy'),
        );

        self::assertSame(
            ["\x02\x01\x02\x00\x00\x00\x02xy\xce"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testAHeartbeatFrameIsSpelledWithNoPayload(): void
    {
        $this->writer()->frame(new AmqpFrame(AmqpFrame::TYPE_HEARTBEAT, 0, ''));

        self::assertSame(
            ["\x04\x00\x00\x00\x00\x00\x00\xce"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testAFullQueueArgumentListIsSpelledWhole(): void
    {
        $payload = "\x00\x32\x00\x0a\x00\x00\x07zef-bus\x40\x00\x00\x00\x00";

        $this->writer()->frame(new AmqpFrame(AmqpFrame::TYPE_METHOD, 1, $payload));

        self::assertSame(
            ["\x01\x00\x01\x00\x00\x00\x13" . $payload . "\xce"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    private function writer(): AmqpFrameWriter
    {
        return new AmqpFrameWriter(
            new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0)),
        );
    }
}
