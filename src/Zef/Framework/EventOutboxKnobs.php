<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The outbox family's knob census: the closed set of knobs the
 * `events.outbox` map may carry, refused with the known list
 * spelled out when a map carries anything else -- the {@see
 * EventDeliveryKnobs} lineage, extracted per-family because the
 * outbox's own declaration reads this census, not the deferred
 * family's.
 *
 * A typo'd key must never fall through to the silent posture
 * unnoticed: an `events.outbox.conection` misspelling that fell
 * through would leave a deployment believing its outbox rides a
 * named connection while the store keeps the default -- the
 * operator believes the knob is live while the default's is,
 * exactly the miss the strict census exists to catch.
 */
final class EventOutboxKnobs
{
    /**
     * The knobs the `events.outbox` family owns, in declaration
     * order -- the one list the census and the reading share.
     */
    private const array KNOBS = [
        'store',
        'connection',
        'capacity',
        'prefix',
    ];

    /**
     * Rejects the map's unknown keys with the known list spelled
     * out.
     *
     * @param array<array-key, mixed> $map the family's knob map
     *
     * @throws ConfigException when the map carries an unknown knob
     */
    public static function rejectUnknown(array $map): void
    {
        $spelled = implode(', ', self::KNOBS);

        foreach (array_keys($map) as $knob) {
            if (\is_string($knob) && \in_array($knob, self::KNOBS, true)) {
                continue;
            }

            throw new ConfigException(
                "The events.outbox configuration carries the unknown knob '"
                . (\is_string($knob) ? $knob : get_debug_type($knob))
                . "' (known knobs: {$spelled}).",
            );
        }
    }
}
