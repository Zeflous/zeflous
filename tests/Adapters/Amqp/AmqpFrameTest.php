<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;

/**
 * Pins the frame's own carriage: the three parts every frame
 * carries, the two method-frame views (the identity the first four
 * bytes spell, the argument bytes past them), and the four type
 * spellings the protocol's own constants name.
 *
 * @internal
 */
#[CoversClass(AmqpFrame::class)]
#[CoversClass(AmqpMethod::class)]
#[CoversClass(AmqpUnpack::class)]
final class AmqpFrameTest extends TestCase
{
    public function testAFrameAnswersItsOwnThreeParts(): void
    {
        $amqpFrame = new AmqpFrame(AmqpFrame::TYPE_METHOD, 7, 'xy');

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame(7, $amqpFrame->channel());
        self::assertSame('xy', $amqpFrame->payload());
    }

    public function testAMethodFrameSpellsItsOwnIdentity(): void
    {
        $amqpFrame = new AmqpFrame(
            AmqpFrame::TYPE_METHOD,
            0,
            "\x00\x0a\x00\x0a\x00\x00",
        );

        $amqpMethod = $amqpFrame->method();

        self::assertSame('connection.start', $amqpMethod->spelling());
        self::assertSame(10, $amqpMethod->classId());
        self::assertSame(10, $amqpMethod->methodId());
    }

    public function testTheArgumentsRidePastTheIdentity(): void
    {
        $amqpFrame = new AmqpFrame(
            AmqpFrame::TYPE_METHOD,
            2,
            "\x00\x3c\x00\x47\x0brecords",
        );

        self::assertSame("\x0brecords", $amqpFrame->arguments());
        self::assertSame('basic.get-ok', $amqpFrame->method()->spelling());
    }

    public function testAnEmptyArgumentListIsTheEmptyString(): void
    {
        $amqpFrame = new AmqpFrame(
            AmqpFrame::TYPE_METHOD,
            0,
            "\x00\x3c\x00\x50",
        );

        self::assertSame('basic.ack', $amqpFrame->method()->spelling());
        self::assertSame('', $amqpFrame->arguments());
    }

    public function testAHeartbeatFrameCarriesItsOwnType(): void
    {
        $amqpFrame = new AmqpFrame(AmqpFrame::TYPE_HEARTBEAT, 0, '');

        self::assertSame(AmqpFrame::TYPE_HEARTBEAT, $amqpFrame->type());
        self::assertSame('', $amqpFrame->payload());
    }
}
