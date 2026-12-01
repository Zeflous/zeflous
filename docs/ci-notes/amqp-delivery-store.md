# AMQP Delivery Store — The RabbitMQ Answer's Second Half

KDD-AS1..AS14 for `src/Zef/Framework/Adapters/Event/` and the
events family's wiring -- the Adapters lane's eighth slice over
the Event arm, the RabbitMQ answer's own second half (the wire
family's own ledger, KDD-AW8's named follow-up: "the
`DeferredDeliveryStore` verbs over this wire -- the queue
declare, the publish over the content carriage, the get-hold-ack
claim walk, the tx select/commit all-or-nothing admission"),
KDD-DU12's third named follow-up closed ("the cross-process bus
adapters -- Redis/RabbitMQ/Kafka over the same
`DeferredDeliveryStore` port", the RabbitMQ arm) and DR8's
promise answered. `feat/amqp-delivery-store`.

**Verified locally before the PR:** `ci:static` lane-equivalents
EXIT-0 (stan 0 errors, psalm 0 errors over the baseline NET
SHRUNKEN by fifty-nine lines -- the wire family's awaiting-caller
entries retiring as their consumers arrived, fixer 0, rector
settled, deptrac 1217 allowed / 0 errors, phpcpd no clones, phpmd
no mess, zero-deps, smoke 20000 iterations at 2760 bytes,
concurrency 23 workflows; the full suite 8434 tests / 20475
assertions) · archaeology 0 error-level findings (every fold
under the 20 difficulty ceiling, the deepest at 19.40 -- the
widened declaration -- then the store facade at 19.04 and the
attribution book at 18.95) · the scoped mutation verification
deliberately a SUPERSET of the CI set (the AW8 doctrine replayed:
a synthetic every-line coverage mapping every line of the
twenty-five scoped source files to every one of the 103 battery
tests, run against the ROOT mutation book): 343 mutants, 343
killed, 0 escaped, 0 timeouts, 0 not-covered -- MSI 100/100 ·
the three new MBString book entries verified under their manually
applied mutations (the whole store battery green under
`mb_strlen`/`mb_substr` rewritten to `strlen`/`substr`, 51 tests,
the 260-kilobyte segmentation pin included).

## The map

| Unit | Question it owns |
|---|---|
| `AmqpDeliveryQueues` | the queue vocabulary one prefix hangs: pending, the per-identity attribution and quarantine lanes, the per-entry dead lane, the journal |
| `AmqpDeliveryConnection` | the conversation: socket, handshake, the TWO channels, the transactional arm -- writeMethod/awaitMethod over both |
| `AmqpQueueDeclaration` | one queue ensured idempotently, the counts the declare answers |
| `AmqpDeliveryPublish` | one record carried onto a queue, whole: the method frame, the persistent content header, the segmented body frames |
| `AmqpDeliveryTransaction` | one record, or a whole batch, landed as ONE unit over the transactional channel -- the commit the broker answers all-or-nothing |
| `AmqpDeliveryAdmission` | the capacity judgment (ready count + own holds, the counts spelled) and the batch's one-unit landing; the requeue that is not an admission |
| `AmqpDeliveryGet` | one basic.get answered: the get-ok's held identity and the content frames, or the get-empty |
| `AmqpDeliveryContent` | the content carriage's reading half: the header's announced size, the body frames reassembled, the wrong arrival and the overshoot refused |
| `AmqpDeliveryCycle` | the claim walk's per-delivery judgment: the record decoded naming the tag, the due judgment, the not-yet-due cycle |
| `AmqpDeliveryClaim` | the bounded walk: the due entries THIS drainer holds, the holds recorded |
| `AmqpDeliveryHolds` | the held-delivery book: the entries' own identities to the tags the gets minted, the settle's session state |
| `AmqpDeliveryAck` | one held tag finished -- the settle's whole verb, the ack the broker answers with no reply |
| `AmqpDeliveryAttribution` | the attribution book: one record per attributed entry, the distinct-entry count, the walk that restores the book it read |
| `AmqpDeliveryQuarantine` | the containment: the sentinel whose landing IS the membership, the count the ensure answers |
| `AmqpDeliveryJournal` | the drain journal: one record per completed pass, appended in completion order |
| `AmqpDeliveryDeadLane` | the per-entry dead lane: the rewrite walk keeping the lane at exactly the latest story |
| `AmqpDeliveryBooks` | the books' composition fold: the four book folds composed once, answered as one unit |
| `AmqpDeliveryStore` | the facade over the port's eleven verbs |

Plus the wiring: the `amqp` word joining `EventDeliveryStores`,
the six new knobs (`host`, `port`, `timeout`, `username`,
`password`, `virtual_host`) joining the family's census behind
their own seams (`EventDeliveryPort` the all-digit fold,
`EventDeliveryTimeout` the decimal fold, `EventDeliverySpellings`
the shared string reading the seven plain-word knobs ride), the
`fromKnobs` single-construction site the silent posture and the
declared map both ride, and `EventStorageWiring`'s amqp arm
composing the store over the broker address the declaration
spells.

## The doctrine the answer carries

- **AS1 -- the refusal family is the port's own, carried whole.**
  Every refusal the answer spells is `InvalidArgumentException`
  -- the AW1 doctrine verbatim: the engine's refused connection,
  the broker's close translation, the wrong arrival, the
  overshoot, the corrupt record, the capacity arithmetic, the
  grammar refusals. The port's caller never meets a second family
  to catch.
- **AS2 -- two channels, one lifetime; no claim-timeout knob.**
  The transactional channel is armed once at the opening
  (tx.select) and every publish on it buffers until a commit
  answers; the claim channel carries the declares, the gets, the
  acks and the immediate republishes in the open, never buffered
  -- an ack the broker held back would strand a settled entry's
  hold past the verb that settled it. One connection, one
  lifetime (AW2 carried): the reconnect policy belongs to the
  deployment's glue, and the broker's own session boundary -- the
  requeue of every held delivery the wire's end spells -- IS the
  visibility timeout: the `claim_timeout` knob the database word
  reads deliberately has no amqp reader, because no knob spells
  what the broker owns. The drainer token the Redis answer mints
  is deliberately absent for the same reason: the broker's own
  session IS the claim's identity.
- **AS3 -- the admission's all-or-nothing is the broker's own.**
  The whole batch publishes onto the transactional channel and
  ONE commit lands it: the broker's own atomicity, the optimistic
  compensation the Redis answer spelled retired -- the honest
  improvement the answer's engine owns natively. The capacity
  judgment reads the queue's own truth (the declare-ok message
  count) plus the holds this channel carries, the whole batch
  refused with the counts spelled -- and an EMPTY batch demands
  nothing, admits, and never spends the commit it would have
  ridden (the arithmetic the battery pins on both arms).
- **AS4 -- the claim is the unacked hold.** A get with the no-ack
  flag always false moves one ready message into the channel's
  own holds: invisible to every later get on ANY connection until
  the ack releases it -- the broker-native exclusivity, no
  claim key, no expiry, no re-take. The Redis answer re-takes its
  own claims (the port's own promise, spelled over its own
  index); the AMQP answer deliberately does not -- the hold IS
  the visibility window, and the walk's second pass answers the
  ready lane alone, the recorded divergence the broker's own
  session semantics demand.
- **AS5 -- the DU9 order is the queue's own.** The only index the
  AMQP 0-9-1 queue answers is admission order (the priority and
  due-index machinery the declare deliberately does not spell),
  so the claim walk answers the queue's own order and reads the
  ready-at from the record the body carries: the honest
  divergence the DU9 doctrine records rather than papers over,
  with the walk's own price recorded beside it -- the walk is
  O(pending), one get per queued entry per pass (the not-yet-due
  entries cycled to the tail, the due ones held), the broker's
  own answer to a due question its queue never indexed.
- **AS6 -- the not-yet-due cycle is the answer-first ordering.**
  A walked record whose ready-at has not arrived is republished
  to the queue's own tail over the IMMEDIATE claim channel, then
  the held original is acked: the answer written first, the
  question settled second, the crash between the two costing a
  duplicate the listener's idempotency owns -- exactly the
  ordering doctrine the port's own docblock spells for the drain
  at large.
- **AS7 -- the books ride their own queues.** The attribution
  book is one per-identity queue whose members are the attributed
  entries' own identities: the at-least-once re-attribution of a
  crashed pass appends a duplicate the DISTINCT-ENTRY count never
  reads twice, and the count's own walk restores every member it
  read as one unit over the transactional channel (the commit's
  all-or-nothing again, the crash window between commit and acks
  duplicating members the count is inert to -- never losing
  them). The containment is a per-identity quarantine queue whose
  held sentinel IS the membership (a duplicate sentinel inert to
  a count that only asks whether the lane is held at all, the
  sentinel's body carrying the containment moment the operator
  reads for free -- the one honest divergence from the Redis
  answer's set, which carries no value to carry it with). The
  journal is one append lane the operator's own tooling consumes.
  The dead lane is one queue per spent entry: the rewrite walk
  consumes the lane's every held story, lands the new story as
  its own unit, then finishes the originals -- the lane at
  exactly the LATEST story, the same entry dead-lettered twice
  rewriting rather than doubling, the crash window costing a
  duplicate story the operator reads past.
- **AS8 -- pendingCount is ready plus the channel's own holds.**
  The honest count the broker's own truth answers: the ready
  messages the declare answers plus the holds this channel
  carries. Another drainer's in-flight holds are that drainer's
  own session state -- invisible until their wire ends and the
  broker requeues them into the ready count again -- so the count
  is exact for the single-drainer deployment and
  honest-conservative for the fleet, the recorded divergence the
  same shape the capacity judgment spells.
- **AS9 -- the corrupt record's hold is the operator's.** A body
  that refuses to decode refuses the walk by the tag the broker
  held it at, and the hold STAYS held: the queue's own member
  until the wire's end requeues it and the operator drains the
  record deliberately -- a record the store's own encoder never
  wrote, refused loudly, never guessed at.
- **AS10 -- the ceiling forced three splits.** The first spelling
  held the whole store facade at 23.57 (thirteen constructions in
  one constructor), the claim walk at 21.28 and the widened
  declaration at 20.76 -- the EA11a precedent three more times:
  the BOOKS' composition moved to its own fold (`AmqpDeliveryBooks`,
  9.20, the Redis answer's own books geometry replayed), the
  claim's per-delivery judgment to `AmqpDeliveryCycle` (9.87),
  and the declaration's seven identical string readings to the
  `EventDeliverySpellings` seam with the `fromKnobs` single
  construction site the silent posture and the declared map both
  ride (the twelve `??` coalescings the CC threshold refused
  answered by the DEFAULTS table every knob merges into). Every
  expression moved verbatim; the byte-exact battery unchanged;
  the deepest survivors at 19.40 and below.
- **AS11 -- the wired default lands with its own word.** The
  `amqp` word joins `EventDeliveryStores` (the closed vocabulary
  widened, the unknown-word refusal spelling all three), the six
  address/credential knobs join the family-wide census behind
  their own integer/decimal/string seams (the environment
  overlay's raw spellings folding -- `APP_EVENTS__DEFERRED__PORT`,
  `APP_EVENTS__DEFERRED__TIMEOUT=2.5`, `APP_EVENTS__DEFERRED__PASSWORD`),
  the prefix knob stays the ONE namespace the database word
  shares (one store namespace per deployment, whichever answer
  the word composes), the defaults answer the broker's own
  loopback posture (`localhost:5672`, `guest`/`guest`, `/`, three
  seconds), and the composition composes the store over the
  broker address the declaration spells -- the transient
  never-at-the-boot posture the family carries, the silent word's
  refusal firing only at the host's own ask.
- **AS12 -- the two-tier battery, the mock broker the state file
  makes honest.** The scripted tier (the socket boundary's
  function doubles, the wire family's own discipline) pins every
  refusal arm in exact bytes: the whole construction
  conversation, the capacity refusal's counts, the broker's
  channel-close translation, the unexpected method both-spelled,
  the refused write, the ended stream, the corrupt record, the
  wrong arrival, the overshoot, the settle's ack spelled once and
  never twice, the not-yet-due cycle's republish-then-ack, and
  the books' record frames. The loopback tier rides a REAL mock
  broker: a spawned PHP process over an ephemeral port (the
  Redis tier's spawner doctrine), a select loop serving every
  accepted connection concurrently, the frame bytes hand-rolled
  independently of the client's codec (the oracle doctrine), the
  queue/hold/transaction model spelling the broker's own
  semantics, and every mutation written atomically to a STATE
  FILE the spawner's test reads -- the broker-side observability
  the store's verbs alone cannot answer (the books' member
  counts, the held bodies keyed by the queue they were taken
  from). The lock-step lesson the tier taught: the ack and the
  immediate republish carry NO reply, so a state read right after
  them races the broker's own processing -- the battery's answer
  is the sync-verb pattern (an answered verb first: the frames
  before it in the connection's own order are processed before
  the answer arrives), pinned green across both tiers.
- **AS13 -- the mutation round.** The scoped superset (the AW8
  doctrine replayed over the twenty-five scoped source files --
  the eighteen store folds, the six wiring folds and the
  composition seam) answered 343 mutants with 343 kills, no
  escape, no timeout, no not-covered: the walk-bound hoisting
  bug the broker tier caught (a bound read inside the loop
  condition shrinks as the walk consumes -- the attribution count
  reading half its book) is the round's own war story, and the
  three MBString book entries the content carriage spells carry
  their manually-applied verification (the whole battery green
  under `strlen`/`substr`, the byte-semantics equivalence class
  the wire family's corridor taught).
- **AS14 -- the honest scope ledger.** The Kafka answer remains
  the roadmap's named future, over whatever wire vocabulary that
  protocol demands; the reconnect policy stays the deployment's
  own glue (one connection, one lifetime); the concurrent
  attribution walk's cross-connection window (two drainers
  reading one book at once under-reads by the holds in flight,
  the next walk counting them, the threshold's crossing deferred
  a pass at the very worst) is the recorded divergence; the
  live-socket fixture posture stays the wire family's own (the
  mock broker answers the conversation, a real RabbitMQ the
  deployment's own integration lane); and the outbox's own wired
  default and the relay worker loop remain the transactional
  lane's own named follow-ups, untouched by this slice.

## The follow-ups the ledger keeps

- **The Kafka answer** remains DR8's third named follow-up, the
  last bus transport the roadmap names.
- **The relay worker loop and the outbox's own wired default**
  remain the transactional/outbox lane's own follow-ups
  (KDD-TO9), the `WorkerDrainLoop` precedent the worker
  integration slice owns.
