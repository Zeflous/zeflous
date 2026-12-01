<?php

declare(strict_types=1);

namespace Zef\Test;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Event\PdoOutboxStore;
use Zef\Framework\ApplicationBootstrapper;
use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;
use Zef\Framework\DatabaseConnectionWiring;
use Zef\Framework\DatabaseWiring;
use Zef\Framework\Event\EventName;
use Zef\Framework\Event\OutboxMessage;
use Zef\Framework\Event\OutboxMessageId;
use Zef\Framework\EventOutboxWiring;

/**
 * Pins the outbox family's wiring onto the configuration system:
 * the wired default's own precedence matrix (the `database` word
 * over the named and default connections, the unknown connection
 * named halt, the same-connection demand the relay's exactly-once
 * handoff owns -- refused with both knobs named when the delivery
 * family's word spells a different effective connection, composed
 * when the two agree or when the delivery word is not the
 * database answer), the capacity declaration flowing into the
 * store's own admission bound -- and the composition seam's boot
 * pins: the service identity resolving over a real boot, the named
 * halt the silent knob answers at the host's own ask, and the
 * warm boot staying green on the silent knob (the transient
 * registration's own posture -- the warmer never resolves the
 * family).
 *
 * @internal
 */
#[CoversClass(EventOutboxWiring::class)]
#[CoversClass(DatabaseConnectionWiring::class)]
#[CoversClass(DatabaseWiring::class)]
final class EventOutboxWiringTest extends TestCase
{
    private string $bootParent = '';

    #[Override]
    protected function tearDown(): void
    {
        if ($this->bootParent === '') {
            return;
        }

        $this->removeTree($this->bootParent);
    }

    public function testASilentDeclarationRefusesWithTheWayOutSpelled(): void
    {
        try {
            EventOutboxWiring::store(new Config([
                'events' => ['outbox' => ['store' => '']],
            ]));
            self::fail('Resolving the wired default on a silent declaration must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.store wired default is not declared:'
                . " spell a store word ('database') or compose the"
                . ' transactional arm over your own OutboxStore.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheDatabaseWordComposesTheStoreOverTheDefaultConnection(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => ['outbox' => ['store' => 'database']],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        self::assertInstanceOf(PdoOutboxStore::class, $store);

        $outboxMessage = self::outboxMessage();

        $store->append($outboxMessage);

        self::assertSame(1, $store->pendingCount());

        $store->relay(1, static function (): void {
        });

        self::assertSame(0, $store->pendingCount());
    }

    public function testTheDatabaseWordComposesOverTheNamedConnectionWhenSpelled(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => ['outbox' => ['store' => 'database', 'connection' => 'events']],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                    'events' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        $store->append(self::outboxMessage());

        self::assertSame(1, $store->pendingCount());
    }

    public function testTheDatabaseWordRefusesAConnectionTheMapDoesNotCarry(): void
    {
        try {
            EventOutboxWiring::store(new Config([
                'events' => ['outbox' => ['store' => 'database', 'connection' => 'ghost']],
                'database' => [
                    'default' => 'main',
                    'connections' => [
                        'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                    ],
                ],
            ]));
            self::fail('A connection the map does not carry must refuse with the knob named.');
        } catch (ConfigException $configException) {
            self::assertStringContainsString('events.outbox.connection', $configException->getMessage());
            self::assertStringContainsString('ghost', $configException->getMessage());
        }
    }

    public function testTheDatabaseWordWithoutAnyDatabaseDeclarationRefuses(): void
    {
        try {
            EventOutboxWiring::store(new Config([
                'events' => ['outbox' => ['store' => 'database']],
            ]));
            self::fail('The database word without any connection declaration must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.connection wired default is not declared:'
                . ' spell a connection (database.connections plus database.default)'
                . ' or compose the family over your own ConnectionInterface.',
                $configException->getMessage(),
            );
        }
    }

    public function testTwoSpelledDifferentConnectionsRefuseWithBothKnobsNamed(): void
    {
        try {
            EventOutboxWiring::store(new Config([
                'events' => [
                    'outbox' => ['store' => 'database', 'connection' => 'events'],
                    'deferred' => ['store' => 'database', 'connection' => 'main'],
                ],
                'database' => [
                    'default' => 'main',
                    'connections' => [
                        'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                        'events' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                    ],
                ],
            ]));
            self::fail('Two database words over different connections must refuse with both knobs named.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.store and events.deferred.store wired'
                . ' defaults name different connections (events.outbox.connection:'
                . " 'events', events.deferred.connection: 'main') -- the relay's"
                . ' exactly-once handoff is one unit over one socket, so the'
                . ' outbox and the delivery store it feeds must ride the same'
                . ' connection. Spell the same connection on both knobs.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheDefaultFoldCountsTwoSilentKnobsAsTheSameConnection(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => [
                'outbox' => ['store' => 'database'],
                'deferred' => ['store' => 'database'],
            ],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        self::assertInstanceOf(PdoOutboxStore::class, $store);
    }

    public function testASilentOutboxKnobBesideASpelledDeliveryKnobFoldsTheSameDefault(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => [
                'outbox' => ['store' => 'database'],
                'deferred' => ['store' => 'database', 'connection' => 'main'],
            ],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        self::assertInstanceOf(PdoOutboxStore::class, $store);
    }

    public function testASilentDeliveryKnobBesideASpelledOutboxKnobRefusesTheMismatch(): void
    {
        try {
            EventOutboxWiring::store(new Config([
                'events' => [
                    'outbox' => ['store' => 'database', 'connection' => 'events'],
                    'deferred' => ['store' => 'database'],
                ],
                'database' => [
                    'default' => 'main',
                    'connections' => [
                        'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                        'events' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                    ],
                ],
            ]));
            self::fail('A silent delivery knob folding a different default must refuse the mismatch.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.store and events.deferred.store wired'
                . ' defaults name different connections (events.outbox.connection:'
                . " 'events', events.deferred.connection: 'main') -- the relay's"
                . ' exactly-once handoff is one unit over one socket, so the'
                . ' outbox and the delivery store it feeds must ride the same'
                . ' connection. Spell the same connection on both knobs.',
                $configException->getMessage(),
            );
        }
    }

    public function testANonDatabaseDeliveryWordComposesAtItsOwnWritePosture(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => [
                'outbox' => ['store' => 'database'],
                'deferred' => ['store' => 'file', 'path' => sys_get_temp_dir()
                    . '/zef-outbox-wiring-file-' . bin2hex(random_bytes(4))],
            ],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        self::assertInstanceOf(PdoOutboxStore::class, $store);
    }

    public function testTheCapacityDeclarationFlowsIntoTheStoresAdmissionBound(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => ['outbox' => ['store' => 'database', 'capacity' => 2]],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        $store->append(self::outboxMessage(), self::outboxMessage());

        self::assertSame(2, $store->pendingCount());

        try {
            $store->append(self::outboxMessage());
            self::fail('A row past the declared capacity must be refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The outbox store is full: capacity 2, occupied 2, demanded 1'
                . ' -- relay before deferring more.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testThePrefixDeclarationFlowsIntoTheStoresTableNamespace(): void
    {
        $store = EventOutboxWiring::store(new Config([
            'events' => ['outbox' => ['store' => 'database', 'prefix' => 'app_']],
            'database' => [
                'default' => 'main',
                'connections' => [
                    'main' => ['driver' => 'sqlite', 'dbname' => ':memory:'],
                ],
            ],
        ]));

        self::assertInstanceOf(PdoOutboxStore::class, $store);
    }

    public function testTheBootResolvesTheDatabaseWordOverARealConnection(): void
    {
        $bootTree = $this->temporaryBootTree([
            'events.php' => '<?php return ["outbox" => ["store" => "database"]];',
            'database.php' => '<?php return ["default" => "main",'
                . ' "connections" => ["main" =>'
                . ' ["driver" => "sqlite", "dbname" => ":memory:"]]];',
        ]);

        $kernel = new ApplicationBootstrapper()->boot($bootTree . '/configs');

        $store = $kernel->container()->get('events.outbox.store');

        self::assertInstanceOf(PdoOutboxStore::class, $store);

        $store->append(self::outboxMessage());

        self::assertSame(1, $store->pendingCount());

        self::assertNotSame(
            $store,
            $kernel->container()->get('events.outbox.store'),
            'the transient registration answers a fresh store every resolution',
        );
    }

    public function testTheBootRefusesTheServiceOnTheSilentKnob(): void
    {
        $bootTree = $this->temporaryBootTree([]);

        $kernel = new ApplicationBootstrapper()->boot($bootTree . '/configs');

        try {
            $kernel->container()->get('events.outbox.store');
            self::fail('Resolving the wired default without declaring it must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.store wired default is not declared:'
                . " spell a store word ('database') or compose the"
                . ' transactional arm over your own OutboxStore.',
                $configException->getMessage(),
            );
        }
    }

    public function testAWarmBootStaysGreenOnTheSilentKnob(): void
    {
        $bootTree = $this->temporaryBootTree([
            'aot.php' => '<?php return ["enabled" => false, "warm" => true];',
            // The default profile arms the CSRF and auth families without
            // secrets or tokens of their own -- a host opting into the
            // warm boot spells them or disarms the families; this pin is
            // about the outbox family's own posture, so both are disarmed.
            'security.php' => '<?php return ["csrf" => ["enabled" => false],'
                . ' "auth" => ["enabled" => false]];',
        ]);

        $kernel = new ApplicationBootstrapper()->boot($bootTree . '/configs');

        self::assertTrue(
            $kernel->container()->has('events.outbox.store'),
            'the warm boot answers the registration without ever resolving the family',
        );
    }

    /**
     * Lays a boot environment down under the temporary root: a
     * configuration directory (one file per entry).
     *
     * @param array<string, string> $files the configuration files to write,
     *                                     keyed by basename
     *
     * @return non-empty-string the parent directory holding the tree
     */
    private function temporaryBootTree(array $files): string
    {
        $parent = sys_get_temp_dir() . '/zef-event-outbox-boot-' . bin2hex(random_bytes(8));
        mkdir($parent . '/configs', 0o700, true);

        $this->bootParent = $parent;

        foreach ($files as $name => $content) {
            file_put_contents($parent . '/configs/' . $name, $content);
        }

        return $parent;
    }

    private function outboxMessage(): OutboxMessage
    {
        return new OutboxMessage(
            OutboxMessageId::mint(),
            new EventName('order.paid'),
            ['amount' => 42],
            100,
        );
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);

        foreach (\is_array($entries) ? $entries : [] as $base) {
            if ($base === '.' || $base === '..') {
                continue;
            }

            $entry = $directory . \DIRECTORY_SEPARATOR . $base;

            if (is_dir($entry)) {
                $this->removeTree($entry);
            } else {
                unlink($entry);
            }
        }

        rmdir($directory);
    }
}
