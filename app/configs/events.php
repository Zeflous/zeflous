<?php

declare(strict_types=1);

/*
 * The events family's configuration file: everything under this key
 * is the `events` map the framework's wired defaults read -- the
 * durable event delivery arm's and the transactional outbox arm's
 * declaration surfaces.
 *
 * The deferred delivery family
 * ----------------------------
 *
 *   'store'                     (string, default '')
 *       The wired default's store word over the durable delivery
 *       port (`DeferredDeliveryStore`): '' (the shipped default --
 *       no wired default is declared, the durable arm stays opt-in
 *       and a host composes its own store at the composition seam),
 *       'file' (the filesystem answer, `FileDeliveryStore` over
 *       the storage layout's `queue` lane -- the at-least-once
 *       local store whose dead-letter lane an operator reads, whose
 *       admission bound is the capacity knob below), 'database'
 *       (the database family's answer, `PdoDeliveryStore` over the
 *       named connection the 'connection' knob spells -- the
 *       cross-process answer the transactional/outbox lane's own
 *       slice wires, its claim columns the exclusivity a fleet of
 *       drainers needs) or 'amqp' (the RabbitMQ answer,
 *       `AmqpDeliveryStore` over the broker address the 'host',
 *       'port' and 'timeout' knobs spell -- the AMQP 0-9-1 wire
 *       family's own corridor, grammar and conversation, the
 *       broker's unacked hold the exclusivity, its transaction
 *       the all-or-nothing admission, its queues the books).
 *
 *       The word is read through a closed vocabulary: a typo is a
 *       named halt, never a silently defaulted store. The Kafka
 *       answer the roadmap names after it is its own named future
 *       -- the word arrives with the wiring that can read its own
 *       knobs, never before.
 *
 *       Resolving the framework's `events.deferred.store` service
 *       while this knob stays empty is the halt that names the way
 *       out: spell a store word, or compose the durable arm by
 *       hand over the port (`EventDispatcher::durableDelivery()`).
 *
 *   'path'                      (string, default '')
 *       The file store's directory: an explicitly spelled address
 *       always wins (judged by the store's own privacy posture --
 *       existing, writable, non-symlink, owner-only, outside the
 *       public document root), and an empty string derives from the
 *       storage layout's `queue` lane when `storage.root` declares
 *       one (the same one-way precedence every storage family
 *       keeps). The 'file' store word with neither an address nor a
 *       declared root is a named halt -- a directory the host never
 *       asked for is never silently defaulted.
 *
 *   'capacity'                  (int, default 1024)
 *       The store's pending bound: the admission ceiling the wired
 *       store enforces whole-batch (a defer that would push past it
 *       is refused with the counts spelled -- the backpressure the
 *       durable arm owns). At least one; an environment overlay may
 *       spell it as an all-digit string (`APP_EVENTS__DEFERRED__
 *       CAPACITY=2048`) and it folds to the integer it spells.
 *
 *   'connection'                (string, default '')
 *       The database word's named connection: the name the
 *       `database.connections` map carries, the default connection
 *       the `database.default` knob spells when this knob stays
 *       silent (the migration runner's per-purpose name doctrine).
 *       A name the map does not carry is a named halt. The
 *       transactional/outbox lane's relay composes the outbox and
 *       this store over the SAME connection -- the relay's
 *       read-defers-removal unit is the engine's own atomicity
 *       over one socket.
 *
 *   'prefix'                    (string, default 'zef_')
 *       The database word's table namespace: the deployment's own
 *       spelling every table name starts with (the delivery
 *       tables and the outbox table alike), so one schema can hold
 *       more than one store and the framework's tables stay
 *       visibly the framework's -- the migrations family's own
 *       posture (`zef_migrations`). Judged by the store's own
 *       identifier grammar at composition.
 *
 *   'claim_timeout'             (int, default 60)
 *       The database word's visibility timeout: the seconds a
 *       crashed drainer's claims survive before the next drainer
 *       hands the claimed entries on. At least one; an environment
 *       overlay may spell it as an all-digit string and it folds to
 *       the integer it spells. The amqp word reads no claim
 *       timeout: the broker's own session boundary -- the requeue
 *       every held delivery the wire's end spells -- IS the
 *       visibility timeout there, and no knob spells what the
 *       broker owns.
 *
 *   'host'                      (string, default 'localhost')
 *       The amqp word's broker hostname -- the loopback posture
 *       every broker installs answer at, the deployment's own
 *       override surface for any real topology.
 *
 *   'port'                      (int, default 5672)
 *       The amqp word's broker port -- the protocol's own
 *       registered port. The corridor (1..65535) is the broker
 *       address's own to judge at the composition; an environment
 *       overlay may spell the knob as an all-digit string and it
 *       folds to the integer it spells.
 *
 *   'timeout'                   (float, default 3.0)
 *       The amqp word's connect-and-read deadline, the seconds the
 *       conversation waits on the broker. Strictly above zero,
 *       judged by the broker address's own construction; an
 *       environment overlay may spell it as a decimal string
 *       (`APP_EVENTS__DEFERRED__TIMEOUT=2.5`) and it folds to the
 *       float it spells.
 *
 *   'username'                  (string, default 'guest')
 *       The amqp word's PLAIN credentials' username half -- the
 *       broker's own local-loopback posture, the deployment's own
 *       override surface for any real topology.
 *
 *   'password'                  (string, default 'guest')
 *       The amqp word's PLAIN credentials' password half -- the
 *       credentials' own posture: a configuration-surface secret
 *       the deployment overrides through the environment overlay
 *       (`APP_EVENTS__DEFERRED__PASSWORD`), the same override
 *       surface the database family's credentials carry.
 *
 *   'virtual_host'              (string, default '/')
 *       The amqp word's virtual host -- the root virtual host
 *       every broker installs carry.
 *
 * The retry policy, the quarantine threshold and the listener
 * resolution stay deliberately OUT of this block: they are the
 * composition's own words (the resolver table a deployment spells,
 * the policy arithmetic, the containment threshold), consumed at
 * the `EventDispatcher::durableDelivery()` seam -- a knob without
 * a reader is a dead key, and the module system's own events
 * reader is the named future that may widen this block.
 *
 * The transactional outbox family
 * -------------------------------
 *
 *   'store'                     (string, default '')
 *       The transactional arm's wired default store word over the
 *       outbox port (`OutboxStore`): '' (the shipped default -- no
 *       wired default is declared, the transactional arm stays
 *       opt-in and a host composes its own outbox at the
 *       composition seam) or 'database' (the database family's
 *       answer, `PdoOutboxStore` over the named connection the
 *       'connection' knob spells -- the same-transaction write the
 *       whole lane is named for: the outbox row rides the host's
 *       own business transaction, and the relay hands the relayed
 *       rows to the durable delivery arm as one exactly-once
 *       unit).
 *
 *       The word is read through a closed vocabulary: a typo is a
 *       named halt, never a silently defaulted store. The
 *       vocabulary is deliberately one word wide -- the outbox's
 *       same-transaction write is a database question, and any
 *       future word arrives with the wiring that can read its own
 *       knobs, never before.
 *
 *       Resolving the framework's `events.outbox.store` service
 *       while this knob stays empty is the halt that names the way
 *       out: spell the store word, or compose the transactional
 *       arm by hand over the port
 *       (`EventDispatcher::transactionalDelivery()`).
 *
 *   'connection'                (string, default '')
 *       The database word's named connection: the name the
 *       `database.connections` map carries, the default connection
 *       the `database.default` knob spells when this knob stays
 *       silent. A name the map does not carry is a named halt.
 *
 *       THE SAME-CONNECTION DEMAND: when the delivery family's
 *       store word is also 'database', this knob and
 *       `events.deferred.connection` must name the SAME effective
 *       connection (both folding the default alike) -- the relay's
 *       exactly-once handoff (the outbox rows read, the delivery
 *       entries deferred, the relayed rows removed) is one unit
 *       over one socket, and a mismatch is refused with both knobs
 *       named rather than silently spanning two sockets.
 *
 *   'capacity'                  (int, default 1024)
 *       The outbox's pending bound: the admission ceiling the
 *       wired store enforces whole-batch (a same-transaction
 *       append that would push past it is refused with the counts
 *       spelled -- the backpressure the transactional arm owns).
 *       At least one; an environment overlay may spell it as an
 *       all-digit string (`APP_EVENTS__OUTBOX__CAPACITY=2048`) and
 *       it folds to the integer it spells.
 *
 *   'prefix'                    (string, default 'zef_')
 *       The database word's table namespace: the deployment's own
 *       spelling the outbox table name starts with -- the same
 *       one-namespace doctrine the delivery family's prefix
 *       spells, so one schema holds the delivery tables and the
 *       outbox table apart and the framework's tables stay
 *       visibly the framework's. Judged by the store's own
 *       identifier grammar at composition.
 *
 * The relay's own schedule (when the relay worker loop runs) stays
 * deliberately OUT of this block: the host owns time and therefore
 * owns the schedule -- the `WorkerRelayLoop` rides the same
 * schedule port the drain loop rides, and the deployment's glue
 * hands it from whatever its runtime means by idle.
 */

return [
    'deferred' => [
        'store' => '',
        'path' => '',
        'capacity' => 1024,
        'connection' => '',
        'prefix' => 'zef_',
        'claim_timeout' => 60,
        'host' => 'localhost',
        'port' => 5672,
        'timeout' => 3.0,
        'username' => 'guest',
        'password' => 'guest',
        'virtual_host' => '/',
    ],
    'outbox' => [
        'store' => '',
        'connection' => '',
        'capacity' => 1024,
        'prefix' => 'zef_',
    ],
];
