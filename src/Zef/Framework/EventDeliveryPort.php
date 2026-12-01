<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The events family's port seam: the strict integer reading the
 * `events.deferred.port` knob passes through -- the AMQP word's
 * broker port, read through the family's declaration ({@see
 * EventDeliveryDeclaration}) so the census and the reading can
 * never disagree.
 *
 * A native int passes through untouched (a file or the default
 * layer declared it); a string -- the raw spelling an environment
 * overlay writes, `EnvSource` passing values through as the
 * environment carries them -- folds to its integer when it is
 * all digits, and everything else is rejected with the knob
 * named: the same one-way fold discipline the capacity and
 * claim-timeout seams spell ({@see EventDeliveryCapacity},
 * {@see EventDeliveryClaimTimeout}). The port's own corridor
 * (1..65535) is the address's to judge at the composition: this
 * fold owns the spelling alone, and a zero or over-long port
 * refuses where the address itself is constructed -- the wired
 * default's resolution, exactly the family's never-at-the-boot
 * posture.
 */
final class EventDeliveryPort
{
    /**
     * Reads the port knob's value: native int passthrough, all-digit
     * string fold, rejection with the knob named otherwise.
     *
     * @throws ConfigException when the value is not an integer or
     *                         all-digit string
     */
    public static function read(mixed $port): int
    {
        if (\is_int($port)) {
            return $port;
        }

        if (\is_string($port) && ctype_digit($port)) {
            return (int) $port;
        }

        throw new ConfigException(
            'The events.deferred.port knob must be an integer or an'
            . ' all-digit string, ' . get_debug_type($port) . ' given.',
        );
    }
}
