<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpFrameAwaiter;
use Zef\Framework\Adapters\Amqp\AmqpFrameReader;
use Zef\Framework\Adapters\Amqp\AmqpFrameWriter;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;
use Zef\Framework\Adapters\Amqp\AmqpMethodEncoder;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the frame-await discipline over the socket boundary's
 * function doubles: the heartbeat frames the protocol allows
 * anytime skipped until the awaited answer arrives, the broker's
 * own connection close translated into the port's refusal family
 * with its code and sentence carried verbatim, the frame on a
 * channel other than the one awaited refused with both channels
 * named, the connection's own channel refused while another was
 * awaited, the non-method frame and the unexpected method both
 * refused with what arrived spelled, and the channel close the
 * broker spells mid-conversation translated the same way the
 * connection close is.
 *
 * @internal
 */
#[CoversClass(AmqpFrameAwaiter::class)]
#[CoversClass(AmqpFrameReader::class)]
#[CoversClass(AmqpFrameWriter::class)]
#[CoversClass(AmqpMethod::class)]
#[CoversClass(AmqpMethodDecoder::class)]
#[CoversClass(AmqpMethodEncoder::class)]
#[CoversClass(AmqpSocket::class)]
final class AmqpFrameAwaiterTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        AmqpSocketDoubleState::reset();
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
    }

    #[Override]
    protected function tearDown(): void
    {
        AmqpSocketDoubleState::reset();
    }

    public function testAHeartbeatIsSkippedUntilTheAwaitedAnswerArrives(): void
    {
        $this->reads(
            $this->heartbeat(),
            $this->heartbeat(),
            $this->methodFrame(0, "\x00\x0a\x00\x29"),
        );

        [$amqpMethod, $arguments] = $this->awaiter()->awaitMethod(
            0,
            'the open was awaited',
            AmqpMethod::of('connection.open-ok'),
        );

        self::assertSame('connection.open-ok', $amqpMethod->spelling());
        self::assertSame('', $arguments);
    }

    public function testTheBrokersOwnConnectionCloseIsTranslatedVerbatim(): void
    {
        $this->reads(
            $this->methodFrame(
                0,
                "\x00\x0a\x00\x32"
                . "\x01\x40\x11CONNECTION_FORCED\x00\x0a\x00\x32",
            ),
        );

        try {
            $this->awaiter()->awaitMethod(
                0,
                'the tune was awaited',
                AmqpMethod::of('connection.tune'),
            );
            self::fail('The broker close was not translated.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker closed the connection while the tune was'
                . ' awaited: 320 CONNECTION_FORCED (the broker named class 10'
                . ' method 50).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAFrameOnTheConnectionsOwnChannelIsRefusedWhileAnotherWasAwaited(): void
    {
        $this->reads($this->methodFrame(0, "\x00\x3c\x00\x47"));

        try {
            $this->awaiter()->awaitFrame(2, 'the claim was held');
            self::fail('The connection channel frame was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP broker answered a frame on the connection's own"
                . ' channel while the claim was held.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAFrameOnAnotherChannelIsRefusedWithBothChannelsNamed(): void
    {
        $this->reads($this->methodFrame(1, "\x00\x3c\x00\x47"));

        try {
            $this->awaiter()->awaitFrame(2, 'the claim was held');
            self::fail('The wrong-channel frame was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered a frame on channel 1 while channel'
                . ' 2 was awaited (the claim was held).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testANonMethodFrameIsRefusedWithWhatArrivedSpelled(): void
    {
        $this->reads($this->contentHeaderFrame(2));

        try {
            $this->awaiter()->awaitMethod(
                2,
                'the claim was held',
                AmqpMethod::of('basic.get-ok'),
            );
            self::fail('The non-method frame was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered a content header frame while the'
                . ' claim was held.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnUnexpectedMethodIsRefusedWithBothMethodsSpelled(): void
    {
        $this->reads($this->methodFrame(2, "\x00\x3c\x00\x48"));

        try {
            $this->awaiter()->awaitMethod(
                2,
                'the claim was held',
                AmqpMethod::of('basic.get-ok'),
            );
            self::fail('The unexpected method was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered basic.get-empty while the claim'
                . ' was held.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheBrokersOwnChannelCloseIsTranslatedVerbatim(): void
    {
        $this->reads(
            $this->methodFrame(
                2,
                "\x00\x14\x00\x28"
                . "\x01\x94\x09NOT_FOUND\x00\x32\x00\x0a",
            ),
        );

        try {
            $this->awaiter()->awaitMethod(
                2,
                'the claim was held',
                AmqpMethod::of('basic.get-ok'),
            );
            self::fail('The channel close was not translated.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker closed channel 2 while the claim was held:'
                . ' 404 NOT_FOUND (the broker named class 50 method 10).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAChannelCloseOnTheConnectionsOwnChannelIsRefusedAsAnUnexpectedMethod(): void
    {
        $this->reads(
            $this->methodFrame(
                0,
                "\x00\x14\x00\x28"
                . "\x01\x94\x09NOT_FOUND\x00\x32\x00\x0a",
            ),
        );

        try {
            $this->awaiter()->awaitMethod(
                0,
                'the start was awaited',
                AmqpMethod::of('connection.start'),
            );
            self::fail('The connection channel close was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered channel.close while the start was'
                . ' awaited.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAConnectionChannelFrameIsAnsweredWhenTheConnectionWasAwaited(): void
    {
        $this->reads($this->methodFrame(0, "\x00\x0a\x00\x0a"));

        $amqpFrame = $this->awaiter()->awaitFrame(0, 'the start was awaited');

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame(0, $amqpFrame->channel());
        self::assertSame('connection.start', $amqpFrame->method()->spelling());
    }

    public function testAContentBodyFrameIsSpelledInItsOwnRefusal(): void
    {
        $this->reads(
            "\x03\x00\x02\x00\x00\x00\x02ok\xce",
        );

        try {
            $this->awaiter()->awaitMethod(
                2,
                'the claim was held',
                AmqpMethod::of('basic.get-ok'),
            );
            self::fail('The content body frame was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered a content body frame while the'
                . ' claim was held.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    /**
     * Arms the scripted chunks the corridor will read.
     *
     * @param string ...$chunks the chunks the engine will deliver, in order
     */
    private function reads(string ...$chunks): void
    {
        AmqpSocketDoubleState::$readChunks = array_values($chunks);
    }

    private function awaiter(): AmqpFrameAwaiter
    {
        $amqpSocket = new AmqpSocket(new AmqpAddress('broker.example', 5672, 1.0));

        return new AmqpFrameAwaiter(
            new AmqpFrameReader($amqpSocket),
            new AmqpMethodDecoder(),
        );
    }

    private function heartbeat(): string
    {
        return "\x04\x00\x00\x00\x00\x00\x00\xce";
    }

    /**
     * One whole method frame: the type, the channel, the payload's
     * own size, the payload itself, and the end byte.
     */
    private function methodFrame(int $channel, string $payload): string
    {
        return "\x01"
            . pack('n', $channel)
            . pack('N', mb_strlen($payload, '8bit'))
            . $payload
            . "\xce";
    }

    /**
     * One whole content header frame on the given channel.
     */
    private function contentHeaderFrame(int $channel): string
    {
        $payload = "\x00\x3c\x00\x00\x00\x00\x00\x00\x00\x00\x02\x10\x00\x02";

        return "\x02"
            . pack('n', $channel)
            . pack('N', mb_strlen($payload, '8bit'))
            . $payload
            . "\xce";
    }
}
