<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;

/**
 * Pins the broker address's own three refusals and the deadline's
 * own two halves: the hostname an operator must name, the port the
 * engine's own bounds hold, the deadline strictly above zero, and
 * the whole-second/sub-second split the read-timeout refinement
 * hands the engine.
 *
 * @internal
 */
#[CoversClass(AmqpAddress::class)]
final class AmqpAddressTest extends TestCase
{
    public function testTheAddressAnswersItsOwnThreeParts(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 1.5);

        self::assertSame('broker.example', $amqpAddress->hostname());
        self::assertSame(5672, $amqpAddress->port());
        self::assertSame(1.5, $amqpAddress->timeoutSeconds());
    }

    public function testAnEmptyHostnameIsRefused(): void
    {
        try {
            new AmqpAddress('', 5672, 1.0);
            self::fail('The empty hostname was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP connection must carry a non-empty hostname.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testPortZeroIsRefused(): void
    {
        try {
            new AmqpAddress('broker.example', 0, 1.0);
            self::fail('The zero port was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP connection port must be between 1 and 65535, got 0.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testPortAboveTheEngineBoundIsRefused(): void
    {
        try {
            new AmqpAddress('broker.example', 65536, 1.0);
            self::fail('The port above the bound was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP connection port must be between 1 and 65535, got 65536.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testBothPortBoundsAreTheEngineBoundItself(): void
    {
        self::assertSame(1, new AmqpAddress('broker.example', 1, 1.0)->port());
        self::assertSame(
            65535,
            new AmqpAddress('broker.example', 65535, 1.0)->port(),
        );
    }

    public function testAZeroDeadlineIsRefused(): void
    {
        try {
            new AmqpAddress('broker.example', 5672, 0.0);
            self::fail('The zero deadline was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'An AMQP connection timeout must be above zero, got 0.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheDeadlineSplitsIntoItsOwnTwoHalves(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 1.25);

        self::assertSame(1, $amqpAddress->timeoutWholeSeconds());
        self::assertSame(250000, $amqpAddress->timeoutMicroseconds());
    }

    public function testASubSecondDeadlineSplitsIntoZeroWholeSeconds(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 0.5);

        self::assertSame(0, $amqpAddress->timeoutWholeSeconds());
        self::assertSame(500000, $amqpAddress->timeoutMicroseconds());
    }

    public function testAWholeSecondDeadlineCarriesNoSubSecondHalf(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 2.0);

        self::assertSame(2, $amqpAddress->timeoutWholeSeconds());
        self::assertSame(0, $amqpAddress->timeoutMicroseconds());
    }

    public function testASubMicrosecondDeadlineRoundsToTheWholeMicrosecond(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 0.0000015);

        self::assertSame(2, $amqpAddress->timeoutMicroseconds());
    }

    public function testAHalfMicrosecondDeadlineRoundsAwayFromZero(): void
    {
        $amqpAddress = new AmqpAddress('broker.example', 5672, 1.0000025);

        self::assertSame(2, $amqpAddress->timeoutMicroseconds());
    }
}
