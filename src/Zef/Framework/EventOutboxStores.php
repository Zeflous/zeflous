<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\ConfigException;

/**
 * The outbox family's store vocabulary: the closed set of store
 * words the `events.outbox.store` knob may name -- the wired
 * default's own question, read through the family's declaration
 * ({@see EventOutboxDeclaration}) so every knob is read strictly
 * where the census can refuse a typo.
 *
 * The reading folds the environment's spelling ({@see
 * EventDeliveryStores} lineage: an `APP_EVENTS__OUTBOX__STORE=
 * DATABASE` overlay reads as the `database` word it meant to
 * spell) and is fail-closed: an unknown word is rejected with the
 * value spelled out, because the store a deployment named is a
 * statement of emission atomicity -- `databse` is a typo of
 * `database`, not a store, and a deployment that believes its
 * outbox rows ride the business transaction while the resolution
 * keeps refusing is exactly the silent topology miss the strict
 * census exists to catch.
 *
 * The words the vocabulary carries today: the empty string -- the
 * silent posture, no wired default declared, the transactional
 * arm stays opt-in exactly as {@see
 * \Zef\Framework\Event\EventDispatcher::transactionalDelivery()}
 * spells it structurally; and `database` -- the database family's
 * answer over the outbox port ({@see
 * \Zef\Framework\Adapters\Event\PdoOutboxStore}), composed over
 * the named connection the `events.outbox.connection` knob
 * spells (the default connection when the knob stays silent).
 * The word is deliberately ONE word wide: the outbox's
 * same-transaction write is a database question the whole lane is
 * named for, and any future word (a cross-engine outbox) arrives
 * with the wiring that can read its own knobs, never before --
 * DU10's census-moment doctrine, the same posture the delivery
 * vocabulary landed with.
 */
final class EventOutboxStores
{
    /** The database family's answer over the outbox port ({@see Adapters\Event\PdoOutboxStore}). */
    public const string DATABASE = 'database';

    /**
     * Reads one outbox store knob's value through the closed
     * vocabulary.
     *
     * @return string the folded word: '' the silent posture,
     *                'database' the database family's answer
     *
     * @throws ConfigException when the value is not a string, or is
     *                         a word the wiring does not know
     */
    public static function read(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new ConfigException('events.outbox.store must be a string.');
        }

        $folded = mb_strtolower($value);

        if (\in_array($folded, ['', self::DATABASE], true)) {
            return $folded;
        }

        throw new ConfigException(
            "The events.outbox.store word '" . $value . "' is not one the"
            . ' wiring knows (known words: ' . self::DATABASE . ').',
        );
    }
}
