# Event relay worker loop + the outbox's wired default — KDD

KDD-RW1..RW14 for `src/Zef/Framework/Adapters/Event/` +
`src/Zef/Framework/` — the transactional/outbox lane's own worker
half, KDD-TO9's two named follow-ups landed as one slice ("the
outbox's own wired default" and "the relay worker loop", the ledger
both TO9 and AS14 carried), the `WorkerDrainLoop` mirror the
worker-adapter lane spelled the shape for: `relay()` beside
`drain()` on the worker's own schedule port, and the `events.outbox`
family with its service identity answering the wired outbox the
loop's deployments first ask for (DU10's census-moment doctrine,
carried verbatim). `feat/event-relay-worker-loop`.

**Verified locally before the PR:** `ci:static`'s lanes EXIT-0
(8482 tests / 20587 assertions after the settle; smoke 20000 iterations at 2760
bytes; audit 0 advisories; zero-deps gate green; workflow
concurrency 23) · psalm EXIT-0 with the baseline net SHRUNKEN by
two entries (the `PdoOutboxStore` UnusedClass entry retiring as the
wiring composes it, the `TransactionalEventDispatcher::relay`
PossiblyUnusedMethod entry retiring as the loop calls it -- the
same composition-top posture the #953 round's fifty-nine-line
shrink spelled) · PHPStan max EXIT-0 · archeology 0 error-level
findings (every new fold under the 20 difficulty ceiling, the
deepest at 18.86, then the loop at 13.50 and the wiring at 13.30)
· the duplication and mess gates green locally · phpcs EXIT-0 over
the changed files (the sandbox's full-tree phpcs run still cannot
finish -- the environment, never the tree, the #944 posture
unchanged) · the coverage / infection halves ride CI on the merge
group, watched to green (the sandbox carries no pcov), with the
scoped superset mutation round below answering the local half.

## The map

| Unit | Question it owns |
| --- | --- |
| `Adapters\Event\WorkerRelayLoop` | The idle relay's discipline: one relay pass per moment the schedule hands, the sentinel between passes, the stop honest. |
| `Adapters\Event\WorkerRelayOutcome` | What one whole run answered: passes, why it ended, the last pass's counts. |
| `EventOutboxStores` | The outbox store word's closed vocabulary: '' the silent posture, `database` the one answer. |
| `EventOutboxKnobs` | The `events.outbox` knob census: `store`, `connection`, `capacity`, `prefix`. |
| `EventOutboxSpellings` | The family's string-knob seam (connection, prefix). |
| `EventOutboxCapacity` | The family's integer seam with the environment's all-digit fold. |
| `EventOutboxDeclaration` | The one strict read of the `events.outbox` block. |
| `EventOutboxWiring` | The composition: the store the word spells, the same-connection demand enforced. |

## KDD-RW1 — The mirror doctrine, spelled honestly

The loop is the `WorkerDrainLoop` twin to the letter: the sentinel
read at the TOP of every iteration (an armed loop never blocks on a
schedule it will not use; a stop arriving anywhere else is observed
at the very next boundary, at most ONE pass running past an arm --
bounded, and safe, because the outbox's both-or-neither protocol
owns everything a pass touches); the schedule's null ending one
exit, the sentinel the other, and a stop the schedule absorbed into
its own ending read from the sentinel's own state at that moment;
each `run()` its own discipline (the counting at zero, two runs two
honest answers). The loop adds no relay arithmetic of its own: the
pass is the facade's `relay()` verbatim, composed one-way, exactly
as the drain twin composes the facade's `drain()`.

## KDD-RW2 — The handed now is never consumed

The drain's now is a parameter its due arithmetic reads; the relay
pass has no time arithmetic to feed one to (the outbox's rows are
pending until relayed, the DU9 read order the port's own). The
handing itself is the pass's whole authority -- "a moment exists, a
pass may run" -- and the pass runs without reading the value. This
is spelled in the loop's own docblock because a loop silently
ignoring half its port's contract would be a doctrine hole, not a
simplification, and the pin
(`testTheHandedMomentIsNeverConsumedByThePass`) holds it: a row
appended at 1000 relays at a handed 5, which the drain side would
refuse as not-yet-due. A host that wants the relay's cadence tied
to the values its runtime hands owns that tying in its own glue.

## KDD-RW3 — The limit is the host's word, spelled once at the construction

The batch size ("the most rows one pass relays") is a policy, not a
schedule answer: the loop takes it at the construction and refuses
it there when it is not a batch (below one), the same fail-closed
reading the relay verb itself carries -- a limit the loop widened or
narrowed per pass would be a policy the deployment never spelled.
The pin `testTheLimitFlowsIntoEveryPass` holds the flowing (three
rows over a limit of two: two relayed, one relayed, none left).

## KDD-RW4 — The sentinel is the shared vocabulary, one instance per deployment

The relay loop reuses `WorkerDrainSentinel` -- the same one-way
stop signal the drain loop checks, arm-only by design, the
vocabulary the deployment shares between its stop hook and its
worker loops. A host running both loops hands them ONE sentinel:
the stop ends both. The relay pass's handoff never runs listeners
(the defers write delivery entries; the listeners run at the drain
the same worker composes), so the drain twin's
sentinel-armed-mid-pass window does not exist here -- the armed
windows the battery pins are the schedule's own (the stop landing
inside the handed ask, and inside the schedule's own ending).

## KDD-RW5 — The wired default lands with the slice that first asks for it

DU10's census-moment doctrine, carried: the `events.outbox` family
and the `events.outbox.store` service identity land HERE, with the
relay worker loop slice, because this slice is the first wired ask
for an outbox (the loop's deployments compose the transactional
facade over the wired store). The registration rides the family's
own transient, never-at-the-boot posture (`FrameworkDefaults`):
the silent store word is the refusal that must fire only at the
host's own ask, and the warm boot answers the registration without
ever resolving the family -- both pinned over a real boot.

## KDD-RW6 — The vocabulary is deliberately one word wide

`EventOutboxStores` carries '' (silent) and `database` -- no `file`,
no `amqp`, no `redis`. The outbox's same-transaction write is a
database question the whole lane is named for (the row rides the
host's business transaction over the engine's own atomicity); a
file- or wire-backed outbox would be a different lane's own answer,
arriving with the wiring that can read its own knobs, never before.
The refusal message matches the delivery family's voice exactly
(the known list spelled), so the two vocabularies read as one
family's doctrine.

## KDD-RW7 — The same-connection demand, enforced at the wiring

The relay's exactly-once handoff is one unit over ONE socket: the
rows read, the delivery entries deferred, the relayed rows removed,
both-or-neither. A deployment wiring the outbox and the delivery
store as two `database` words over DIFFERENT named connections
silently spans that unit across two sockets -- a crash between the
removals and the defers loses rows, the exact loss the
transactional lane exists to make impossible. The wiring reads both
families' declarations and refuses that combination with both knobs
named (the effective connections spelled, each folding the database
default the same `DatabaseConnectionWiring` folds it), because the
wired default is where the two silent knobs could first disagree
unnoticed. Three pins hold the matrix: both silent (the default
fold answers the same connection -- composes), both spelled the
same (composes), spelled or folded different (refuses). A delivery
word that is not `database` (the file and amqp answers, or the
silent opt-in) composes at its own write posture -- the cross-engine
combination the port allows and the host owns, recorded here as the
honest divergence rather than refused: the hand-composed
composition keeps its own judgment (the port's docblock spells the
demand), and the wired default must not be narrower than the hand
composition it mirrors.

## KDD-RW8 — The family's own seams, the declaration's own grammar

`EventOutboxKnobs` (the census), `EventOutboxStores` (the word),
`EventOutboxSpellings` (the two string readings), `EventOutboxCapacity`
(the integer seam with the environment's all-digit fold) and
`EventOutboxDeclaration` (the one strict read) mirror the deferred
family's own five folds one-way: every knob read strictly, the
unknown knob and the foreign type each a named halt with the known
list spelled, the silent family an ANSWER (the opt-in posture), the
environment overlay folding (`APP_EVENTS__OUTBOX__STORE=DATABASE`
reads as the word it meant). The prefix default is the delivery
family's own one-namespace doctrine (`zef_`); the capacity default
carries the same order of magnitude (1024).

## KDD-RW9 — The family census grows, and the pins that held the old list grow with it

`EventFamilies` carries `outbox` beside `deferred` and `listen`.
The three tests that pinned the old known-knobs message verbatim
(the delivery declaration's, the wiring's, the bootstrapper's
registrations map) were updated to the grown list -- a census
growth is the family-additive doctrine the tree's own docblock
spells, and the drift pin (the shipped `events.php` and the
`FrameworkDefaults` profile declaring the same knobs) still holds
both families to one spelling.

## KDD-RW10 — The exposed latent finding, fixed at its cause

The wiring's arrival gave `PdoOutboxStore` its first src consumer
-- and psalm, no longer skipping the class as `UnusedClass`,
surfaced a latent finding the composition exposed:
`$pdoOutboxEntries` was stored as a property but never read (the
folds it feeds receive it at the construction). Fixed at the cause
the doctrine demands -- the property became a constructor local, no
suppression, no baseline entry. The store's behaviour is unchanged
(the existing PdoOutboxStore battery green verbatim); the psalm
baseline net SHRANK by two entries (the UnusedClass itself and the
retired `relay` entry), the same composition-top posture the #953
round recorded.

## KDD-RW11 — The battery

Three files, 40 tests / 96 assertions (the CI settle's census pin below joining), every refusal message pinned
whole and every boundary pinned at its own seam: the loop's ten
discipline pins (one pass per handed moment ending with the
schedule; the limit flowing into every pass; the handed moment
never consumed; the armed sentinel before the run never asking; the
stop during the handed ask observed at the next boundary; the stop
inside the schedule's own ending still the host's stop; the empty
schedule a zero-pass run; each run its own discipline; the relayed
entries draining under the durable arm the same worker composes;
the below-one limit refusing at the construction) over the REAL
transactional facade composition (the in-memory outbox and delivery
stores, the real dispatcher -- the loop is the discipline around
the facade's own verb, never a double); the declaration's fourteen
grammar pins (the silent postures, the verbatim word, the
environment folds, the exact refusal sentences, the capacity
boundaries including one as the smallest valid bound); and the
wiring's fifteen pins (the silent refusal with the way out spelled,
the default and named connections, the unknown connection and
undeclared database halts, the same-connection matrix of RW7, the
capacity flowing into the admission bound with the refused row's
message whole, the prefix, the boot resolving the service identity
over a real connection, the fresh store per resolution, the silent
knob's boot halt, the warm boot green).

## KDD-RW12 — The scoped superset mutation round

No pcov in the sandbox (the recorded posture), so the local round
is the scoped superset the #947/#953 rounds spelled: twenty-two
hand-applied mutants over every decision boundary the slice's folds
own (the loop's sentinel check, null exit, pass counting, limit
flowing and construction boundary, the null-exit's sentinel state;
the outcome's carriers; the vocabulary's case fold and silent word;
the census's acceptance; the string seam's type check; the capacity
seam's boundary and digit fold; the declaration's absent-family,
non-map and wired-ask arms; the wiring's silent refusal, demand
guard, connection comparison and both default folds) -- **22
mutants, 22 killed, 0 escaped: MSI 100/100 over the scoped
battery**. The full-tree Infection lane rides CI on the merge
group, watched to green.

## KDD-RW13 — Named follow-ups (the honest scope ledger)

- **The Kafka answer** remains DR8's third named follow-up, the
  last bus transport the roadmap names, over whatever wire
  vocabulary that protocol demands -- untouched by this slice, the
  next lane the ledger keeps.
- **The cross-relay exclusivity** remains KDD-TO9's own carried
  follow-up: the relay still assumes it is the store's only relay
  (the single-worker doctrine), and the deployment that runs many
  relays over one outbox is the named spelling a future consumer
  asks for.
- **Traceability over relay outcomes** remains the same named
  follow-up the drain side's outcome defers to (the per-pass counts
  the seam carries; the aggregate story its own slice).
- **A relay-cadence policy stays deliberately absent**, DU12's own
  closing bullet carried to the relay side verbatim: the host owns
  time and therefore owns the schedule -- the loop rides the port,
  and a knob without a reader is a dead key.

## KDD-RW14 — The CI settle: the round's four findings, each answered at its own seam

The first CI round's findings -- the SonarCloud new-code gate and
the Infection escapes -- each settled at the cause, never silenced:

- **The profile's own 150-line ceiling (SonarCloud php:S138, MAJOR)**
  -- the outbox family's four default knobs pushed
  `FrameworkDefaults::profile()` to 151 lines, and the fold the
  ceiling forced is the database family's own split doctrine
  replayed: `eventsFamily()` owns the events family's whole
  configuration map (the deferred twelve knobs and the outbox
  four), the composition seam unchanged (`'events' =>
  self::eventsFamily()`), the same map in two spellings, profile()
  back under the ceiling. The drift pin still holds the two
  spellings to one.
- **The census walk's whole-map discipline (Infection Continue_ →
  Break_ on `EventOutboxKnobs`)** -- the escaped mutant stopped the
  census after the FIRST known knob, silently waving through every
  unknown knob behind it. The kill pin is the deferred family's own
  twin verbatim: an unknown knob AFTER a known one still refuses
  ("the census walks the whole map") -- a map whose first key is
  the live `store` word and whose second is the typo'd `conection`.
- **The vocabulary fold's byte semantics (Infection MBString on
  `EventOutboxStores::read`)** -- the `mb_strtolower` →
  `strtolower` mutant is provably equivalent over the closed
  vocabulary (neither word -- '' nor 'database' -- contains the one
  ASCII letter the Unicode case map can reach from non-ASCII, the
  Kelvin sign's landing on `k`), so the kill a pin cannot spell and
  the method-scoped ignore entry carries: the `EventDeliveryStores
  ::read` entry's own justification carried word-for-word beside
  the new entry, the refusal printing the original value so even
  the message rides no fold-divergence.
- **The dead-lane walk's early empty (Infection Break_ → Continue_
  on `AmqpDeliveryDeadLane`, #953's own code surfacing on this
  round)** -- the mutant was equivalent over the only shape the
  battery pinned (the empty arriving on the bound's last
  iteration); the divergence window it hides is real broker
  behaviour (KDD-AS8's cross-drainer posture: the declare's count
  can exceed what a later get answers, a held message invisible to
  get), and the pin that kills it scripts exactly that window --
  the declare answers three, the FIRST get answers empty, and the
  walk must END there: one get, the carriage, the commit, no acks
  for a walk that held nothing. A walk that ignored the empty and
  asked again reads the commit's own channel-1 answer while channel
  2 was awaited -- the wire family's own refusal, the kill's second
  observable.

The settle's local verification: the full suite 8482 tests / 20587
assertions, both escaped mutants verified killed under their
manually applied mutations (the census pin failing at its fail()
assertion, the dead-lane pin erroring at the awaiter's channel
refusal), stan 0, psalm 0, fixer 0, rector settled, phpcs EXIT-0
over the changed files, archeology 0 error-level findings, the
roadmap gate green.
