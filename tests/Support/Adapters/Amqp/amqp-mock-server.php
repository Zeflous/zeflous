<?php

declare(strict_types=1);

namespace Zef\Test\Support\Adapters\Amqp;

/*
 * The AMQP mock server's process script: the entry point the
 * spawner (AmqpMockServer) execs directly -- the array-form
 * command, so the process the spawner owns IS the server its
 * shutdown signal stops. The loop reports its ephemeral address to
 * the report file the spawner polls, the broker model's state to
 * the state file the spawner's test reads, and serves until
 * stopped.
 *
 * Internal test support, never shipped.
 */

require __DIR__ . '/../../../../vendor/autoload.php';

$reportFile = $argv[1] ?? '';
$stateFile = $argv[2] ?? '';

if ($reportFile === '' || $stateFile === '') {
    exit(2);
}

new AmqpMockServerLoop($reportFile, $stateFile)->run();
