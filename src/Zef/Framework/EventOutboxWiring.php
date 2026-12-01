<?php

declare(strict_types=1);

namespace Zef\Framework;

use Zef\Framework\Adapters\Event\PdoOutboxStore;
use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;
use Zef\Framework\Event\OutboxStore;

/**
 * The outbox family's wiring onto the configuration system: the
 * composition fold that answers the transactional arm's outbox
 * store wired default from the frozen configuration -- the
 * `events.outbox` family and its service identity, KDD-TO9's
 * first named follow-up landed with the relay worker loop slice
 * that first asks for a wired outbox (DU10's census-moment
 * doctrine, the {@see EventStorageWiring} fold's own mirror).
 *
 * The question the fold owns is the store the knob's word
 * composes, spelled at the profile's own service identity
 * (`events.outbox.store`, the registration {@see
 * FrameworkDefaults} declares over this fold): the {@see
 * EventOutboxDeclaration} census reads what the host declared,
 * and the word answers the composition -- the `database` word's
 * derivation answers the engine (the named connection over the
 * `database.connections` map, the default connection when the
 * knob stayed silent, the same per-purpose name doctrine the
 * delivery store's own connection spells), the capacity and the
 * prefix flowing from the family's own knobs into the store's
 * own admission arithmetic and table namespace.
 *
 * THE SAME-CONNECTION DEMAND, ENFORCED HERE. The relay's
 * exactly-once handoff is one unit over ONE socket: the outbox
 * rows the relay reads, the delivery entries its handoff defers
 * and the relayed rows' removal all-or-neither -- the composition
 * demand the port's own doctrine spells ({@see OutboxStore}) and
 * the PDO answers carry ({@see PdoOutboxStore}). A deployment
 * that wires the outbox and the delivery store as two `database`
 * words over DIFFERENT named connections silently spans that unit
 * across two sockets: a crash between the removals and the defers
 * loses rows -- the exact loss the whole transactional lane
 * exists to make impossible. The wiring reads both families'
 * declarations and refuses that combination with both knobs
 * named, because the wired default is where the two silent knobs
 * could first disagree unnoticed; a deployment composing by hand
 * keeps its own judgment (the port's docblock spells the demand),
 * and a delivery word that is not `database` (the file and amqp
 * answers, or the silent opt-in posture) composes at its own
 * write posture -- the cross-engine combination the host owns,
 * recorded honestly in the lane's KDD rather than refused here.
 *
 * The silent declaration (the empty store word) is a refusal with
 * the way out spelled, never a null answer: a host resolving the
 * wired default's service identity is asking for the framework's
 * outbox, and the honest answer to an undeclared ask is the
 * knob's own grammar -- spell the word, or compose the
 * transactional arm by hand over the port ({@see
 * \Zef\Framework\Event\EventDispatcher::transactionalDelivery()})
 * the way every composition before this fold did.
 *
 * @api
 */
final readonly class EventOutboxWiring
{
    /**
     * Answers the wired default outbox store from the frozen
     * repository: the `database` word's answer over the named
     * connection the declaration spells -- the one answer the
     * vocabulary carries today.
     *
     * @throws ConfigException when the declaration is silent or
     *                         malformed, the `database` word's connection is not
     *                         declared, the delivery store's own wired word is
     *                         `database` over a different effective connection (the
     *                         same-connection demand the relay's exactly-once
     *                         handoff owns), or the store's own composition refuses
     */
    public static function store(Config $config): OutboxStore
    {
        $eventOutboxDeclaration = EventOutboxDeclaration::fromConfig($config);

        if (!$eventOutboxDeclaration->wantsWiredStore()) {
            throw new ConfigException(
                'The events.outbox.store wired default is not declared:'
                . " spell a store word ('" . EventOutboxStores::DATABASE
                . "') or compose the transactional arm over your own"
                . ' OutboxStore.',
            );
        }

        $eventDeliveryDeclaration = EventDeliveryDeclaration::fromConfig($config);

        if ($eventDeliveryDeclaration->store === EventDeliveryStores::DATABASE) {
            $databaseDeclaration = DatabaseDeclaration::fromConfig($config);

            $deliveryConnection = $eventDeliveryDeclaration->connection === ''
                ? $databaseDeclaration->default
                : $eventDeliveryDeclaration->connection;
            $outboxConnection = $eventOutboxDeclaration->connection === ''
                ? $databaseDeclaration->default
                : $eventOutboxDeclaration->connection;

            if ($deliveryConnection !== $outboxConnection) {
                throw new ConfigException(
                    'The events.outbox.store and events.deferred.store wired'
                    . ' defaults name different connections ('
                    . 'events.outbox.connection: ' . ($outboxConnection === ''
                        ? 'the default'
                        : "'" . $outboxConnection . "'")
                    . ', events.deferred.connection: ' . ($deliveryConnection === ''
                        ? 'the default'
                        : "'" . $deliveryConnection . "'")
                    . ") -- the relay's exactly-once handoff is one unit"
                    . ' over one socket, so the outbox and the delivery store'
                    . ' it feeds must ride the same connection. Spell the same'
                    . ' connection on both knobs.',
                );
            }
        }

        return new PdoOutboxStore(
            DatabaseConnectionWiring::connection(
                $config,
                $eventOutboxDeclaration->connection,
                'events.outbox.connection',
            ),
            $eventOutboxDeclaration->capacity,
            $eventOutboxDeclaration->prefix,
        );
    }
}
