<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;

/**
 * The events family's declaration fold: the strict read of the one
 * `events.deferred` knob block the wired default reads -- the six
 * knobs the store's composition consumes (`store`, `path`,
 * `capacity`, `connection`, `prefix`, `claim_timeout`) -- answered
 * as one immutable value object the wiring composes over.
 *
 * The family census (which children the `events` map may carry) is
 * the family tree's own fold ({@see EventFamilies}), the store
 * word's closed vocabulary is its own ({@see EventDeliveryStores}),
 * the capacity's integer seam is its own ({@see
 * EventDeliveryCapacity}) and the claim timeout's is its own
 * ({@see EventDeliveryClaimTimeout}) -- each reached one-way exactly
 * as the HTTP families' readers reach theirs, so this fold owns only
 * the family's own grammar: every knob read strictly, the unknown
 * knob and the foreign type each a named halt with the known list
 * spelled, because a silent typo is the worst failure shape
 * available ({@see Middleware\StorageRootDeclaration} and
 * {@see Http\StrictKnobs} lineages): an `events.deffered`
 * misspelling that fell through to the silent posture would leave a
 * deployment believing it asked for the wired default while the
 * service resolution keeps refusing.
 *
 * The numeric knobs read through their own integer seams ({@see
 * EventDeliveryCapacity}, {@see EventDeliveryClaimTimeout}) rather
 * than a bare `is_int`: the environment overlay writes its values
 * as the raw strings the environment carries (`EnvSource` passing
 * them through verbatim), so `APP_EVENTS__DEFERRED__CAPACITY=2048`
 * must fold to the integer it spells.
 *
 * The `path` knob is the file word's own address and the
 * `connection`, `prefix` and `claim_timeout` knobs are the database
 * word's own -- each word's composition reads the knobs its answer
 * consumes, and the census carries both words' knobs family-wide
 * (the `security.auth` block's own posture: the replay-store word's
 * redis knobs join the block beside the file word's address, never
 * a second block per word).
 *
 * The silent family is an ANSWER, not a failure: an absent
 * `events` block, an absent `deferred` map, or the empty `store`
 * word each declare no wired default -- the arm stays opt-in
 * exactly as {@see Event\EventDispatcher::durableDelivery()}
 * spells it structurally, and it is the wiring's own question
 * (never this fold's) what resolving the wired default's service
 * identity without declaring one should answer.
 */
final readonly class EventDeliveryDeclaration
{
    /**
     * The pending bound's default: the admission ceiling a
     * deployment keeps when it spells neither its own number nor
     * an environment overlay -- the same order of magnitude the
     * in-process queue's own callers spell, declared here so the
     * framework profile and the shipped file cannot disagree.
     */
    public const int DEFAULT_CAPACITY = 1024;

    /**
     * The visibility timeout's default: the seconds a crashed
     * drainer's claims survive before the next drainer hands the
     * claimed entries on -- one minute, the same order of magnitude
     * the Redis replay window's own default carries, declared here so
     * the framework profile and the shipped file cannot disagree.
     */
    public const int DEFAULT_CLAIM_TIMEOUT = 60;

    /**
     * The table prefix's default: the framework's own namespace,
     * the migrations family's own posture (`zef_migrations`) -- the
     * framework's tables visibly the framework's, so a host schema
     * reads its own tables and the framework's apart. The AMQP
     * word's queue namespace reads the SAME knob: one store
     * namespace per deployment, whichever answer the word composes.
     */
    public const string DEFAULT_PREFIX = 'zef_';

    /**
     * The AMQP word's broker hostname default: the loopback
     * posture every broker installs answer at, declared here so
     * the framework profile and the shipped file cannot disagree.
     */
    public const string DEFAULT_HOST = 'localhost';

    /**
     * The AMQP word's broker port default: the protocol's own
     * registered port, declared here so the framework profile and
     * the shipped file cannot disagree.
     */
    public const int DEFAULT_PORT = 5672;

    /**
     * The AMQP word's connect-and-read deadline default: three
     * seconds, the same order of magnitude every client library
     * ships, declared here so the framework profile and the
     * shipped file cannot disagree.
     */
    public const float DEFAULT_TIMEOUT = 3.0;

    /**
     * The AMQP word's PLAIN credentials' default: the broker's own
     * local-loopback posture (`guest`/`guest`, restricted to the
     * loopback interface by the broker's own default policy), the
     * deployment's own override surface for any real topology.
     */
    public const string DEFAULT_USERNAME = 'guest';

    public const string DEFAULT_PASSWORD = 'guest';

    /**
     * The virtual host default: the root virtual host every broker
     * installs carry.
     */
    public const string DEFAULT_VIRTUAL_HOST = '/';

    /**
     * The silent map's own spelling: every knob at its default --
     * the one table the absent-block posture and the per-knob
     * defaults share, so the two can never disagree.
     */
    private const array DEFAULTS = [
        'store' => '',
        'path' => '',
        'capacity' => self::DEFAULT_CAPACITY,
        'connection' => '',
        'prefix' => self::DEFAULT_PREFIX,
        'claim_timeout' => self::DEFAULT_CLAIM_TIMEOUT,
        'host' => self::DEFAULT_HOST,
        'port' => self::DEFAULT_PORT,
        'timeout' => self::DEFAULT_TIMEOUT,
        'username' => self::DEFAULT_USERNAME,
        'password' => self::DEFAULT_PASSWORD,
        'virtual_host' => self::DEFAULT_VIRTUAL_HOST,
    ];

    /**
     * @param string $store        the store word ('' declares no wired
     *                             default, 'file' the filesystem answer, 'database' the
     *                             database family's answer, 'amqp' the RabbitMQ answer)
     * @param string $path         the explicitly declared directory ('' the
     *                             derive posture over the `queue` lane -- the file word's
     *                             own address)
     * @param int    $capacity     the store's pending bound (>= 1)
     * @param string $connection   the database word's named connection ('' the
     *                             default connection the `database.default` knob spells)
     * @param string $prefix       the database and amqp words' namespace ('' the
     *                             framework's own default prefix)
     * @param int    $claimTimeout the database word's visibility timeout in
     *                             seconds (>= 1)
     * @param string $host         the amqp word's broker hostname
     * @param int    $port         the amqp word's broker port
     * @param float  $timeout      the amqp word's connect-and-read deadline
     * @param string $username     the amqp word's PLAIN credentials' username half
     * @param string $password     the amqp word's PLAIN credentials' password half
     * @param string $virtualHost  the amqp word's virtual host
     */
    public function __construct(
        public string $store,
        public string $path,
        public int $capacity,
        public string $connection,
        public string $prefix,
        public int $claimTimeout,
        public string $host,
        public int $port,
        public float $timeout,
        public string $username,
        public string $password,
        public string $virtualHost,
    ) {
    }

    /**
     * Reads the declaration from the frozen repository's `events`
     * subtree: the family tree answers the `deferred` family's map
     * (absent blocks answer the silent posture -- no wired default,
     * the default capacity), and the family's own grammar reads it.
     *
     * @throws ConfigException when the events map is malformed or
     *                         carries an unknown family, the deferred map is likewise
     *                         malformed or carries an unknown knob, the store word is
     *                         not a string inside the closed vocabulary, the path is
     *                         not a string, or the capacity is not an integer or
     *                         all-digit string of at least one
     */
    public static function fromConfig(Config $config): self
    {
        return self::fromMap(
            EventFamilies::subtree($config->get('events'), 'deferred'),
        );
    }

    /**
     * Whether the declaration asks for the wired default at all:
     * the non-empty store word. The wiring reads this to decide
     * between composing the file answer and refusing with the way
     * out spelled -- a question the declaration itself never owns.
     */
    public function wantsWiredStore(): bool
    {
        return $this->store !== '';
    }

    /**
     * Reads the declaration from the `deferred` family's own map.
     *
     * @param mixed $deferred the family's map as the frozen repository
     *                        carries it: a knob map, or null when the family is
     *                        absent
     *
     * @throws ConfigException when the map is malformed or carries
     *                         an unknown knob, or any knob's value refuses
     */
    private static function fromMap(mixed $deferred): self
    {
        if ($deferred === null) {
            return self::fromKnobs(self::DEFAULTS);
        }

        if (!\is_array($deferred)) {
            throw new ConfigException(
                'The events.deferred configuration must be a map, ' . get_debug_type($deferred) . ' given.',
            );
        }

        EventDeliveryKnobs::rejectUnknown($deferred);

        return self::fromKnobs($deferred + self::DEFAULTS);
    }

    /**
     * Reads the declaration from a knob map whose every key the
     * census has already judged -- the one construction site, the
     * silent posture and the declared map both riding it.
     *
     * @param array<array-key, mixed> $deferred the family's own knob map, every knob present
     */
    private static function fromKnobs(array $deferred): self
    {
        return new self(
            EventDeliveryStores::read($deferred['store']),
            EventDeliverySpellings::read($deferred['path'], 'path'),
            EventDeliveryCapacity::read($deferred['capacity']),
            EventDeliverySpellings::read($deferred['connection'], 'connection'),
            EventDeliverySpellings::read($deferred['prefix'], 'prefix'),
            EventDeliveryClaimTimeout::read($deferred['claim_timeout']),
            EventDeliverySpellings::read($deferred['host'], 'host'),
            EventDeliveryPort::read($deferred['port']),
            EventDeliveryTimeout::read($deferred['timeout']),
            EventDeliverySpellings::read($deferred['username'], 'username'),
            EventDeliverySpellings::read($deferred['password'], 'password'),
            EventDeliverySpellings::read($deferred['virtual_host'], 'virtual_host'),
        );
    }
}
