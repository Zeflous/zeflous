<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpFieldTable;
use Zef\Framework\Adapters\Amqp\AmqpWireWriter;

/**
 * Pins the field table's own spelling: the empty table, each typed
 * entry (the boolean, both integer widths, the string), the
 * declaration order the entries ride in, and the four-byte length
 * prefix that bounds every entry set.
 *
 * @internal
 */
#[CoversClass(AmqpFieldTable::class)]
#[CoversClass(AmqpWireWriter::class)]
final class AmqpFieldTableTest extends TestCase
{
    public function testTheEmptyTableCarriesOnlyItsOwnLength(): void
    {
        self::assertSame("\x00\x00\x00\x00", new AmqpFieldTable()->encode([]));
    }

    public function testABooleanEntryRidesItsOwnTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x04\x01at\x01",
            new AmqpFieldTable()->encode(['a' => true]),
        );
    }

    public function testAFalseBooleanEntryRidesItsOwnTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x04\x01at\x00",
            new AmqpFieldTable()->encode(['a' => false]),
        );
    }

    public function testAThirtyTwoBitIntegerRidesTheWideTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x07\x01nI\x00\x00\x00\x05",
            new AmqpFieldTable()->encode(['n' => 5]),
        );
    }

    public function testTheThirtyTwoBitCeilingIsItsOwnBytes(): void
    {
        self::assertSame(
            "\x00\x00\x00\x07\x01nI\xff\xff\xff\xff",
            new AmqpFieldTable()->encode(['n' => 4294967295]),
        );
    }

    public function testAWideIntegerRidesTheSixtyFourBitTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x0b\x01nl\x00\x00\x00\x01\x00\x00\x00\x00",
            new AmqpFieldTable()->encode(['n' => 4294967296]),
        );
    }

    public function testANegativeIntegerIsRefusedAtTheWideWidthsOwnBound(): void
    {
        try {
            new AmqpFieldTable()->encode(['n' => -1]);
            self::fail('The negative integer was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP longlong must sit between 0 and ' . \PHP_INT_MAX . ', got -1.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheZeroIntegerRidesTheWideTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x07\x01nI\x00\x00\x00\x00",
            new AmqpFieldTable()->encode(['n' => 0]),
        );
    }

    public function testAStringEntryRidesItsOwnTypeKey(): void
    {
        self::assertSame(
            "\x00\x00\x00\x09\x01sS\x00\x00\x00\x02hi",
            new AmqpFieldTable()->encode(['s' => 'hi']),
        );
    }

    public function testTheEntriesRideInTheirOwnDeclarationOrder(): void
    {
        self::assertSame(
            "\x00\x00\x00\x14"
            . "\x01at\x01"
            . "\x01nI\x00\x00\x00\x07"
            . "\x01sS\x00\x00\x00\x02ok",
            new AmqpFieldTable()->encode(['a' => true, 'n' => 7, 's' => 'ok']),
        );
    }
}
