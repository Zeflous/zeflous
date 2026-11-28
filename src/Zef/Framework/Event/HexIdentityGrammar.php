<?php

declare(strict_types=1);

namespace Zef\Framework\Event;

use InvalidArgumentException;
use Random\RandomException;

/**
 * The hex-identity grammar the family's mints share: thirty-two
 * lowercase hexadecimal characters, the `D`-anchored refusal the
 * #786 sweep taught (PCRE's bare `$` also matches immediately
 * before a final newline, so a canonical spelling must never
 * silently carry a control byte) -- the grammar the delivery
 * entry's own identity and the outbox row's own identity spell
 * over, each naming itself in its own refusal ({@see
 * DeliveryEntryId}, {@see OutboxMessageId}: `A delivery entry id`,
 * `An outbox message id`), so the two vocabularies never drift
 * apart on the question they share. The family's two 128-bit
 * identities were the same grammar spelled twice -- the
 * new-code duplication gate's own density condition refused the
 * second spelling -- so the grammar is one fold now, the identity
 * each fold names its own: the grammar owns the pattern and the
 * mint, the identity owns its voice.
 */
final class HexIdentityGrammar
{
    private const int HEX_LENGTH = 32;

    /**
     * Judges one candidate spelling against the grammar, naming
     * the identity whose grammar refused it.
     *
     * @param string $what the identity's own name, e.g. 'An outbox
     *                     message id' -- the phrase the refusal spells before its own
     *                     verdict
     *
     * @return string the canonical spelling, judged and passed
     *
     * @throws InvalidArgumentException when the spelling is not
     *                                  thirty-two lowercase hexadecimal characters
     */
    public static function assert(string $id, string $what): string
    {
        if (preg_match('/^[0-9a-f]{' . self::HEX_LENGTH . '}$/D', $id) !== 1) {
            throw new InvalidArgumentException(
                $what . ' must be exactly ' . self::HEX_LENGTH
                . " lowercase hexadecimal characters, got '" . $id . "'.",
            );
        }

        return $id;
    }

    /**
     * Mints a fresh spelling from the engine's random source -- a
     * 128-bit answer whose collision odds are the same family of
     * small the replay snapshot's own identifier carries.
     *
     * @return string the freshly minted canonical spelling
     *
     * @throws RandomException when the engine's random source
     *                         refuses to answer
     */
    public static function mint(): string
    {
        return bin2hex(random_bytes(16));
    }
}
