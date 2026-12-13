# Knowledge check 2.22.0

Version: 2.22.0
Since: v2.21.0

## Changelog entries

- **fix: the turn's picture count counts saved pictures on every path and every run.** The count of "Pictures of this turn so far" (`AIConversationTurnPictureTotals::$pictureCount`) is now the pictures that were saved (stored or still in the malware scan), on every path: a direct call counts its saved file lines (`ToolCall::countResultSavedFileLines()`, `ToolCall::countSavedFileLinesOfText()`) and its written files, a picture run its verdict's saved file lines or its pictures line plus the files in the scan. A paid picture that could not be saved is in the cost only, also when every save of a call failed. Before, a direct call counted unsaved pictures and a run did not. A continued sub-agent counts the pictures of every run, as its cost already did (`DelegationSubAgentRecord::countPicturesOfRuns()`, `findPictureReferencesOfVerdict()`, `findFilesInTheScanOfVerdict()`). Pictures made by a `delegate` agent task (not a tool run) stay outside the totals: the run's cost holds model and pictures as one sum and the picture rows live in the child's conversation (documented limit). `ToolCall::countResultFileLines()` is unchanged and no longer read by the totals. — .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md › "Picture totals of a turn" (saved pictures only, every run of a continued sub-agent, the agent-task limit); .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md › "Picture totals" (points there, unchanged)
- **feat: tool calls store measured facts, summed per turn.** A tool reports whole numbers of its call (a count, milliseconds, a flag as 0 / 1, key `<package>.<name>`) with `AgentToolCallProvenance::reportMetric()`; the loop stores them on `ToolCall::$metrics` (`ToolCallMetrics` of `ToolCallMetric`, inside the `toolCall` JSON column, no DDL, never on the wire; forked children and background job results carry them through `ToolCall::adoptOutcomeOf()`). The `turnEnd` payload gains `toolCallMetrics` (per key the sum and the reporting calls, `AIConversationTurnMessages::sumToolCallMetrics()`), and `app:agent:inspect <id> --tool-metrics` prints the sums per turn and one line per reporting call (`AgentInspectConversationCommand::buildToolCallMetricLines()`). Nothing to adopt; a package that reports none changes nothing. — .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md › "Tool call metrics" (report, store, adopt, `turnEnd` payload, telemetry only); references/console-commands.md (`--tool-metrics` row); references/turn-trace-and-inspect.md (pointer beside `reportOutcome()`); SKILL.md (description "tool-call outcomes and metrics", question table row)
- No public or protected signature changed (`git diff v2.21.0 -- src`: additions only; `findPictureReferencesOfCurrentRun()` / `findFilesInTheScanOfCurrentRun()` keep their signatures and delegate to the new static readers); the picture count can go down (unsaved pictures) or up (earlier runs of a continued sub-agent) against 2.21.0; `turnEnd` gains a key; `ToolCall` JSON gains `metrics` only when a tool reports. — CHANGELOG › Unreleased › Host / operator (written in this pass)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnMessages::sumToolCallMetrics()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnMessages.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentToolCallProvenance::$reportedMetrics` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentToolCallProvenance::reportMetric()` | src/Domain/AI/Entities/Conversations/Agent/AgentToolCallProvenance.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `DelegationSubAgentRecord::countPicturesOfRuns()` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationSubAgentRecord.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `DelegationSubAgentRecord::findFilesInTheScanOfVerdict()` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationSubAgentRecord.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `DelegationSubAgentRecord::findPictureReferencesOfVerdict()` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationSubAgentRecord.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCall::$metrics` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `ToolCall::RESULT_UNREADABLE_FILE_LINE_PREFIX` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCall::applyReportedMetrics()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `ToolCall::countResultSavedFileLines()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCall::countSavedFileLinesOfText()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `ToolCallMetric` | src/Domain/AI/Entities/Conversations/Messages/Metrics/ToolCallMetric.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `ToolCallMetrics` | src/Domain/AI/Entities/Conversations/Messages/Metrics/ToolCallMetrics.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.21.0..HEAD` (cc50b2c1), `## Unreleased`, the
observability, autonomy and tools skills and their references, against `AgentToolCallProvenance` (`reportMetric()`,
the provenance built per call in `AgentToolCallExecutionService::buildProvenanceOfToolCall()`),
`AgentToolCallExecutionService::runToolCallWithExecutionRecords()`, `ToolCall` (`adoptOutcomeOf()`,
`applyReportedMetrics()`, the wire builders), `AgentToolCallForkJoinService::adoptForkedToolCallOutcome()`,
`AgentToolCallBackgroundJobsService` (the three adoption paths), `AIConversationTurnEventsService` (`turnEnd`),
`AgentInspectConversationCommand`, `ToolCallOutcomeText::normalizeKey()`, `AIConversationTurnMessages`,
`DelegationSubAgentRecord` and `AgentImageGenerationMCPPackage::findTurnPictureTotalsWithCall()`.

- Skills new or updated, their `description` triggers: no new skill. The observability description now names
  "tool-call outcomes and metrics" (in the change; within the limits of `ddd-skill-creator`). No description change
  for the picture fix: the tools and autonomy question-table rows of 2.21.0 still route "the picture count is wrong".
- References and READMEs updated: trace-and-turn-events.md (new section "Tool call metrics", class list),
  console-commands.md (`--tool-metrics`), turn-trace-and-inspect.md (pointer), observability SKILL.md (question table
  row), delegation-and-sub-agents.md ("Picture totals of a turn": saved pictures, every run, the agent-task limit) — all
  in the change; in this pass the CHANGELOG Host / operator part. All 13 new public symbols are named.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The 2.21.0 text that a run counts "the pictures its verdict names" of the current run and that a call counts
  every listed file is replaced in delegation-and-sub-agents.md; `countResultFileLines()` is no longer named by the
  totals text. The 2.21.0 knowledge pass's two open findings (unsaved picture counted on one path, earlier runs not
  counted) are marked FIXED there and are the fix entry of this release. A repo-wide search finds no other text on the
  picture count or on tool-call metrics. `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A set item was re-run and the turn's picture count says 4, but 6 pictures were saved; another call paid for a
    picture whose save failed and it was counted — how is the count made?" → `ddd-module-agents-tools-specialist` ›
    SKILL.md question table (AI images) → image-generation.md › "Picture totals" → `ddd-module-agents-autonomy-specialist`
    › delegation-and-sub-agents.md › "Picture totals of a turn" (`countPicturesOfRuns()`, `countResultSavedFileLines()`).
  - "My package's tool should record how many milliseconds its backend took and whether the cache hit, per call and
    summed per turn, without the model seeing it — how?" → `ddd-module-agents-observability-specialist` › SKILL.md
    question table → trace-and-turn-events.md › "Tool call metrics" (`AgentToolCallProvenance::reportMetric()`,
    `turnEnd` `toolCallMetrics`, `app:agent:inspect <id> --tool-metrics`).
- Review of the change (code, not knowledge), findings for the builders:
  - Sent to the model: no. The wire is built field by field (`ToolCall::toOpenAiToolResultArray()` and the Argus
    wire composers read the result text), so `metrics` never reaches a provider. It is NOT hidden from the entity's
    plain `toObject()` (no `HideProperty`), like `$outcome`: a host endpoint that serialises a whole `ToolCall` shows it.
    "Never on the wire" means "never to the model".
  - Row size: about 150 bytes per metric in the stored JSON, most of it the `objectType` class name of each element,
    plus about 100 for the set (two metrics: 397 bytes; the cap of 16: about 2.5 KB per call row). `callCount` (always 1 on a call) is stored too.
    Bounded, minor; a flat form would cut it to a tenth.
  - Per-call reset: correct by construction. Every executed call builds a new `AgentToolCallProvenance`
    (`buildProvenanceOfToolCall()`), a forked child builds its own in its process, a background job's worker its own;
    nothing is shared across parallel calls. A nested call (a tool that runs another through its own provenance, e.g.
    the image call-ahead) keeps its metrics on the inner provenance, which nobody reads: they are dropped, not mixed.
  - A tool that throws midway: an exception the executor turns into an error response still stores the metrics
    reported before it. A throw that leaves `runToolCallWithExecutionRecords()` (a timeout, a gate exception) skips
    `applyReportedMetrics()`, so those metrics are lost — exactly the calls a timing metric would explain. Minor;
    same as the reported outcome.
  - Calls outside the executor path drop metrics silently: meta tools (`buildProvenanceOfMetaToolCall()`), step
    confirmations run by an owner click, eval-harness and documentation calls. Not documented. Minor.
  - Child-process and background paths: kept. `adoptOutcomeOf()` copies `metrics` (fork join, job inside the window,
    the job's result row, the dead-turn rescue); the three job paths write either the call row or the result row, never
    both, so no double count. A job result row that lands in a later turn counts in that turn's sums.
  - Legacy rows: a stored `toolCall` without `metrics` loads with `metrics = null` (checked); the sum skips it.
  - `turnEnd` readers: the payload is free JSON (`AIConversationTurnEvent::$payload`), no schema; the new key is
    additive and null when no call reported, so an old reader ignores it.
  - Key validation: `ToolCallOutcomeText::normalizeKey()` — trimmed, at most 80 characters, `KEY_PATTERN`
    (letter first, then letters, digits, `_`, dot-separated parts); invalid keys are dropped silently. The documented
    `<package>.<name>` form is not enforced: a bare `loadMs` is accepted, so two packages can collide. The value is not
    checked (negative values pass). `ToolCallMetrics::findMetric()` looks up the raw key (no trim), while a report
    trims it. All minor.
  - Convention: `ToolCallMetrics::toEventPayload()` returns a keyed array on public surface; it is the event payload
    builder (JSON into the free `payload`), like the outbound-call payload. Noted, not a blocker.
  - Picture fix: `countResultSavedFileLines()` returns 0 for a FAILED row; `findTurnPictureTotalsWithCall()` counts
    only written files; `countPicturesOfRuns()` sums every run with a verdict (a run without a verdict, still running,
    adds nothing). Consistent with the docblock of `AIConversationTurnPictureTotals::$pictureCount`.
