<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The events family's string-knob seam: the strict string reading
 * the `events.deferred` block's plain-word knobs pass through --
 * the file word's address, the database word's connection and
 * prefix, the amqp word's host, credentials and virtual host --
 * each a knob whose value is the deployment's own spelling, judged
 * by the store's own grammar at composition, this fold owning only
 * the reading: every other type halts with the knob named, the
 * same one-way fold discipline the numeric seams spell ({@see
 * EventDeliveryCapacity}), extracted because the seven readings
 * share one shape and the declaration that read them inline
 * answered the architecture ceiling with the duplication they
 * never needed.
 */
final class EventDeliverySpellings
{
    /**
     * Reads one string knob's value: any string the deployment's
     * own word, every other type a named halt.
     *
     * @throws ConfigException when the value is not a string
     */
    public static function read(mixed $value, string $knob): string
    {
        if (!\is_string($value)) {
            throw new ConfigException(
                'events.deferred.' . $knob . ' must be a string.',
            );
        }

        return $value;
    }
}
