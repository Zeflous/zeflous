<?php

declare(strict_types=1);

namespace Zef\Test\Support\Adapters\Amqp;

/**
 * The AMQP mock broker's own model: the queues of ready bodies,
 * the unacked holds the gets mint and the acks release, and the
 * state file the spawner's test reads -- every mutation written
 * atomically (the tmp-and-rename discipline) so a test never reads
 * a torn state. The model spells the broker's own semantics at
 * the resolution the delivery store's verbs read: a get moves
 * one ready body to the holds (invisible to every later get until
 * the ack releases it or the wire ends), a publish lands one body
 * on a queue, and the transactional buffer the conversation holds
 * lands whole on the commit.
 *
 * @internal
 */
final class AmqpMockBroker
{
    /** @var array<string, list<string>> the ready bodies, keyed by queue name */
    private array $queues = [];

    /** @var array<int, array{string, string}> the unacked holds, keyed by delivery tag: one [queue, body] each */
    private array $held = [];

    private int $nextTag = 0;

    public function __construct(
        private readonly string $stateFile,
    ) {
        $this->writeState();
    }

    /**
     * How many ready bodies one queue holds.
     */
    public function queueCount(string $queue): int
    {
        return \count($this->queues[$queue] ?? []);
    }

    /**
     * Lands one body on a queue -- a publish the transaction
     * flushed, or an immediate publish the claim channel carried.
     */
    public function land(string $queue, string $body): void
    {
        $this->queues[$queue] ??= [];
        $this->queues[$queue][] = $body;
        $this->writeState();
    }

    /**
     * Takes one ready body from a queue into the holds -- the get's
     * own answer, the tag the ack will echo and the body the
     * content frames carry. Null when the queue's ready lane is
     * empty.
     *
     * @return null|array{int, string} the minted tag and the held body
     */
    public function take(string $queue): ?array
    {
        $bodies = $this->queues[$queue] ?? [];

        if ($bodies === []) {
            return null;
        }

        $body = $this->queues[$queue][0];
        $this->queues[$queue] = \array_slice($this->queues[$queue], 1);
        ++$this->nextTag;
        $this->held[$this->nextTag] = [$queue, $body];
        $this->writeState();

        return [$this->nextTag, $body];
    }

    /**
     * Releases one hold -- the ack's own answer, the body gone from
     * the model the way a settled delivery is gone from the broker.
     */
    public function release(int $deliveryTag): void
    {
        unset($this->held[$deliveryTag]);
        $this->writeState();
    }

    /**
     * Writes the model's state to the file the spawner's test
     * reads -- every queue's ready bodies, and the bodies currently
     * held, keyed by the queue they were taken from -- atomically,
     * so a reader never meets a torn write.
     */
    private function writeState(): void
    {
        $held = [];

        foreach ($this->held as [$queue, $body]) {
            $held[$queue] ??= [];
            $held[$queue][] = $body;
        }

        $staging = $this->stateFile . '.staging';
        file_put_contents($staging, json_encode([
            'queues' => $this->queues,
            'held' => $held,
        ]));
        rename($staging, $this->stateFile);
    }
}
