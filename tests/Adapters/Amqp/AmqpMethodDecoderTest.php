<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpDeclareOk;
use Zef\Framework\Adapters\Amqp\AmqpDelivery;
use Zef\Framework\Adapters\Amqp\AmqpGetOk;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;
use Zef\Framework\Adapters\Amqp\AmqpServerClose;
use Zef\Framework\Adapters\Amqp\AmqpTune;

/**
 * Pins the method decoder's whole server vocabulary: every method
 * the family reads walked over the reader's primitives into its own
 * record, and each record's own answer -- with every truncated
 * argument list refused with the method whose grammar the bytes
 * refused named first.
 *
 * @internal
 */
#[CoversClass(AmqpDeclareOk::class)]
#[CoversClass(AmqpDelivery::class)]
#[CoversClass(AmqpGetOk::class)]
#[CoversClass(AmqpMethodDecoder::class)]
#[CoversClass(AmqpServerClose::class)]
#[CoversClass(AmqpTune::class)]
final class AmqpMethodDecoderTest extends TestCase
{
    public function testTheCeilingsTheBrokerAnsweredAreDecoded(): void
    {
        $amqpTune = new AmqpMethodDecoder()->connectionTune(
            "\x08\x00\x00\x02\x00\x00\x00\x03",
        );

        self::assertSame(2048, $amqpTune->channelMax());
        self::assertSame(131072, $amqpTune->frameMax());
        self::assertSame(3, $amqpTune->heartbeat());
    }

    public function testAQueuesOwnDeclareIsDecodedWithItsTwoCounts(): void
    {
        $amqpDeclareOk = new AmqpMethodDecoder()->queueDeclareOk(
            "\x07zef-bus\x00\x00\x00\x05\x00\x00\x00\x02",
        );

        self::assertSame('zef-bus', $amqpDeclareOk->queue());
        self::assertSame(5, $amqpDeclareOk->messageCount());
        self::assertSame(2, $amqpDeclareOk->consumerCount());
    }

    public function testAHeldDeliverysOwnIdentityIsDecoded(): void
    {
        $amqpGetOk = new AmqpMethodDecoder()->basicGetOk(
            "\x00\x00\x00\x00\x00\x00\x00\x09"
            . "\x01"
            . "\x04news"
            . "\x07zef-bus"
            . "\x00\x00\x00\x03",
        );

        self::assertSame(9, $amqpGetOk->deliveryTag());
        self::assertTrue($amqpGetOk->redelivered());
        self::assertSame('news', $amqpGetOk->exchange());
        self::assertSame('zef-bus', $amqpGetOk->routingKey());
        self::assertSame(3, $amqpGetOk->messageCount());
    }

    public function testAFreshDeliverysOwnRedeliveredFlagIsFalse(): void
    {
        $amqpGetOk = new AmqpMethodDecoder()->basicGetOk(
            "\x00\x00\x00\x00\x00\x00\x00\x01"
            . "\x00"
            . "\x00"
            . "\x07zef-bus"
            . "\x00\x00\x00\x00",
        );

        self::assertFalse($amqpGetOk->redelivered());
        self::assertSame('', $amqpGetOk->exchange());
    }

    public function testTheBrokersOwnRefusalIsDecodedWithItsOwnSentence(): void
    {
        $amqpServerClose = new AmqpMethodDecoder()->serverClose(
            "\x01\x94"
            . "\x09NOT_FOUND"
            . "\x00\x32"
            . "\x00\x0a",
        );

        self::assertSame(404, $amqpServerClose->replyCode());
        self::assertSame('NOT_FOUND', $amqpServerClose->replyText());
        self::assertSame(50, $amqpServerClose->classId());
        self::assertSame(10, $amqpServerClose->methodId());
    }

    public function testATruncatedTuneIsRefusedWithTheMethodNamed(): void
    {
        try {
            new AmqpMethodDecoder()->connectionTune("\x08\x00");
            self::fail('The truncated tune was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The connection.tune arguments are refused: The AMQP method'
                . ' arguments end before a long does.',
                $invalidArgumentException->getMessage(),
            );
            self::assertSame(0, $invalidArgumentException->getCode());
        }
    }

    public function testATruncatedDeclareOkIsRefusedWithTheMethodNamed(): void
    {
        try {
            new AmqpMethodDecoder()->queueDeclareOk("\x07zef");
            self::fail('The truncated declare-ok was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The queue.declare-ok arguments are refused: The AMQP method'
                . ' arguments end before a shortstr does.',
                $invalidArgumentException->getMessage(),
            );
            self::assertSame(0, $invalidArgumentException->getCode());
        }
    }

    public function testATruncatedGetOkIsRefusedWithTheMethodNamed(): void
    {
        try {
            new AmqpMethodDecoder()->basicGetOk("\x00\x00\x00\x00\x00\x00\x00");
            self::fail('The truncated get-ok was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The basic.get-ok arguments are refused: The AMQP method'
                . ' arguments end before a longlong does.',
                $invalidArgumentException->getMessage(),
            );
            self::assertSame(0, $invalidArgumentException->getCode());
        }
    }

    public function testATruncatedCloseIsRefusedWithTheMethodNamed(): void
    {
        try {
            new AmqpMethodDecoder()->serverClose("\x01\x94\x03NO");
            self::fail('The truncated close was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The the broker close arguments are refused: The AMQP method'
                . ' arguments end before a shortstr does.',
                $invalidArgumentException->getMessage(),
            );
            self::assertSame(0, $invalidArgumentException->getCode());
        }
    }

    public function testTheHeldDeliveryRecordCarriesItsOwnThreeParts(): void
    {
        $amqpDelivery = new AmqpDelivery(7, true, 'record');

        self::assertSame(7, $amqpDelivery->deliveryTag());
        self::assertTrue($amqpDelivery->redelivered());
        self::assertSame('record', $amqpDelivery->body());
    }

    public function testAFreshHeldDeliveryCarriesItsOwnFalseFlag(): void
    {
        $amqpDelivery = new AmqpDelivery(1, false, '');

        self::assertFalse($amqpDelivery->redelivered());
        self::assertSame('', $amqpDelivery->body());
    }
}
