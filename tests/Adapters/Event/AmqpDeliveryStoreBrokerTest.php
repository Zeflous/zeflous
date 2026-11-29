<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Event;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Event\AmqpDeliveryAck;
use Zef\Framework\Adapters\Event\AmqpDeliveryAdmission;
use Zef\Framework\Adapters\Event\AmqpDeliveryAttribution;
use Zef\Framework\Adapters\Event\AmqpDeliveryBooks;
use Zef\Framework\Adapters\Event\AmqpDeliveryClaim;
use Zef\Framework\Adapters\Event\AmqpDeliveryConnection;
use Zef\Framework\Adapters\Event\AmqpDeliveryContent;
use Zef\Framework\Adapters\Event\AmqpDeliveryCycle;
use Zef\Framework\Adapters\Event\AmqpDeliveryDeadLane;
use Zef\Framework\Adapters\Event\AmqpDeliveryGet;
use Zef\Framework\Adapters\Event\AmqpDeliveryHolds;
use Zef\Framework\Adapters\Event\AmqpDeliveryJournal;
use Zef\Framework\Adapters\Event\AmqpDeliveryPublish;
use Zef\Framework\Adapters\Event\AmqpDeliveryQuarantine;
use Zef\Framework\Adapters\Event\AmqpDeliveryStore;
use Zef\Framework\Adapters\Event\AmqpDeliveryTransaction;
use Zef\Framework\Adapters\Event\AmqpQueueDeclaration;
use Zef\Framework\Event\DeliveryEntryId;
use Zef\Framework\Event\DeliveryEnvelope;
use Zef\Framework\Event\DeliveryEnvelopeEncoder;
use Zef\Framework\Event\DrainOutcome;
use Zef\Framework\Event\DrainTrace;
use Zef\Framework\Event\DrainTraceEncoder;
use Zef\Framework\Event\EventName;
use Zef\Framework\Event\ListenerIdentity;
use Zef\Test\Support\Adapters\Amqp\AmqpMockServer;

/**
 * Pins the RabbitMQ answer to the persistence port against the
 * real mock broker: the port's whole protocol over a shared broker
 * one connection per store spells -- the admission's whole batch
 * landing as the broker's own transaction, the claim walk's holds
 * (the unacked exclusivity the broker itself answers, invisible to
 * the next walk until the settle releases them), the not-yet-due
 * cycle the walk republishes to the tail, the capacity arithmetic
 * the ready count and the own holds spell together, the requeue
 * that is not an admission -- and the BOOKS the broker's own
 * queues answer: the distinct-entry attribution (the duplicate an
 * at-least-once re-attribution appends is inert to the count), the
 * attribution count's own walk restoring the book it read, the
 * containment a sentinel's landing spells, the journal an
 * operator's own tooling consumes, and the per-entry dead lane the
 * rewrite walk keeps at exactly the latest story. Each test names
 * its own queue prefix -- one broker, one model, every test its
 * own namespace inside it, the same isolation discipline the
 * Redis tier spells.
 *
 * @internal
 */
#[CoversClass(AmqpDeliveryAck::class)]
#[CoversClass(AmqpDeliveryAdmission::class)]
#[CoversClass(AmqpDeliveryAttribution::class)]
#[CoversClass(AmqpDeliveryBooks::class)]
#[CoversClass(AmqpDeliveryClaim::class)]
#[CoversClass(AmqpDeliveryCycle::class)]
#[CoversClass(AmqpDeliveryConnection::class)]
#[CoversClass(AmqpDeliveryContent::class)]
#[CoversClass(AmqpDeliveryDeadLane::class)]
#[CoversClass(AmqpDeliveryGet::class)]
#[CoversClass(AmqpDeliveryHolds::class)]
#[CoversClass(AmqpDeliveryJournal::class)]
#[CoversClass(AmqpDeliveryPublish::class)]
#[CoversClass(AmqpDeliveryQuarantine::class)]
#[CoversClass(AmqpDeliveryStore::class)]
#[CoversClass(AmqpDeliveryTransaction::class)]
#[CoversClass(AmqpQueueDeclaration::class)]
final class AmqpDeliveryStoreBrokerTest extends TestCase
{
    private static AmqpMockServer $amqpMockServer;

    private static int $prefixSequence = 0;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$amqpMockServer = new AmqpMockServer();
        self::$amqpMockServer->start();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$amqpMockServer->stop();
    }

    #[Override]
    protected function setUp(): void
    {
        ++self::$prefixSequence;
    }

    public function testSaveLandsTheBatchOnThePendingQueue(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $another = $this->envelope(120);

        $amqpDeliveryStore->save($envelope, $another);

        self::assertSame(2, $amqpDeliveryStore->pendingCount());
        self::assertSame(
            [
                new DeliveryEnvelopeEncoder()->encode($envelope),
                new DeliveryEnvelopeEncoder()->encode($another),
            ],
            self::$amqpMockServer->state()['queues'][$this->queue('pending')] ?? [],
        );
    }

    public function testTheEmptyBatchLandsNothing(): void
    {
        $amqpDeliveryStore = $this->store();

        $amqpDeliveryStore->save();

        self::assertSame(0, $amqpDeliveryStore->pendingCount());
    }

    public function testTakeDueAnswersTheDueEnvelopesAndHoldsThem(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $another = $this->envelope(110);
        $amqpDeliveryStore->save($envelope, $another);

        $taken = $amqpDeliveryStore->takeDue(110);

        self::assertSame(
            [$envelope->entryId()->spelling(), $another->entryId()->spelling()],
            [$taken[0]->entryId()->spelling(), $taken[1]->entryId()->spelling()],
        );
        self::assertSame(2, $amqpDeliveryStore->pendingCount(), 'the holds count as pending until settled');
        self::assertCount(
            2,
            self::$amqpMockServer->state()['held'][$this->queue('pending')] ?? [],
            'the due entries are held unacked',
        );
        self::assertSame([], self::$amqpMockServer->state()['queues'][$this->queue('pending')] ?? []);
    }

    public function testTheWalkAnswersTheQueuesOwnOrder(): void
    {
        $amqpDeliveryStore = $this->store();
        $later = $this->envelope(200);
        $earlier = $this->envelope(100);
        $amqpDeliveryStore->save($later, $earlier);

        $taken = $amqpDeliveryStore->takeDue(200);

        self::assertSame(
            [$later->entryId()->spelling(), $earlier->entryId()->spelling()],
            [$taken[0]->entryId()->spelling(), $taken[1]->entryId()->spelling()],
            'the queue answers its own admission order -- the recorded divergence',
        );
    }

    public function testANotYetDueEntryIsCycledToTheTail(): void
    {
        $amqpDeliveryStore = $this->store();
        $notYetDue = $this->envelope(500);
        $due = $this->envelope(100);
        $amqpDeliveryStore->save($notYetDue, $due);

        $taken = $amqpDeliveryStore->takeDue(200);

        self::assertSame(
            [$due->entryId()->spelling()],
            array_map(
                static fn (DeliveryEnvelope $deliveryEnvelope): string => $deliveryEnvelope->entryId()->spelling(),
                $taken,
            ),
        );
        self::assertSame(
            [new DeliveryEnvelopeEncoder()->encode($notYetDue)],
            self::$amqpMockServer->state()['queues'][$this->queue('pending')] ?? [],
            'the not-yet-due entry is back on the ready lane, at the tail',
        );
        self::assertSame(2, $amqpDeliveryStore->pendingCount());
    }

    public function testTheHoldsAreInvisibleToTheNextWalk(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);

        $amqpDeliveryStore->takeDue(100);

        $second = $amqpDeliveryStore->takeDue(100);

        self::assertSame(
            [],
            $second,
            'the broker holds the entry against every later get -- the exclusivity the hold spells',
        );
        self::assertSame(1, $amqpDeliveryStore->pendingCount(), 'the hold still counts as pending');
    }

    public function testSettleReleasesTheHolds(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);
        $amqpDeliveryStore->takeDue(100);

        $amqpDeliveryStore->settle($envelope);

        self::assertSame(0, $amqpDeliveryStore->pendingCount());
        self::assertSame([], self::$amqpMockServer->state()['held'][$this->queue('pending')] ?? []);
    }

    public function testSettlingAnEntryTheStoreDoesNotHoldIsTheNoOp(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);
        $amqpDeliveryStore->takeDue(100);

        $amqpDeliveryStore->settle($this->envelope(100));

        self::assertSame(1, $amqpDeliveryStore->pendingCount());
        self::assertCount(
            1,
            self::$amqpMockServer->state()['held'][$this->queue('pending')] ?? [],
            'the held entry is untouched by the foreign settle',
        );
    }

    public function testSettlingASettledEntryIsTheNoOp(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);
        $amqpDeliveryStore->takeDue(100);
        $amqpDeliveryStore->settle($envelope);

        $amqpDeliveryStore->settle($envelope);

        self::assertSame(0, $amqpDeliveryStore->pendingCount());
    }

    public function testTheCapacityRefusalSpellsTheCounts(): void
    {
        $amqpDeliveryStore = $this->store(2);
        $amqpDeliveryStore->save($this->envelope(100), $this->envelope(100));

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail('The over-capacity batch must refuse.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The delivery store is full: capacity 2, occupied 2, demanded 1'
                . ' -- drain before deferring more.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheHoldsCountTowardTheCapacity(): void
    {
        $amqpDeliveryStore = $this->store(2);
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope, $this->envelope(100));
        $amqpDeliveryStore->takeDue(100);

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail("A batch past the held entries' bound must refuse.");
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The delivery store is full: capacity 2, occupied 2, demanded 1'
                . ' -- drain before deferring more.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheEmptyBatchAtAFullStoreIsTheNoOpAdmission(): void
    {
        $amqpDeliveryStore = $this->store(1);
        $amqpDeliveryStore->save($this->envelope(100));

        $amqpDeliveryStore->save();

        self::assertSame(
            1,
            $amqpDeliveryStore->pendingCount(),
            'an empty batch demands nothing -- the arithmetic admits it, the commit it would ride never runs',
        );
    }

    public function testRequeueIsNotAnAdmission(): void
    {
        $amqpDeliveryStore = $this->store(1);
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);
        $amqpDeliveryStore->takeDue(100);

        $retry = $this->envelope(200);

        $amqpDeliveryStore->requeue($retry);

        self::assertSame(
            [new DeliveryEnvelopeEncoder()->encode($retry)],
            self::$amqpMockServer->state()['queues'][$this->queue('pending')] ?? [],
            'the retry lands past the capacity -- the work it continues is work the store answered for',
        );
    }

    public function testTheRetryEntryIsTheNextWalksOwnAnswer(): void
    {
        $amqpDeliveryStore = $this->store(4);
        $envelope = $this->envelope(100);
        $amqpDeliveryStore->save($envelope);
        $amqpDeliveryStore->takeDue(100);

        $retry = $this->envelope(200);
        $amqpDeliveryStore->requeue($retry);

        $taken = $amqpDeliveryStore->takeDue(200);

        self::assertSame(
            [$retry->entryId()->spelling()],
            array_map(
                static fn (DeliveryEnvelope $deliveryEnvelope): string => $deliveryEnvelope->entryId()->spelling(),
                $taken,
            ),
        );
    }

    public function testALargeBodyIsSegmentedAndReassembledWhole(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100, str_repeat('x', 260_000));
        $amqpDeliveryStore->save($envelope);

        $taken = $amqpDeliveryStore->takeDue(100);

        self::assertSame($envelope->values()['payload'], $taken[0]->values()['payload']);
        self::assertCount(
            1,
            self::$amqpMockServer->state()['held'][$this->queue('pending')] ?? [],
            'the segmented entry is held, whole',
        );
    }

    public function testDeadLetterWritesTheStoryOnTheEntriesOwnLane(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);

        $amqpDeliveryStore->deadLetter($envelope, 'RuntimeException', 'the listener refused', 900);

        self::assertSame(
            [
                new DeliveryEnvelopeEncoder()->encodeDeadLetter(
                    $envelope,
                    'RuntimeException',
                    'the listener refused',
                    900,
                ),
            ],
            self::$amqpMockServer->state()['queues'][$this->queue('dead:' . $envelope->entryId()->spelling())] ?? [],
        );
    }

    public function testDeadLetterRewritesTheStoryNeverDoublesIt(): void
    {
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);

        $amqpDeliveryStore->deadLetter($envelope, 'RuntimeException', 'the first story', 900);
        $amqpDeliveryStore->deadLetter($envelope, 'LogicException', 'the second story', 950);

        self::assertSame(
            [new DeliveryEnvelopeEncoder()->encodeDeadLetter($envelope, 'LogicException', 'the second story', 950)],
            self::$amqpMockServer->state()['queues'][$this->queue('dead:' . $envelope->entryId()->spelling())] ?? [],
            'the rewrite walk keeps the lane at exactly the latest story',
        );
    }

    public function testTheAttributionCountIsDistinctPerEntry(): void
    {
        $amqpDeliveryStore = $this->store();
        $listenerIdentity = new ListenerIdentity('App.Listener');
        $entry = DeliveryEntryId::mint();
        $amqpDeliveryStore->recordAttributedDeath($entry, $listenerIdentity, 900);
        $amqpDeliveryStore->recordAttributedDeath($entry, $listenerIdentity, 910);
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $listenerIdentity, 920);

        self::assertSame(2, $amqpDeliveryStore->deadLettersAttributedTo($listenerIdentity));
        self::assertCount(
            3,
            self::$amqpMockServer->state()['queues'][$this->lane('attributed', $listenerIdentity)] ?? [],
            'the at-least-once duplicate is inert to the count, but real on the book',
        );
    }

    public function testTheAttributionCountWalkRestoresTheBookItRead(): void
    {
        $amqpDeliveryStore = $this->store();
        $listenerIdentity = new ListenerIdentity('App.Listener');
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $listenerIdentity, 900);
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $listenerIdentity, 910);

        $attributedQueue = $this->queue('attributed:' . $listenerIdentity->spelling());
        $book = self::$amqpMockServer->state()['queues'][$attributedQueue] ?? [];

        self::assertSame(2, $amqpDeliveryStore->deadLettersAttributedTo($listenerIdentity));
        self::assertSame(
            $book,
            self::$amqpMockServer->state()['queues'][$this->queue('attributed:' . $listenerIdentity->spelling())] ?? [],
            'the count walk restores every member it read -- the book survives its own reading',
        );

        self::assertSame(2, $amqpDeliveryStore->deadLettersAttributedTo($listenerIdentity));
    }

    public function testTheAttributionCountsStayPerIdentity(): void
    {
        $amqpDeliveryStore = $this->store();
        $one = new ListenerIdentity('App.One');
        $two = new ListenerIdentity('App.Two');
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $one, 900);
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $one, 910);
        $amqpDeliveryStore->recordAttributedDeath(DeliveryEntryId::mint(), $two, 920);

        self::assertSame(2, $amqpDeliveryStore->deadLettersAttributedTo($one));
        self::assertSame(1, $amqpDeliveryStore->deadLettersAttributedTo($two));
    }

    public function testTheContainmentIsTheQueuesOwnHolding(): void
    {
        $amqpDeliveryStore = $this->store();
        $listenerIdentity = new ListenerIdentity('App.Listener');

        $amqpDeliveryStore->quarantineListener($listenerIdentity, 900);

        self::assertTrue($amqpDeliveryStore->isListenerQuarantined($listenerIdentity));
        self::assertSame(
            ['900'],
            self::$amqpMockServer->state()['queues'][$this->lane('quarantined', $listenerIdentity)] ?? [],
        );
    }

    public function testTheContainmentIsIdempotentInEffect(): void
    {
        $amqpDeliveryStore = $this->store();
        $listenerIdentity = new ListenerIdentity('App.Listener');

        $amqpDeliveryStore->quarantineListener($listenerIdentity, 900);
        $amqpDeliveryStore->quarantineListener($listenerIdentity, 950);

        self::assertTrue($amqpDeliveryStore->isListenerQuarantined($listenerIdentity));
        self::assertCount(
            2,
            self::$amqpMockServer->state()['queues'][$this->lane('quarantined', $listenerIdentity)] ?? [],
            'the duplicate sentinel is inert to the membership the count reads',
        );
    }

    public function testTheNeverQuarantinedIdentityIsNotQuarantined(): void
    {
        $amqpDeliveryStore = $this->store();

        self::assertFalse($amqpDeliveryStore->isListenerQuarantined(new ListenerIdentity('App.Fresh')));
    }

    public function testTheJournalAppendsTheTrace(): void
    {
        $amqpDeliveryStore = $this->store();
        $drainTrace = DrainTrace::fromOutcome(
            900,
            new DrainOutcome(3, 1, 1, 1, 4),
        );

        $amqpDeliveryStore->recordDrainOutcome($drainTrace);

        self::assertSame(
            [new DrainTraceEncoder()->encode($drainTrace)],
            self::$amqpMockServer->state()['queues'][$this->queue('drains')] ?? [],
        );
    }

    public function testThePrefixGrammarRefusesAtTheConstruction(): void
    {
        try {
            $this->store(8, 'not a prefix');
            self::fail('A prefix outside the grammar must refuse at the construction.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "An AMQP delivery store's queue prefix must be one to one hundred"
                . ' twenty-eight printable ASCII characters without spaces, got'
                . " 'not a prefix'.",
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAZeroCapacityRefusesAtTheConstruction(): void
    {
        try {
            $this->store(0);
            self::fail('A capacity below one must refuse at the construction.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "A delivery store's capacity must be at least one, got 0.",
                $invalidArgumentException->getMessage(),
            );
        }
    }

    private function store(int $capacity = 8, ?string $prefix = null): AmqpDeliveryStore
    {
        return new AmqpDeliveryStore(
            new AmqpAddress(self::$amqpMockServer->host(), self::$amqpMockServer->port(), 2.0),
            'guest',
            'guest',
            '/',
            $capacity,
            $prefix ?? $this->prefix(),
        );
    }

    private function prefix(): string
    {
        return 'test' . self::$prefixSequence . '_';
    }

    private function queue(string $lane): string
    {
        return $this->prefix() . ':' . $lane;
    }

    private function lane(string $lane, ListenerIdentity $listenerIdentity): string
    {
        return $this->queue($lane . ':' . $listenerIdentity->spelling());
    }

    private function envelope(int $readyAt, string $payload = 'value'): DeliveryEnvelope
    {
        return new DeliveryEnvelope(
            DeliveryEntryId::mint(),
            new EventName('order.paid'),
            ['payload' => $payload],
            new ListenerIdentity('App.Listener'),
            1,
            $readyAt,
        );
    }
}
