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
use Zef\Framework\Adapters\Amqp\AmqpHandshake;
use Zef\Framework\Adapters\Amqp\AmqpMethod;
use Zef\Framework\Adapters\Amqp\AmqpMethodDecoder;
use Zef\Framework\Adapters\Amqp\AmqpMethodEncoder;
use Zef\Framework\Adapters\Amqp\AmqpSocket;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;

/**
 * Pins the wire family's real tier over the loopback the kernel
 * itself spells: the corridor the engine's own fsockopen answers,
 * the frame bytes carried whole between two real sockets, the
 * short chunks the engine delivers on a busy wire reassembled
 * through the frame reader's own buffer, the handshake's whole
 * conversation spoken against a scripted broker end -- the
 * protocol header, the PLAIN credentials, the negotiated tune-ok,
 * the virtual host -- the heartbeat the awaiting fold skips over
 * the same real wire, and the stream a vanished peer ends. The
 * broker end is a plain in-process server on an ephemeral port:
 * the same loopback discipline the Redis family's own server tier
 * rides, without the cross-process spawner the Redis tier needs
 * (the AMQP battery's scripted tier answers the double's arms, so
 * the real tier needs no serving process of its own).
 *
 * @internal
 */
#[CoversClass(AmqpFrameAwaiter::class)]
#[CoversClass(AmqpFrameReader::class)]
#[CoversClass(AmqpFrameWriter::class)]
#[CoversClass(AmqpHandshake::class)]
#[CoversClass(AmqpMethodDecoder::class)]
#[CoversClass(AmqpMethodEncoder::class)]
#[CoversClass(AmqpSocket::class)]
final class AmqpWireLoopbackTest extends TestCase
{
    /** @var null|resource the listening socket the broker end rides */
    private $server;

    private string $host = '';

    private int $port = 0;

    #[Override]
    protected function setUp(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorString);

        if ($server === false) {
            self::fail('The loopback broker did not start: ' . $errorString);
        }

        $this->server = $server;
        $name = stream_socket_get_name($server, false);

        if ($name === false) {
            self::fail('The loopback broker did not name its own address.');
        }

        [$this->host, $port] = explode(':', $name);
        $this->port = (int) $port;
    }

    #[Override]
    protected function tearDown(): void
    {
        if (!\is_resource($this->server)) {
            return;
        }

        fclose($this->server);
    }

    public function testTheProtocolHeaderIsCarriedWholeOverTheEngineWire(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();

        $amqpSocket->write("AMQP\x00\x00\x09\x01");

        self::assertSame("AMQP\x00\x00\x09\x01", $this->readExact($peer, 8));
    }

    public function testAFrameWrittenWholeIsReadWhole(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();

        new AmqpFrameWriter($amqpSocket)->frame(
            new AmqpFrame(AmqpFrame::TYPE_METHOD, 1, "\x00\x32\x00\x0a"),
        );

        self::assertSame(
            "\x01\x00\x01\x00\x00\x00\x04\x00\x32\x00\x0a\xce",
            $this->readExact($peer, 12),
        );
    }

    public function testAFrameDeliveredInShortChunksIsReassembledWhole(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();
        $frame = "\x01\x00\x00\x00\x00\x00\x04\x00\x0a\x00\x0a\xce";

        fwrite($peer, mb_substr($frame, 0, 3, '8bit'));
        usleep(80_000);
        fwrite($peer, mb_substr($frame, 3, 4, '8bit'));
        usleep(80_000);
        fwrite($peer, mb_substr($frame, 7, null, '8bit'));

        $amqpFrame = new AmqpFrameReader($amqpSocket)->frame();

        self::assertSame(AmqpFrame::TYPE_METHOD, $amqpFrame->type());
        self::assertSame(0, $amqpFrame->channel());
        self::assertSame('connection.start', $amqpFrame->method()->spelling());
        self::assertSame('', $amqpFrame->arguments());
    }

    public function testTheHeartbeatIsSkippedOverTheEngineWire(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();
        $peerFrames = [
            "\x04\x00\x00\x00\x00\x00\x00\xce",
            "\x01\x00\x00\x00\x00\x00\x04\x00\x0a\x00\x0a\xce",
        ];

        fwrite($peer, $peerFrames[0]);
        usleep(80_000);
        fwrite($peer, $peerFrames[1]);

        [$amqpMethod] = new AmqpFrameAwaiter(
            new AmqpFrameReader($amqpSocket),
            new AmqpMethodDecoder(),
        )->awaitMethod(
            0,
            'the start was awaited',
            AmqpMethod::of('connection.start'),
        );

        self::assertSame('connection.start', $amqpMethod->spelling());
    }

    public function testTheWholeHandshakeIsSpokenAgainstAScriptedBroker(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();

        $amqpHandshake = new AmqpHandshake(
            $amqpSocket,
            new AmqpFrameWriter($amqpSocket),
            new AmqpFrameAwaiter(
                new AmqpFrameReader($amqpSocket),
                new AmqpMethodDecoder(),
            ),
            new AmqpMethodEncoder(),
        );

        fwrite(
            $peer,
            $this->frame(0, "\x00\x0a\x00\x0a")
            . $this->frame(0, "\x00\x0a\x00\x1e\x08\x00\x00\x02\x00\x00\x00\x03")
            . $this->frame(0, "\x00\x0a\x00\x29"),
        );

        [$channelMax, $frameMax] = $amqpHandshake->run('user', 'pass', '/');

        self::assertSame(64, $channelMax);
        self::assertSame(131072, $frameMax);
        self::assertSame("AMQP\x00\x00\x09\x01", $this->readExact($peer, 8));

        $startOk = $this->readFrame($peer);
        self::assertSame("\x00\x0a\x00\x0b", mb_substr($startOk, 0, 4, '8bit'));
        self::assertStringContainsString("\x05PLAIN", $startOk);
        self::assertStringContainsString("\x00\x00\x00\x0a\x00user\x00pass", $startOk);
        self::assertStringContainsString("\x05en_US", $startOk);

        $tuneOk = $this->readFrame($peer);
        self::assertSame("\x00\x0a\x00\x1f\x00\x40\x00\x02\x00\x00\x00\x00", $tuneOk);

        $open = $this->readFrame($peer);
        self::assertSame("\x00\x0a\x00\x28\x01/\x00\x00", $open);
    }

    public function testAVanishedPeerEndsTheStreamTheFrameWalkReads(): void
    {
        $amqpSocket = $this->connect();
        $peer = $this->accept();

        fwrite($peer, "\x01\x00\x00");
        usleep(80_000);
        fclose($peer);

        try {
            new AmqpFrameReader($amqpSocket)->frame();
            self::fail('The vanished peer did not end the stream.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection ended before the frame was complete.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testARefusedEngineConnectionNamesTheLoopbackAddress(): void
    {
        $port = $this->port;

        if (\is_resource($this->server)) {
            fclose($this->server);
            $this->server = null;
        }

        try {
            new AmqpSocket(new AmqpAddress('127.0.0.1', $port, 1.0));
            self::fail('The refused engine connection was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP broker at '127.0.0.1:" . $port . "' refused the"
                . ' connection: Connection refused (111).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    private function connect(): AmqpSocket
    {
        return new AmqpSocket(new AmqpAddress($this->host, $this->port, 2.0));
    }

    /**
     * @return resource the broker end the kernel answered
     */
    private function accept(): mixed
    {
        $server = $this->server;

        if (!\is_resource($server)) {
            self::fail('The loopback broker end never arrived.');
        }

        $peer = stream_socket_accept($server, 2.0);

        if ($peer === false) {
            self::fail('The loopback broker end never arrived.');
        }

        stream_set_timeout($peer, 2, 0);

        return $peer;
    }

    /**
     * Reads the exact byte count from the broker end -- the server
     * side's own read loop, refusing the moment the peer ends or
     * the deadline passes.
     *
     * @param resource $peer the broker end
     */
    private function readExact($peer, int $length): string
    {
        $bytes = '';

        while (mb_strlen($bytes, '8bit') < $length) {
            $remaining = $length - mb_strlen($bytes, '8bit');
            $chunk = fread($peer, max(1, $remaining));

            if ($chunk === false || $chunk === '') {
                self::fail('The broker end ended before the bytes arrived.');
            }

            $bytes .= $chunk;
        }

        return $bytes;
    }

    /**
     * Reads one whole method frame's payload from the broker end --
     * the header, the payload the size bounds, and the end byte the
     * protocol demands after every frame.
     *
     * @param resource $peer the broker end
     */
    private function readFrame($peer): string
    {
        $header = $this->readExact($peer, 7);
        $size = AmqpUnpack::integer('N', mb_substr($header, 3, 4, '8bit'));
        $payload = $this->readExact($peer, $size);
        $this->readExact($peer, 1);

        return $payload;
    }

    /**
     * One whole method frame the scripted broker carries.
     */
    private function frame(int $channel, string $payload): string
    {
        return "\x01"
            . pack('n', $channel)
            . pack('N', mb_strlen($payload, '8bit'))
            . $payload
            . "\xce";
    }
}
