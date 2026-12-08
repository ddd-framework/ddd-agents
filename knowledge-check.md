# Knowledge check 0.36.1

Version: 0.36.1
Since: v0.36.0

A patch release: a step stored for the owner's click that expires unclicked is told to the agent at the next turn
start (one signal that owes no work), the step result scopes "do not call again" to the time the step waits, and a
repeat of a step in the same owner turn writes no second widget. No DDL.

## Changelog entries

- **Fixed: an expired step left the agent stuck on its old answer.** A step stored for the owner's click (`byButtonInChat`) that expired unclicked left the model with only the step's result "NOT DONE YET … do not call this tool again for it": it kept telling the owner that the step waits in its widget (no longer clickable) and called no tool, also after the application let the write run without consent. Now `AgentStepConfirmationsService` is a turn-start listener (`beforeTurnStarts()`): before the first model call of a turn it expires the open steps past their expiry and tells the expired steps not told yet in ONE signal (`StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED`, `SIGNAL_STEPS_ENDED`, one line per step, at most `MAXIMUM_STEPS_PER_ENDED_SIGNAL`): nothing was done, the widgets can no longer be clicked, call the tool again when the owner still wants the step (it then runs directly or shows a new widget). The signal owes no work: it never starts or wakes a turn. A told step carries `EXPIRED_AND_TOLD_TEXT` as its outcome; only steps whose tool call is in the turn's rows are told. Expired rows written before (no outcome) are told once at their conversation's next turn. The turn start costs one indexed read of the open and the untold expired steps; a told step is not read again. No DDL. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md, "When a step ends without running: the agent is told at the next turn" (listener, signal, told once, only steps in the turn's rows, old rows, cost); SKILL.md task table (owner consent row) and description ("a step card expired or shows twice", this pass); skill `ddd-module-agents-widgets-specialist` › references/signal-sources.md and SKILL.md (`StepConfirmationConversationSignalSource` beside the other sources).
- **Fixed: the step's result scopes "do not call again" to the time it waits** (`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`, also in `copyFiles`): once told that the step expired, the model calls the tool again. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md, "The owner's click" (`CALL_AGAIN_WHILE_WAITING_TEXT`); the `copyFiles` text in `AgentFilesMCPPackage` follows the same rule.
- **Fixed: a step called again in the same owner turn showed a second widget.** The same tool with the same arguments, while the step stored earlier in the turn is still open, stores nothing and writes no widget; the tool answers "nothing new was stored … still waits … in the widget of step #N" (`OwnerConsentVerdict::$isRepeatOfStepStoredInThisTurn`, `AgentStepConfirmationsService::isOpenStepAskedEarlierInTheSameOwnerTurn()`). The open step was reused before, but its widget was written again for every repeat. In a later owner turn the step still gets its widget again. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md, "The owner's click" (the repeat rule, `isOpenStepAskedEarlierInTheSameOwnerTurn()`, `$isRepeatOfStepStoredInThisTurn`, how the turn is read); SKILL.md task table ("the same step called twice in one turn shows two widgets").
- **Host notes:** nothing to adopt. Stored steps keep their status when a setting changes (`AI.drives.outwardWritesNeedConsent`, `byButtonInChat`); an open step stays clickable until it expires. A drive tool that wants the writes of one turn on one widget sets the mount's bundle key (`OwnerConsentRequest::withBundleKey()` with `AgentDriveMount::buildWriteBundleKey()`); without it every write of a series is a widget of its own. A host that reads the analysis transcript sees the new signal as `WAITING STEPS ENDED`. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md, "When a step ends without running" (a setting change changes no stored step) and "Bundles: several steps of one turn on one card" (`withBundleKey()`, `AgentDriveMount::buildWriteBundleKey()`, the keys the package sets); skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md (the drive bundle key); the analysis label is the enum's `getAnalysisTranscriptLabel()`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentStepConfirmationsService::ENDED_STEP_LINE` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::EXPIRED_AND_TOLD_TEXT` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_ENDED_SIGNAL` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::SIGNAL_STEPS_ENDED` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::getEndedStepsSignalSource()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService::isOpenStepAskedEarlierInTheSameOwnerTurn()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentVerdict::$isRepeatOfStepStoredInThisTurn` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentVerdict.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentVerdict.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `StepConfirmationConversationSignalSource` | src/Domain/AI/Entities/Conversations/SignalSources/StepConfirmationConversationSignalSource.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.36.0..HEAD`).

- Skills new or updated, their `description` triggers: no new skill.
  - `ddd-module-agents-decisions-and-guards-specialist`: the description routed "waits for a click" but named neither
    an expired step card nor a card shown twice. This pass adds the trigger "a step card expired or shows twice" and
    "stored steps and bundles" under owner consent; to stay within the limit it drops "typed" and
    `untrustedContent.php` (named in the body) and says "a final text bounces": 1,022 characters, double-quoted, no
    `#`. The task table row of owner consent names both symptoms (with the change).
  - `ddd-module-agents-widgets-specialist`: the signal-sources row and signal-sources.md name the new enum (with the
    change); the description needs no change (signal sources are already a trigger).
- References and READMEs updated: owner-consent.md ("The owner's click": the scoped text, the same-turn repeat; the
  new section "When a step ends without running: the agent is told at the next turn"; this pass adds the cost row),
  signal-sources.md. No README names the step texts.
- Stale knowledge removed: owner-consent.md said the model "must not … call the tool again" without a time limit;
  rewritten with the change to "while the step waits". No other skill, reference or README of this package says "do
  not call again" for a step (the hit in injection-defence.md is about a removed tool result, not a step). No text
  says that a step expires or changes when `outwardWritesNeedConsent` or `byButtonInChat` changes; owner-consent.md
  now says the opposite. host-duties.md (the reaper expires open steps) still holds: the turn start expires as well,
  documented in owner-consent.md. No symbol renamed or removed.
- `CHANGELOG.md`: the branch had written the four entries into the released `## 0.36.0` section; this pass moves
  them under `## Unreleased` (0.36.0 is as tagged again) and adds the cost of the turn-start read.
- Standards (`ddd-standards`): no token, signed link, HMAC, secret, env variable or setting added; the text constants
  are model-facing wording, not configuration. The signal goes through the existing `injectSignal()` with a typed
  signal source (the folder convention of `ConversationSignalSources`), not an own message format. Told-once uses a
  compare-and-set on the existing `resultExcerpt` column (no new column, code before schema not needed). The signal
  line carries the step's `targetLine`, built by the package's own tools from their arguments as before; no new sink
  of foreign input.
- Trigger questions (a fresh session picks the right skill):
  - "The agent says the steps wait in cards that are expired and will not call the tool again" →
    `ddd-module-agents-decisions-and-guards-specialist` ("waits for a click, a step card expired") → owner-consent.md,
    "When a step ends without running": the turn start tells it (`STEP_CONFIRMATIONS_ENDED`); since 0.36.1 the step
    result says "while it waits".
  - "The same confirmation card appears twice in one answer" → the same skill ("shows twice") → owner-consent.md,
    "The owner's click": a repeat in the same owner turn stores nothing and writes no widget; in a later turn the card
    is shown again on purpose.
  - "How do I bundle many folder creations into one card?" → the same skill ("stored steps and bundles") →
    owner-consent.md, "Bundles": `OwnerConsentRequest::withBundleKey()` with `AgentDriveMount::buildWriteBundleKey()`;
    `ddd-module-agents-tools-specialist` (drive store ports) points to the same key in agent-files-and-connected-drives.md.
  - "What is the WAITING STEPS ENDED line in the analysis transcript?" → `ddd-module-agents-widgets-specialist`
    (signal sources) → signal-sources.md → owner-consent.md.

## Review of the diff (this pass)

- **Cost of the turn-start listener: fixed in this pass.** `beforeTurnStarts()` runs once per `generateAgentReply()`
  (every turn entry: chat, worker resume, schedule runs, the eval runner, the text turns of a voice conversation), not
  per model call; a delegation child and a transient conversation return before any query. It is one read on the
  index (`aiConversationId`, `status`) plus one UPDATE per step to expire or tell. The read loaded every EXPIRED step
  of the conversation on every turn, the told ones included, so it grew with the conversation's history; it now reads
  only OPEN steps and EXPIRED steps without an outcome (`fix(consent): the turn start no longer reads steps it already
  told`, test `testATurnStartNoLongerReadsAToldStep`).
- **Signal once per step: holds.** The mark is a compare-and-set (`status = EXPIRED` and no outcome) before the
  signal; two concurrent turn starts cannot both claim a step; a failed signal write takes the mark back (the
  listener's throw is logged by `AIConversationTurnStartListenersService`, the turn runs on). Tested: a second turn
  start returns false.
- **Tool call not in the loaded rows: safe.** Such a step is skipped (no signal, no mark, no error); with no rows
  loaded at all every untold step is told. Tested with a legacy row whose tool call was compacted away.
- **Duplicate detection: limited to the same owner turn.** In order: the bundle turn key (the owner message that
  started the call), the index of the step's tool call row against the newest owner turn start of the loaded rows,
  else the creation times of the step and of the call's source message. The same tool call retried and a step this
  call stored are no repeat; a later owner turn shows the card again (tested). Where the turn cannot be read the
  fallbacks err toward "no repeat" (the old behaviour: a second card), except that loaded rows without any owner row
  (a run conversation of a schedule) count every earlier open step with the same tool and arguments as this turn's:
  no second card there, which is what a run that has its own conversation wants.
- **Old rows: told once.** An EXPIRED row written before 0.36.1 has no outcome and is told at the next turn of its
  conversation when its tool call is still in the context tail (tested). No DDL.

## Runs

- `vendor/bin/phpunit` (package suite, after the fix): 9,987 tests green (380 database tests skipped without a
  driver); the flaky voice delegation test passed. The skill tests rerun green after the description change (347).
- Integration `tests/Integration/Conversations/StepConfirmations` (persistence touched): MariaDB 23 tests green,
  PostgreSQL 23 tests green, on a throwaway compose project stopped afterwards.
- `ddd-knowledge-check release --since v0.36.0 --dir .`: 9 new symbols, 9 named, 0 left out, 0 not named;
  consistency 0 findings; only complaint the version (`composer.json` names 0.36.0 until the release bump).

## Open points

- A step whose tool call left the turn's rows (compacted away) is never told and is read at every turn start of its
  conversation; the number is bounded by the conversation's expired steps. Marking such steps told without a signal
  would end the read; left as is (documented in owner-consent.md).
- A repeat answers `isStepConfirmationShownInChat: true` even when the first call's widget could not be written.
- `AgentLiveVoiceSessionDelegationTest::testASecondDelegationIsQueuedAndStartedOnceTheFirstAnswerIsHandedOver` stays
  flaky; unrelated (no voice change).
