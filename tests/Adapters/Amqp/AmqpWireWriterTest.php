<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpWireWriter;

/**
 * Pins the payload's writing half: every primitive's own big-endian
 * bytes, the chaining every argument list composes through, the two
 * length-prefixed strings with their own byte-count bounds, and the
 * integer family's own four ceilings -- each width refusing the
 * value that sits outside it, the width's own name carried in the
 * refusal.
 *
 * @internal
 */
#[CoversClass(AmqpWireWriter::class)]
final class AmqpWireWriterTest extends TestCase
{
    public function testAnOctetWritesItsOneByte(): void
    {
        self::assertSame("\x05", new AmqpWireWriter()->octet(5)->bytes());
    }

    public function testAShortWritesBigEndian(): void
    {
        self::assertSame("\x01\x02", new AmqpWireWriter()->short(258)->bytes());
    }

    public function testALongWritesItsFourBytes(): void
    {
        self::assertSame(
            "\x01\x02\x03\x04",
            new AmqpWireWriter()->long(16909060)->bytes(),
        );
    }

    public function testALonglongWritesItsEightBytes(): void
    {
        self::assertSame(
            "\x00\x00\x00\x00\x00\x00\x00\x01",
            new AmqpWireWriter()->longlong(1)->bytes(),
        );
    }

    public function testAShortstrWritesItsLengthAndBytes(): void
    {
        self::assertSame("\x02ab", new AmqpWireWriter()->shortstr('ab')->bytes());
    }

    public function testAnEmptyShortstrWritesItsZeroLength(): void
    {
        self::assertSame("\x00", new AmqpWireWriter()->shortstr('')->bytes());
    }

    public function testALongstrWritesItsFourByteLengthAndBytes(): void
    {
        self::assertSame(
            "\x00\x00\x00\x02ab",
            new AmqpWireWriter()->longstr('ab')->bytes(),
        );
    }

    public function testRawBytesRideWithoutAPrefix(): void
    {
        self::assertSame('t', new AmqpWireWriter()->raw('t')->bytes());
    }

    public function testThePrimitivesChainIntoOneArgumentList(): void
    {
        self::assertSame(
            "\x02\x00\x64\x00\x00\x00\x0a\x07zef-bus\x00\x00\x00\x03bus",
            new AmqpWireWriter()
                ->octet(2)
                ->short(100)
                ->long(10)
                ->shortstr('zef-bus')
                ->longstr('bus')
                ->bytes(),
        );
    }

    public function testAMultibyteShortstrIsMeasuredInBytes(): void
    {
        self::assertSame(
            "\x06\xc3\x84rger",
            new AmqpWireWriter()->shortstr('Ärger')->bytes(),
        );
    }

    public function testTheOctetCeilingIsItsOwnByte(): void
    {
        self::assertSame("\xff", new AmqpWireWriter()->octet(255)->bytes());
    }

    public function testAValueBelowEveryCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->octet(-1);
            self::fail('The value below the octet bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP octet must sit between 0 and 255, got -1.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAValueAboveTheOctetCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->octet(256);
            self::fail('The value above the octet bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP octet must sit between 0 and 255, got 256.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAValueAboveTheShortCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->short(65536);
            self::fail('The value above the short bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP short must sit between 0 and 65535, got 65536.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAValueBelowTheShortCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->short(-1);
            self::fail('The value below the short bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP short must sit between 0 and 65535, got -1.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAValueAboveTheLongCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->long(4294967296);
            self::fail('The value above the long bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP long must sit between 0 and 4294967295, got 4294967296.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheLongCeilingIsItsOwnBytes(): void
    {
        self::assertSame(
            "\xff\xff\xff\xff",
            new AmqpWireWriter()->long(4294967295)->bytes(),
        );
    }

    public function testALonglongBelowEveryCeilingIsRefused(): void
    {
        try {
            new AmqpWireWriter()->longlong(-1);
            self::fail('The value below the longlong bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP longlong must sit between 0 and ' . \PHP_INT_MAX . ', got -1.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAShortstrAboveItsOwnByteBoundIsRefused(): void
    {
        try {
            new AmqpWireWriter()->shortstr(str_repeat('a', 256));
            self::fail('The shortstr above its own bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP shortstr must carry at most 255 bytes, got 256.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAShortstrAtItsOwnByteBoundIsItsOwnBytes(): void
    {
        self::assertSame(
            "\xff" . str_repeat('a', 255),
            new AmqpWireWriter()->shortstr(str_repeat('a', 255))->bytes(),
        );
    }
}
