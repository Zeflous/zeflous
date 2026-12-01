<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The outbox family's string-knob seam: the strict string reading
 * the `events.outbox` block's plain-word knobs pass through --
 * the database word's connection and prefix -- each a knob whose
 * value is the deployment's own spelling, judged by the store's
 * own grammar at composition, this fold owning only the reading:
 * every other type halts with the knob named, the same one-way
 * fold discipline the deferred family's own seam spells ({@see
 * EventDeliverySpellings}), extracted because the readings share
 * one shape and the declaration that read them inline would carry
 * the duplication the seam exists to never need.
 */
final class EventOutboxSpellings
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
            throw new ConfigException('events.outbox.' . $knob . ' must be a string.');
        }

        return $value;
    }
}
