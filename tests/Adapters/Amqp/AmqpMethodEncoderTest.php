<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpMethodEncoder;

/**
 * Pins the method encoder's whole client vocabulary: every method
 * the family sends, its argument list spelled in the protocol's own
 * field order -- the reserved tickets, strings and bits the grammar
 * still demands -- over exact bytes, so the wire's client half is
 * pinned one method at a time.
 *
 * @internal
 */
#[CoversClass(AmqpMethodEncoder::class)]
final class AmqpMethodEncoderTest extends TestCase
{
    public function testTheIntroductionSpellsThePropertiesTheMechanismAndTheLocale(): void
    {
        self::assertSame(
            "\x00\x0a\x00\x0b"
            . "\x00\x00\x00\x3f"
            . "\x07productS\x00\x00\x00\x21ZEF Framework AMQP delivery store"
            . "\x08platformS\x00\x00\x00\x03PHP"
            . "\x05PLAIN"
            . "\x00\x00\x00\x0a\x00user\x00pass"
            . "\x05en_US",
            new AmqpMethodEncoder()->connectionStartOk(
                ['product' => 'ZEF Framework AMQP delivery store', 'platform' => 'PHP'],
                'PLAIN',
                "\x00user\x00pass",
                'en_US',
            ),
        );
    }

    public function testTheCeilingsAnswerCarriesTheNegotiatedThree(): void
    {
        self::assertSame(
            "\x00\x0a\x00\x1f\x00\x40\x00\x02\x00\x00\x00\x00",
            new AmqpMethodEncoder()->connectionTuneOk(64, 131072, 0),
        );
    }

    public function testTheVirtualHostRidesItsOwnShortstr(): void
    {
        self::assertSame(
            "\x00\x0a\x00\x28\x06/vhost\x00\x00",
            new AmqpMethodEncoder()->connectionOpen('/vhost'),
        );
    }

    public function testTheChannelsOwnOpeningCarriesTheReservedFlag(): void
    {
        self::assertSame(
            "\x00\x14\x00\x0a\x00",
            new AmqpMethodEncoder()->channelOpen(),
        );
    }

    public function testADurableQueueDeclareSpellsTheDurableBit(): void
    {
        self::assertSame(
            "\x00\x32\x00\x0a\x00\x00\x07zef-bus\x40\x00\x00\x00\x00",
            new AmqpMethodEncoder()->queueDeclare('zef-bus', true),
        );
    }

    public function testANonDurableQueueDeclareSpellsTheZeroOctet(): void
    {
        self::assertSame(
            "\x00\x32\x00\x0a\x00\x00\x07zef-bus\x00\x00\x00\x00\x00",
            new AmqpMethodEncoder()->queueDeclare('zef-bus', false),
        );
    }

    public function testAPublishRidesTheDefaultExchangesOwnEmptySpelling(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x28\x00\x00\x00\x07zef-bus\x00",
            new AmqpMethodEncoder()->basicPublish('', 'zef-bus'),
        );
    }

    public function testAPublishNamesItsOwnExchange(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x28\x00\x00\x04news\x07zef-bus\x00",
            new AmqpMethodEncoder()->basicPublish('news', 'zef-bus'),
        );
    }

    public function testAGetSpellsTheQueueAndTheHeldClaim(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x46\x00\x00\x07zef-bus\x00",
            new AmqpMethodEncoder()->basicGet('zef-bus'),
        );
    }

    public function testAnAckSpellsTheOneHeldTag(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x50\x00\x00\x00\x00\x00\x00\x00\x07\x00",
            new AmqpMethodEncoder()->basicAck(7),
        );
    }

    public function testTheTransactionalPostureIsSelected(): void
    {
        self::assertSame(
            "\x00\x5a\x00\x0a\x00",
            new AmqpMethodEncoder()->txSelect(),
        );
    }

    public function testTheBufferedWritesAreCommitted(): void
    {
        self::assertSame(
            "\x00\x5a\x00\x14",
            new AmqpMethodEncoder()->txCommit(),
        );
    }
}
