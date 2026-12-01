<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Event;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Event\WorkerDrainSentinel;
use Zef\Framework\Adapters\Event\WorkerRelayLoop;
use Zef\Framework\Adapters\Event\WorkerRelayOutcome;
use Zef\Framework\Event\DurableEventDispatcher;
use Zef\Framework\Event\DurableEventListener;
use Zef\Framework\Event\EventDispatcher;
use Zef\Framework\Event\EventName;
use Zef\Framework\Event\EventShape;
use Zef\Framework\Event\ListenerPriority;
use Zef\Framework\Event\RetryPolicy;
use Zef\Framework\Event\TransactionalEventDispatcher;
use Zef\Test\Event\DurableRecordingListener;
use Zef\Test\Event\EventLog;
use Zef\Test\Event\FixedResolver;
use Zef\Test\Event\InMemoryDeliveryStore;
use Zef\Test\Event\InMemoryOutboxStore;

/**
 * Pins the worker relay loop's discipline end to end, over the
 * REAL transactional facade composition a deployment rides (the
 * relay arm is never doubled -- the loop is the discipline around
 * the facade's own relay verb, so every test relays the real
 * regime): one pass per handed moment, the schedule's own ending
 * as one exit, the sentinel read at every iteration boundary as
 * the other -- armed before the first ask, armed while the
 * schedule was handing (a real moment, and the schedule's own
 * null ending) -- each observed by what actually happened (the
 * rows relayed, the entries admitted, the asks, the outbox's own
 * pending count), never by an outcome count alone. The limit
 * flows into every pass, the handed now is never consumed (the
 * relay has no due arithmetic to feed it to -- the outbox's rows
 * are pending until relayed, whatever moment the host hands), and
 * the construction refuses a limit that is not a batch.
 *
 * @internal
 */
#[CoversClass(WorkerRelayLoop::class)]
#[CoversClass(WorkerRelayOutcome::class)]
#[CoversClass(WorkerDrainSentinel::class)]
final class WorkerRelayLoopTest extends TestCase
{
    public function testTheLoopRelaysOnePassPerHandedMomentAndEndsWithTheSchedule(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $eventLog = new EventLog();
        $durableRecordingListener = new DurableRecordingListener($eventLog, 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);
        $transactional->defer(new EventName('order.paid'), ['amount' => 20], 101);

        $scriptedDrainSchedule = new ScriptedDrainSchedule([500, 600]);
        $workerRelayLoop = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 10);

        $outcome = $workerRelayLoop->run($scriptedDrainSchedule);

        self::assertSame(2, $outcome->passes());
        self::assertFalse($outcome->stoppedBySentinel());
        self::assertSame(2, $scriptedDrainSchedule->asks());
        self::assertSame(0, $inMemoryOutboxStore->pendingCount());
        self::assertSame(2, $inMemoryDeliveryStore->pendingCount());
        self::assertNotNull($outcome->lastOutcome());
        self::assertSame(0, $outcome->lastOutcome()->relayed());
        self::assertSame(0, $outcome->lastOutcome()->admitted());
    }

    public function testTheLimitFlowsIntoEveryPass(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);
        $transactional->defer(new EventName('order.paid'), ['amount' => 20], 101);
        $transactional->defer(new EventName('order.paid'), ['amount' => 30], 102);

        $outcome = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 2)
            ->run(new ScriptedDrainSchedule([500, 600, 700]))
        ;

        self::assertSame(3, $outcome->passes());
        self::assertSame(0, $inMemoryOutboxStore->pendingCount());
        self::assertSame(3, $inMemoryDeliveryStore->pendingCount());
        self::assertNotNull($outcome->lastOutcome());
        self::assertSame(0, $outcome->lastOutcome()->relayed());
    }

    public function testTheHandedMomentIsNeverConsumedByThePass(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 1000);

        $outcome = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 10)
            ->run(new ScriptedDrainSchedule([5]))
        ;

        self::assertSame(1, $outcome->passes());
        self::assertSame(0, $inMemoryOutboxStore->pendingCount());
        self::assertNotNull($outcome->lastOutcome());
        self::assertSame(1, $outcome->lastOutcome()->relayed());
        self::assertSame(1, $outcome->lastOutcome()->admitted());
    }

    public function testAnArmedSentinelBeforeTheRunNeverAsksTheSchedule(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);

        $scriptedDrainSchedule = new ScriptedDrainSchedule([500, 600]);
        $workerDrainSentinel = new WorkerDrainSentinel();
        $workerDrainSentinel->arm();

        $outcome = new WorkerRelayLoop($transactional, $workerDrainSentinel, 10)->run($scriptedDrainSchedule);

        self::assertSame(0, $outcome->passes());
        self::assertTrue($outcome->stoppedBySentinel());
        self::assertNull($outcome->lastOutcome());
        self::assertSame(0, $scriptedDrainSchedule->asks());
        self::assertSame(1, $inMemoryOutboxStore->pendingCount());
    }

    public function testAStopArrivingDuringTheHandedAskIsObservedAtTheNextBoundary(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);
        $transactional->defer(new EventName('order.paid'), ['amount' => 20], 101);

        $workerDrainSentinel = new WorkerDrainSentinel();
        $sentinelArmingSchedule = new SentinelArmingSchedule($workerDrainSentinel, 500);

        $outcome = new WorkerRelayLoop($transactional, $workerDrainSentinel, 1)->run($sentinelArmingSchedule);

        self::assertSame(1, $outcome->passes());
        self::assertTrue($outcome->stoppedBySentinel());
        self::assertSame(1, $sentinelArmingSchedule->asks());
        self::assertSame(1, $inMemoryOutboxStore->pendingCount());
        self::assertSame(1, $inMemoryDeliveryStore->pendingCount());
        self::assertNotNull($outcome->lastOutcome());
        self::assertSame(1, $outcome->lastOutcome()->relayed());
    }

    public function testAStopArrivingInsideTheSchedulesOwnEndingIsStillTheHostsStop(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);

        $workerDrainSentinel = new WorkerDrainSentinel();
        $sentinelArmingSchedule = new SentinelArmingSchedule($workerDrainSentinel, null);

        $outcome = new WorkerRelayLoop($transactional, $workerDrainSentinel, 10)->run($sentinelArmingSchedule);

        self::assertSame(0, $outcome->passes());
        self::assertTrue($outcome->stoppedBySentinel());
        self::assertNull($outcome->lastOutcome());
        self::assertSame(1, $sentinelArmingSchedule->asks());
        self::assertSame(1, $inMemoryOutboxStore->pendingCount());
    }

    public function testAScheduleWithNothingToHandIsAZeroPassRun(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);

        $outcome = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 10)
            ->run(new ScriptedDrainSchedule([]))
        ;

        self::assertSame(0, $outcome->passes());
        self::assertFalse($outcome->stoppedBySentinel());
        self::assertNull($outcome->lastOutcome());
        self::assertSame(1, $inMemoryOutboxStore->pendingCount());
    }

    public function testEachRunIsItsOwnDiscipline(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $durableRecordingListener = new DurableRecordingListener(new EventLog(), 'audit', 'app.orders.audit');

        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);

        $workerRelayLoop = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 10);

        $first = $workerRelayLoop->run(new ScriptedDrainSchedule([500]));
        $second = $workerRelayLoop->run(new ScriptedDrainSchedule([600]));

        self::assertSame(1, $first->passes());
        self::assertNotNull($first->lastOutcome());
        self::assertSame(1, $first->lastOutcome()->relayed());
        self::assertSame(1, $second->passes());
        self::assertNotNull($second->lastOutcome());
        self::assertSame(0, $second->lastOutcome()->relayed());
    }

    public function testTheRelayedEntriesDrainUnderTheDurableArmTheSameWorkerComposes(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $inMemoryDeliveryStore = new InMemoryDeliveryStore();
        $eventLog = new EventLog();
        $durableRecordingListener = new DurableRecordingListener($eventLog, 'audit', 'app.orders.audit');

        [$durable, $transactional] = $this->durableWithTransactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            [$durableRecordingListener],
        );
        $transactional->defer(new EventName('order.paid'), ['amount' => 12], 100);

        $relayOutcome = new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 10)
            ->run(new ScriptedDrainSchedule([500]))
        ;

        self::assertSame(1, $relayOutcome->passes());

        $drainOutcome = $durable->drain(600);

        self::assertSame(1, $drainOutcome->delivered());
        self::assertSame(['audit'], $eventLog->tags());
    }

    public function testALimitBelowOneRefusesAtTheConstruction(): void
    {
        $inMemoryOutboxStore = new InMemoryOutboxStore();
        $transactional = $this->transactional(
            $inMemoryOutboxStore,
            new InMemoryDeliveryStore(),
            [],
        );

        try {
            new WorkerRelayLoop($transactional, new WorkerDrainSentinel(), 0);
            self::fail('A limit below one must refuse at the construction.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The relay loop limit must be at least one, got 0.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    /**
     * The transactional facade a deployment holds: the dispatcher's
     * own one-way composition over the outbox stand-in and the
     * durable arm the relay feeds -- the same composition seam the
     * transactional suite pins, spelled here with the delivery
     * store the loop's defers land in.
     *
     * @param list<DurableEventListener> $listeners
     */
    private function transactional(
        InMemoryOutboxStore $inMemoryOutboxStore,
        InMemoryDeliveryStore $inMemoryDeliveryStore,
        array $listeners,
    ): TransactionalEventDispatcher {
        return $this->durableWithTransactional(
            $inMemoryOutboxStore,
            $inMemoryDeliveryStore,
            $listeners,
        )[1];
    }

    /**
     * Composes the durable and transactional pair, for the tests
     * that observe both arms of the one worker.
     *
     * @param list<DurableEventListener> $listeners
     *
     * @return array{DurableEventDispatcher, TransactionalEventDispatcher}
     */
    private function durableWithTransactional(
        InMemoryOutboxStore $inMemoryOutboxStore,
        InMemoryDeliveryStore $inMemoryDeliveryStore,
        array $listeners,
    ): array {
        $eventDispatcher = new EventDispatcher();
        $eventDispatcher->define(new EventName('order.paid'), new EventShape(['amount' => 'int']));

        $table = [];

        foreach ($listeners as $listener) {
            $eventDispatcher->subscribe(new EventName('order.paid'), $listener, new ListenerPriority(0));
            $table[$listener->listenerIdentity()->spelling()] = $listener;
        }

        $durableEventDispatcher = $eventDispatcher->durableDelivery(
            $inMemoryDeliveryStore,
            new FixedResolver($table),
            new RetryPolicy(3, 10),
            1,
        );

        return [
            $durableEventDispatcher,
            $eventDispatcher->transactionalDelivery($inMemoryOutboxStore, $durableEventDispatcher),
        ];
    }
}
