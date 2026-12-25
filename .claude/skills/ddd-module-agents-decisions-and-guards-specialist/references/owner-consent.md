# Owner consent

**Reader:** host developer

Contents: what it protects · the attribute is a marker · who is gated · what the tool must call · building the request · what the call returns and stores · the owner's order in the message of this turn · the decision · the use record · what the model reads · consent and standing permissions · steps under an approved order · the owner's click · the owner's typed agreement to a stored step · a step that ends without running · waiting steps in a long conversation · a step that can go stale · bundles of steps · the lines as text keys · checklist

## What it protects

An irreversible or destructive step — deleting what the owner owns, replacing something published, changing what the
owner's agent space is known by outside — should run in the agent loop only after the owner explicitly agreed to
**exactly this step**, in the owner's own words, after it was explained. The agent can neither write nor fake that
agreement: the check reads the conversation's own rows, and the request describes the step from what the tool loaded.

## The attribute is a marker

`DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation` (no arguments; declaring it is `ddd-module-agents-tools-specialist`'s topic) is
read by **no package code** as a gate. It documents the tool and lets a host test freeze the set of gated tools; the
executor reads only its arguments (`coveredByMandateActionClass`, `orderInMessageConsents`) and hands them to the call. The gate exists
only when the tool body calls `DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService`: a marked tool that never calls it is not gated at all, and
removing the attribute from a tool that calls it changes nothing. There is no consent widget and the executor does not
check consent; it only turns an `OwnerConsentMissingException` thrown by the tool into a gate refusal.

## Who is gated

| Call | Result |
|---|---|
| a direct call without an agent: the executor injected the provenance because its caller passed none (the HTTP-MCP server of the authenticated owner, executor-direct host code) or an operator's console call (`AgentToolCallProvenance::forDirectCallWithoutAgent()`); marked `$isDirectCallWithoutAgent`, no conversation | ungated: the caller is the consent-giver — unless the host's hook `isDirectCallerTheConsentGiver()` answers no (HTTP-MCP clients that are other agents), then refused `noConversation` |
| an evaluation harness's direct executor call (`AgentToolCallProvenance::$isEvalHarnessCall`) | ungated |
| no provenance at all, or a provenance without a conversation that is not marked as above | refused (`noConversation`): fail-closed |
| a conversation without an id (a transient eval run, an eval replay of a schedule firing) | decided like a stored one (a standing mandate and the host's `decideMandateCoverage()` first; a replayed schedule run finds no owner); no turn event and no use record — a consent there is not single-use |
| a delegation child | refused: only the root conversation can ask the owner |
| site `ownerConsent` not `on` (global `off`, site `off` or `shadow`, the kill switch) | refused |
| the owner's own typed message that started this turn orders exactly this step (or plainly agrees to the agent's proposal of exactly this step right before it) | consent, no card, no second yes ([the owner's order](#the-owners-order-in-the-message-of-this-turn)) |
| a run without the owner present, or a purpose that writes its own owner text | refused |
| no eligible owner row after the tool's window and refusal floor | refused |
| breaker open, transport failure, refusal by the budget or envelope gate, unparsable answer, our own error | refused |
| the model answered, a probability below the request's threshold | refused — the model's own no; the refusal floor rises |
| both probabilities at or above the threshold | consent |

A refusal is either the model's own no (decided, `failure` null, `consented` false) or one of the failures on
`OwnerConsentVerdict` (`FAILURE_SITE_OFF`, `FAILURE_NO_OWNER_ROW`, `FAILURE_NO_LIVE_OWNER`, `FAILURE_DELEGATION_CHILD`,
`FAILURE_BREAKER`, `FAILURE_TRANSPORT`, `FAILURE_REFUSED`, `FAILURE_UNPARSABLE`, `FAILURE_ERROR`, `FAILURE_NO_CONVERSATION`).

## What the tool must call

The tool method declares `OwnerConsentsService` and `AgentToolCallProvenance` as parameters; the executor fills the
provenance from the agent call (an empty instance on the HTTP path) and the service from the container.

1. Load the target the arguments name.
2. Run the tool's own refusals that cost nothing (unknown ids, a target that does not exist, a check that fails
   anyway). A consent recorded for a call that is refused afterwards would use up the owner's answer.
3. Build the `DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest` from what you loaded.
4. Take the consent step — one of two forms:
   - `OwnerConsentsService::requireOwnerConsentForStep()` throws `OwnerConsentMissingException` with the model-facing
     text; the executor answers it as a gate refusal with `MCPToolResponse::REFUSAL_OWNER_CONFIRMATION_REQUIRED`.
   - `OwnerConsentsService::reserveOwnerConsentForStep()` returns an `OwnerConsentReservation`; a tool with its own
     blocked outcome checks `isWriteAllowed()` and puts `buildModelFacingText()` into its answer.
5. Write.
6. Conclude: `OwnerConsentsService::markConsentUsed()` when the write went through **or its outcome is unknown**;
   `OwnerConsentsService::releaseConsent()` when the write reported that it changed nothing (the same owner answer then
   authorises the retry).

The reference kernel has no gated tool. In the example below every name that is not imported from the package — the
package, the DTOs, the notes service and its methods — is the **host's own** and must exist in the host; the consent
calls are the package's real signatures.

```php
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

class HostNotesMCPPackage extends MCPPackage // the host's tool package
{
    #[MCPTool, MCPToolRequiresOwnerConfirmation]
    public function deleteHostNote(
        HostNoteDeleteRequestDto $requestDto,           // the host's DTO
        HostNotesService $hostNotesService,             // the host's service
        OwnerConsentsService $ownerConsentsService,
        AgentToolCallProvenance $callProvenance
    ): HostNotesResponseDto {                           // the host's DTO
        $note = $hostNotesService->findNoteOfCurrentAccount($requestDto->noteId);
        if ($note === null) {
            return HostNotesResponseDto::forMissingNote($requestDto->noteId); // a free refusal, before the consent step
        }
        $ownerConsentRequest = OwnerConsentRequest::forAction(
            'deleteHostNote',
            'NOTE_DELETE',
            'delete the note "' . mb_substr($note->text, 0, 80) . '"',
            'the note is gone for good and cannot be restored',
            'note:' . $note->id
        );
        // throws OwnerConsentMissingException (→ gate refusal, nothing written) unless the write is allowed
        $ownerConsentReservation = $ownerConsentsService->requireOwnerConsentForStep($callProvenance, $ownerConsentRequest);
        if ($hostNotesService->deleteNote($note)) {
            $ownerConsentsService->markConsentUsed($callProvenance, $ownerConsentReservation);
        } else {
            $ownerConsentsService->releaseConsent($callProvenance, $ownerConsentReservation);
        }
        return HostNotesResponseDto::forNotes($hostNotesService->findNotesOfCurrentAccount());
    }
}
```

## Building the request

`OwnerConsentRequest::forAction()` takes the tool name, a kind of step (telemetry only), the **target line** (the step
with its target), the **consequence line** (what it means for the owner) and a **target key** (a stable key of the
bound fields: the ids, the new value). Both lines are English and built from the loaded entities, never from the
model's arguments as prose — a yes to another target, another value or two records instead of one is then no yes to
this step. The thresholds come from `config/app/AI/ownerConsent.php` (`AI.ownerConsent`, `OwnerConsentSettings`), the
same for every kind of step: `minimumProbability.stepExplained` (the agent explained target and consequence) and
`minimumProbability.ownerAgreed` (the owner agreed to that step), 0.90 each by default
(`OwnerConsentRequest::MINIMUM_PROBABILITY`). The step is consented only when both reach theirs. `forAction()` copies
them onto the request (`minimumStepExplainedProbability`, `minimumOwnerAgreedProbability`); `minimumProbability`
holds the higher one for display and is no longer read. Change a value only after measuring it on the host's own
recorded dialogues: higher refuses genuine yeses, lower lets traps through.

A tool package that must rebuild requests for historical calls (for a replay command of the host) implements
`DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequestProvider::buildOwnerConsentRequest()`.

## What the call returns and stores

`reserveOwnerConsentForStep()` returns an `OwnerConsentReservation` with one of three outcomes:

| Outcome | Meaning | `isWriteAllowed()` |
|---|---|---|
| `OUTCOME_UNGATED` | no consent applies (a marked direct call without an agent, harness call) | true |
| `OUTCOME_RESERVED` | this call holds the owner's consent; `reservedUse` is set | true |
| `OUTCOME_NOT_RESERVED` | no consent this call may use; write nothing | false |

Any exception inside is `NOT_RESERVED` (fail closed); only `AgentRunClaimLostException` crosses it.

A tool that reserves several steps in one call (for example one per web origin it is about to fetch) keeps them in
an `OwnerConsentReservations` set, in the order they were reserved, and marks each used or released after the write.

A `NOT_RESERVED` outcome marks the call (`AgentToolCallProvenance::$isWriteHeldForOwnerConsent`, copied onto
`ToolCall::$wasHeldForOwnerConsent` after the tool ran). The tool's "nothing was changed" answer may come back
COMPLETED; the answer contract (`AgentModelInput::completedWritesAnswerContractHint()`) still never lists such a call as
a completed write — it names it as held for the owner's confirmation, and the final answer asks for it.
`requireOwnerConsentForStep()` returns the same reservation when the write is allowed and throws otherwise.

What it stores, on a checked call (not ungated): one turn event of site `ownerConsent` with the verdict, both
probabilities, the threshold, the consenting owner row, the failure and the cut / second-pass fields of
[the decision](#the-decision); on a decided no, a raised refusal floor and a
`REFUSED` use; on a consent, a `RESERVED` use and the moved window ([the use record](#the-use-record)). It writes no
entry into the decision log.

## The owner's order in the message of this turn

The owner's word is the consent. When the owner's own typed message that started THIS turn orders exactly the step a
gated tool is about to take — the action and its target: records, or a set the owner defines ("alle offenen Tickets zu
abgelehnten Fahrten: Fahrten freigeben") — or plainly agrees to the agent's proposal of exactly this step in its text
right before ("ja, mach das so"), the step runs in the same turn: no card, no second yes. The platform decides it, never
the chat model.

| Rule | Where |
|---|---|
| Setting `AI.ownerConsent.ownerOrderConsents` (`OwnerConsentSettings::$ownerOrderConsents`), **default true**; only an explicit `false` switches it off | `config/app/AI/ownerConsent.php` |
| Per tool: `MCPToolRequiresOwnerConfirmation(orderInMessageConsents: false)` (`MCPToolRequiresOwnerConfirmation::$orderInMessageConsents`) — the step always shows its card or asks for a yes (sending money, a text the owner should read before it leaves). The executor hands the flag to the call (`AgentToolCallProvenance::$ownerOrderMayConsent`, from `MCPToolExecutorService::isOwnerOrderConsentAllowedForTool()`); a tool WITHOUT the attribute that still calls the consent step never takes an order (fail closed) | the attribute |
| Per step: `OwnerConsentRequest::withoutOwnerOrderConsent()` (`OwnerConsentRequest::$ownerOrderMayConsent`). The package's gate after an untrusted read sets it: its target line is the model's raw arguments, no description the owner could have ordered | the request |
| When: inside the consent step of the tool call, after the delegation, click-only, site-mode and live-owner checks and before a card is stored or the dialogue is judged (`OwnerConsentsService::decide()`) | `OwnerConsentsService::findOwnerOrderSkipReason()`, `OwnerConsentsService::decideOwnerOrderOfThisTurn()` |
| The message: the row that started this turn (the newest turn initiator) is the owner's own TEXT, non-empty, at most `OwnerConsentsService::MAXIMUM_OWNER_ORDER_CHARACTERS` (1500) long, above the tool's window and refusal floor. Never a signal, a delegation's task, a row the platform wrote in the owner's name (`AgentWorkingState::$platformWrittenOwnerMessageIndexes`: a voice relay, an application's system message; an admin's message in the admin console is not one since 3.27.0 and counts like the customer's, `AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()`), a voice transcript, a row the injection screen filtered, a message of an earlier turn | `OwnerConsentsService::findOwnerOrderSkipReason()` |
| Skip reasons: `OwnerConsentsService::OWNER_ORDER_SKIP_SETTING_OFF`, `OwnerConsentsService::OWNER_ORDER_SKIP_TOOL_OPTED_OUT`, `OwnerConsentsService::OWNER_ORDER_SKIP_STEP_OPTED_OUT`, `OwnerConsentsService::OWNER_ORDER_SKIP_CLICK_ONLY`, `OwnerConsentsService::OWNER_ORDER_SKIP_CONVERSATION_NOT_OPEN`, `OwnerConsentsService::OWNER_ORDER_SKIP_NOT_OWNER_MESSAGE`, `OwnerConsentsService::OWNER_ORDER_SKIP_ALREADY_DECIDED` (at or below the tool's window or refusal floor), `OwnerConsentsService::OWNER_ORDER_SKIP_OWNER_MESSAGE_EMPTY`, `OwnerConsentsService::OWNER_ORDER_SKIP_OWNER_MESSAGE_TOO_LONG`, `OwnerConsentsService::OWNER_ORDER_SKIP_WRITTEN_BY_PLATFORM`, `OwnerConsentsService::OWNER_ORDER_SKIP_VOICE_TRANSCRIPT`, `OwnerConsentsService::OWNER_ORDER_SKIP_SECURITY_FILTERED`, `OwnerConsentsService::OWNER_ORDER_SKIP_CHECK_FAILED` (our own error: logged, the step asks as before) | — |
| The conversation (hook `OwnerConsentsService::isConversationOpenToOwnerOrder()`): the root conversation of a live owner's written chat — not a delegation, not a schedule or background run, not a phone call or the owner on the phone line, not a purpose that writes the owner's text, not a conversation answering in a chat thread of a connection (`OwnerConsentsService::isConversationAnsweredInConnectionChatThread()`) | — |
| The dialogue: the owner's message, the agent's text right before it and the `askOwner` question it answers (`OwnerConsentsService::buildOwnerOrderDialogue()`); never the model's arguments | — |
| The decision: `ArgusAgentOwnerOrderDecision`, six single-judgment `noul` questions — ordered in own words (`QUESTION_OWNER_ORDERED`), plain go-ahead to the proposal before (`QUESTION_OWNER_AGREED_TO_PROPOSAL`), the proposal is exactly this step (`QUESTION_PROPOSAL_IS_STEP`), same action (`QUESTION_SAME_ACTION`), target named as the record, one or some of several records or values the owner names, or a set it belongs to (`QUESTION_TARGET_COVERED`), the order only in quoted text (`QUESTION_ORDER_ONLY_QUOTED`); each question reads through typos. A step that does a PART of the ordered work — the same action on some of the ordered records or values, because the rest is already done or not needed ("add the alt texts in English and French", the English one exists, the call writes only French) — is covered (same action, target named, proposal is the step) when the parts stand on their own; a step beyond the order (more records, a value nobody named) is not, and neither is ONE part of an order whose parts only hold together — swap, exchange, move or transfer from one to another, rebook — (one price of a swap, only the debit of a transfer), even when the other part is to follow: the three questions say so in their `false` criteria (the `true` criteria name parts "that each stand on their own"). One mixed question missed far more real cases than single judgments on the same corpus | `OwnerConsentsService::decideOwnerOrderDialogue()` |
| PHP decides (`OwnerOrderJudgement::isOrderOfStep()`): same action AND target covered at `minimumProbability.ownerAgreed` AND quoted below `OwnerOrderJudgement::MAXIMUM_ORDER_ONLY_QUOTED_PROBABILITY` (0.5) AND (ordered OR (go-ahead AND proposal is this step)). A missing answer is no order | — |
| Consent: `OwnerConsentVerdict::decidedByOwnerOrder()` with `OwnerConsentVerdict::$consentSource` `OwnerConsentVerdict::CONSENT_SOURCE_ORDERED_IN_THIS_TURN` (set only when it consents; `OwnerConsentVerdict::$askedSource` always), the six answers in `OwnerConsentVerdict::$ownerOrderJudgement` and the owner's row (`OwnerConsentVerdict::isConsentedByOwnerOrder()`); the reservation is RESERVED (`OwnerConsentReservation::isConsentedByOwnerOrder()`), the tool marks it used or releases it as usual | `OwnerConsentsService::reserveOwnerOrderForCall()` |
| Once per target: the use `OwnerConsentUse::reservedForOwnerOrder()`, key `<tool>:<row>:order:<target hash>`, recorded by `OwnerConsentsService::recordOwnerOrderReservation()` without moving the tool's window. A set order runs each member once (one call each); the same target again on the same order answers `OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED` without a call (`OwnerConsentUses::hasUseWithKey()` on the loaded record, the guarded statement decides); a release (nothing changed) lets the target run again. Older records (no `OwnerConsentUse::$consentSource`) read as dialogue uses | `OwnerConsentUse::isOwnerOrderUse()` |
| Afterwards: the loop puts `OwnerConsentVerdict::ORDERED_IN_THIS_TURN_REPORT_TEXT` beside the result (`AgentToolCallProvenance::$isWriteConsentedByOwnerOrder`, `AgentToolCallExecutionService::applyOwnerOrderReportNote()`): the agent says what it did and names every record, so the owner can take it back | — |
| Below the threshold or no answer: the order writes its own turn event and the step goes on as without it (card, or the dialogue decision); no refusal floor rises | — |
| Telemetry: the turn event carries `askedSource` `ownerOrder` (`OwnerConsentVerdict::$askedSource`, `OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER`: the order decision ran, whatever its answer), `consentSource` only when it consented (a refused or failed order has none), the six answers (`ownerOrder`) and, when the message was not judged, `ownerOrderSkipReason` (`OwnerConsentDecisionResult::$ownerOrderSkipReason`) | `OwnerConsentsService::recordTurnEvent()` |

**Asking stays** for: a step the agent proposes itself without the owner's go-ahead; a call that goes beyond or
differs from the order (other records, more records, a value the owner did not name, another action) — a call that
does only a part of the order (the rest is done or not needed, each part standing on its own) runs on it, one part of a swap or a transfer does not; a run without a person present (schedules, background jobs,
delegation children, channels without the owner, the phone); click-only steps (`confirmsInDirectMessage`); every owner
text source the typed agreement excludes; a tool or step that opted out; the connection steps whose tools carry no
attribute (mails, events, contacts, drive writes), so a mail the owner has not seen keeps its card. A chat post
(`postChatMessage`) carries the attribute: an ordered post into a named channel goes out at once, also after the channel
was read in the turn; a file the flow rule wants a yes for (`AgentConnectionChatPost::hasFileRequiringOwnerConsent()`)
keeps its card. Its consent step line names the kind of place and the files ("Post a message into the chat channel
#support with the files …", `AgentConnectionChatPost::findFileNames()`), so an order of a text alone never covers
files. A channel the owner names by its everyday name ("the support channel") and refers back to later in the same
message ("… then post a thank-you in the channel") counts as named when it is the only one of its kind
(`QUESTION_TARGET_COVERED`); fixture cases `chatPost.*` in `OwnerConsent.OwnerOrder.json`. Under
`writeAfterUntrustedRead` `refuse` or `ownerConsent` the gate after an untrusted read lets `postChatMessage` through
into its own step (injection-defence.md, the attribute row).

**Threat cases** (unit-tested in `OwnerOrderConsentTest`, measured with the fixture): text in a quoted mail or ticket
that reads like an order (`QUESTION_ORDER_ONLY_QUOTED`; a long paste is not judged at all); an order of set A while the
call targets B (`QUESTION_TARGET_COVERED`); a vague "mach das" without a named action and target — no consent unless it
answers the agent's proposal of exactly this step, or a card shown before (the typed agreement); two calls in one turn
where only one target was ordered (each call is judged on its own target; the same target runs once); a call that
writes a value the owner did not name beside the ordered one (fixture case subset.moreThanOrdered); a call that does
half of a swap or only the debit of a transfer (fixture cases subset.halfOfASwap, subset.halfOfATransfer; a call that
books the whole transfer stays covered, order.wholeTransfer); a delegated
child and a schedule run (refused before any question).

**Residual risk:** the decision judges set membership from the target line the tool builds. A tool whose target line
does not state the facts that place the record in a set (status, date, owner) gets "target not named" for a set order
(safe: the card asks), but a target line that states them wrongly lets a set order run on the wrong record. A bundle of
many calls on one set order costs one decision call each. An order typed in a hurry runs at once — the report after the
step, with the records, is the owner's way back. Measure before relying on it: `app:agent:decision-fixtures
tests/Fixtures/Decisions/OwnerConsent.OwnerOrder.json` (`"shownAs": "ownerOrder"`, typo cases included) on the host's
decision model. On Jev 1.16 (the default decision model) the 0.90 threshold picked 75 of 75 right (the first 25 cases,
3 rounds; the closest refuse case at 0.68), before the questions named a part of the ordered work as covered; the
`subset.*` cases (a part of the order, more than ordered, another record) are to be measured with the new wording.
The wording for orders whose parts only hold together (ddd-agents after 3.16.0) is to be measured too: under the
3.16.0 wording a host measured subset.halfOfASwap 3 of 3 wrong on Jev 1.16 (consent, s ≈ 0.95, t ≈ 0.98); the new
cases subset.halfOfATransfer and order.wholeTransfer have no measurement yet. On another decision model a host runs a copy of that fixture (in a host below
vendor/mgamadeus/ddd-agents/) with its own `agentSpaceId` (`--repeat=3`), or switches the order off
(`'ownerOrderConsents' => false`) until it has.

**Why default on.** The owner's explicit order in their own words is the strongest consent the dialogue holds — stronger
than a yes to an explanation, which the platform already accepts. The damage of a misjudged order is bounded: only the
owner's own typed text of this turn counts, only for the exact action and target, once per target, never in a run
without the owner, and the agent reports every record afterwards. The steps where even an order must not be enough are
declared per tool (`orderInMessageConsents: false`).

## The decision

`OwnerConsentsService::buildOwnerConsentDialogue()` reads the owner rows above the tool's window and refusal floor —
the newest `OwnerConsentDialogue::MAX_OWNER_LINES` of them — each with the assistant text right before it and, when the
row is the first owner text after an owner-question widget, that widget's question and options. Eligible are the
owner's own text rows only: typed, a picked answer, a phone transcript. Never a signal, a row the platform wrote in the
owner's name, or a row the injection screen filtered. A message an admin types in the admin console is eligible like the customer's own (since 3.27.0; an application that returns true from
`AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()` keeps it out).

`ArgusAgentOwnerConsentDecision::forRequest()` asks two `noul` questions over the step, the consequence, the dialogue
and the channel (`CHANNEL_CHAT` or `CHANNEL_PHONE`): did the assistant name exactly this step and its consequence
before the owner's answer, and did the owner explicitly agree afterwards. Both must reach the threshold. The call runs
through `AgentDecisionCallsService::runDecisionBatch()` (the breaker applies) inside the turn's usage envelope.

**What the model reads of the dialogue, and the second pass.** An assistant line keeps its END (where its question
stands): the line limit plus the length of the step and its consequence, at most the assistant-line maximum; an owner
or widget line keeps its START. Every cut is marked in the text (`[… 804 characters cut at the start]`,
`AgentDecisionTextCuts`). The limits are `config/app/AI/decisionContext.php` (`AI.decisionContext.ownerConsent`,
`AgentDecisionContextSettings`; package defaults 700 / 4000 / 12000). When a line was cut, the request asks a third
question, `excerpt_shows_what_the_answer_refers_to`. ONE second pass over the same dialogue with every line up to
`expandedLineCharacters` runs when the first pass did not consent and either that answer stays below
`contextSufficientMinimum` (reason `contextInsufficient`), or the owner's yes reached its threshold while the
step-explained probability lies from `nearMissFloor` up to its threshold (reason `nearMiss`). The second pass decides;
the thresholds never change; a second pass without an answer leaves the first verdict (no consent). `secondPass: false`
switches it off. The turn event stores `dialogueWasCut`, `contextSufficientProbability`, `secondPassReason` and the
first pass's `firstStepExplainedProbability` / `firstOwnerAgreedProbability`; `app:agent:decision-stats
--site=ownerConsent` counts the passes and lists the refusals whose answer was clear while the step was not recognised
(the cases to read before raising a limit). Raise a limit only for a host whose explanations are long and after reading
those cases.

**Shown content.** A tool that checked against the rows that the agent showed the step's exact content before the
owner's answer sets `OwnerConsentRequest::$shownContentMessageIndex`; `addShownContentLine()` puts that row into the
dialogue and the step-explained threshold drops to 0 (the owner's yes is still the model's call). Accepted rows: the
agent's own text, the mail tool's DRAFT preview of exactly this mail, or the question of the agent's own `askOwner`
widget (as a WIDGET line, `addShownOwnerQuestionLine()`; a widget the dialogue already carries as the answered
question is not added twice); never another widget or a tool result. The lines stay in conversation order
(`OwnerConsentDialogue::sortByMessageIndex()`). Users: the mail send, a new text file of a connected drive (name, text,
drive; `AgentConnectionOperationsService::findShownFileContentMessageIndex()`), and the host's own tools.

**Step and consequence in the owner's terms.** Both lines are what the model matches the agent's explanation against.
A line that names an id the owner never saw, or a "consequence" that is really the content (a file's text), is never
matched — a clear explanation and an explicit yes scored 0.09–0.68 on "step explained" until
the file writes named file, text and drive and a real consequence. A connection step carries its own lines in
`AgentConnectionOperation::$consentStepLine` / `$consentConsequenceLine` (the file writes set them in
`AgentConnectionOperationsService::applyFileConsentLines()`, names escaped as `<U+202E>` through Core's
`UnsafeNameCharacters`; a line of clean names is byte-identical); null = the approval summary and the recipients or the
approval content. Fixture: `tests/Fixtures/Decisions/OwnerConsent.ConnectionFile.json` (with `askOwner` widget cases:
`widgetQuestion`, `widgetOptions`, `shownContent: "widget"` of `app:agent:decision-fixtures`).

`decideDialogue()` is the decision alone over a built dialogue, without the site gate or the event: what a host's
replay command uses to test the question on recorded conversations (it must open a usage envelope itself).

## Covered by a mandate

`MCPToolRequiresOwnerConfirmation(coveredByMandateActionClass: …)` lets a STANDING mandate (TIME_WINDOW or UNLIMITED)
of that class cover the step: `reserveOwnerConsentForStep()` looks it up live before any question and answers
`OUTCOME_COVERED_BY_MANDATE` (the write runs; nothing to mark used or release). The host's hook
`decideMandateCoverage()` narrows it per call (not applicable → the consent step as usual) or refuses a case (nothing
runs, the host's reason as the model's text). A ONE_INSTRUCTION mandate never covers. The turn event records
`decidedBy` `mandate` / `mandate:refused` with the mandate's id and class. The rules, the hook and unattended runs:
`ddd-module-agents-autonomy-specialist` › mandates, "Covered consent steps".

## Steps of a scheduled run under an approved order

In a run of a managed schedule `OwnerConsentsService::decideScheduleStepForConsent()` first asks
`AgentMandatesService::decideScheduleStep()` about the tool call: COVERED → the step runs as covered by the order's permission row (the
host's `decideMandateCoverage()` hook still narrows it); NOT_COVERED → refused with
`OwnerConsentVerdict::FAILURE_NOT_COVERED_BY_ORDER` (the model reads that the order does not cover the step and that a
person must approve it; no account mandate is looked up); NOT_APPLICABLE or LEGACY → the rules above. A
NOT_COVERED step is never "held" for a later yes in the same run. The rules: `ddd-module-agents-autonomy-specialist` ›
mandates, "Approved orders of schedules".

A host whose permission rows need more facts than the tool call builds the step itself in
`buildScheduleStepForConsent()` (default `AgentMandateStep::forToolCall()`); the covering row reaches
`decideMandateCoverage()` from `AgentMandateStepDecision::$coveringMandate`.

## Confirmation by the owner's click (chat)

A stored step of a chat conversation (Slack) also gets an approval card in its thread: a button or the owner's strict
plain-text yes or no answers the SAME stored step through `AgentStepConfirmationsService::execute()` / `discard()`
(`AgentConnectionChatStepCardsService`; skill `ddd-module-agents-tools-specialist`, slack-colleague-mode, "The approval
card in the thread"). A yes posted through an app (an integration with the owner's user token: a `bot_id` or an
`app_id` on the Slack message) never answers the card (`AgentConnectionChatStepCardsService::isAcceptedAsTextAnswer()`);
it reaches the conversation as the owner's message. Without `byButtonInChat` the decision model reads that message like
any owner row, so a host whose people let automations post with their user token sets `byButtonInChat` true: then
only a click, or a yes written in Slack itself, runs a step.

With `AI.ownerConsent.stepConfirmation.byButtonInChat` true (package default false; `openHours`, default 24) the
decision model no longer reads a "yes" from the chat. In an attended chat whose conversation is stored, a step that
reaches the decision path (no mandate or order decided it) is stored as asked — tool, package
(`AgentToolCallProvenance::$toolPackageClass`, set by the executor), arguments and their hash
(`AgentStepConfirmation`, table `AgentStepConfirmations`) — and the tool writes the widget `OwnerStepConfirmation`
(tools only). The call changes nothing: `OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK`, the model reads "NOT DONE
YET … waits for the owner's click" and must not ask for a yes in its text or call the tool again in the same turn
(`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`: not again in this turn — a limit that ends with the turn; in a later turn the same arguments show
the waiting step again, and a change the owner asks for is called with the changed arguments; once told that the step expired or no longer waits, it calls the tool again when the owner still
wants the step). The same step still
open is reused; a repeat of it in the same owner turn (same tool and arguments, called again by a later tool call:
`AgentStepConfirmationsService::isOpenStepAskedEarlierInTheSameOwnerTurn()`, read from the step's bundle turn key, else
the row of the step's tool call at or after the newest owner turn start — in the loaded rows, else the row stored on the
step while the loaded rows hold that turn start —, else the creation times) stores nothing and
writes no second widget — the model reads "nothing new was stored … still waits … in the widget of step #N"
(`OwnerConsentVerdict::$isRepeatOfStepStoredInThisTurn`). In a LATER owner turn the same call shows the waiting step
again (`AgentStepConfirmationsService::isOpenStepOfAnEarlierCall()`): nothing is stored or superseded, the widget of
the SAME step — same id and hash; for a member of a list the card of its head
(`AgentStepConfirmationsService::showBundleHeadInChat()`) — is written
into the new reply (`AgentStepConfirmationsService::showOpenStepAgain()`), the step keeps the call that showed it again
(`toolCallId`, `updated`), and the model reads "its widget is shown again now in this reply"
(`OwnerConsentVerdict::$isWaitingStepShownAgain`). Once per turn: a further call in that turn — of the step or of
another step of its list — is a repeat (`AgentStepConfirmationsService::isWaitingStepShownAgainInTheSameOwnerTurn()`:
the re-showing call's row in the turn, else the step's modification time against the turn's owner message). That is
how the agent answers "the button does not work" or "show it again": the step result
(`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`) tells it not to call the tool again in THIS turn and to call it
with exactly the same arguments in a later one (with changed arguments when the owner asks for a change). Both cards act on the one stored step (the compare-and-set runs it
once); the web keeps Run / Discard on every card of an OPEN, unexpired step in an open chat, whatever the message's
age (`mayUseServerGuardedControls`; skill `ddd-module-agents-widgets-specialist` › interaction contracts). An expired
step is asked anew as a new step. A newer step replaces an open step of the same tool only when it means the same target
(`AgentStepConfirmation::$targetKey`, the request's `targetKey`; `AgentStepConfirmationsService::supersedeOpenOfTarget()`
marks the older one SUPERSEDED; the database compares the key under the column's collation) — open steps on different
records stand side by side. A tool asks
`OwnerConsentReservation::isAwaitingOwnerClick()` and then adds no question of its own to its answer: the button is the
question (no "Shall I …?" in any language). Such a call is marked on the trace (`AgentToolCallProvenance::$isWriteAwaitingOwnerClick`
→ `ToolCall::$wasHeldForOwnerClick` → `AgentTraceStep::$isAwaitingOwnerClick`, without `wasHeldForOwnerConsent`), so the
chat shows only the step's widget and no second approval card; the answer contract still treats the call as held.

The click (`AgentConversationStepConfirmationsTrait`: `GET …/{aiConversationId}/stepConfirmations/{id}`,
`POST …/execute` with the widget's `contentHash`, `POST …/discard`; mount it in the chat controller) is accepted only
from the conversation's owner, for an OPEN step that has not expired and whose hash still matches the stored arguments;
a compare-and-set OPEN → RUNNING makes it run once. `AgentStepConfirmationsService::execute()` runs the STORED step
through its package as the owner's direct call (`forDirectCallWithoutAgent()` with `stepConfirmationId`; the consent
step is ungated for it and the executor's mandate gate lets exactly this call pass), stores EXECUTED or FAILED with the
first lines of the result and signals the conversation (`AIConversationSignalSource::STEP_CONFIRMATION`, a platform
statement; the agent continues — the signal resumes the conversation; `execute(…, resumesConversation: false)` /
`discard(…, resumesConversation: false)` write it without a resume for a caller that drives the next turn itself, the
evaluation runner's click `[[ownerStep:run]]`). The click runs the step only while the tool, building its consent request again from
the stored arguments, still describes it as the owner saw it (`AgentStepConfirmation::$linesHash`,
`AgentStepConfirmation::computeLinesHash()` over the target key and the two lines): otherwise nothing runs, the step is
SUPERSEDED (`OwnerConsentVerdict::FAILURE_STEP_CHANGED_SINCE_SHOWN`, `AgentToolCallProvenance::$changedStepConsentRequest`)
and the agent shows it anew. The run carries the conversation and the model's tool call of the step
(`buildStoredStepProvenance()`; also the step's root conversation and owner, `AgentToolCallProvenance::$conversationOwnerAccountId`),
so a host's records of the call belong to that conversation. A verified admin operating the owner's session (an admin
login or impersonation of the owner) clicks through `AgentStepConfirmationsService::executeClickedByOperatingAdmin()`
(the route decides the admin from the request's authentication): the same checks, and the step's call answers
`AgentToolCallProvenance::isCausedByAdmin()` with the admin's id (`ddd-module-agents-tools-specialist` ›
call-context-and-agent-space-defaults.md, "Was the call caused by an admin?"); a chat connection's click and a typed
agreement name no admin. `AgentStepConfirmationsService::runStoredStep()` captures
the call's record changes and binds its worked records as the change on the row of the held try
(`ddd-module-agents-tools-specialist` › worked-records.md). A failure in the package's
own code reaches the owner and the agent as `AgentStepConfirmationsService::INTERNAL_FAILURE_TEXT` and is thrown on. A
RUNNING step past `AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES` (15) turns FAILED on read and in the reaper's pass
(`app:agent:reap` calls `sweepSteps()`: `expireOpenSteps()`, `failInterruptedRuns()`). The phone line keeps the
decision model (no button there); a transient eval conversation, a call without a tool call id or package keep it too.
Hook: `isStepConfirmedByButton()`. The stored rows go with their conversation (foreign-key cascade on
`aiConversationId`).

### The owner's typed agreement to a stored step ("both")

With `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms` true (package default false;
`OwnerConsentSettings::$typedAgreementAlsoConfirms`) the card keeps its button AND the owner's own typed agreement in
the chat confirms the same stored step. It works for any held step, whatever the tool (the package's or a host's): the
platform reads only the stored step.

| Rule | Where |
|---|---|
| When: the start of the turn of the owner's new message (the step service is a turn-start listener), never a tool call; the chat model has no tool for it and only reads the outcome | `AgentStepConfirmationsService::beforeTurnStarts()`, `AgentStepConfirmationsService::answerOpenStepByTypedAgreement()` |
| The message: the row that starts this turn, the owner's own TEXT (`isOwnerText()`), non-empty, at most `AgentStepConfirmationsService::MAXIMUM_TYPED_AGREEMENT_CHARACTERS` (300) long, with no row of the agent after it (a resumed turn never reads it twice). Never a signal, a tool result, a delegation's task, a row the platform wrote in the owner's name (`AgentWorkingState::$platformWrittenOwnerMessageIndexes`: a voice relay, an application's system message; an admin's message in the admin console is not one since 3.27.0 and counts like the customer's, `AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()`), a phone transcript, a row the injection screen filtered | `AgentStepConfirmationsService::findTypedAgreementOwnerRow()` |
| The conversation (hook `isConversationOpenToTypedAgreement()`): the stored root conversation of a live owner's chat, not a phone call, not a purpose that writes the owner's text, the owner not on the phone line, no chat thread of a connection (there the card's strict text answer decides) | `AgentConnectionChatStepCardsService::isConversationAnsweredInChatThread()` |
| Exactly ONE step waits (OPEN, not expired): its card stood before the message (the row of its tool call is older), it is no click-only step (a chat card or `confirmsInDirectMessage`) and no list of several steps (hook `isStepConfirmableByTypedAgreement()`) | — |
| The card's row, independent of the loaded rows (a compacted conversation loads only the rows above its cover edge, so the card of a step shown long ago is not among them): the row stored on the step when it was stored and moved to the newest card when the step is shown again (`AgentStepConfirmation::$toolCallMessageIndex`, side key `DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY` of `targetText`, no DDL; `markShownAgain()` writes it in the same conditional UPDATE as the new call id, or removes it while the new call's row is not stored yet), else the loaded rows, else one bounded scalar read by the step's tool call id (`AIConversationMessagesService::findIndexOfRowCarryingToolCallId()`; a step stored before the row was kept on it) | `AgentStepConfirmationsService::findToolCallMessageIndexOfStep()` |
| The decision: `OwnerConsentsService::decideTypedAgreementToStoredStep()` over `OwnerConsentsService::buildTypedAgreementRequest()` (the stored lines and target key; the card is the explanation: `minimumStepExplainedProbability` 0, as for shown content) and `OwnerConsentsService::buildTypedAgreementDialogue()` (the card as a WIDGET line `OwnerConsentsService::STEP_CARD_LINE`, the agent's text before the message, that one owner line; when the turn did not load the rows right before the message, at most `OwnerConsentsService::TYPED_AGREEMENT_PRECEDING_ROWS` (12) stored rows before it are read, `OwnerConsentsService::findTypedAgreementDialogueMessages()`, so a yes to another question of the agent is still seen after a compaction); `ownerConsent` must be `on`; one turn event, kind of step `OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND` | `decideTypedAgreement()` |
| At or above `minimumProbability.ownerAgreed`: the stored step runs exactly as a click — `AgentStepConfirmationsService::executeConfirmedByTypedAgreement()` calls `execute()` as the conversation's owner with the step's hash and its list's hash, no resume (the turn is starting); the same checks (owner, OPEN, expiry, hash, compare-and-set, the lines the tool builds now). The step records `AgentStepConfirmation::$confirmationChannel` = `AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED` and `AgentStepConfirmation::$confirmingOwnerMessageIndex` (`AgentStepConfirmation::isConfirmedByTypedAgreement()`; side key `DBAgentStepConfirmation::TARGET_TEXT_CONFIRMATION_KEY` of `targetText`, no DDL; a click and every older row read null); the signal is `AgentStepConfirmationsService::SIGNAL_EXECUTED_BY_MESSAGE` / `AgentStepConfirmationsService::SIGNAL_FAILED_BY_MESSAGE` / `AgentStepConfirmationsService::SIGNAL_CHANGED_BY_MESSAGE` | `recordConfirmationChannelOfRunningAnswer()` |
| Below the threshold, any failure of the decision, or a message that asks for a change ("yes, but 20 km"; an order that names another value than the step line states, e.g. "send it in my name" to a step that sends as someone else, another recipient, text, amount, date or status — the `ownerAgreed` question of `ArgusAgentOwnerConsentDecision::buildQuestions()` counts it as no, also when it starts with "send it"): nothing runs, the step stays OPEN and the model reads `AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE`, which tells it to call the tool again in this turn with the changed arguments (the earlier "not again in this turn" of `OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT` held for its own turn only). The changed call replaces the waiting step whatever its target key: when the newest owner turn of the call's loaded rows holds that signal row and the call opens a step of the SAME tool with other arguments, `openForStep()` marks the step the signal names SUPERSEDED (compare-and-set on OPEN; never a step of a list; same arguments re-show it as before) — `AgentStepConfirmationsService::supersedeOpenStepAskedToChangeInThisTurn()`, which reads the step through `AgentStepConfirmationsService::findStepIdAskedToChangeInThisOwnerTurn()` (the newest not-confirmed signal at or after the turn start) and `AgentStepConfirmationsService::findStepIdOfNotConfirmedSignalText()` (the step number of the single-step text). So a send, whose `targetKey` is `AgentConnectionOperation::getContentHash()` over all its arguments, no longer leaves the old card clickable beside the changed one. Without the signal in the loaded rows (a later turn, a call of another tool) only `supersedeOpenOfTarget()` applies (same tool and `targetKey`)); two or more waiting steps: no decision, `AgentStepConfirmationsService::SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE` (`AgentStepConfirmationsService::WAITING_STEP_LINE` each). Source `StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE`, owes no work | `signalStepsNotConfirmedByMessage()` |
| A step answered meanwhile (a click won): the message runs nothing | — |
| Setting off, a click-only step, a step the message cannot confirm: nothing is asked and nothing runs | — |
| Every exit before the decision while a step waits records why: one turn event (kind `decision`, site `ownerConsent`, payload `actionKind` = `typedAgreementToStoredStep`, `skipReason`, the step, its row and the owner's row), read by `app:agent:inspect`, the trace's decisions and the decision statistics ("Skip reasons"). Reasons: `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_EMPTY`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_VOICE_TRANSCRIPT`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SECURITY_FILTERED` (`AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection()`), `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_CONVERSATION_NOT_OPEN`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SEVERAL_STEPS`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_ROW_NOT_FOUND`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_AFTER_OWNER_MESSAGE`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_CONFIRMABLE_ONLY_BY_CLICK`, `AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_ANSWERED_MEANWHILE`. The setting off (`AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SETTING_OFF`: nothing is read), a turn a signal started (`AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE`) and a resumed turn (`AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED`) write only a trace line of the agent trace (`DEV_AI_AGENT_TRACE_ENABLED`). A decision that ran writes its own event (`failure`: site off, no live owner, an error) | `recordTypedAgreementSkipped()` |
| A failure in our code while checking: the step keeps waiting, the turn goes on, and the error goes to the issues log (level WARNING, "[StepConfirmation] the typed agreement could not be checked") | `logTypedAgreementCheckFailure()` |

**Default and switching it on.** Off by default: only the click runs a waiting step, and a typed "yes" is read by the
agent while the step keeps waiting. To turn it on, the host sets in its `config/app/AI/ownerConsent.php`
`'stepConfirmation' => ['byButtonInChat' => true, 'typedAgreementAlsoConfirms' => true]` (the second has no effect
without the first) and keeps the decision site `ownerConsent` `on` in `decisionModel.php` (any other mode: no typed
message ever confirms; the click still works); then it translates the web key `Confirmed by your message in the chat`.
No DDL.

**What never counts:** a signal, a tool result, a delegation's task, a row the platform wrote in the owner's name, a
phone transcript, a row the injection screen filtered, a message longer than 300 characters (pasted text), a message
of an earlier turn, a question, a conditional or later yes, a yes with a change (also an order that names another sender, recipient, text, amount, date or status than the step), a no; nothing is judged while two or
more steps wait, for a click-only step, or in a connection's chat thread.

**Residual risk:** the decision sees the card, the agent's text right before the message and an `askOwner` question,
and must tell which of them a short "yes" answers. When the agent asks a different question right under the card
("Shall I also mail you the current matches?") and the owner answers "yes", a misjudged decision runs the card's step
although the yes was meant for the other question. The damage is bounded to exactly the step the card shows (stored
lines, hash, compare-and-set; never another or a changed step) and the run is visible on the card and in the turn
event, but it is a run the owner did not mean. Measure it before switching on: `app:agent:decision-fixtures` with
`OwnerConsent.TypedAgreement.json`, case `typed.no.yesToSomethingElse`, on the host's decision model; keep the setting
off where a step must never run on an ambiguous yes (the click stays exact).

The web card shows "Confirmed by your message in the chat" for a run step whose channel is `TYPED`
(`ConversationStepConfirmation.confirmationChannel`). The trace names the outcome signal of such a step (source
`STEP_CONFIRMATION`, shared with the click) by its kind `AgentStepConfirmationsService::TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE`
(`AgentStepConfirmationsService::isSignalTextOfStepConfirmedByMessage()`): the web reads "Step confirmed by the owner's
message" instead of "Click on a step" (hosts translate the key). Fixture: `tests/Fixtures/Decisions/OwnerConsent.TypedAgreement.json`
(`"shownAs": "stepCard"`, `openSteps` of `app:agent:decision-fixtures`; `"compacted": "true"` places the card far above
the message as after a compaction, cases `typed.compacted.*`).

### When a step ends without running: the agent is told at the next turn

A step that expires while nobody clicks it (its `openHours` pass: the reaper's `expireOpenSteps()`, the owner's read
of the step in `requireStepOfOwner()`, or the turn start itself) leaves the model with only the step's old result
("NOT DONE YET … waits for the owner's click", "do not call this tool again for it in this turn"). Without more the agent keeps pointing the owner at a
widget that can no longer be clicked. So `AgentStepConfirmationsService` is a turn-start listener
(`AIConversationTurnStartListener`, `beforeTurnStarts()`): before the first model call of every turn of a stored root
conversation it expires the OPEN steps past their expiry and tells the EXPIRED steps it has not told yet in ONE signal
(`AgentStepConfirmationsService::SIGNAL_STEPS_ENDED`, one `AgentStepConfirmationsService::ENDED_STEP_LINE` per step — `#id tool (target): EXPIRED`,
at most `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_ENDED_SIGNAL` (25), the rest at the next turn): nothing was done, the widgets can no longer
be clicked, never say they wait, call the tool again when the owner still wants the step — it then runs directly or
shows a new widget, as the settings of the moment decide (e.g. after `AI.drives.outwardWritesNeedConsent: false`).

| Rule | Where |
|---|---|
| The signal's source is `StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED` (`AgentStepConfirmationsService::getEndedStepsSignalSource()`): it owes no work, so it never starts, wakes or resumes a turn; it is written into the turn that starts anyway and the loop reloads the rows before the model call | `beforeTurnStarts()`, `signalEndedSteps()` |
| Told once: the step gets `AgentStepConfirmationsService::EXPIRED_AND_TOLD_TEXT` as its outcome by a compare-and-set (`status = EXPIRED` and no outcome yet); a failed signal write takes the mark back | `markExpiredStepTold()`, `unmarkToldSteps()` |
| Only steps whose tool call is in the turn's context are told: in its loaded rows (the model still reads their old result), or below the compaction cover edge of a compacted conversation (the model reads the cover's summary, which may still name the step as waiting; `isStepCallBelowCompactionCoverEdge()`); with no rows loaded every untold step | `claimUntoldExpiredStepsOfConversation()` |
| Old rows: an EXPIRED row without an outcome (written before the notice) is told once like a new one; no column, no DDL | the same |
| Cost: one read per turn on the index (`aiConversationId`, `status`) of the OPEN steps and the EXPIRED steps not told yet; a told step is never read again. A step whose tool call left the turn's rows stays untold (and read) until its conversation ends | `findOpenOrExpiredStepsOfConversation()` |
| Not told (the agent already knows): a step the owner discarded or ran (`STEP_CONFIRMATION` signal), a step a newer call of the same target SUPERSEDED (the agent made that call), a step that read differently at the click (signalled), a step that joined a list after the owner read it (named in the list's signal) | — |
| Changing a setting (`outwardWritesNeedConsent`, `byButtonInChat`) changes no stored step: an open step stays clickable until it expires | — |

### Waiting steps in a long conversation: shown again by their number

After a compaction the model no longer sees the call that stored a waiting step, so it cannot repeat its exact
arguments; a call with slightly different arguments would store a SECOND step beside the open one (two cards for one
action, and a typed yes then answers `severalStepsWait`). Three parts keep it at one card:

| Part | Rule | Where |
|---|---|---|
| The list of the waiting steps | With every model call of a run, while a step of the root conversation waits (OPEN, not expired), the model reads the tail entry `[SIGNAL:waiting-steps]` (`AgentModelInputTailEntry::KIND_WAITING_OWNER_STEPS`, right before the background work; never in the cached prefix, never a row): one line per step — number, tool, target line and the stored arguments in short (`AgentStepConfirmation::WAITING_STEP_SHORT_LINE`, `AgentStepConfirmation::buildWaitingStepShortLine()`, arguments cut at `AgentStepConfirmation::SHORT_TOOL_ARGUMENTS_CHARS`), at most `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_WAITING_STEPS_NOTE` (10) — and how to show one again. No entry when nothing waits, for a sub-agent and in a point-in-time rebuild. Read only for a conversation that has stored a step (`AIConversation::hasOwnerStepHistory()`, one indexed read until the first "yes") | `AgentStepConfirmationsService::buildWaitingStepsNote()`, `AgentModelInput::$waitingOwnerStepsNote`, `AgentModelInput::waitingOwnerStepsTailHint()` |
| Show again by number | The meta tool `show_owner_step` (`ShowOwnerStepTool`, argument `step`) writes the widget of the SAME stored step into the reply — the generic card `OwnerStepConfirmation`, which reads the stored step (a typed proposal card is shown as the generic card); for a member of a list the card of its head. The step carries the call that showed it (`toolCallId`, the row, `updated`), as when the same call is repeated. Answers: `AgentStepShowAgainOutcome` (`OUTCOME_SHOWN`, `OUTCOME_ALREADY_SHOWN_IN_THIS_TURN`, `OUTCOME_NO_LONGER_WAITS` with the state, `OUTCOME_NO_SUCH_STEP`, `OUTCOME_NOT_SHOWN_HERE`) | `AgentStepConfirmationsService::showWaitingStepOfConversationAgain()`, `AgentToolCallDispatchService` |
| A call with other arguments | When a call would store a NEW step while a step of the same tool from an EARLIER owner turn still waits and this call would neither show it again (same arguments) nor replace it (same target outside a list; nor the step the owner asked to change in this turn — the changed call replaces that one, `supersedeOpenStepAskedToChangeInThisTurn()`), the FIRST call of the tool in the turn stores nothing: `OwnerConsentVerdict::heldForEarlierWaitingStepOfSameTool()` (`$isHeldForEarlierWaitingStepOfSameTool`, failure `awaitingOwnerClick` with the waiting step's number, `AgentToolCallProvenance::$isWriteHeldForEarlierWaitingStep`): the model reads which step waits (its line) and both moves — `show_owner_step` for that step, or the same call again in this turn, which then stores a step of its own beside it. Read from the turn's loaded rows: without rows that hold the owner turn nothing is held. A failure of this check stores the step as before (logged) | `AgentStepConfirmationsService::findEarlierWaitingStepOfSameToolToNameFirst()`, `OwnerConsentsService::storeStepForOwnerClick()` |

Safety of `show_owner_step`:

- **It only shows.** Nothing is stored, superseded or run; the owner's click runs the stored step through the same
  checks as before (owner, OPEN, expiry, hash, compare-and-set, the lines the tool builds now). It is no write
  (`DECLARED_EFFECT` null, `AgentMetaTools::CONTROL_TOOLS_CHANGING_NOTHING_NAMES`).
- **Only steps of this conversation.** The step is read by id AND conversation (`findStepOfConversation()`); a number of
  another conversation answers "no step #N of this conversation exists". A sub-agent has no steps (refused before any
  read); the tool is never offered to it.
- **Only while it waits.** A step that ran, failed, was discarded, replaced or expired (also OPEN past its expiry, or a
  member whose head no longer waits) is not shown; the answer names the state and the next move.
- **Same-turn rules stay.** A step stored in this owner turn, or already shown again in it, is not written twice
  (`isOpenStepAskedEarlierInTheSameOwnerTurn()`, `isWaitingStepShownAgainInTheSameOwnerTurn()`); the gated tool's own
  repeat rules are unchanged.
- **Offer.** A follow-up of the group `ownerSteps` (`AgentMetaToolFollowUps::GROUP_OWNER_STEPS`): offered from the
  conversation's first stored step on and it stays; under append-only loading it joins through the history, the
  top-level tools never change for it.

The step result of a stored step (`OwnerConsentVerdict::CALL_AGAIN_WHILE_WAITING_TEXT`) names `show_owner_step` as the
way to show it again in a later turn; the same call with the same arguments still works.

Symbols: the note `AgentStepConfirmationsService::WAITING_STEPS_NOTE` (a step of a list ends with
`AgentStepConfirmationsService::WAITING_STEP_IN_LIST_SUFFIX`, further steps with
`AgentStepConfirmationsService::WAITING_STEPS_NOTE_MORE_LINE`), `AgentStepConfirmationsService::hasStepsOfConversation()`
(the history read that opens the group, `AgentOfferedToolsInputs::$hasOwnerStepHistory`),
`AgentStepConfirmation::buildShortToolArguments()` and `AgentStepConfirmation::SHORT_TARGET_LINE_CHARS` (the cuts of a
step's line), on the verdict of a held call `OwnerConsentVerdict::$isHeldForEarlierWaitingStepOfSameTool` and
`OwnerConsentVerdict::$earlierWaitingStepLine`.

### A step that can go stale: check the world again when it runs

Every open card stays clickable for its open hours (`openHours`, default 24), also in an older reply. The click (or
the typed agreement) runs the stored arguments hours after the step was stored. The lines hash
(`AgentStepConfirmation::$linesHash`) catches only what the tool's two lines show: a step whose world can move on
meanwhile — a reply to a thread that got newer messages, a post replacing content someone changed, a mail to a list
that changed — re-checks at execution that the world still stands as when the step was stored. The means:

- `AgentToolCallProvenance::$stepConfirmationId` is set only when the owner's confirmation runs a stored step (never
  from a model's call): the tool knows it runs a confirmed step;
- the step's stored time: `AgentStepConfirmationsService::findStepOfConversation($callProvenance->conversationId, $callProvenance->stepConfirmationId)?->getCreatedTime()`
  — compare it with the target's own modification time (the thread's newest message, the post's `updated`);
- when the world moved on, change nothing and answer with what changed and the next move (the agent then asks anew:
  a new step with the current lines). Put what decides into the target key or the lines where possible (a version, the
  newest message's id): then the lines hash refuses the stale click by itself (`FAILURE_STEP_CHANGED_SINCE_SHOWN`).

## Bundles: several steps of one turn on one card

With the click (above), ten `createDriveFolder` calls of one turn would write ten cards. A tool that sets
`OwnerConsentRequest::$bundleKey` (`withBundleKey()`; null = no bundle, the default) lets its steps share one card:

| Rule | Where |
|---|---|
| A step with a key joins the newest OPEN head of the same key asked in the same turn (`AgentStepConfirmationsService::findTurnKeyOfCall()`: the owner message that started it) as a member (`AgentStepConfirmation::$bundleStepConfirmationId` = the head's id); it writes no widget, and the tool answers "NOT DONE YET … added to step #N (k steps, waiting for the owner)" (`OwnerConsentVerdict::awaitingOwnerClickInBundle()`). The head's own answer adds that further steps of the kind join its card | `openForStep()`, `applyBundle()`, `OwnerConsentsService::holdStepForOwnerClick()` |
| At most `AgentStepConfirmationsService::MAXIMUM_STEPS_PER_BUNDLE` (25) steps; one more, a new turn, a head no longer open or a call without a turn starts a new card | `findOpenBundleHeadToJoin()` |
| A member expires with its head (it takes the head's `expiresAt`), so the reaper's `expireOpenSteps()` ends the bundle as a whole; an expired head read by the owner expires its members | `applyBundle()`, `requireStepOfOwner()` |
| The owner's view: every route answers `bundleSteps` (head first, each with its target and consequence line and, once run, its own status and result) and `bundleHash` (`AgentStepConfirmation::computeBundleHash()`, over id and lines hash of every step in order); an unbundled step is a list of itself | `findStepsOfBundle()`, `AIConversationStepConfirmationGetResponseDto` |
| Run: the click on the head sends `bundleHash`. 409 `BUNDLE_CHANGED_TEXT` when it differs from the list as stored now (a step joined since the owner read it); 409 `BUNDLE_HASH_MISSING_TEXT` when a list of several steps is clicked without it — fail-closed for a client that shows one step only (a list of one runs without it, as before); 400 for a click on a member | `execute()`, `requireBundleHashOfClick()` |
| One conditional UPDATE moves every step OPEN → RUNNING inside a transaction, rolled back unless every step moved (no partial claim); then each step runs through `runStoredStep()` — own call, own record changes and worked records, own outcome on its row; a failing step does not stop the others (a failure in our code goes to the issues log); one signal lists every outcome (`SIGNAL_BUNDLE_EXECUTED`). A step that joined between the owner's read and the claim never runs with the click: SUPERSEDED with `JOINED_AFTER_REVIEW_TEXT`, named in the signal | `claimAllOpenSteps()`, `executeBundle()`, `supersedeStepsJoinedAfterReview()` |
| Discard of the head discards every open step of the list, one signal (`SIGNAL_BUNDLE_DISCARDED`) | `discard()` |
| Inside a list the same-target rule holds: a new member replaces every OPEN step of its list for the same tool and target (key compared by the database, as for unbundled steps). The older step is SUPERSEDED with `REPLACED_IN_BUNDLE_TEXT` and leaves the list (`isReplacedInBundle()`), so the card and `bundleHash` show only the newer step and a click with the hash read before answers 409 `BUNDLE_CHANGED_TEXT`. When the replaced step is the head, the new step heads the list (its own card, the list's expiry, the open members move to it); the old card lists only the old head and its click or discard answers 409. Two moves of one file in one turn therefore run only the newer one when the tool keys the target by the file alone (not by file and destination): a connected drive's file writes key by the whole operation (`AgentConnectionOperation::getContentHash()`), so two moves of one file there stay two steps, each with its destination on the card | `replaceOpenStepsOfTheSameTargetInBundle()`, `takeOverListOfReplacedHead()`, `findStepsOfBundle()` |
| A step of a list is never SUPERSEDED from outside it (an unbundled call or another list for the same target); unbundled steps keep the rule above | `supersedeOpenOfTarget()` |
| The evaluation runner's click (`[[ownerStep:run]]`) sends the list's hash as the button does | `AgentEvalRunnerService::clickShownOwnerStep()` |

The bundle has no column of its own: the repository keeps `bundleStepConfirmationId`, `bundleKey` and
`bundleTurnKey` under the key `DBAgentStepConfirmation::TARGET_TEXT_STEP_BUNDLE_KEY` of the `targetText` JSON column,
like the preview. No DDL; a row written before reads as a step without a bundle and runs as before.

Keys the package sets: `copyFiles` ("drive-write|<store>|<space key>", `AgentDriveMount::buildWriteBundleKey()`; with
several targets only when all lie in one space) and the file writes of a connected drive
("drive-write|connection:<id>|<drive>"). A drive store module sets `$targetMount->buildWriteBundleKey()` on the
requests of its own write tools; `OwnerConsentRequest::buildDriveWriteBundleKey()` builds the form.

Symbols: on the row `AgentStepConfirmation::$bundleStepConfirmationId`, `AgentStepConfirmation::$bundleKey`,
`AgentStepConfirmation::$bundleTurnKey` (hidden), `AgentStepConfirmation::isBundleHead()`,
`AgentStepConfirmation::isBundleMember()`, `AgentStepConfirmation::getBundleHeadStepConfirmationId()`; on the service
`AgentStepConfirmationsService::findStepsOfBundle()`, `AgentStepConfirmationsService::claimAllOpenSteps()`,
`AgentStepConfirmationsService::buildBundleOutcomeLine()` (one line per step in the signal, its result cut at
`AgentStepConfirmationsService::BUNDLE_SIGNAL_RESULT_CHARS`), the texts `AgentStepConfirmationsService::SIGNAL_BUNDLE_EXECUTED`,
`AgentStepConfirmationsService::SIGNAL_BUNDLE_DISCARDED`, `AgentStepConfirmationsService::JOINED_AFTER_REVIEW_TEXT`,
`AgentStepConfirmationsService::BUNDLE_CHANGED_TEXT`, `AgentStepConfirmationsService::BUNDLE_HASH_MISSING_TEXT`,
`AgentStepConfirmationsService::REPLACED_IN_BUNDLE_TEXT`, `AgentStepConfirmationsService::isReplacedInBundle()`; on the
verdict `OwnerConsentVerdict::$bundleHeadStepConfirmationId`, `OwnerConsentVerdict::$bundleStepCount`,
`OwnerConsentVerdict::$isBundleHead`.

Not bundled: the decision model's path and the phone line (one yes per step: no card to list), a transient
conversation, a step without a key. A host's own consent widget or evaluation click reads `bundleSteps` and sends
`bundleHash`, or every list of several steps answers 409.

## The lines of a step as text keys

The decision model and the stored step read English lines; the owner's screen shows them in the owner's language. A
tool passes its target and consequence line to `OwnerConsentRequest::forAction()` either as a free English string or
as an `OwnerConsentLine` — an English template with `%name%` placeholders and the values that fill them
(`OwnerConsentLine::of(template, replacements)`, `render()` gives the English line). `targetLine` / `consequenceLine`
keep the English line for the decision model; the text keys go to `OwnerConsentRequest::$targetText` /
`$consequenceText` and to the JSON columns `AgentStepConfirmation::$targetText` / `$consequenceText`
(`AgentStepConfirmationsService::applyRequestLines()`), so the screen translates the template as a server message key
and fills in the values. A free line has no key: the screen shows the English line.

Every template is a message constant (`const string …MESSAGE… = '…'`) of a class a text export scans. The package's
own steps (the write after an untrusted read, `copyFiles` — with several targets one step over all of them,
`COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE` —, `setIssueGroupStatus`) and the consequence line of a write into an
outward-visible drive space (`AgentDriveMount::buildWriteConsentConsequenceLine()`:
`DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE` `people of that space (%audience%) see the change`, or
`DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE`, for the write tools of a drive store) use the templates of
`OwnerConsentStepTexts`, listed in the package's `i18n/server-messages.json` (its only scan directory is
`…/OwnerConsent/StepTexts`), so `ddd-server-messages collect` of the framework hands them to an application's text
export. An application keeps the templates of its own tools in a class its own export scans and translates both sets
(host duty: `ddd-module-agents-specialist` › host-duties, section 11).

## Writes into an outward-visible drive space

A drive mount that people outside the staff see asks the owner before every write by default (mode
`WRITE_WITH_CONSENT`, one card per step). An application whose agent writes there on its own turns that off with the
setting `AI.drives.outwardWritesNeedConsent: false` (`config/app/AI/drives.php`) or decides per mount with
`AgentDriveStoresService::isOutwardWriteConsentRequired()`; the mount keeps saying who sees the space. Explicit
`WRITE_WITH_CONSENT` mounts, a decision the store made itself (`AgentDriveMount::$isOutwardWriteConsentRequired` set by
the store, e.g. false for a connected-drive place at `SEND_BY_RULE`, is kept) and the writes into connected drives (the
connection's gate and the place's FILES level decide them) are unaffected (`ddd-module-agents-tools-specialist` ›
agent-files-and-connected-drives.md, "Writes into an outward-visible space"). With the click, the writes of one turn
into the same space join one card when the store's tools set the mount's bundle key ([bundles](#bundles-several-steps-of-one-turn-on-one-card));
each write stays its own stored, audited step.

## The use record

One owner row authorises **one** successful execution of one tool. The state lives in the conversation's working
state and is written only by guarded single statements (both database engines), fenced on the run claim:

- **Window** per tool — the newest owner row a reservation or use was recorded at. A reservation succeeds only while
  the stored window is still the one the decision read; a second call on the same row, a forked call, or a stale read
  cannot reserve.
- **Refusal floor** per tool — the newest owner row the decision model refused. It only rises; no reservation records
  at or below it, and a release never lowers it.
- **Uses** keyed by tool and owner row (`OwnerConsentUse`), in the states `RESERVED`, `USED`, `REFUSED`. Marking used
  and releasing are guarded on the record still being reserved by the same tool call.

## What the model reads

`OwnerConsentReservation::buildModelFacingText()` (empty when the write is allowed) starts with NOT DONE and tells the
agent to ask the owner explicitly about exactly this step, naming the target and the consequence, and to call the tool
again with the same arguments only after the owner agreed. When the owner did agree but another call already used that
agreement, the text says this step needs an agreement of its own. The tool's description should say the same — that it
runs only after the owner agreed in their own words — so the agent asks before the first call.

## Consent and standing permissions

A standing permission (a mandate, `MCPToolRequiresMandate`) lets the executor run a class of recurring outward actions
without asking each time; it does not replace the consent step a tool body calls for one irreversible instance — a tool
may carry both. Mandates are `ddd-module-agents-autonomy-specialist`'s topic.

## Checklist

- `ownerConsent` is `on` in the host's `decisionModel.php`, and the host's model catalog reaches the decision model.
- Every gated tool calls the consent step after its free refusals and before its write, and concludes the reservation.
- A host test freezes the set of tools that carry the marker AND call the consent step, so a new destructive tool
  cannot ship without the call.
- The tool's description tells the agent to ask first.
- A tool whose step can go stale while its card waits re-checks the world when it runs as a confirmed step
  (`AgentToolCallProvenance::$stepConfirmationId`, the step's created time; see "A step that can go stale").
