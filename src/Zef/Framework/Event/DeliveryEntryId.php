<?php

declare(strict_types=1);

namespace Zef\Framework\Event;

use InvalidArgumentException;
use Random\RandomException;

/**
 * The durable entry's own identity: thirty-two lowercase
 * hexadecimal characters, minted from the engine's random source
 * the moment a durable admission or a retry spells a new entry --
 * the grammar the family's identities share spelled through the
 * one fold ({@see HexIdentityGrammar}, the `D`-anchored refusal
 * #786 taught, the same fold the outbox row's own identity rides).
 * The in-process arm never needs an entry identity -- the object
 * IS the entry -- but a durable spelling must name the thing it
 * carries, because a file name, a dead record and a settle call
 * all have to agree on which entry they mean without the object
 * to point at.
 *
 * A retry mints a FRESH identity on purpose: the retried entry is
 * a new entry standing at the next attempt number (the
 * in-process arm's own doctrine), and a fresh identity is what
 * keeps the write-the-answer-then-settle-the-question ordering of
 * a durable drain free of the window where settling the spent
 * entry would also settle the retry that replaced it.
 */
final readonly class DeliveryEntryId
{
    private string $id;

    /**
     * @throws InvalidArgumentException when the spelling is not
     *                                  thirty-two lowercase hexadecimal characters
     */
    public function __construct(string $id)
    {
        $this->id = HexIdentityGrammar::assert($id, 'A delivery entry id');
    }

    /**
     * Mints a fresh identity from the engine's random source -- a
     * 128-bit spelling whose collision odds are the same family of
     * small the replay snapshot's own identifier carries.
     *
     * @throws RandomException when the engine's random source
     *                         refuses to answer
     */
    public static function mint(): self
    {
        return new self(HexIdentityGrammar::mint());
    }

    /**
     * The canonical spelling -- the one string an entry file is
     * named by, a dead record is keyed by and a settle call means.
     */
    public function spelling(): string
    {
        return $this->id;
    }
}
