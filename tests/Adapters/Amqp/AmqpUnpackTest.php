<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;

/**
 * Pins the wire's own binary reading: the integers the three
 * formats answer, the named entry whose first key never answers,
 * and the string value the integer narrowing refuses -- the honest
 * spelling of a fold the grammar's own bounds keep unreachable.
 *
 * @internal
 */
#[CoversClass(AmqpUnpack::class)]
final class AmqpUnpackTest extends TestCase
{
    public function testAShortUnpacksBigEndian(): void
    {
        self::assertSame(258, AmqpUnpack::integer('n', "\x01\x02"));
    }

    public function testALongUnpacksItsFourBytes(): void
    {
        self::assertSame(4294967295, AmqpUnpack::integer('N', "\xff\xff\xff\xff"));
    }

    public function testALonglongUnpacksItsEightBytes(): void
    {
        self::assertSame(
            4294967296,
            AmqpUnpack::integer('J', "\x00\x00\x00\x01\x00\x00\x00\x00"),
        );
    }

    public function testAFirstKeyThatNeverAnswersIsRefused(): void
    {
        try {
            AmqpUnpack::integer('a1named', 'x');
            self::fail('The named entry was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP wire bytes refused their own binary reading.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAStringValueIsRefused(): void
    {
        try {
            AmqpUnpack::integer('a2', 'ab');
            self::fail('The string value was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP wire bytes refused their own binary reading.',
                $invalidArgumentException->getMessage(),
            );
        }
    }
}
