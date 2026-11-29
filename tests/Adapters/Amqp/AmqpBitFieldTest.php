<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpBitField;

/**
 * Pins the bit field's own packing: the flags MSB-first into one
 * octet, the empty field the zero octet, the full eight-flag field
 * the all-ones octet, and the ninth flag the packing refuses.
 *
 * @internal
 */
#[CoversClass(AmqpBitField::class)]
final class AmqpBitFieldTest extends TestCase
{
    public function testAnEmptyFieldPacksTheZeroOctet(): void
    {
        self::assertSame("\x00", new AmqpBitField()->octet());
    }

    public function testALoneTrueFlagPacksTheHighBit(): void
    {
        self::assertSame("\x80", new AmqpBitField()->octet(true));
    }

    public function testALoneFalseFlagPacksTheZeroOctet(): void
    {
        self::assertSame("\x00", new AmqpBitField()->octet(false));
    }

    public function testTheFlagsPackMsbFirst(): void
    {
        self::assertSame(
            "\xa0",
            new AmqpBitField()->octet(true, false, true),
        );
    }

    public function testTheSecondOwnFlagIsTheSecondOwnBit(): void
    {
        self::assertSame("\x40", new AmqpBitField()->octet(false, true));
    }

    public function testEightFlagsPackOneWholeOctet(): void
    {
        self::assertSame(
            "\xff",
            new AmqpBitField()->octet(true, true, true, true, true, true, true, true),
        );
    }

    public function testEightFalseFlagsPackTheZeroOctet(): void
    {
        self::assertSame(
            "\x00",
            new AmqpBitField()->octet(false, false, false, false, false, false, false, false),
        );
    }

    public function testTheNinthFlagIsRefused(): void
    {
        try {
            new AmqpBitField()->octet(
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                true,
            );
            self::fail('The ninth flag was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP bit field packs at most eight flags, got 9.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testNamedFlagsPackInTheirOwnDeclarationOrder(): void
    {
        self::assertSame(
            "\xc0",
            new AmqpBitField()->octet(passive: true, durable: true),
        );
    }
}
