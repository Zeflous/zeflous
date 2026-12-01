<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use Zef\Framework\Event\OutboxRelayOutcome;

/**
 * What one whole run of the worker relay loop answered with: the
 * honest ledger of the run's own three questions, the {@see
 * WorkerDrainOutcome} twin spelled for the relay side. How many
 * passes ran; why the run ended (the sentinel armed -- the host's
 * shutdown -- or the schedule ending its own handing); and the
 * last pass's own {@see OutboxRelayOutcome} -- the three counts
 * the transactional regime always answers a pass with (relayed,
 * admitted, skipped-quarantined), carried as the facade answered
 * them, never re-derived here.
 *
 * The aggregate story -- every pass's counts summed, timestamped
 * and attributed -- is deliberately NOT this class's business:
 * traceability over relay outcomes is the same named follow-up
 * the drain side's outcome defers to, and the counts are its
 * seam. This outcome hands the last pass's answer to the host
 * because the host holding the run's exit wants the outbox's
 * freshest reading; a run that never relayed has no reading to
 * lie with, and answers null instead of inventing one.
 *
 * @api host applications and worker-runtime glue read this
 *      outcome from {@see WorkerRelayLoop::run()} to observe what
 *      their worker's run relayed and why it stopped
 */
final readonly class WorkerRelayOutcome
{
    public function __construct(
        private int $passes,
        private bool $stoppedBySentinel,
        private ?OutboxRelayOutcome $outboxRelayOutcome,
    ) {
    }

    /**
     * How many relay passes ran -- the passes the schedule handed
     * a moment for and the loop relayed, zero for a run the
     * sentinel ended before its first ask.
     */
    public function passes(): int
    {
        return $this->passes;
    }

    /**
     * Why the run ended: true when the sentinel was armed (the
     * host's shutdown -- before the first ask, after an ask, or
     * between passes); false when the schedule itself ended its
     * handing, which is the run completing the host's own idling
     * rather than being told to stop.
     */
    public function stoppedBySentinel(): bool
    {
        return $this->stoppedBySentinel;
    }

    /**
     * The last pass's own answer -- the three counts the
     * transactional facade answered that pass with (relayed rows,
     * admitted entries, skipped-quarantined listeners) -- or null
     * when no pass ran: a run that relayed nothing has no outbox
     * reading, and the outcome says so instead of spelling a zero
     * it never read.
     */
    public function lastOutcome(): ?OutboxRelayOutcome
    {
        return $this->outboxRelayOutcome;
    }
}
