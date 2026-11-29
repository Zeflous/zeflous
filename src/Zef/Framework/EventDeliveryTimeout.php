<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The events family's timeout seam: the strict numeric reading the
 * `events.deferred.timeout` knob passes through -- the AMQP
 * word's connect-and-read deadline, the float the broker address
 * itself carries, read through the family's declaration ({@see
 * EventDeliveryDeclaration}) so the census and the reading can
 * never disagree.
 *
 * A native int or float passes through untouched (a file or the
 * default layer declared it); a string -- the raw spelling an
 * environment overlay writes, `EnvSource` passing values through
 * as the environment carries them -- folds to its float when it
 * is a plain decimal spelling (`2.5` folds to 2.5), and
 * everything else is rejected with the knob named: a bool, a
 * negative sign, an exponent spelling or a spaced number halts
 * the ask rather than silently reading as zero, the same
 * one-way fold discipline the capacity seam spells ({@see
 * EventDeliveryCapacity}) -- the timeout's own decimal arm the
 * integer seams deliberately do not carry. The deadline's own
 * corridor (strictly above zero) is the address's to judge at
 * the composition: this fold owns the spelling alone.
 */
final class EventDeliveryTimeout
{
    /**
     * Reads the timeout knob's value: native int/float passthrough,
     * decimal-string fold, rejection with the knob named otherwise.
     *
     * @throws ConfigException when the value is not an int, a float
     *                         or a decimal-spelled string
     */
    public static function read(mixed $timeout): float
    {
        if (\is_int($timeout) || \is_float($timeout)) {
            return (float) $timeout;
        }

        if (\is_string($timeout) && preg_match('/^\d+(\.\d+)?$/D', $timeout) === 1) {
            return (float) $timeout;
        }

        throw new ConfigException(
            'The events.deferred.timeout knob must be a number or a'
            . ' decimal-spelled string, ' . get_debug_type($timeout) . ' given.',
        );
    }
}
