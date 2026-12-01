<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;

/**
 * The outbox family's declaration fold: the strict read of the
 * one `events.outbox` knob block the wired default reads -- the
 * four knobs the store's composition consumes (`store`,
 * `connection`, `capacity`, `prefix`) -- answered as one immutable
 * value object the wiring composes over.
 *
 * The family census (which children the `events` map may carry) is
 * the family tree's own fold ({@see EventFamilies}), the store
 * word's closed vocabulary is its own ({@see EventOutboxStores}),
 * the capacity's integer seam is its own ({@see
 * EventOutboxCapacity}) and the plain-word knobs' string seam is
 * its own ({@see EventOutboxSpellings}) -- each reached one-way
 * exactly as the deferred family's declaration reaches its own
 * seams ({@see EventDeliveryDeclaration}), so this fold owns only
 * the family's own grammar: every knob read strictly, the unknown
 * knob and the foreign type each a named halt with the known list
 * spelled, because a silent typo is the worst failure shape
 * available -- an `events.outbox` misspelling that fell through to
 * the silent posture would leave a deployment believing it asked
 * for the wired outbox while the service resolution keeps
 * refusing.
 *
 * The silent family is an ANSWER, not a failure: an absent
 * `events` block, an absent `outbox` map, or the empty `store`
 * word each declare no wired default -- the transactional arm
 * stays opt-in exactly as {@see
 * \Zef\Framework\Event\EventDispatcher::transactionalDelivery()}
 * spells it structurally, and it is the wiring's own question
 * (never this fold's) what resolving the wired default's service
 * identity without declaring one should answer.
 */
final readonly class EventOutboxDeclaration
{
    /**
     * The pending bound's default: the admission ceiling a
     * deployment keeps when it spells neither its own number nor
     * an environment overlay -- the deferred family's own default
     * order of magnitude, declared here so the framework profile
     * and the shipped file cannot disagree.
     */
    public const int DEFAULT_CAPACITY = 1024;

    /**
     * The table prefix's default: the framework's own namespace,
     * the same one-namespace doctrine the deferred family's
     * prefix default spells (`zef_`) -- the framework's tables
     * visibly the framework's, and the outbox table the same
     * schema's delivery tables share a spelling with, declared
     * here so the framework profile and the shipped file cannot
     * disagree.
     */
    public const string DEFAULT_PREFIX = 'zef_';

    /**
     * The silent map's own spelling: every knob at its default --
     * the one table the absent-block posture and the per-knob
     * defaults share, so the two can never disagree.
     */
    private const array DEFAULTS = [
        'store' => '',
        'connection' => '',
        'capacity' => self::DEFAULT_CAPACITY,
        'prefix' => self::DEFAULT_PREFIX,
    ];

    /**
     * @param string $store      the store word ('' declares no wired
     *                           default, 'database' the database family's answer)
     * @param string $connection the database word's named connection ('' the
     *                           default connection the `database.default` knob spells)
     * @param int    $capacity   the outbox's pending bound (>= 1)
     * @param string $prefix     the database word's table namespace: the
     *                           deployment's own spelling the outbox table name
     *                           starts with
     */
    public function __construct(
        public string $store,
        public string $connection,
        public int $capacity,
        public string $prefix,
    ) {
    }

    /**
     * Reads the declaration from the frozen repository's `events`
     * subtree: the family tree answers the `outbox` family's map
     * (absent blocks answer the silent posture -- no wired
     * default, the default capacity), and the family's own grammar
     * reads it.
     *
     * @throws ConfigException when the events map is malformed or
     *                         carries an unknown family, the outbox map is likewise
     *                         malformed or carries an unknown knob, the store word is
     *                         not a string inside the closed vocabulary, the
     *                         connection or prefix is not a string, or the capacity
     *                         is not an integer or all-digit string of at least one
     */
    public static function fromConfig(Config $config): self
    {
        return self::fromMap(
            EventFamilies::subtree($config->get('events'), 'outbox'),
        );
    }

    /**
     * Whether the declaration asks for the wired default at all:
     * the non-empty store word. The wiring reads this to decide
     * between composing the database answer and refusing with the
     * way out spelled -- a question the declaration itself never
     * owns.
     */
    public function wantsWiredStore(): bool
    {
        return $this->store !== '';
    }

    /**
     * Reads the declaration from the `outbox` family's own map.
     *
     * @param mixed $outbox the family's map as the frozen repository
     *                      carries it: a knob map, or null when the family is
     *                      absent
     *
     * @throws ConfigException when the map is malformed or carries
     *                         an unknown knob, or any knob's value refuses
     */
    private static function fromMap(mixed $outbox): self
    {
        if ($outbox === null) {
            return self::fromKnobs(self::DEFAULTS);
        }

        if (!\is_array($outbox)) {
            throw new ConfigException(
                'The events.outbox configuration must be a map, ' . get_debug_type($outbox) . ' given.',
            );
        }

        EventOutboxKnobs::rejectUnknown($outbox);

        return self::fromKnobs($outbox + self::DEFAULTS);
    }

    /**
     * Reads the declaration from a knob map whose every key the
     * census has already judged -- the one construction site, the
     * silent posture and the declared map both riding it.
     *
     * @param array<array-key, mixed> $outbox the family's own knob map, every knob present
     */
    private static function fromKnobs(array $outbox): self
    {
        return new self(
            EventOutboxStores::read($outbox['store']),
            EventOutboxSpellings::read($outbox['connection'], 'connection'),
            EventOutboxCapacity::read($outbox['capacity']),
            EventOutboxSpellings::read($outbox['prefix'], 'prefix'),
        );
    }
}
