<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the byte corridor over the socket boundary's function
 * doubles: the connect refusal with the address and its own cause
 * named, the read-deadline refinement the address's own halves
 * spell, the write discipline that keeps writing past the partial
 * write the engine may answer, the refused write, the scripted chunk
 * read, the dead stream, the stream that ended, and the release the
 * close verb owns -- the corridor's own observable, recorded as the
 * stream it released.
 *
 * @internal
 */
#[CoversClass(AmqpAddress::class)]
#[CoversClass(AmqpSocket::class)]
final class AmqpSocketTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        AmqpSocketDoubleState::reset();
    }

    #[Override]
    protected function tearDown(): void
    {
        AmqpSocketDoubleState::reset();
    }

    public function testARefusedConnectionNamesTheAddressAndItsOwnCause(): void
    {
        AmqpSocketDoubleState::$connectAnswer = false;
        AmqpSocketDoubleState::$connectErrorCode = 111;
        AmqpSocketDoubleState::$connectErrorString = 'Connection refused';

        try {
            new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));
            self::fail('The refused connection was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP broker at 'broker.example:5672' refused the"
                . ' connection: Connection refused (111).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheReadDeadlineIsRefinedAsTheAddressOwnHalvesSpell(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];

        new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.25));

        self::assertSame([[1, 250000]], AmqpSocketDoubleState::$setTimeoutCalls);
    }

    public function testAWholeSecondDeadlineCarriesNoSubSecondHalf(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];

        new AmqpSocket(new AmqpAddress('broker.example', 5672, 2.0));

        self::assertSame([[2, 0]], AmqpSocketDoubleState::$setTimeoutCalls);
    }

    public function testAFrameIsCarriedWhole(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        $amqpSocket->write("AMQP\x00\x00\x09\x01");

        self::assertSame(
            ["AMQP\x00\x00\x09\x01"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testAPartialWriteIsKeptWritingPast(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
        AmqpSocketDoubleState::$writeAnswer = 3;
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        $amqpSocket->write("AMQP\x00\x00\x09\x01");

        self::assertSame(
            ['AMQ', "P\x00\x00", "\x09\x01"],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testARefusedWriteIsRefusedWithItsOwnSentence(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
        AmqpSocketDoubleState::$writeAnswer = false;
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        try {
            $amqpSocket->write("AMQP\x00\x00\x09\x01");
            self::fail('The refused write was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection cannot write a frame.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheNextChunkTheEngineDeliversIsAnswered(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = ['hello'];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        self::assertSame('hello', $amqpSocket->readChunk());
    }

    public function testADeadStreamIsRefused(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [false];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        try {
            $amqpSocket->readChunk();
            self::fail('The dead stream was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection cannot read a frame.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAStreamThatEndedIsRefusedWithItsOwnSentence(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        try {
            $amqpSocket->readChunk();
            self::fail('The ended stream was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection ended before the frame was complete.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheCloseReleasesTheStreamTheEngineAnswered(): void
    {
        $stream = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$connectAnswer = $stream;
        AmqpSocketDoubleState::$readChunks = [];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        $amqpSocket->close();

        self::assertSame([$stream], AmqpSocketDoubleState::$closedStreams);
    }

    public function testAChunkLongerThanTheCorridorsOwnBoundIsSplitAtTheBound(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [str_repeat('a', 8190) . 'XY' . str_repeat('b', 100)];
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        $first = $amqpSocket->readChunk();

        self::assertSame(8192, mb_strlen($first, '8bit'));
        self::assertSame('X', mb_substr($first, 8190, 1, '8bit'));
        self::assertSame('Y', mb_substr($first, 8191, 1, '8bit'));
        self::assertSame(str_repeat('b', 100), $amqpSocket->readChunk());
    }

    public function testAZeroByteWriteIsTheRefusedWrite(): void
    {
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
        AmqpSocketDoubleState::$writeAnswer = 0;
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        try {
            $amqpSocket->write("AMQP\x00\x00\x09\x01");
            self::fail('The zero-byte write was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection cannot write a frame.',
                $invalidArgumentException->getMessage(),
            );
        }
    }
}
