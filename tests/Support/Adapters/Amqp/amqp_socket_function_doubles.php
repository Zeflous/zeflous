<?php

/**
 * The AMQP socket boundary's function doubles, loaded once into the
 * wire family's own namespace for the whole suite: the corridor fold
 * calls fsockopen, fwrite, fread, stream_set_timeout and fclose
 * unqualified, so PHP resolves them in the namespace first -- these
 * doubles shadow the global calls, answer the engine's own result by
 * default, and expose the arms the tests arm explicitly (a refused
 * connection, a refused or partial write, a dead stream, scripted
 * read chunks), without the engine's own failure answers otherwise
 * emitting warnings -- the fwrite the engine refuses after its own
 * stream ended would otherwise surface as a TypeError the corridor's
 * own refusal family never spells.
 *
 * The read double honours the requested length the engine itself
 * honours: a chunk longer than the request is split, the remainder
 * staying queued for the next read -- so a connection that asked for
 * the wrong length is observable, and a chunked reply reassembles
 * through the buffer the way a real socket delivers it. The write
 * double's int answer is the partial-write arm: the byte count the
 * engine let through, the write loop's own discipline to keep
 * writing past.
 *
 * This is a real, analysed file rather than an eval'd string, for
 * the same reasons the RESP socket boundary's doubles are (see
 * {@see tests/Support/Adapters/Redis/resp_socket_function_doubles.php}):
 * the state they answer from is the typed support class
 * {@see \Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState}.
 *
 * Passthrough is the default for every double, so every other suite
 * -- the loopback tier included -- keeps its real behaviour; only a
 * test that arms an answer sees a double's own. The connect
 * passthrough carries the diagnostics-suppression operator the
 * loopback probe precedent owns ({@see \Zef\Test\Support\Telemetry\OtlpMockServer}):
 * a refused connection is already spelled completely by the errno
 * and error string the engine answers by reference -- the warning it
 * also emits is the same fact twice, noise the suite never asked to
 * hear.
 *
 * @internal
 */

declare(strict_types=1);

namespace Zef\Framework\Adapters\Amqp;

use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

use function fclose as engine_fclose;
use function fread as engine_fread;
use function fsockopen as engine_fsockopen;
use function fwrite as engine_fwrite;
use function stream_set_timeout as engine_stream_set_timeout;

/**
 * The connect boundary: the armed resource the corridor will hold,
 * the refused arm with its own cause, or the engine's own answer.
 *
 * @param int    $errorCode   the engine's own refusal code, answered by reference
 * @param string $errorString the engine's own refusal phrase, answered by reference
 *
 * @return false|resource the stream the corridor asked for, or the refusal
 */
function fsockopen(
    string $hostname,
    int $port,
    int &$errorCode,
    string &$errorString,
    ?float $timeout = null,
): mixed {
    if (AmqpSocketDoubleState::$connectAnswer !== null) {
        if (AmqpSocketDoubleState::$connectAnswer === false) {
            $errorCode = AmqpSocketDoubleState::$connectErrorCode;
            $errorString = AmqpSocketDoubleState::$connectErrorString;

            return false;
        }

        return AmqpSocketDoubleState::$connectAnswer;
    }

    return @engine_fsockopen($hostname, $port, $errorCode, $errorString, $timeout);
}

/**
 * The write boundary: the refused arm, the partial byte count the
 * write loop must keep writing past, or the engine's own answer.
 *
 * @param resource $stream the stream the engine's own call accepts
 * @param null|int $length the byte cap the engine's own call accepts
 *
 * @return false|int the bytes the armed answer lets through, or the engine's own
 */
function fwrite($stream, string $data, ?int $length = null): false|int
{
    $carried = $length === null ? $data : mb_substr($data, 0, $length, '8bit');

    if (AmqpSocketDoubleState::$writeAnswer === false) {
        return false;
    }

    if (\is_int(AmqpSocketDoubleState::$writeAnswer)) {
        AmqpSocketDoubleState::$writtenChunks[] = mb_substr(
            $carried,
            0,
            AmqpSocketDoubleState::$writeAnswer,
            '8bit',
        );

        return min(AmqpSocketDoubleState::$writeAnswer, mb_strlen($carried, '8bit'));
    }

    AmqpSocketDoubleState::$writtenChunks[] = $carried;

    return engine_fwrite($stream, $carried);
}

/**
 * The read boundary: the scripted chunk (honouring the requested
 * length the engine itself honours), the dead-stream arm, the
 * exhausted queue's own end, or the engine's own answer.
 *
 * @param resource $stream the stream the engine's own call accepts
 *
 * @return false|string the chunk the wire will buffer, or the refusal
 */
function fread($stream, int $length): false|string
{
    if ($length < 1) {
        return '';
    }

    if (AmqpSocketDoubleState::$readChunks === null) {
        return engine_fread($stream, $length);
    }

    $chunks = AmqpSocketDoubleState::$readChunks;

    if (($chunks[0] ?? '') === false) {
        return false;
    }

    $chunk = $chunks[0] ?? '';

    if ($chunk === '') {
        return '';
    }

    if (mb_strlen($chunk, '8bit') > $length) {
        AmqpSocketDoubleState::$readChunks[0] = mb_substr($chunk, $length, null, '8bit');

        return mb_substr($chunk, 0, $length, '8bit');
    }

    array_shift(AmqpSocketDoubleState::$readChunks);

    return $chunk;
}

/**
 * The read-deadline refinement: recorded for the tests to observe,
 * answered by the engine's own call.
 *
 * @param resource $stream the stream the engine's own call accepts
 */
function stream_set_timeout($stream, int $seconds, int $microseconds = 0): bool
{
    AmqpSocketDoubleState::$setTimeoutCalls[] = [$seconds, $microseconds];

    return engine_stream_set_timeout($stream, $seconds, $microseconds);
}

/**
 * The release boundary: recorded for the tests to observe, answered
 * by the engine's own call -- the corridor owns the connection it
 * opened, and the release is the close verb's own observable.
 *
 * @param resource $stream the stream the engine's own call accepts
 */
function fclose($stream): bool
{
    AmqpSocketDoubleState::$closedStreams[] = $stream;

    return engine_fclose($stream);
}
