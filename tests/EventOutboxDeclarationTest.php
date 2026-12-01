<?php

declare(strict_types=1);

namespace Zef\Test;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Config\Config;
use Zef\Framework\Config\ConfigException;
use Zef\Framework\EventFamilies;
use Zef\Framework\EventOutboxCapacity;
use Zef\Framework\EventOutboxDeclaration;
use Zef\Framework\EventOutboxKnobs;
use Zef\Framework\EventOutboxSpellings;
use Zef\Framework\EventOutboxStores;

/**
 * Pins the outbox family's declaration fold: the strict census of
 * the one `events.outbox` knob block (the silent posture an absent
 * block answers, the named halts a typo'd or wrong-typed knob
 * earns, the closed one-word store vocabulary, the capacity's
 * integer seam with its environment-overlay fold) -- the same
 * reading discipline the deferred family's own declaration test
 * pins, spelled for the family the relay worker loop slice lands.
 * The covers list names the whole reading family this class
 * exercises -- the declaration and the four folds its grammar
 * reads through -- the covers-attribution doctrine the deferred
 * family's own test spelled first.
 *
 * @internal
 */
#[CoversClass(EventOutboxDeclaration::class)]
#[CoversClass(EventOutboxCapacity::class)]
#[CoversClass(EventOutboxKnobs::class)]
#[CoversClass(EventOutboxSpellings::class)]
#[CoversClass(EventOutboxStores::class)]
#[CoversClass(EventFamilies::class)]
final class EventOutboxDeclarationTest extends TestCase
{
    public function testAnAbsentEventsBlockAnswersTheSilentPosture(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([]));

        self::assertSame('', $declaration->store);
        self::assertSame('', $declaration->connection);
        self::assertSame(1024, $declaration->capacity);
        self::assertSame('zef_', $declaration->prefix);
        self::assertFalse($declaration->wantsWiredStore(), 'an absent family declares no wired default');
    }

    public function testAnAbsentOutboxMapAnswersTheSilentPosture(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([
            'events' => [],
        ]));

        self::assertSame('', $declaration->store);
        self::assertSame('', $declaration->connection);
        self::assertSame(1024, $declaration->capacity);
        self::assertSame('zef_', $declaration->prefix);
    }

    public function testTheDatabaseWordIsReadWithItsOwnKnobsVerbatim(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([
            'events' => [
                'outbox' => [
                    'store' => 'database',
                    'connection' => 'events',
                    'capacity' => 2048,
                    'prefix' => 'app_',
                ],
            ],
        ]));

        self::assertSame('database', $declaration->store);
        self::assertSame('events', $declaration->connection);
        self::assertSame(2048, $declaration->capacity);
        self::assertSame('app_', $declaration->prefix);
        self::assertTrue($declaration->wantsWiredStore());
    }

    public function testTheStoreWordFoldsTheEnvironmentSpelling(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([
            'events' => [
                'outbox' => [
                    'store' => 'DATABASE',
                ],
            ],
        ]));

        self::assertSame('database', $declaration->store);
    }

    public function testAnUnknownStoreWordRefusesWithTheValueSpelled(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'store' => 'redis',
                    ],
                ],
            ]));
            self::fail('An unknown store word must refuse, never fall through silently.');
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.outbox.store word 'redis' is not one the wiring knows (known words: database).",
                $configException->getMessage(),
            );
        }
    }

    public function testANonStringStoreWordRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'store' => 1,
                    ],
                ],
            ]));
            self::fail('A non-string store word must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame('events.outbox.store must be a string.', $configException->getMessage());
        }
    }

    public function testAnUnknownKnobAfterAKnownOneStillRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'store' => 'database',
                        'conection' => 'events',
                    ],
                ],
            ]));
            self::fail('An unknown knob behind a known one must still refuse -- the census walks the whole map.');
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.outbox configuration carries the unknown knob 'conection'"
                . ' (known knobs: store, connection, capacity, prefix).',
                $configException->getMessage(),
            );
        }
    }

    public function testAnUnknownKnobRefusesWithTheKnownListSpelled(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'conection' => 'events',
                    ],
                ],
            ]));
            self::fail("A typo'd outbox knob must refuse, never fall through silently.");
        } catch (ConfigException $configException) {
            self::assertSame(
                "The events.outbox configuration carries the unknown knob 'conection'"
                . ' (known knobs: store, connection, capacity, prefix).',
                $configException->getMessage(),
            );
        }
    }

    public function testANonMapOutboxConfigurationRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => 'the-outbox',
                ],
            ]));
            self::fail('A non-map outbox configuration must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox configuration must be a map, string given.',
                $configException->getMessage(),
            );
        }
    }

    public function testAnAllDigitStringCapacityFoldsToItsInteger(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([
            'events' => [
                'outbox' => [
                    'store' => 'database',
                    'capacity' => '512',
                ],
            ],
        ]));

        self::assertSame(512, $declaration->capacity);
    }

    public function testACapacityOfExactlyOneIsTheSmallestValidBound(): void
    {
        $declaration = EventOutboxDeclaration::fromConfig(new Config([
            'events' => [
                'outbox' => [
                    'capacity' => 1,
                ],
            ],
        ]));

        self::assertSame(1, $declaration->capacity);
    }

    public function testABelowOneCapacityRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'capacity' => 0,
                    ],
                ],
            ]));
            self::fail('A below-one capacity must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.capacity knob must be at least one, got 0'
                . ' -- a capacity of zero would refuse every row the'
                . ' same-transaction write is asked to hold.',
                $configException->getMessage(),
            );
        }
    }

    public function testANonIntegerCapacityRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'capacity' => 2.5,
                    ],
                ],
            ]));
            self::fail('A non-integer capacity must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame(
                'The events.outbox.capacity knob must be an integer or an all-digit string, float given.',
                $configException->getMessage(),
            );
        }
    }

    public function testANonStringConnectionRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'connection' => 7,
                    ],
                ],
            ]));
            self::fail('A non-string connection must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame('events.outbox.connection must be a string.', $configException->getMessage());
        }
    }

    public function testANonStringPrefixRefuses(): void
    {
        try {
            EventOutboxDeclaration::fromConfig(new Config([
                'events' => [
                    'outbox' => [
                        'prefix' => false,
                    ],
                ],
            ]));
            self::fail('A non-string prefix must refuse.');
        } catch (ConfigException $configException) {
            self::assertSame('events.outbox.prefix must be a string.', $configException->getMessage());
        }
    }
}
