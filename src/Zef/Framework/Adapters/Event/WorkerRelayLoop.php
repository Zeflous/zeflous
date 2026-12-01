<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Event\TransactionalEventDispatcher;

/**
 * The worker-adapter relay loop: the persistent worker's idle
 * relay and its shutdown sentinel -- KDD-TO9's second named
 * follow-up, the {@see WorkerDrainLoop} mirror spelled for the
 * transactional arm ("relay() beside drain() on the worker's own
 * schedule port"). The loop OWNS the discipline, spelled exactly
 * as its drain twin spells it: one relay pass per moment the
 * host's schedule hands, the sentinel checked between passes, the
 * stop answered honestly. The loop never owns the clock and never
 * owns the batch: no sleep, no cadence, no "when should the host
 * call relay" policy (the schedule port carries the host's time,
 * DU12's deliberately-absent drain-scheduling policy carried to
 * the relay side verbatim) and no limit arithmetic of its own (the
 * batch size is the host's own word, spelled once at the
 * construction and refused there when it is not a batch -- the
 * same fail-closed reading the relay verb itself carries).
 *
 * The arm the loop drives is the transactional facade the host
 * asked its dispatcher for ({@see TransactionalEventDispatcher},
 * answered by {@see \Zef\Framework\Event\EventDispatcher::transactionalDelivery()}),
 * composed one-way exactly as the drain twin composes its own:
 * the loop adds no relay arithmetic of its own -- the pass is the
 * facade's own {@see TransactionalEventDispatcher::relay()}
 * verbatim, the KDD-TO1 exactly-once handoff composed, never
 * duplicated. The drain side of the same worker is the drain
 * loop's own business: a deployment whose idle path feeds both
 * arms composes both loops, each over the schedule spelling it
 * hands them -- the loops are siblings, never one loop owning the
 * other's passes.
 *
 * The now the schedule hands is the DRAIN's own parameter, and
 * the relay pass has no time arithmetic to feed it to: the
 * outbox's rows are pending until relayed, with no due-at to read
 * (the DU9 order is the read order, the port's own). The handing
 * itself is the pass's whole authority -- the host said "a moment
 * exists, a pass may run" -- and the pass runs without consuming
 * the value, spelled honestly here because a loop that silently
 * ignored half its port's contract would be a doctrine hole, not
 * a simplification. A host that wants the relay's cadence tied to
 * the values the schedule hands owns that tying in its own glue
 * (the schedule it hands THIS loop is free to hand whatever nows
 * its runtime means by idle).
 *
 * Each {@see self::run()} is its own discipline, the drain twin's
 * own honesty carried verbatim: the counting starts at zero, the
 * sentinel is read as it stands (a loop run against an armed
 * sentinel relays nothing), and two runs over one loop are two
 * honest answers, never one accumulated one.
 *
 * @api host applications and worker-runtime glue compose this loop
 *      over their transactional dispatcher and run it from their
 *      idle path
 */
final readonly class WorkerRelayLoop
{
    public function __construct(
        private TransactionalEventDispatcher $transactionalEventDispatcher,
        private WorkerDrainSentinel $workerDrainSentinel,
        private int $limit,
    ) {
        if ($limit < 1) {
            throw new InvalidArgumentException(
                'The relay loop limit must be at least one, got ' . $limit . '.',
            );
        }
    }

    /**
     * Runs the idle relay: asks the host's schedule for the next
     * pass's moment and relays one pass at it, again and again,
     * until the schedule ends its own handing or the sentinel is
     * armed.
     *
     * The sentinel is read at the TOP of every iteration -- the
     * boundary between passes (an armed loop never blocks on a
     * schedule it will not use, and a stop that arrives anywhere
     * else is observed at the very next boundary). A moment the
     * schedule hands is one pass of the host's own authority: the
     * loop relays it and observes any arm that landed meanwhile at
     * the next boundary, so at most ONE pass runs past an arm --
     * bounded, and safe, because the outbox's both-or-neither
     * protocol owns everything a pass touches. A pass in flight is
     * never interrupted: it completes under the store's own unit,
     * exactly as the drain twin's per-delivery isolation owns its
     * windows.
     *
     * The schedule's null ending and the sentinel can tell the
     * truth about one exit together -- a stop the schedule absorbed
     * into its own ending is read from the sentinel's own state at
     * that moment, exactly as the drain twin spells it.
     */
    public function run(WorkerDrainSchedule $workerDrainSchedule): WorkerRelayOutcome
    {
        $passes = 0;
        $lastOutcome = null;

        while (!$this->workerDrainSentinel->isArmed()) {
            if ($workerDrainSchedule->nextNow() === null) {
                return new WorkerRelayOutcome($passes, $this->workerDrainSentinel->isArmed(), $lastOutcome);
            }

            $lastOutcome = $this->transactionalEventDispatcher->relay($this->limit);
            ++$passes;
        }

        return new WorkerRelayOutcome($passes, true, $lastOutcome);
    }
}
