<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The outbox family's capacity seam: the strict integer reading
 * the `events.outbox.capacity` knob passes through -- the outbox's
 * own pending bound, read through the family's declaration
 * ({@see EventOutboxDeclaration}) so the census and the reading
 * can never disagree.
 *
 * A native int passes through untouched (a file or the default
 * layer declared it); a string -- the raw spelling an environment
 * overlay writes, `EnvSource` passing values through as the
 * environment carries them -- folds to its integer when it is all
 * digits, and everything else is rejected with the knob named,
 * exactly as the deferred family's own capacity seam spells the
 * same doctrine ({@see EventDeliveryCapacity}): a silently-mistyped
 * budget is a limit the operator believes is set while it is not.
 * The at-least-one bound is the outbox admission arithmetic's own
 * demand -- this fold owns the spelling.
 */
final class EventOutboxCapacity
{
    /**
     * Reads the outbox capacity knob's value: native int
     * passthrough, all-digit string fold, rejection with the knob
     * named otherwise, and the at-least-one bound the admission
     * arithmetic demands.
     *
     * @throws ConfigException when the value is not an integer or
     *                         all-digit string, or is below one
     */
    public static function read(mixed $capacity): int
    {
        if (\is_int($capacity)) {
            $folded = $capacity;
        } elseif (\is_string($capacity) && ctype_digit($capacity)) {
            $folded = (int) $capacity;
        } else {
            throw new ConfigException(
                'The events.outbox.capacity knob must be an integer or an'
                . ' all-digit string, ' . get_debug_type($capacity) . ' given.',
            );
        }

        if ($folded < 1) {
            throw new ConfigException(
                'The events.outbox.capacity knob must be at least one, got '
                . $folded . ' -- a capacity of zero would refuse every row'
                . ' the same-transaction write is asked to hold.',
            );
        }

        return $folded;
    }
}
