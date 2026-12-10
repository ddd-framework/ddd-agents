# Knowledge check 1.1.4

Version: 1.1.4
Since: v1.1.3

## Changelog entries

- **A tool call the model echoed as text no longer reaches the owner.** A model sometimes wrote a call as visible text (`{"name":"<tool>","arguments":{…}}`, followed by its own commentary) and made the same call for real in the same response; the echo was stored as an assistant text row and shown in the chat. Before the text of a response is stored, the loop now removes such an echo when its name and arguments equal a real call of the same response (arguments compared as decoded JSON, key order irrelevant): bare or in a ```` ```json ```` fence, in the forms `name` + `arguments` (call_tool, Chat Completions, Responses) and `name` + `input` (Messages), several per text, a `call_tool` echo standing for the call it wraps (`AgentEchoedToolCallText`, `AgentEchoedToolCall`, `AgentEchoedToolCalls`, `AIConversationAgentService::removeToolCallsEchoedInText()`). With the echo go its fenced block, or — for a bare echo that starts its paragraph — the rest of its line; prose around an echo, the following lines and the next paragraph stay. A prose head that held only the echo writes no row, like a prose-less tool step. Every wire passes the hook; the live voice transcript does not (it was spoken already). The scan reads at most `AgentEchoedToolCallText::MAX_SCANNED_BYTES` (2 MB) per text, so a long text full of unclosed braces stays cheap. - **An echo without a matching call stays** (no call of that tool in the response, or other arguments) and is never executed; the trace warns. - **New turn event kind `echoedToolCallText`** (always on, `AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT`): one per step with an echo, naming each tool, its outcome (`removed`, `keptNotCalled`, `keptArgumentsDiffer`) and the removed characters; a DEBUG decision step "Echoed tool call" of the turn trace (web label in `web/src/i18n-keys.json`). No schema change: the kind is a value of the existing column. — `ddd-module-agents-loop-specialist` › references/stall-and-final-text.md (section 6a: what is an echo, what goes with it, the one owner-facing text removed on purpose, the scan budget, where the hook applies) and SKILL.md (gotcha "The stored text of a response is not always the model's text", routing row, `description` trigger "a tool call shows as JSON text"), references/architecture-of-a-turn.md and service-map.md; `ddd-module-agents-observability-specialist` › references/trace-and-turn-events.md (the kind `echoedToolCallText`, always on) and turn-trace-and-inspect.md (its DEBUG decision step).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT` | src/Domain/AI/Entities/Conversations/TurnEvents/AIConversationTurnEvent.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `AgentEchoedToolCall` | src/Domain/AI/Entities/Conversations/Agent/EchoedToolCalls/AgentEchoedToolCall.php | .claude/skills/ddd-module-agents-loop-specialist/references/service-map.md |
| `AgentEchoedToolCallText` | src/Domain/AI/Entities/Conversations/Agent/EchoedToolCalls/AgentEchoedToolCallText.php | .claude/skills/ddd-module-agents-loop-specialist/SKILL.md |
| `AgentEchoedToolCalls` | src/Domain/AI/Entities/Conversations/Agent/EchoedToolCalls/AgentEchoedToolCalls.php | .claude/skills/ddd-module-agents-loop-specialist/references/service-map.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-loop-specialist`: the
  `description` gains the trigger "a tool call shows as JSON text" (trimmed elsewhere to stay at 1,024 characters, no
  hash character); its body already had the gotcha and the routing row (feature commit). The observability skill's
  `description` already routes "a step shows no outcome" / turn events; its references name the new kind.
- References and READMEs updated: stall-and-final-text.md section 6a (feature commit; completed by this pass: the
  commentary is the rest of the echo's line, not of its paragraph; the one owner-facing text removed on purpose; the
  scan budget `AgentEchoedToolCallText::MAX_SCANNED_BYTES`; where the hook applies — every wire, no token streaming
  before the store, the live voice transcript not covered). CHANGELOG completed with the same points.
- Checked in the code (adversarial review):
  - (a) Owner-facing text removed by mistake: removal needs the same response to make the call with the same name
    and decoded-equal arguments (list order counts), so an example of another call, of the same tool with other
    arguments, or any JSON in a response without calls stays. The accepted residual case: the model shows the owner
    exactly the call it also makes — then the call is in the chat as its tool-call row (documented). Defect found
    and fixed (separate `fix:` commit, test): a bare echo starting its paragraph took the rest of the PARAGRAPH, so a
    sentence on the next line ("{…}\nAfterwards I send you the list.") was removed; now only the rest of the echo's
    line goes. A nested call form (widget block) is never a candidate; a fenced echo takes only its own fence.
  - (b) Scan cost: unbounded before. Each `{` whose object never closes read up to 64 KB, so a 100 KB text full of
    unclosed braces (code, a stray quote) took about 19 s (measured). Fixed: at most 2 MB of brace matching per text,
    all candidates together (about 50 ms on the same text); balanced code and prose stayed at 1–3 ms. Past the
    budget the rest of the text stays as written (test).
  - (c) Voice and streaming: the text model call is not streamed; `appendTurn()` stores the rows first and the
    realtime signal follows, so a removed echo was never shown. The live voice call stores its own transcript
    sentences (`AgentLiveVoiceSessionsService::appendTranscriptFragment()`), which do not pass the hook — what the
    voice model said was heard already (documented). A voice delegation runs a normal agent turn, which does.
  - (d) Wires: Chat Completions, Responses, Responses with server state and Messages (and the Gemini-native payload
    shape of mgamadeus/ddd-ai) all end in the one `ModelResponse` built by `AIConversationModelCallsService`;
    `appendTurn()` is the only store of a loop response's text (both the final text and the prose head pass the
    hook). Under `call_tool` delivery the real calls are unwrapped before, and an echo is unwrapped the same way. The
    supervisor checkpoint's tool-less admin text row is not covered (no calls in that response, nothing to match).
  - (e) `AgentLiveVoiceSessionDelegationTest::testASecondDelegationIsQueuedAndStartedOnceTheFirstAnswerIsHandedOver`
    is flaky: 1 failure in 5 full-class runs, 1 in 6 filtered runs (`requestChars` 45 instead of 19). Cause: in
    `AgentLiveVoiceSessionsService::startDelegatedAgentTask()`, `composeCallerRequestText()` sets the watermark to now
    BEFORE `closeOpenCallerSentence()` is persisted and remembered (`rememberCallerSentence()` stamps it with a later
    `microtime`); when a millisecond passes in between, the already handed-over sentence counts as new at the next
    delegation. In production it affects only the emptiness check and the trace's `requestChars` (the transcript
    carries the request). Not trivial to fix safely (millisecond watermark design; `keepCompletedSentenceOutOfTheConversation()`
    may hold a sentence back): follow-up, not part of 1.1.4.
- Stale knowledge removed: "the rest of that paragraph" (reference, CHANGELOG, `AgentEchoedToolCall::$removedWithCommentary`
  docblock) now reads "the rest of its line". No symbol renamed or removed.
- `ddd-standards`: no token, secret, setting or foreign-input sink in the diff (the echo is never executed or decoded
  into anything but a comparison).
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "The chat shows `{"name":"saveAssets","arguments":{…}}` as a text bubble next to the real tool call. Where is that
    filtered, and why did one stay?" → `ddd-module-agents-loop-specialist` (stall-and-final-text.md section 6a: kept
    when no call matches; the warning in the log).
  - "What is the DEBUG step 'Echoed tool call' in the turn trace?" → `ddd-module-agents-observability-specialist`
    (trace-and-turn-events.md, kind `echoedToolCallText`).
