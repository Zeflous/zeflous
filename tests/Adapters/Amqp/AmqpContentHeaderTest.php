<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Amqp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpContentHeader;

/**
 * Pins the content header codec's own two halves: the published
 * record's announcement (the basic class, the zero weight, the body
 * size, the one property the family spells -- the persistent
 * delivery mode), and the answered header's body-size reading with
 * its own truncation refusal.
 *
 * @internal
 */
#[CoversClass(AmqpContentHeader::class)]
final class AmqpContentHeaderTest extends TestCase
{
    public function testAPublishedRecordAnnouncesItselfInItsOwnBytes(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x00"
            . "\x00\x00\x00\x00\x00\x00\x01\x02"
            . "\x10\x00\x02",
            new AmqpContentHeader()->encode(258),
        );
    }

    public function testAZeroBodyIsAnnouncedAsTheZeroSize(): void
    {
        self::assertSame(
            "\x00\x3c\x00\x00"
            . "\x00\x00\x00\x00\x00\x00\x00\x00"
            . "\x10\x00\x02",
            new AmqpContentHeader()->encode(0),
        );
    }

    public function testTheBodySizeOneAnsweredHeaderAnnouncesIsRead(): void
    {
        $payload = new AmqpContentHeader()->encode(258);

        self::assertSame(258, new AmqpContentHeader()->bodySizeOf($payload));
    }

    public function testAHeaderCarryingPropertiesPastTheTwelveBytesReadsItsBodySize(): void
    {
        $payload = "\x00\x3c\x00\x00"
            . "\x00\x00\x00\x00\x00\x00\x00\x0b"
            . "\x00\x00";

        self::assertSame(11, new AmqpContentHeader()->bodySizeOf($payload));
    }

    public function testAHeaderShorterThanTheBodySizeIsRefused(): void
    {
        try {
            new AmqpContentHeader()->bodySizeOf("\x00\x3c\x00\x00\x00\x00");
            self::fail('The short header was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The content header is refused: it ends before the body size does.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAHeaderOfExactlyTheTwelveBytesReadsItsBodySize(): void
    {
        $payload = "\x00\x3c\x00\x00"
            . "\x00\x00\x00\x00\x00\x00\x00\x0b";

        self::assertSame(11, new AmqpContentHeader()->bodySizeOf($payload));
    }
}
