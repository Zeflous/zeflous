<?php

declare(strict_types=1);

namespace Zef\Test;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;
use Zef\Framework\EventDeliveryCapacity;
use Zef\Framework\EventDeliveryClaimTimeout;
use Zef\Framework\EventDeliveryDeclaration;
use Zef\Framework\EventDeliveryKnobs;
use Zef\Framework\EventDeliveryPort;
use Zef\Framework\EventDeliverySpellings;
use Zef\Framework\EventDeliveryStores;
use Zef\Framework\EventDeliveryTimeout;
use Zef\Framework\EventFamilies;
use Zef\Framework\FrameworkDefaults;

/**
 * Pins the events family's declaration fold: the strict census of
 * the one `events.deferred` knob block (the silent posture an
 * absent block answers, the named halts a typo'd or wrong-typed
 * knob earns, the closed store-word vocabulary, the capacity's
 * integer seam with its environment-overlay fold), and the drift
 * pin that holds the framework profile's own declaration and the
 * shipped configuration file to the same knobs -- the two cannot
 * disagree without a test naming it. The covers list names the
 * whole reading family this class exercises -- the declaration and
 * the four folds its grammar reads through (`EventFamilies`,
 * `EventDeliveryKnobs`, `EventDeliveryStores`,
 * `EventDeliveryCapacity`) plus the Default layer the drift pin
 * reads: the suite runs with requireCoverageMetadata, so coverage
 * of a fold whose home does not name it is filtered out of the
 * clover report -- invisible to the mutation ledger AND to
 * SonarCloud's new-code gate alike, the covers-attribution
 * doctrine KDD-DU13 spelled first and the Sonar round of this very
 * slice replayed (#589's lesson, the second face).
 *
 * @internal
 */
#[CoversClass(EventDeliveryDeclaration::class)]
#[CoversClass(EventDeliveryCapacity::class)]
#[CoversClass(EventDeliveryClaimTimeout::class)]
#[CoversClass(EventDeliveryKnobs::class)]
#[CoversClass(EventDeliveryPort::class)]
#[CoversClass(EventDeliverySpellings::class)]
#[CoversClass(EventDeliveryStores::class)]
#[CoversClass(EventDeliveryTimeout::class)]
#[CoversClass(EventFamilies::class)]
#[CoversClass(FrameworkDefaults::class)]
final class EventDeliveryDeclarationTest extends TestCase
{
    public function testAnAbsentEventsBlockAnswersTheSilentPosture(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([]));

        self::assertSame('', $declaration->store);
        self::assertSame('', $declaration->path);
        self::assertSame(1024, $declaration->capacity);
        self::assertFalse($declaration->wantsWiredStore(), 'an absent family declares no wired default');
    }

    public function testAnAbsentDeferredMapAnswersTheSilentPosture(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => [],
        ]));

        self::assertSame('', $declaration->store);
        self::assertSame('', $declaration->path);
        self::assertSame(1024, $declaration->capacity);
    }

    public function testTheFileWordIsReadWithItsOwnKnobsVerbatim(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => [
                'deferred' => [
                    'store' => 'file',
                    'path' => '/srv/app/elsewhere',
                    'capacity' => 5,
                ],
            ],
        ]));

        self::assertSame('file', $declaration->store);
        self::assertSame('/srv/app/elsewhere', $declaration->path);
        self::assertSame(5, $declaration->capacity);
        self::assertTrue($declaration->wantsWiredStore(), 'the non-empty word asks for the wired default');
    }

    public function testTheEnvironmentsSpellingFoldsToTheFileWord(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => [
                'deferred' => [
                    'store' => 'FILE',
                ],
            ],
        ]));

        self::assertSame('file', $declaration->store);
        self::assertTrue($declaration->wantsWiredStore());
    }

    public function testTheShippedProfileAndTheFrameworkDefaultsDeclareTheSameKnobs(): void
    {
        $profile = require ZEF_FRAMEWORK_ROOT . '/app/configs/events.php';

        self::assertSame(
            FrameworkDefaults::profile()['events'],
            $profile,
            'the Default layer and the shipped file cannot drift apart',
        );
    }

    public function testANonMapEventsConfigurationRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => 'the-calendar',
            ]));
            self::fail('A non-map events configuration must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events configuration must be a map, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAnUnknownEventsKnobRefusesWithTheKnownListSpelled(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => [
                    'deffered' => [],
                ],
            ]));
            self::fail("A typo'd events knob must refuse, never fall through silently.");
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events configuration carries the unknown knob 'deffered' (known knobs: deferred, listen, outbox).",
                $configException->getMessage(),
            );
        }
    }

    public function testANonMapDeferredMapRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => [
                    'deferred' => 'later',
                ],
            ]));
            self::fail('A non-map events.deferred configuration must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred configuration must be a map, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAnUnknownDeferredKnobRefusesWithTheKnownListSpelled(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => [
                    'deferred' => [
                        'capcity' => 2048,
                    ],
                ],
            ]));
            self::fail("A typo'd events.deferred knob must refuse, never fall through silently.");
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.deferred configuration carries the unknown knob 'capcity'"
                . ' (known knobs: store, path, capacity, connection, prefix,'
                . ' claim_timeout, host, port, timeout, username, password,'
                . ' virtual_host).',
                $configException->getMessage(),
            );
        }
    }

    public function testAnUnknownKnobAfterAKnownOneStillRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => [
                    'deferred' => [
                        'store' => 'file',
                        'capcity' => 2048,
                    ],
                ],
            ]));
            self::fail('An unknown knob behind a known one must still refuse -- the census walks the whole map.');
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.deferred configuration carries the unknown knob 'capcity'"
                . ' (known knobs: store, path, capacity, connection, prefix,'
                . ' claim_timeout, host, port, timeout, username, password,'
                . ' virtual_host).',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedStoreWordRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['store' => 42]],
            ]));
            self::fail('A wrong-typed store word must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.store must be a string.',
                $configException->getMessage(),
            );
        }
    }

    public function testAnUnknownStoreWordRefusesWithTheVocabularySpelled(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['store' => 'kafk']],
            ]));
            self::fail('A store word outside the closed vocabulary must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.deferred.store word 'kafk' is not one the wiring knows"
                . ' (known words: file, database, amqp).',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedPathRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['path' => 404]],
            ]));
            self::fail('A wrong-typed path must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.path must be a string.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheCapacityReadsItsNativeInteger(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['capacity' => 2048]],
        ]));

        self::assertSame(2048, $declaration->capacity);
    }

    public function testTheCapacityFoldsTheEnvironmentOverlaysAllDigitString(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['capacity' => '4096']],
        ]));

        self::assertSame(4096, $declaration->capacity);
    }

    public function testAWrongTypedCapacityRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['capacity' => 1.5]],
            ]));
            self::fail('A wrong-typed capacity must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.capacity knob must be an integer or an'
                . ' all-digit string, float given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAZeroCapacityRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['capacity' => 0]],
            ]));
            self::fail('A zero capacity must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.capacity knob must be at least one, got 0'
                . ' -- a capacity of zero would refuse every admission the'
                . ' wired store is asked to hold.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheBoundaryCapacityOfOneReads(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['capacity' => 1]],
        ]));

        self::assertSame(1, $declaration->capacity);
    }

    public function testTheSilentFamilyAnswersTheDatabaseWordsDefaults(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['store' => 'database']],
        ]));

        self::assertSame('database', $declaration->store);
        self::assertSame('', $declaration->connection);
        self::assertSame(EventDeliveryDeclaration::DEFAULT_PREFIX, $declaration->prefix);
        self::assertSame(EventDeliveryDeclaration::DEFAULT_CLAIM_TIMEOUT, $declaration->claimTimeout);
        self::assertSame('zef_', $declaration->prefix);
        self::assertSame(60, $declaration->claimTimeout);
    }

    public function testAWrongTypedConnectionRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['connection' => 7]],
            ]));
            self::fail('A wrong-typed connection must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.connection must be a string.',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedPrefixRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['prefix' => 7]],
            ]));
            self::fail('A wrong-typed prefix must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.prefix must be a string.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheClaimTimeoutReadsItsNativeInteger(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['claim_timeout' => 300]],
        ]));

        self::assertSame(300, $declaration->claimTimeout);
    }

    public function testTheClaimTimeoutFoldsTheEnvironmentOverlaysAllDigitString(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['claim_timeout' => '450']],
        ]));

        self::assertSame(450, $declaration->claimTimeout);
    }

    public function testAOneSecondClaimTimeoutIsTheBoundaryTheSeamAdmits(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['claim_timeout' => 1]],
        ]));

        self::assertSame(1, $declaration->claimTimeout);
    }

    public function testAWrongTypedClaimTimeoutRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['claim_timeout' => true]],
            ]));
            self::fail('A wrong-typed claim timeout must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.claim_timeout knob must be an integer'
                . ' or an all-digit string, bool given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAZeroClaimTimeoutRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['claim_timeout' => 0]],
            ]));
            self::fail('A zero claim timeout must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.claim_timeout knob must be at least one'
                . ' second, got 0 -- a visibility timeout of zero would hand a'
                . " live drainer's claims to the next drainer mid-drain.",
                $configException->getMessage(),
            );
        }
    }

    public function testTheAmqpWordIsReadWithItsOwnKnobsVerbatim(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => [
                'deferred' => [
                    'store' => 'amqp',
                    'host' => 'mq.internal',
                    'port' => 5673,
                    'timeout' => 1.5,
                    'username' => 'app',
                    'password' => 'secret',
                    'virtual_host' => '/prod',
                ],
            ],
        ]));

        self::assertSame('amqp', $declaration->store);
        self::assertSame('mq.internal', $declaration->host);
        self::assertSame(5673, $declaration->port);
        self::assertSame(1.5, $declaration->timeout);
        self::assertSame('app', $declaration->username);
        self::assertSame('secret', $declaration->password);
        self::assertSame('/prod', $declaration->virtualHost);
        self::assertTrue($declaration->wantsWiredStore(), 'the amqp word asks for the wired default');
    }

    public function testTheEnvironmentsSpellingFoldsToTheAmqpWord(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['store' => 'AMQP']],
        ]));

        self::assertSame('amqp', $declaration->store);
    }

    public function testTheSilentAmqpKnobsAnswerTheBrokerLoopbackDefaults(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['store' => 'amqp']],
        ]));

        self::assertSame('localhost', $declaration->host);
        self::assertSame(5672, $declaration->port);
        self::assertSame(3.0, $declaration->timeout);
        self::assertSame('guest', $declaration->username);
        self::assertSame('guest', $declaration->password);
        self::assertSame('/', $declaration->virtualHost);
    }

    public function testTheAmqpWordReadsTheSharedPrefixKnob(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['store' => 'amqp', 'prefix' => 'app_']],
        ]));

        self::assertSame('app_', $declaration->prefix);
    }

    public function testThePortFoldsTheEnvironmentOverlaysAllDigitString(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['port' => '05672']],
        ]));

        self::assertSame(5672, $declaration->port);
    }

    public function testAWrongTypedPortRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['port' => '5672 ']],
            ]));
            self::fail('A spaced port spelling must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.port knob must be an integer or an'
                . ' all-digit string, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testTheTimeoutFoldsTheEnvironmentOverlaysDecimalString(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['timeout' => '2.5']],
        ]));

        self::assertSame(2.5, $declaration->timeout);
    }

    public function testTheTimeoutReadsItsNativeInteger(): void
    {
        $declaration = EventDeliveryDeclaration::fromConfig(new Config([
            'events' => ['deferred' => ['timeout' => 2]],
        ]));

        self::assertSame(2.0, $declaration->timeout);
    }

    public function testATrailingNewlineTimeoutSpellingRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['timeout' => "2.5\n"]],
            ]));
            self::fail('A trailing-newline timeout spelling must refuse -- the anchor the grammar carries.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.timeout knob must be a number or a'
                . ' decimal-spelled string, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedTimeoutRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['timeout' => '2e3']],
            ]));
            self::fail('An exponent-spelled timeout must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.deferred.timeout knob must be a number or a'
                . ' decimal-spelled string, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedAmqpSpellingRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['host' => 1]],
            ]));
            self::fail('A wrong-typed host must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.host must be a string.',
                $configException->getMessage(),
            );
        }
    }

    public function testAWrongTypedVirtualHostRefuses(): void
    {
        try {
            EventDeliveryDeclaration::fromConfig(new Config([
                'events' => ['deferred' => ['virtual_host' => true]],
            ]));
            self::fail('A wrong-typed virtual host must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'events.deferred.virtual_host must be a string.',
                $configException->getMessage(),
            );
        }
    }
}
