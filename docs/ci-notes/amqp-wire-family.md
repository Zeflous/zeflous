# AMQP Wire Family — The Corridor, The Grammar, The Conversation

KDD-AW1..AW8 for `src/Zef/Framework/Adapters/Amqp/` — the Adapters
lane's seventh slice over the Event arm, the RabbitMQ answer's own
first half: the wire family the delivery store's next slice will
ride (KDD-DU12's third named follow-up: "the cross-process bus
adapters -- Redis/RabbitMQ/Kafka over the same
`DeferredDeliveryStore` port"; DR8's ledger carried the same
promise). The slice is deliberately wire-only: no store verb, no
queue claim, no ack -- the corridor (socket, frames), the grammar
(primitives, codecs, the method catalogue) and the conversation
(handshake, await discipline) the store's verbs will compose, over
the AMQP 0-9-1 protocol's own spelling. The broker's answers
(tune, declare-ok, get-ok, close) are the records the store's
judgments will read; the client's asks (start-ok, tune-ok, open,
declare, publish, get, ack, select, commit) are the verbs the store
will spell. `feat/amqp-delivery-store`.

**Verified locally before the PR:** `ci:static` lane-equivalents
EXIT-0 (stan 0 errors, psalm 0 errors over the refreshed baseline,
fixer 0, rector 0, lint 2415 files, deptrac 1162 allowed / 0
errors, phpcpd no clones, phpmd no mess, zero-deps, smoke 20000
iterations at 2760 bytes, concurrency 23 workflows; the full suite
8371 tests / 20334 assertions over the six known
posix_spawn-environment failures) · archaeology 0 error-level
findings (every fold under the 20 difficulty ceiling, the deepest
at 19.15 -- the handshake fold -- then the corridor at 18.26 and
the await discipline at 18.35) · scoped mutation verification over
the family's twenty-one source files, 458 mutants, 456 killed + 1
timeout-detected + 1 escaped (the constructor-initialisation
twin the Redis socket carries unchanged -- see AW7), the local run
deliberately a SUPERSET of the CI set (see AW8).

## The map

| Unit | Question it owns |
|---|---|
| `AmqpAddress` | the broker's own address: hostname, port, connect deadline -- each refused once, at the construction boundary |
| `AmqpSocket` | the byte corridor: one stream, the partial write written past, the raw chunk read, the refused/ended stream, the release |
| `AmqpFrameReader` | the buffered frame walk: seven header bytes, the size-bounded payload, the end byte -- one whole frame at a time |
| `AmqpFrameWriter` | the frame's own spelling: header, payload, end byte, carried whole |
| `AmqpFrame` | the frame record: type, channel, payload -- and the method identity + argument bytes a method frame carries |
| `AmqpWireWriter` | the payload's writing half: the four integer widths with their own bounds, the two length-prefixed strings, the raw corridor |
| `AmqpWireReader` | the payload's reading half: one primitive at a time, refusing the moment the bytes end before the field does |
| `AmqpUnpack` | the wire's own binary reading: one big-endian integer, the analyser-honest narrowing |
| `AmqpBitField` | the boolean bit field's packing: the flags MSB-first into one octet, at most eight |
| `AmqpFieldTable` | the client properties' own spelling: the name-typed value entries the introduction carries |
| `AmqpContentHeader` | the content header codec: the published record's announcement and the answered body-size reading |
| `AmqpMethod` | the method identity: the closed catalogue, both directions (pinned spelling, numeric spelling) |
| `AmqpMethodEncoder` | the client half of the catalogue: every method the family sends, in the protocol's own field order |
| `AmqpMethodDecoder` | the server half of the catalogue: every method the family reads, walked with the method named on every refusal |
| `AmqpTune` | the broker's three negotiated ceilings |
| `AmqpDeclareOk` | the broker's declare answer: the queue's own name and its two counts |
| `AmqpGetOk` | the held delivery's own identity |
| `AmqpServerClose` | the broker's own refusal: reply code, sentence, subject |
| `AmqpDelivery` | the held delivery record: tag, redelivered flag, body bytes (the next slice's own read face) |
| `AmqpFrameAwaiter` | the await discipline: heartbeat skip, close translation, channel judgment, the unexpected method both-spelled |
| `AmqpHandshake` | the conversation's opening: protocol header, PLAIN credentials, the negotiated ceilings, the virtual host |

The fold count is the difficulty ceiling's own demand, the same
EA11a procedure the Redis family replayed: the first spelling held
the whole handshake conversation at 31.85, the whole corridor at
29.31 and the whole await discipline at 28.44 -- the gate refused
all three, and every fold above is the question a ceiling forced
out. The deepest survivors stand at 19.15 and below.

## The doctrine the family carries

- **AW1 -- the refusal family is the port's own.** Every refusal
  the family spells is `InvalidArgumentException` -- the vocabulary
  `DeferredDeliveryStore` answers from every verb, the Redis
  answer's own doctrine carried verbatim: a wire the store
  composes refuses in the port's family, so the port's caller
  never meets a second family to catch. The corridor's I/O
  failures (refused write, dead stream, ended stream) refuse the
  same way the grammar's own refusals do.
- **AW2 -- one connection, one lifetime.** The reconnect policy
  belongs to the deployment's own glue, never to the wire -- the
  Redis doctrine, carried verbatim. A dead wire is a refusal every
  later verb answers; the broker's own session boundary (the
  requeue of held deliveries) is the crash-window answer the
  claim doctrine already owns.
- **AW3 -- the reserved fields are spelled the way the broker
  demands.** The access tickets every method still rides are
  spelled zero, the reserved strings empty, the reserved bits
  false -- the grammar's own history, honoured byte-for-byte so
  the conversation against a real broker is the same conversation
  the battery pins.
- **AW4 -- the negotiation is the client's own honest answer.**
  The channel ceiling the lower of the broker's and the client's
  own bound (the broker's zero spelling unlimited, answered with
  the client's own), the frame ceiling the same lower-of with the
  protocol's own floor held under both, the heartbeat zero -- the
  family spells no heartbeat, because a dead wire is the broker's
  own requeue signal. A broker below the floor is refused at the
  handshake, the floor spelled.
- **AW5 -- the two-tier battery.** The scripted tier (the socket
  boundary's function doubles, the Redis family's own
  `resp_socket_function_doubles` discipline: `fsockopen`, `fread`,
  `fwrite`, `stream_set_timeout`, `fclose` shadowed in the
  family's namespace, passthrough by default, armed answers only
  where a test asks) pins every refusal arm the engine can answer;
  the loopback tier (a plain in-process `stream_socket_server` on
  an ephemeral port -- the same discipline the Redis tier's
  real-wire test rides, without the cross-process spawner the
  Redis tier needs) pins the real bytes both ways: the protocol
  header, the PLAIN credentials, the negotiated tune-ok, the
  virtual host, the heartbeat skip, the stream a vanished peer
  ends, the refused engine connection naming the loopback
  address. 163 tests / 326 assertions.
- **AW6 -- the equivalent mutants the byte corridor spells.** The
  family's every `mb_` call carries the `'8bit'` encoding -- the
  encoding IS byte semantics -- so the MBString rewrites are
  value-equivalent for every possible input; the twelve method
  entries the `MBString` ignore book now carries spell exactly
  that justification, scoped one per fold. The window widths the
  unpacks consume (`IDENTITY_WIDTH`, `CHANNEL_WIDTH`,
  `SIZE_WIDTH`, `BODY_SIZE_WIDTH`) are named constants for the
  same reason: the widened-window mutants are equivalent (the
  unpack consumes the format's fixed width from the window head),
  and a constant the increment cannot see is the honest spelling
  of a width the protocol itself fixes.
- **AW7 -- the construction-initialisation twin.** The corridor's
  `$errorCode = 0;` initialisation carries the same shape the
  Redis socket's own initialisation carries (`RespSocket:44`,
  unchanged since the Redis slice, green under every CI mutation
  round since): the engine or the armed double always writes the
  by-ref diagnostics before any refusal the constructor spells can
  read them, so the decremented initial is value-equivalent
  through every verdict the corridor can answer. The line stays
  twin-matched to the Redis spelling; the mutation book carries no
  ignore for it, exactly as it carries none for the twin.
- **AW8 -- the local mutation verification is deliberately a
  superset.** The sandbox carries no pcov, so the family's mutation
  verification ran over a synthetic coverage report (every line of
  every source file mapped to every battery test -- a superset of
  the per-test mapping the real pcov data carries, so no mutant
  can false-escape locally that the real data would have killed)
  and against the ROOT mutation book (the ignore entries the CI
  run answers from): 458 mutants, 456 killed, 1 timeout-detected
  (the read-refusal's throw removed is a spin the suite
  strangles), 1 escaped -- AW7's twin. The real CI run keeps its
  own pcov coverage; the local superset's only verdict the CI set
  does not share is the twin's own.

## The follow-ups the ledger keeps

- **AW9 -- the first CI round's settle.** The round's three findings
  and their causes: (1) the formatter's own semicolon placement on the
  encoder's two-link chain (the CI fixer build's placement rule the
  sandbox build spells differently -- applied verbatim); (2) SonarCloud's
  two rule findings on the new code -- S1192 the ` was awaited` context
  literal the three awaited-method spellings shared (now the fold's own
  `AWAITED_CONTEXT` constant, the three context-refusal tests each
  killing the concat mutants the constant's spelling carries) and S1142
  the field-table entry fold's four returns (restructured to the one
  return the rule demands, the byte-exact battery pinning every arm
  unchanged); (3) the restructure's own new mutant surface -- the
  elseif-chain's LogicalAnd escape answered by the negative-integer
  refusal pin (the two branches' own bound messages the distinguisher:
  the original answers the longlong's, the mutant the long's). The
  local superset round closed at 458 mutants, 456 killed + 1
  timeout-detected + AW7's twin.
- **AW10 -- the second CI round's settle.** The round's two findings,
  both downstream of the first round's own shape: the round-1 Static
  lane died at its formatter step (the semicolon placement AW9 answers),
  and the lane's phpcs step never ran -- so round 2 met the eight
  findings the earlier exit had been holding: the two useless `@var`
  annotations on the const catalogues (the native `const array`
  declaration already spells the type the annotation repeated), the
  bit-field fold's positive guard and its redundant parentheses (the
  early-exit `continue` spelling with the shift chain's precedence
  carrying the same bytes), the frame reader's multi-line `in_array`
  guard (the PSR12 control-structure placement the family's own
  spacing now spells), and the loopback battery's tearDown guard (the
  same early-exit doctrine). The second finding was the archeology
  gate's own: the handshake's `negotiate` fold spelled difficulty
  20.36 against the config's own 20 ceiling -- the EA11a precedent
  one more time, the negotiation's two ceiling spellings extracted
  into their own folds (`negotiatedChannelMax` at 3.33, the
  `negotiatedFrameMax` fold carrying its own below-floor refusal at
  11.00, the conversation's own `negotiate` down at 9.00, every
  expression moved verbatim -- the byte-exact battery unchanged: the
  broker's zero spellings, the lower ceilings, the 4096 floor and the
  4095 refusal all answer the same). The restructure's own mutant
  surface verified by hand the superset way: ten patch variants over
  the changed folds (the negated continue, both zero-spelling
  inversions, both min/max swaps, the floor boundary softened, the
  refusal guard inverted, the outer floor fold, the muted channel
  call) -- all ten killed by the family's existing battery, no new
  test needed.
- **The store slice** (the RabbitMQ answer's second half) has
  LANDED: the `DeferredDeliveryStore` verbs over this wire -- the
  queue declare, the publish over the content carriage, the
  get-hold-ack claim walk, the tx select/commit all-or-nothing
  admission -- composed over the corridor, the grammar and the
  conversation this slice owns, with the wired default (`amqp`
  store word, address knobs) landed in the same pull request.
  `AmqpDelivery` is the record that slice reads; KDD-AS1..AS14 in
  `docs/ci-notes/amqp-delivery-store.md`.
- **The Kafka answer** remains DR8's third named follow-up, over
  whatever wire vocabulary that protocol demands.
