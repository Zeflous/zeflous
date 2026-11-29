<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpMethod;

/**
 * Pins the method catalogue's own closed vocabulary: every spelling
 * the family pins answers its own numeric identity, every numeric
 * identity the catalogue knows answers its own spelling, the pair
 * the catalogue never pinned answers the numeric spelling, and the
 * spelling the family never pinned is refused with the spelling
 * named.
 *
 * @internal
 */
#[CoversClass(AmqpMethod::class)]
final class AmqpMethodTest extends TestCase
{
    /**
     * The whole catalogue, spelled -- one row per pinned method, so
     * the walk below pins every entry the family carries.
     *
     * @var array<string, array{int, int}>
     */
    private const array CATALOGUE = [
        'connection.start' => [10, 10],
        'connection.start-ok' => [10, 11],
        'connection.tune' => [10, 30],
        'connection.tune-ok' => [10, 31],
        'connection.open' => [10, 40],
        'connection.open-ok' => [10, 41],
        'connection.close' => [10, 50],
        'channel.open' => [20, 10],
        'channel.open-ok' => [20, 11],
        'channel.close' => [20, 40],
        'queue.declare' => [50, 10],
        'queue.declare-ok' => [50, 11],
        'basic.publish' => [60, 40],
        'basic.get' => [60, 70],
        'basic.get-ok' => [60, 71],
        'basic.get-empty' => [60, 72],
        'basic.ack' => [60, 80],
        'tx.select' => [90, 10],
        'tx.select-ok' => [90, 11],
        'tx.commit' => [90, 20],
        'tx.commit-ok' => [90, 21],
    ];

    public function testEveryPinnedSpellingAnswersItsOwnIdentity(): void
    {
        foreach (self::CATALOGUE as $spelling => [$classId, $methodId]) {
            $amqpMethod = AmqpMethod::of($spelling);

            self::assertSame($classId, $amqpMethod->classId(), $spelling);
            self::assertSame($methodId, $amqpMethod->methodId(), $spelling);
            self::assertSame($spelling, $amqpMethod->spelling());
        }
    }

    public function testEveryCataloguedIdentityAnswersItsOwnSpelling(): void
    {
        foreach (self::CATALOGUE as $spelling => [$classId, $methodId]) {
            self::assertSame(
                $spelling,
                AmqpMethod::ofFrame($classId, $methodId)->spelling(),
                $spelling,
            );
        }
    }

    public function testAnUnpinnedIdentityAnswersTheNumericSpelling(): void
    {
        $amqpMethod = AmqpMethod::ofFrame(10, 99);

        self::assertSame(10, $amqpMethod->classId());
        self::assertSame(99, $amqpMethod->methodId());
        self::assertSame('class 10 method 99', $amqpMethod->spelling());
    }

    public function testASpellingTheFamilyNeverPinnedIsRefused(): void
    {
        try {
            AmqpMethod::of('basic.return');
            self::fail('The unpinned spelling was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP method spelling 'basic.return' is not one the family pins.",
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTwoIdentitiesAreTheSameMethodOnlyWhenBothHalvesMatch(): void
    {
        self::assertTrue(
            AmqpMethod::of('connection.start')->equals(AmqpMethod::ofFrame(10, 10)),
        );
        self::assertFalse(
            AmqpMethod::of('connection.start')->equals(
                AmqpMethod::of('connection.start-ok'),
            ),
        );
        self::assertFalse(
            AmqpMethod::of('connection.start')->equals(
                AmqpMethod::of('channel.open'),
            ),
        );
    }

    public function testAnIdentitySharingOnlyTheClassIsNotTheSameMethod(): void
    {
        self::assertFalse(
            AmqpMethod::of('basic.get')->equals(AmqpMethod::of('basic.get-ok')),
        );
    }
}
