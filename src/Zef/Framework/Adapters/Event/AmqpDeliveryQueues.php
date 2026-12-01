<?php

declare(strict_types=1);

namespace Zef\Framework\Adapters\Event;

use InvalidArgumentException;
use Zef\Framework\Event\DeliveryEntryId;
use Zef\Framework\Event\ListenerIdentity;

/**
 * The AMQP-backed delivery store's queue vocabulary: one prefix --
 * the store's own namespace inside a broker the deployment shares
 * with everything else it runs -- and the queue names the whole
 * store hangs from it: the pending queue (the messages whose
 * envelopes the drainers walk), the per-identity attribution queue
 * (one message per attributed entry, its body the entry's own
 * identity, so the same entry attributed twice is a duplicate the
 * distinct-entry count never reads twice), the per-identity
 * quarantine queue (its holding at least one sentinel message IS
 * the containment), the per-entry dead queue (the operator's lane
 * for one spent entry's story, the rewrite walk keeping it at
 * exactly the latest story) and the drain journal (the append lane
 * the completed passes' traces ride).
 *
 * The prefix grammar is the Redis answer's own carried verbatim --
 * printable ASCII without spaces, one to one hundred twenty-eight
 * characters, an operator can type at the broker's own console --
 * and every composed name stays under the shortstr bound the wire
 * itself enforces by construction: the longest spelling the
 * quarantine lane answers (prefix 128 + ':' + 'quarantined:' 12 +
 * identity 64) stands at 205 bytes against the 255 the wire
 * accepts, so a name the grammar admits is a name the wire
 * carries, and the one place the bound refuses is the prefix's
 * own construction.
 */
final readonly class AmqpDeliveryQueues
{
    private const string PREFIX_PATTERN = '/^[\x21-\x7e]{1,128}$/';

    private string $prefix;

    /**
     * @param string $prefix the store's queue namespace
     *
     * @throws InvalidArgumentException when the prefix is not one to
     *                                  one hundred twenty-eight printable ASCII characters
     *                                  without spaces
     */
    public function __construct(string $prefix)
    {
        if (preg_match(self::PREFIX_PATTERN, $prefix) !== 1) {
            throw new InvalidArgumentException(
                "An AMQP delivery store's queue prefix must be one to one"
                . ' hundred twenty-eight printable ASCII characters without'
                . " spaces, got '{$prefix}'.",
            );
        }

        $this->prefix = $prefix;
    }

    /**
     * The pending queue -- the messages whose envelopes the
     * drainers walk, the count the capacity judgment and the
     * pending lane's bound read.
     */
    public function pending(): string
    {
        return $this->prefix . ':pending';
    }

    /**
     * One listener's attribution queue -- one message per attributed
     * entry, the body the entry's own identity, so the at-least-once
     * re-attribution of a crashed pass appends a duplicate the
     * distinct-entry count never reads twice.
     */
    public function attributed(ListenerIdentity $listenerIdentity): string
    {
        return $this->prefix . ':attributed:' . $listenerIdentity->spelling();
    }

    /**
     * One listener's quarantine queue -- the containment act, its
     * holding at least one sentinel message the membership every
     * future defer reads.
     */
    public function quarantined(ListenerIdentity $listenerIdentity): string
    {
        return $this->prefix . ':quarantined:' . $listenerIdentity->spelling();
    }

    /**
     * One spent entry's dead queue -- the operator's lane for the
     * entry's own story, keyed by the entry's own identity so the
     * rewrite walk keeps it at exactly the latest story.
     */
    public function dead(DeliveryEntryId $deliveryEntryId): string
    {
        return $this->prefix . ':dead:' . $deliveryEntryId->spelling();
    }

    /**
     * The drain journal -- the append lane the completed passes'
     * traces ride, in the order the passes completed, consumed by
     * the operator's own tooling.
     */
    public function drains(): string
    {
        return $this->prefix . ':drains';
    }
}
