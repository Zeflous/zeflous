<?php

declare(strict_types=1);

namespace Zef\Test\Support\Adapters\Amqp;

/**
 * The AMQP mock server's own loop: one listener on an ephemeral
 * loopback port, every accepted client served concurrently through
 * a select loop -- the same discipline the Redis mock server's
 * loop spells -- with the broker model ({@see AmqpMockBroker}) the
 * ONE truth every conversation reads and every conversation's own
 * posture ({@see AmqpMockConversation}) the connection it rides
 * owns: the queues are the broker's, the transactional buffers and
 * the carriages in flight are the connection's. Each connection's
 * bytes buffer until a whole frame has arrived, the frame is
 * dispatched, and the answers the dispatch spelled are carried
 * back on the same stream.
 *
 * @internal
 */
final readonly class AmqpMockServerLoop
{
    private const string PROTOCOL_HEADER = "AMQP\x00\x00\x09\x01";

    public function __construct(
        private string $reportFile,
        private string $stateFile,
    ) {
    }

    /**
     * Runs the loop until the process is stopped -- the spawner
     * owns the process's lifetime -- or the select itself refuses,
     * the one honest exit a broken descriptor set answers.
     */
    public function run(): void
    {
        $errorCode = 0;
        $errorString = '';
        $listener = stream_socket_server(
            'tcp://127.0.0.1:0',
            $errorCode,
            $errorString,
        );

        if ($listener === false) {
            return;
        }

        $address = stream_socket_get_name($listener, false);

        if ($address === false || $address === '') {
            return;
        }

        file_put_contents($this->reportFile, $address);

        $amqpMockBroker = new AmqpMockBroker($this->stateFile);
        $clients = [];
        $conversations = [];
        $buffers = [];
        $awaitingHeaders = [];

        while (true) {
            $read = [$listener];
            foreach ($clients as $client) {
                $read[] = $client;
            }

            $write = null;
            $except = null;

            if (stream_select($read, $write, $except, null) === false) {
                return;
            }

            foreach ($read as $stream) {
                if ($stream === $listener) {
                    $client = @stream_socket_accept($listener, 0);

                    if ($client === false) {
                        continue;
                    }

                    $id = (int) $client;
                    $clients[$id] = $client;
                    $conversations[$id] = new AmqpMockConversation($amqpMockBroker);
                    $buffers[$id] = '';
                    $awaitingHeaders[$id] = true;

                    continue;
                }

                $id = (int) $stream;
                $chunk = fread($stream, 8192);

                if ($chunk === false || $chunk === '') {
                    fclose($stream);
                    unset(
                        $clients[$id],
                        $conversations[$id],
                        $buffers[$id],
                        $awaitingHeaders[$id],
                    );

                    continue;
                }

                $buffers[$id] .= $chunk;

                if (!$this->serve($clients[$id], $conversations[$id], $id, $buffers, $awaitingHeaders)) {
                    fclose($clients[$id]);
                    unset(
                        $clients[$id],
                        $conversations[$id],
                        $buffers[$id],
                        $awaitingHeaders[$id],
                    );
                }
            }
        }
    }

    /**
     * Serves one connection's buffered bytes: the protocol header
     * the connection opens with answered with the conversation's
     * opening, then every whole frame dispatched and answered -- the
     * unconsumed tail left in the buffer for the next chunk. False
     * the connection's own header refused, the one drop the loop
     * answers.
     *
     * @param resource           $client          the connection's own stream
     * @param array<int, string> $buffers         the connections' byte buffers, keyed by stream identity
     * @param array<int, bool>   $awaitingHeaders whether each connection still owes its protocol header
     */
    private function serve(
        $client,
        AmqpMockConversation $amqpMockConversation,
        int $id,
        array &$buffers,
        array &$awaitingHeaders,
    ): bool {
        if ($awaitingHeaders[$id]) {
            if (mb_strlen($buffers[$id], '8bit') < 8) {
                return true;
            }

            if (mb_substr($buffers[$id], 0, 8, '8bit') !== self::PROTOCOL_HEADER) {
                return false;
            }

            $buffers[$id] = mb_substr($buffers[$id], 8, null, '8bit');
            $awaitingHeaders[$id] = false;
            fwrite($client, $amqpMockConversation->begin());
        }

        while (mb_strlen($buffers[$id], '8bit') >= 8) {
            $type = \ord($buffers[$id][0]);
            $channel = \Zef\Framework\Adapters\Amqp\AmqpUnpack::integer('n', mb_substr($buffers[$id], 1, 2, '8bit'));
            $size = \Zef\Framework\Adapters\Amqp\AmqpUnpack::integer('N', mb_substr($buffers[$id], 3, 4, '8bit'));

            if (mb_strlen($buffers[$id], '8bit') < 8 + $size) {
                break;
            }

            $payload = mb_substr($buffers[$id], 7, $size, '8bit');
            $buffers[$id] = mb_substr($buffers[$id], 8 + $size, null, '8bit');

            if ($type === 4) {
                continue;
            }

            $amqpMockConversation->apply($type, $channel, $payload);
            fwrite($client, $amqpMockConversation->drainAnswers());
        }

        return true;
    }
}
