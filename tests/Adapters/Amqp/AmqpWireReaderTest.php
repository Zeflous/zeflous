<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;
use Zef\Framework\Adapters\Amqp\AmqpWireReader;

/**
 * Pins the payload's reading half: every primitive's own walk over
 * the bytes, the offsets the walk carries field to field, the lone
 * bit's own octet, the empty shortstr the grammar itself allows,
 * and the truncation refusal each primitive answers when the
 * payload ends before the field does -- each with the field's own
 * name in the refusal.
 *
 * @internal
 */
#[CoversClass(AmqpUnpack::class)]
#[CoversClass(AmqpWireReader::class)]
final class AmqpWireReaderTest extends TestCase
{
    public function testAnOctetReadsItsOneByte(): void
    {
        self::assertSame(255, new AmqpWireReader("\xff")->octet());
    }

    public function testAShortReadsBigEndian(): void
    {
        self::assertSame(258, new AmqpWireReader("\x01\x02")->short());
    }

    public function testALongReadsItsFourBytes(): void
    {
        self::assertSame(
            16909060,
            new AmqpWireReader("\x01\x02\x03\x04")->long(),
        );
    }

    public function testALonglongReadsItsEightBytes(): void
    {
        self::assertSame(
            4294967296,
            new AmqpWireReader("\x00\x00\x00\x01\x00\x00\x00\x00")->longlong(),
        );
    }

    public function testAShortstrReadsItsLengthAndBytes(): void
    {
        self::assertSame('ab', new AmqpWireReader("\x02ab")->shortstr());
    }

    public function testAnEmptyShortstrReadsTheEmptyString(): void
    {
        self::assertSame('', new AmqpWireReader("\x00")->shortstr());
    }

    public function testABitReadsItsOwnOctet(): void
    {
        self::assertTrue(new AmqpWireReader("\x01")->bit());
        self::assertFalse(new AmqpWireReader("\x00")->bit());
    }

    public function testTheWalkCarriesItsOwnOffsets(): void
    {
        $amqpWireReader = new AmqpWireReader(
            "\x02\x01\x02\x00\x00\x00\x03\x00\x00\x00\x00\x00\x00\x00\x07\x03bus\x01",
        );

        self::assertSame(2, $amqpWireReader->octet());
        self::assertSame(258, $amqpWireReader->short());
        self::assertSame(3, $amqpWireReader->long());
        self::assertSame(7, $amqpWireReader->longlong());
        self::assertSame('bus', $amqpWireReader->shortstr());
        self::assertTrue($amqpWireReader->bit());
    }

    public function testAnOctetPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader('')->octet();
            self::fail('The octet past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before an octet does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAShortPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader("\x01")->short();
            self::fail('The short past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before a short does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testALongPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader("\x01\x02\x03")->long();
            self::fail('The long past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before a long does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testALonglongPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader("\x01")->longlong();
            self::fail('The longlong past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before a longlong does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAShortstrPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader("\x03ab")->shortstr();
            self::fail('The shortstr past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before a shortstr does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testABitPastTheEndIsRefused(): void
    {
        try {
            new AmqpWireReader('')->bit();
            self::fail('The bit past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before a bit does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheSecondFieldPastTheEndIsRefused(): void
    {
        try {
            $amqpWireReader = new AmqpWireReader("\x01");
            $amqpWireReader->octet();
            $amqpWireReader->octet();
            self::fail('The second field past the end was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP method arguments end before an octet does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }
}
