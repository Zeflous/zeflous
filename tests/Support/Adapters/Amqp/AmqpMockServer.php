<?php

declare(strict_types=1);

namespace Zef\Test\Support\Adapters\Amqp;

use RuntimeException;

/**
 * The AMQP mock server's spawner: the real broker the delivery
 * store's loopback tier speaks to -- a plain PHP process over an
 * ephemeral loopback port, started with the array-form command so
 * the process this helper owns IS the server its shutdown signal
 * stops (the {@see \Zef\Test\Support\Adapters\Redis\RedisMockServer}
 * doctrine), its address reported through a file the spawner
 * polls, its readiness confirmed by the same loopback socket a
 * real client will connect through, and its model's state
 * readable through the state file the broker's own mutations
 * write -- the broker-side observability the store's verbs alone
 * cannot answer (the books' member counts, the held bodies).
 *
 * @internal
 */
final class AmqpMockServer
{
    /** @var null|resource the server process */
    private $process;

    private string $reportFile = '';

    private string $stateFile = '';

    private string $host = '';

    private int $port = 0;

    /**
     * Starts the server and answers its address -- the endpoint the
     * store's conversation connects to.
     *
     * @throws RuntimeException when the server does not start, does
     *                          not report its address, or never becomes ready
     */
    public function start(): void
    {
        $reportFile = tempnam(sys_get_temp_dir(), 'amqp-mock-');
        $this->reportFile = $reportFile === false ? '' : $reportFile;

        $stateFile = tempnam(sys_get_temp_dir(), 'amqp-mock-state-');
        $this->stateFile = $stateFile === false ? '' : $stateFile;

        $serverLog = tempnam(sys_get_temp_dir(), 'amqp-mock-log-');
        $logFile = $serverLog === false ? '' : $serverLog;
        $script = __DIR__ . '/amqp-mock-server.php';

        $process = proc_open(
            [\PHP_BINARY, $script, $this->reportFile, $this->stateFile],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $logFile, 'w']],
            $pipes,
            __DIR__,
        );
        $this->process = $process === false ? null : $process;

        if ($this->process === null) {
            $this->releaseFiles();

            throw new RuntimeException('the AMQP mock server did not start');
        }

        $address = $this->addressFrom($this->reportFile);

        if ($address === null) {
            $this->stop();

            throw new RuntimeException('the AMQP mock server did not report its address');
        }

        [$this->host, $this->port] = $address;
        $this->awaitReadiness($this->host, $this->port);
    }

    /**
     * The host the server listens on -- the loopback the spawner
     * asked for.
     */
    public function host(): string
    {
        return $this->host;
    }

    /**
     * The port the kernel chose for the server -- ephemeral, never
     * a port another test run holds.
     */
    public function port(): int
    {
        return $this->port;
    }

    /**
     * The broker model's own state -- every queue's ready bodies
     * and the bodies the holds carry, the observability the
     * store's verbs alone cannot answer.
     *
     * @return array{queues: array<string, list<string>>, held: array<string, list<string>>}
     */
    public function state(): array
    {
        $state = $this->stateFile === '' || !is_file($this->stateFile)
            ? ''
            : (string) file_get_contents($this->stateFile);

        if ($state === '') {
            return ['queues' => [], 'held' => []];
        }

        /** @var null|array{queues?: array<string, list<string>>, held?: array<string, list<string>>} $decoded */
        $decoded = json_decode($state, true);

        if ($decoded === null) {
            return ['queues' => [], 'held' => []];
        }

        return [
            'queues' => $decoded['queues'] ?? [],
            'held' => $decoded['held'] ?? [],
        ];
    }

    /**
     * Stops the server and releases its files: the helper owns the
     * process it started.
     */
    public function stop(): void
    {
        if (\is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }

        $this->releaseFiles();
    }

    /**
     * Polls the report file until the server names its address --
     * the kernel's own choice, which only the server can report.
     *
     * @return null|array{string, int}
     */
    private function addressFrom(string $reportFile): ?array
    {
        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $report = $reportFile === '' || !is_file($reportFile)
                ? ''
                : (string) file_get_contents($reportFile);

            if (preg_match('/^(127\.0\.0\.1):(\d+)$/', $report, $match) === 1) {
                return [$match[1], (int) $match[2]];
            }

            usleep(10_000);
        }

        return null;
    }

    /**
     * Polls the loopback address until the server accepts a
     * socket -- the readiness the first client needs.
     */
    private function awaitReadiness(string $host, int $port): void
    {
        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $socket = @fsockopen($host, $port, $errorCode, $errorString, 0.2);

            if (\is_resource($socket)) {
                fclose($socket);

                return;
            }

            usleep(10_000);
        }

        $this->stop();

        throw new RuntimeException('the AMQP mock server never became ready');
    }

    /**
     * Releases the report, state and log files: the helper owns
     * every artefact it created.
     */
    private function releaseFiles(): void
    {
        foreach ([$this->reportFile, $this->stateFile] as $file) {
            $this->release($file);
            $this->release($file . '.staging');
        }

        $this->reportFile = '';
        $this->stateFile = '';
    }

    /**
     * Releases one artefact file -- the early-exit guard the empty
     * or absent spelling answers, the removal the only code that
     * stays nested under nothing.
     */
    private function release(string $file): void
    {
        if ($file === '' || !is_file($file)) {
            return;
        }

        unlink($file);
    }
}
