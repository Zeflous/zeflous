<?php

declare(strict_types=1);

namespace Zef\Test\Adapters\Event;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Zef\Framework\Adapters\Amqp\AmqpAddress;
use Zef\Framework\Adapters\Amqp\AmqpFrame;
use Zef\Framework\Adapters\Amqp\AmqpUnpack;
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
use Zef\Framework\Event\EventName;
use Zef\Framework\Event\ListenerIdentity;
use Zef\Test\Support\Adapters\Amqp\AmqpSocketDoubleState;

/**
 * Pins the RabbitMQ answer's refusal arms and command streams over
 * the socket boundary's function doubles: the construction's whole
 * conversation pinned in its exact bytes (the protocol header, the
 * PLAIN credentials, the negotiated tune-ok, the virtual host, the
 * two channel openings, the transactional arm), the admission's
 * capacity refusal with the counts spelled, the broker's own
 * channel close translated into the port's refusal family mid-verb,
 * the unexpected method both-spelled, the refused write and the
 * ended stream, the claim walk's get-ok answered and get-empty, the
 * corrupt record refused by the tag it held at, the content
 * carriage's wrong-arrival and overshoot refusals, the empty body
 * refused at the publish's own boundary, the settle's ack spelled
 * once and never twice, and the books' record frames -- every arm
 * the broker can answer, spelled in bytes the assertion reads.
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
final class AmqpDeliveryStoreTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        AmqpSocketDoubleState::reset();
        AmqpSocketDoubleState::$connectAnswer = fopen('php://memory', 'r+b');
        AmqpSocketDoubleState::$readChunks = [];
    }

    #[Override]
    protected function tearDown(): void
    {
        AmqpSocketDoubleState::reset();
    }

    public function testTheConstructionSpellsItsWholeConversationInExactBytes(): void
    {
        $this->readsConstructionAnswers();

        $this->store();

        self::assertSame(
            [
                "AMQP\x00\x00\x09\x01",
                $this->frame(0, "\x00\x0a\x00\x0b" . $this->startOkBody()),
                $this->frame(0, "\x00\x0a\x00\x1f\x00\x40\x00\x02\x00\x00\x00\x00"),
                $this->frame(0, "\x00\x0a\x00\x28\x01/\x00\x00"),
                $this->frame(1, "\x00\x14\x00\x0a\x00"),
                $this->frame(2, "\x00\x14\x00\x0a\x00"),
                $this->frame(1, "\x00\x5a\x00\x0a\x00"),
            ],
            AmqpSocketDoubleState::$writtenChunks,
        );
    }

    public function testARefusedEngineConnectionNamesTheAddress(): void
    {
        AmqpSocketDoubleState::$connectAnswer = false;

        try {
            $this->store();
            self::fail('The refused engine connection was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                "The AMQP broker at 'amqp.internal:5672' refused the connection:"
                . ' Connection refused (111).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAZeroCapacityRefusesAtTheConstruction(): void
    {
        $this->readsConstructionAnswers();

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

    public function testSaveSpellsTheDeclareThePublishesAndTheCommit(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:pending', 0), $this->commitOk());
        $amqpDeliveryStore = $this->store();
        $envelope = $this->envelope(100);
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->save($envelope, $this->envelope(120));

        $frames = $this->writtenFrames();
        self::assertSame('queue.declare', $frames[0]->method()->spelling());
        self::assertSame(2, $frames[0]->channel());
        $record = new DeliveryEnvelopeEncoder()->encode($envelope);
        self::assertSame('basic.publish', $frames[1]->method()->spelling());
        self::assertSame(1, $frames[1]->channel());
        self::assertSame(AmqpFrame::TYPE_CONTENT_HEADER, $frames[2]->type());
        self::assertSame($record, $frames[3]->payload());
        self::assertSame('basic.publish', $frames[4]->method()->spelling());
        self::assertSame('tx.commit', $frames[7]->method()->spelling());
    }

    public function testTheCapacityRefusalSpellsTheCounts(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:pending', 2));
        $amqpDeliveryStore = $this->store(3);
        AmqpSocketDoubleState::$writtenChunks = [];

        try {
            $amqpDeliveryStore->save($this->envelope(100), $this->envelope(100));
            self::fail('The over-capacity batch must refuse.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The delivery store is full: capacity 3, occupied 2, demanded 2'
                . ' -- drain before deferring more.',
                $invalidArgumentException->getMessage(),
            );
        }

        self::assertCount(1, $this->writtenFrames(), 'the declare alone was spelled -- nothing lands');
    }

    public function testTheBrokersChannelCloseIsTranslatedMidVerb(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->frame(2, "\x00\x14\x00\x28\x00\xc8\x11the queue is gone\x00\x32\x00\x0a"));
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail('The broker channel close was not translated.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker closed channel 2 while the queue'
                . " 'zef_:pending' was ensured: 200 the queue is gone (the"
                . ' broker named class 50 method 10).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnUnexpectedMethodIsRefusedWithBothSpelled(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->frame(2, "\x00\x3c\x00\x48\x00"));
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail('The unexpected method was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered basic.get-empty while the queue'
                . " 'zef_:pending' was ensured.",
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testARefusedWriteRefusesMidVerb(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:pending', 0));
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writeAnswer = false;

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail('The refused write was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection cannot write a frame.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testAnEndedStreamRefusesMidVerb(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:pending', 0), '');
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->save($this->envelope(100));
            self::fail('The ended stream was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP connection ended before the frame was complete.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testRequeueSpellsThePublishAndTheCommit(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->commitOk());
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->requeue($this->envelope(150));

        $frames = $this->writtenFrames();
        self::assertSame('basic.publish', $frames[0]->method()->spelling());
        self::assertSame(1, $frames[0]->channel());
        self::assertSame('tx.commit', $frames[3]->method()->spelling());
    }

    public function testTakeDueAnswersTheHeldEnvelopeAndSettleAcksOnce(): void
    {
        $envelope = $this->envelope(100);
        $record = new DeliveryEnvelopeEncoder()->encode($envelope);
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->getOk('zef_:pending', 7, $record),
        );
        $amqpDeliveryStore = $this->store();
        $amqpDeliveryStore->takeDue(100);

        AmqpSocketDoubleState::$writtenChunks = [];
        $amqpDeliveryStore->settle($envelope);
        $frames = $this->writtenFrames();
        self::assertCount(1, $frames);
        self::assertSame('basic.ack', $frames[0]->method()->spelling());
        self::assertSame(2, $frames[0]->channel());

        AmqpSocketDoubleState::$writtenChunks = [];
        $amqpDeliveryStore->settle($envelope);
        self::assertSame([], $this->writtenFrames(), 'the settled entry is the no-op the second settle answers');
    }

    public function testTheWalkEndsAtTheQueuesOwnMidWalkEmpty(): void
    {
        $first = $this->envelope(100);
        $second = $this->envelope(100);
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 3),
            $this->getOk('zef_:pending', 1, new DeliveryEnvelopeEncoder()->encode($first)),
            $this->getEmpty(),
            $this->getOk('zef_:pending', 2, new DeliveryEnvelopeEncoder()->encode($second)),
        );
        $amqpDeliveryStore = $this->store();

        $taken = $amqpDeliveryStore->takeDue(100);

        self::assertSame(
            [$first->entryId()->spelling()],
            array_map(
                static fn (DeliveryEnvelope $deliveryEnvelope): string => $deliveryEnvelope->entryId()->spelling(),
                $taken,
            ),
            'the queue end the broker answered mid-walk ends the walk -- the bound is only the ceiling',
        );
    }

    public function testTakeDueAnswersNothingForAnEmptyQueue(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->getEmpty(),
        );
        $amqpDeliveryStore = $this->store();

        self::assertSame([], $amqpDeliveryStore->takeDue(100));
    }

    public function testTheCorruptRecordIsRefusedByTheTagItHeldAt(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->getOk('zef_:pending', 3, 'not a record at all'),
        );
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->takeDue(100);
            self::fail('The corrupt record was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The delivery record the broker held at delivery tag 3 is'
                . ' refused: The durable delivery record is not valid JSON:'
                . ' Syntax error.',
                $invalidArgumentException->getMessage(),
            );
            self::assertSame(
                0,
                $invalidArgumentException->getCode(),
                'the wrapped refusal carries the zero code whole',
            );
            self::assertInstanceOf(
                InvalidArgumentException::class,
                $invalidArgumentException->getPrevious(),
                'the original decoder refusal rides chained beneath the wrap',
            );
        }
    }

    public function testTheMethodFrameWhereTheContentHeaderWasAwaitedRefuses(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->getOkFrame('zef_:pending', 1),
            $this->frame(2, "\x00\x14\x00\x0b"),
        );
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->takeDue(100);
            self::fail('The method frame where the content header was awaited was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker answered a frame of type 1 where the content'
                . ' header was awaited (the held delivery was awaited).',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheBodyThatReassemblesPastTheAnnouncedSizeRefuses(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->frame(
                2,
                "\x00\x3c\x00\x47" . pack('J', 1) . "\x00"
                . "\x00" . pack('C', mb_strlen('zef_:pending')) . 'zef_:pending'
                . "\x00\x00\x00\x00",
            )
            . $this->contentHeaderFrame(2, 6)
            . $this->contentBodyFrame(2, 'record-with-more-bytes-than-announced'),
        );
        $amqpDeliveryStore = $this->store();

        try {
            $amqpDeliveryStore->takeDue(100);
            self::fail('The overshooting body was not refused.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'The AMQP broker carried a content body of 37 bytes where the'
                . ' content header announced 6 -- the carriage is refused'
                . ' whole, never trimmed to fit.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheEmptyBodyIsRefusedAtThePublishBoundary(): void
    {
        $this->readsConstructionAnswers();
        $amqpDeliveryConnection = new AmqpDeliveryConnection(
            new AmqpAddress('amqp.internal', 5672, 1.0),
            'user',
            'pass',
            '/',
        );

        try {
            new AmqpDeliveryPublish($amqpDeliveryConnection)->carry(2, 'zef_:pending', '');
            self::fail('The empty body was not refused at the publish boundary.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame(
                'A published delivery record must carry bytes -- the empty'
                . ' body is refused, because every record the store publishes'
                . ' is a record a reader must be able to tell from a torn'
                . ' write.',
                $invalidArgumentException->getMessage(),
            );
        }
    }

    public function testTheNotYetDueCycleSpellsTheRepublishAndTheAck(): void
    {
        $record = new DeliveryEnvelopeEncoder()->encode($this->envelope(500));
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:pending', 1),
            $this->getOk('zef_:pending', 9, $record),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->takeDue(100);

        $frames = $this->writtenFrames();
        self::assertSame('basic.publish', $frames[2]->method()->spelling());
        self::assertSame(2, $frames[2]->channel(), 'the cycle republishes on the immediate claim channel');
        self::assertSame($record, $frames[4]->payload());
        self::assertSame('basic.ack', $frames[5]->method()->spelling());
        self::assertSame(2, $frames[5]->channel());
    }

    public function testTheAttributionWalkEndsAtTheQueuesOwnMidWalkEmpty(): void
    {
        $entry = DeliveryEntryId::mint()->spelling();
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:attributed:App.Listener', 3),
            $this->getOk('zef_:attributed:App.Listener', 1, $entry),
            $this->getEmpty(),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();

        $count = $amqpDeliveryStore->deadLettersAttributedTo(new ListenerIdentity('App.Listener'));

        self::assertSame(
            1,
            $count,
            'the queue end the broker answered mid-walk ends the walk -- the bound is only the ceiling',
        );
    }

    public function testTheAttributionCountIsDistinctAndRestores(): void
    {
        $entry = DeliveryEntryId::mint()->spelling();
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:attributed:App.Listener', 2),
            $this->getOk('zef_:attributed:App.Listener', 1, $entry),
            $this->getOk('zef_:attributed:App.Listener', 2, $entry),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $count = $amqpDeliveryStore->deadLettersAttributedTo(new ListenerIdentity('App.Listener'));

        self::assertSame(1, $count, 'the at-least-once duplicate is inert to the distinct count');
        $frames = $this->writtenFrames();
        self::assertSame('basic.publish', $frames[3]->method()->spelling());
        self::assertSame(1, $frames[3]->channel(), 'the restore republishes over the transactional channel');
        self::assertSame('tx.commit', $frames[9]->method()->spelling());
        self::assertSame('basic.ack', $frames[10]->method()->spelling());
        self::assertSame('basic.ack', $frames[11]->method()->spelling());
    }

    public function testTheAttributionRecordSpellsTheEnsureAndThePublish(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:attributed:App.Listener', 0),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->recordAttributedDeath(
            DeliveryEntryId::mint(),
            new ListenerIdentity('App.Listener'),
            900,
        );

        $frames = $this->writtenFrames();
        self::assertSame('queue.declare', $frames[0]->method()->spelling());
        self::assertSame('basic.publish', $frames[1]->method()->spelling());
        self::assertSame('tx.commit', $frames[4]->method()->spelling());
    }

    public function testTheQuarantineMembershipReadsTheQueuesOwnCount(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:quarantined:App.Listener', 1));
        $amqpDeliveryStore = $this->store();

        self::assertTrue($amqpDeliveryStore->isListenerQuarantined(new ListenerIdentity('App.Listener')));
    }

    public function testTheNeverQuarantinedReadsZero(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:quarantined:App.Fresh', 0));
        $amqpDeliveryStore = $this->store();

        self::assertFalse($amqpDeliveryStore->isListenerQuarantined(new ListenerIdentity('App.Fresh')));
    }

    public function testTheQuarantineActSpellsTheSentinel(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:quarantined:App.Listener', 0),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->quarantineListener(new ListenerIdentity('App.Listener'), 900);

        $frames = $this->writtenFrames();
        self::assertSame('queue.declare', $frames[0]->method()->spelling());
        self::assertSame('900', $frames[3]->payload(), 'the sentinel carries the containment moment');
        self::assertSame('tx.commit', $frames[4]->method()->spelling());
    }

    public function testTheJournalSpellsTheTrace(): void
    {
        $this->readsConstructionAnswers();
        $this->reads(
            $this->declareOk('zef_:drains', 0),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->recordDrainOutcome(
            DrainTrace::fromOutcome(
                900,
                new DrainOutcome(3, 1, 1, 1, 4),
            ),
        );

        $frames = $this->writtenFrames();
        self::assertSame('queue.declare', $frames[0]->method()->spelling());
        self::assertSame(
            '{"drained_at":900,"delivered":3,"retried":1,"dead_lettered":1,"quarantined":1,"pending":4}',
            $frames[3]->payload(),
        );
    }

    public function testTheDeadLetterSpellsTheRewriteWalk(): void
    {
        $this->readsConstructionAnswers();
        $envelope = $this->envelope(100);
        $this->reads(
            $this->declareOk('zef_:dead:' . $envelope->entryId()->spelling(), 0),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->deadLetter($envelope, 'RuntimeException', 'the story', 900);

        $frames = $this->writtenFrames();
        self::assertSame('queue.declare', $frames[0]->method()->spelling());
        self::assertSame('basic.publish', $frames[1]->method()->spelling());
        self::assertSame('tx.commit', $frames[4]->method()->spelling());
    }

    public function testTheDeadLaneWalkEndsAtTheQueuesOwnEnd(): void
    {
        $this->readsConstructionAnswers();
        $envelope = $this->envelope(100);
        $oldStory = new DeliveryEnvelopeEncoder()->encodeDeadLetter(
            $envelope,
            'RuntimeException',
            'the old story',
            850,
        );
        $this->reads(
            $this->declareOk('zef_:dead:' . $envelope->entryId()->spelling(), 2),
            $this->getOk('zef_:dead:' . $envelope->entryId()->spelling(), 4, $oldStory),
            $this->getEmpty(),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->deadLetter($envelope, 'RuntimeException', 'the new story', 900);

        $frames = $this->writtenFrames();
        self::assertCount(
            8,
            $frames,
            'declare, the two gets the bound spelled, the story carriage, the commit, the ack',
        );
        self::assertSame('basic.ack', $frames[7]->method()->spelling(), 'the walk finished the held original it read');
    }

    /**
     * The dead-lane walk's own divergence window: the declare's count
     * is the queue's answer at declare time, and a held message is
     * invisible to a later get (KDD-AS8's cross-drainer posture) -- so
     * the get can answer empty BEFORE the bound is exhausted, and the
     * walk must END there, never spin the bound out asking a queue that
     * already answered empty. The frame count is the walk's own
     * observable this pin holds: one get, then the carriage and the
     * commit -- a walk that held nothing acks nothing. A walk that
     * ignored the empty and asked again would read the commit's own
     * channel-1 answer while channel 2 was awaited -- the wire family's
     * own refusal, the second observable the pin rides.
     */
    public function testTheDeadLaneWalkEndsAtTheFirstEmptyBeforeTheBound(): void
    {
        $this->readsConstructionAnswers();
        $envelope = $this->envelope(100);
        $this->reads(
            $this->declareOk('zef_:dead:' . $envelope->entryId()->spelling(), 3),
            $this->getEmpty(),
            $this->commitOk(),
        );
        $amqpDeliveryStore = $this->store();
        AmqpSocketDoubleState::$writtenChunks = [];

        $amqpDeliveryStore->deadLetter($envelope, 'RuntimeException', 'the story', 900);

        $frames = $this->writtenFrames();
        self::assertCount(
            6,
            $frames,
            'declare, the ONE get the empty answered, the story carriage, the commit'
            . ' -- no ack for a walk that held nothing',
        );
        self::assertSame('basic.get', $frames[1]->method()->spelling(), 'the walk asked the queue once');
        self::assertSame('tx.commit', $frames[5]->method()->spelling(), 'the carriage landed inside the transaction');
    }

    public function testPendingCountSpellsTheDeclare(): void
    {
        $this->readsConstructionAnswers();
        $this->reads($this->declareOk('zef_:pending', 5));
        $amqpDeliveryStore = $this->store();

        self::assertSame(5, $amqpDeliveryStore->pendingCount());
    }

    private function store(int $capacity = 8): AmqpDeliveryStore
    {
        return new AmqpDeliveryStore(
            new AmqpAddress('amqp.internal', 5672, 1.0),
            'user',
            'pass',
            '/',
            $capacity,
            'zef_',
        );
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

    /**
     * The construction's whole answer stream: the handshake's three
     * answers and the two channel openings and the transactional
     * arm's own answer.
     */
    private function readsConstructionAnswers(): void
    {
        $this->reads(
            $this->frame(0, "\x00\x0a\x00\x0a"),
            $this->frame(0, "\x00\x0a\x00\x1e\x00\x00\x00\x00\x00\x00\x00\x00"),
            $this->frame(0, "\x00\x0a\x00\x29"),
            $this->frame(1, "\x00\x14\x00\x0b"),
            $this->frame(2, "\x00\x14\x00\x0b"),
            $this->frame(1, "\x00\x5a\x00\x0b"),
        );
    }

    /**
     * The start-ok's own body, the PLAIN credentials and the client
     * properties the family spells.
     */
    private function startOkBody(): string
    {
        return "\x00\x00\x00\x3f"
            . "\x07productS\x00\x00\x00\x21ZEF Framework AMQP delivery store"
            . "\x08platformS\x00\x00\x00\x03PHP"
            . "\x05PLAIN"
            . "\x00\x00\x00\x0a\x00user\x00pass"
            . "\x05en_US";
    }

    /**
     * The queue.declare-ok the scripted broker answers an ensured
     * queue with.
     */
    private function declareOk(string $queue, int $messageCount): string
    {
        return $this->frame(
            2,
            "\x00\x32\x00\x0b" . pack('C', mb_strlen($queue)) . $queue
            . pack('N', $messageCount) . "\x00\x00\x00\x00",
        );
    }

    /**
     * The basic.get-ok the scripted broker answers a held delivery
     * with, followed by the content carriage that carries the body.
     */
    private function getOk(string $queue, int $deliveryTag, string $body): string
    {
        return $this->getOkFrame($queue, $deliveryTag)
            . $this->contentHeaderFrame(2, mb_strlen($body))
            . $this->contentBodyFrame(2, $body);
    }

    /**
     * The basic.get-ok frame alone -- the held delivery's identity,
     * the content frames deliberately not carried.
     */
    private function getOkFrame(string $queue, int $deliveryTag): string
    {
        return $this->frame(
            2,
            "\x00\x3c\x00\x47" . pack('J', $deliveryTag) . "\x00"
            . "\x00" . pack('C', mb_strlen($queue)) . $queue
            . "\x00\x00\x00\x00",
        );
    }

    /**
     * The basic.get-empty the scripted broker answers an exhausted
     * queue with.
     */
    private function getEmpty(): string
    {
        return $this->frame(2, "\x00\x3c\x00\x48\x00");
    }

    /**
     * The tx.commit-ok the transactional lane's commits answer with.
     */
    private function commitOk(): string
    {
        return $this->frame(1, "\x00\x5a\x00\x15");
    }

    /**
     * Arms the scripted read chunks -- the answers the broker will
     * carry, one chunk per test's own spelling.
     */
    private function reads(string ...$chunks): void
    {
        foreach ($chunks as $chunk) {
            AmqpSocketDoubleState::$readChunks[] = $chunk;
        }
    }

    /**
     * One whole method frame's bytes, the scripted broker's own
     * spelling.
     */
    private function frame(int $channel, string $payload): string
    {
        return $this->typedFrame(1, $channel, $payload);
    }

    /**
     * One whole content header frame's bytes.
     */
    private function contentHeaderFrame(int $channel, int $bodySize): string
    {
        $properties = pack('n', 0x1000) . "\x02";

        return $this->typedFrame(
            2,
            $channel,
            pack('n', 60) . pack('n', 0) . pack('J', $bodySize) . $properties,
        );
    }

    /**
     * One whole content body frame's bytes.
     */
    private function contentBodyFrame(int $channel, string $body): string
    {
        return $this->typedFrame(3, $channel, $body);
    }

    /**
     * One whole frame's bytes over its own type.
     */
    private function typedFrame(int $type, int $channel, string $payload): string
    {
        return pack('C', $type) . pack('n', $channel) . pack('N', mb_strlen($payload)) . $payload . "\xce";
    }

    /**
     * The frames the store wrote, decoded -- every chunk the doubles
     * recorded is exactly one whole frame's bytes.
     *
     * @return list<AmqpFrame> the written frames, in write order
     */
    private function writtenFrames(): array
    {
        $frames = [];

        foreach (AmqpSocketDoubleState::$writtenChunks as $chunk) {
            $frames[] = new AmqpFrame(
                \ord($chunk[0]),
                AmqpUnpack::integer('n', mb_substr($chunk, 1, 2, '8bit')),
                mb_substr(
                    $chunk,
                    7,
                    AmqpUnpack::integer('N', mb_substr($chunk, 3, 4, '8bit')),
                    '8bit',
                ),
            );
        }

        return $frames;
    }
}
