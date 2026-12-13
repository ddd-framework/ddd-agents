# Knowledge check 2.19.0

Version: 2.19.0
Since: v2.18.1

## Changelog entries

- **fix: a judged case runs under its `optimisationGoals`.** The case key applied only to the plain (`call`) flavor: the judged run (`AgentEvalJudgedRunService::prepareConversationOfSimCase()`) set compaction, retention and run settings but never the goals, so every judged goal case ran under the host's default. Both flavors now apply them through one helper (`AgentEvalRunnerService::applyOptimisationGoalsOfCase()`, set by the evaluation: no account, a set time) before the run identity is stored, so tool calls in child processes and workers read them from the row; `AgentEvalSimCase::getOptimisationGoals()` reads the key (a tools case keeps it when run judged). — .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md (case key `optimisationGoals`: both flavors, `AgentEvalSimCase::getOptimisationGoals()`, `AgentEvalRunnerService::applyOptimisationGoalsOfCase()`, stored before the first turn); .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md (eval cases: both flavors, the judged one since 2.19.0, version corrected in this pass)
- **feat: the result row names the goals the conversation ran under.** `optimisationGoals` in every tools row (both flavors) is read back from the conversation row (`AgentEvalRunnerService::findOptimisationGoalsConversationRanUnder()`, `DBAIConversation::findStoredRunSettingsDocument()`), not from the case; when it differs from the case's goals the row adds `optimisationGoalsOfCase` and `optimisationGoalsMismatch` (`AgentEvalCaseRow::recordOptimisationGoalsOfRun()`), printed as `GOALS` by the run and, for every case, by `app:agent:eval-analyze`. — .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md (`findOptimisationGoalsConversationRanUnder()`, `recordOptimisationGoalsOfRun()`, `DBAIConversation::findStoredRunSettingsDocument()`, `OPTIMISATION_GOALS_MISMATCH`, `GOALS`); .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md › `app:agent:eval-analyze` (`GOALS` lines, `findOptimisationGoalsMismatch()`, `printOptimisationGoalsMismatches()`)
- **feat: the calls of outside services per turn.** The `turnEnd` event carries `outboundCalls`: per service (the drive, …) the calls the turn's run sent, the reads the package's memo answered, and the most called routes (`{"clouddrive": {"calls": 31, "memoHits": 14, "routes": {"GET /spaces/{id}/resolve": 6, …}}}`). `app:agent:inspect <id> --outbound-calls` prints one line per turn and service. A package reports with a service tagged `AgentOutboundCallCountsProvider` (`ai.agent_outbound_call_counts_provider`, the cumulative counts of its process); `AgentRun` takes the reading at the run's start (`AIConversationTurnTimings::$outboundCallCountsAtRunStart`) and `AgentOutboundCallCountsService` stores the difference. ddd-clouddrive reports its drive routes beside this version. Telemetry only: a failing provider is logged and left out; providers that report the same service name add up per route (`AgentOutboundCallCounts::addCounting()`). — .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md › "The outbound calls of a turn" (payload, provider tag, `AgentRun` reading, difference; child processes not counted: added in this pass); .claude/skills/ddd-module-agents-observability-specialist/SKILL.md (question table row → `app:agent:inspect --outbound-calls`); .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md › `app:agent:inspect` (option row `--outbound-calls`, added in this pass); source-ownership.tsv (`OutboundCalls/**` → observability)
- **feat: read caches of the process are emptied when other processes may have written.** A package that keeps answers of an outside service in the turn's process (ddd-clouddrive's read memo) implements `AgentProcessReadCachesInvalidator` (tag `ai.agent_process_read_caches_invalidator`); `AgentProcessReadCachesService` tells every one at the start of each step (`REASON_STEP_START`: sub-agents, background jobs, tool runs and the last step's children wrote elsewhere) and once after the forked tool calls of a step joined (`REASON_FORKED_TOOL_CALLS_JOINED`), so the model never reads its own write of a parallel tool call stale. A failing invalidator is logged, the turn goes on. — .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md › "Read caches of the process" (the interface, its tag, the two moments, the reasons, fail-open; written with the fix after the knowledge pass)
- Judged goal runs before 2.19.0 ran WITHOUT their goals (on the host's default): their figures do not compare COST against SPEED. Rerun them; older result rows carry no `optimisationGoals`. A plain (`call`) goal case now stamps `optimisationGoalsSetAt` (by no account) as the judged one does. — CHANGELOG › Unreleased › Host / operator (version corrected from 2.18.2 in this pass; the plain flavor now stamps `optimisationGoalsSetAt`); evaluation-fixtures.md ("Judged runs before 2.19.0 ran without the goals")
- No public or protected signature changed (`git diff v2.18.1..HEAD -- src web`: additions only). New: the `turnEnd` payload key `outboundCalls` (additive; null when nothing was counted), the result-row keys `optimisationGoalsOfCase` / `optimisationGoalsMismatch`, the option `app:agent:inspect --outbound-calls`. No setting, no schema change. — CHANGELOG › Unreleased › Host / operator (written in this pass, checked with `git diff v2.18.1..HEAD -- src web`: no removed or changed `function` / property / constant line)
- `outboundCalls` counts the calls of the turn worker's own process: tool calls the turn ran in child processes (fork-join, `AI.agentToolCallChildProcess`) and in other workers are not in it, and calls of another conversation running in the same process at the same time are. A host's own outside service reports with a service implementing `AgentOutboundCallCountsProvider` (autoconfigured by the interface). — CHANGELOG › Unreleased › Host / operator (written in this pass); trace-and-turn-events.md › "The outbound calls of a turn"

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnTimings::$outboundCallCountsAtRunStart` | src/Domain/AI/Entities/Conversations/Agent/Turns/AIConversationTurnTimings.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentEvalCaseRow::OPTIMISATION_GOALS_MISMATCH` | src/Domain/AI/Entities/Evals/AgentEvalCaseRow.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCaseRow::findOptimisationGoalsMismatch()` | src/Domain/AI/Entities/Evals/AgentEvalCaseRow.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentEvalCaseRow::recordOptimisationGoalsOfRun()` | src/Domain/AI/Entities/Evals/AgentEvalCaseRow.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::findOptimisationGoalsConversationRanUnder()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalSimCase::getOptimisationGoals()` | src/Domain/AI/Entities/Evals/AgentEvalSimCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentOutboundCallCount` | src/Domain/AI/Entities/Conversations/OutboundCalls/AgentOutboundCallCount.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentOutboundCallCounts` | src/Domain/AI/Entities/Conversations/OutboundCalls/AgentOutboundCallCounts.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md |
| `AgentOutboundCallCountsProvider` | src/Domain/AI/Services/Conversations/OutboundCalls/AgentOutboundCallCountsProvider.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentOutboundCallCountsService` | src/Domain/AI/Services/Conversations/OutboundCalls/AgentOutboundCallCountsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentProcessReadCachesInvalidator` | src/Domain/AI/Services/Conversations/OutboundCalls/AgentProcessReadCachesInvalidator.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `AgentProcessReadCachesService` | src/Domain/AI/Services/Conversations/OutboundCalls/AgentProcessReadCachesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `DBAIConversation::findStoredRunSettingsDocument()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.18.1..HEAD` (a3d6ca4c), `## Unreleased`, the
observability and autonomy skills and their references, against `AgentRun`, `AIConversationTurnEventsService`,
`AgentOutboundCallCountsService`, `AgentOutboundCallCounts`, `AgentEvalRunnerService`, `AgentEvalJudgedRunService`,
`AgentEvalToolsCommand`, `AgentEvalAnalyzeCommand`, `AgentInspectConversationCommand` and `DBAIConversation`, and
against ddd-clouddrive's provider (`CloudDriveOutboundCallCountsProviderService`).

- Skills new or updated, their `description` triggers: no new skill, no description change (the observability
  description is at 1015 of 1024 characters; it already routes "what a run changed or cost", turn/trace events and the
  command reference). Routing holds: the observability SKILL.md question table sends "which drive routes did a turn
  call" to `app:agent:inspect --outbound-calls` and trace-and-turn-events.md; eval case keys route to
  evaluation-fixtures.md; the autonomy skill's optimisation-goals.md links there. All 11 new public symbols are named.
- References and READMEs updated: trace-and-turn-events.md, evaluation-fixtures.md, console-commands.md
  (`app:agent:eval-analyze`), optimisation-goals.md, the observability SKILL.md and source-ownership.tsv (in the
  change); console-commands.md › `app:agent:inspect` (the `--outbound-calls` row was missing from the option table),
  trace-and-turn-events.md (calls of fork-join child processes and other workers are not counted) and the CHANGELOG
  Host / operator part (signature check, additive payload and row keys, what the counts cover) in this pass.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The change named the release "2.18.2" in three places (CHANGELOG Host / operator, evaluation-fixtures.md,
  optimisation-goals.md); the release is 2.19.0, corrected. The docblock of
  `AgentEvalAnalyzeCommand::printOptimisationGoalsMismatches()` still says "rows of 2.18.2 and later" (code, left for
  the builders). ddd-clouddrive (links here) names "the next ddd-agents release" for the provider; its own pass names
  2.19.0. `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How many drive calls did turn 3 of conversation 812 make, and which routes?" →
    `ddd-module-agents-observability-specialist` › SKILL.md question table → `app:agent:inspect 812 --no-transcript
    --outbound-calls`, trace-and-turn-events.md › "The outbound calls of a turn".
  - "Our judged eval case asks for COST but the figures look like the default; did it run under its goals?" →
    `ddd-module-agents-observability-specialist` › evaluation-fixtures.md (`optimisationGoals` key, `GOALS` /
    `optimisationGoalsMismatch` in the row, judged runs before 2.19.0 ran without them); `app:agent:eval-analyze` in
    console-commands.md.
- Review of the change (code, not knowledge), findings for the builders:
  - `outboundCalls` undercounts whenever fork-join is on (the default where `bin/console` exists): a parallel batch's
    tool calls run in child console processes whose drive calls land in the child's counters, never in the turn
    worker's difference. Documented as a limit in this pass; a child could report its counts with the outcome it writes.
  - `AgentEvalRunnerService::applyOptimisationGoalsOfCase()` was inserted between the docblock of
    `persistRunIdentityIfPersisted()` and that method: the old docblock now sits orphaned above the new one (cosmetic).
  - `AgentOutboundCallCounts` is content-keyed by service and route: two providers that report the same service name
    overwrite each other's route instead of adding (only a concern for a host provider that reuses `clouddrive`).
  - No break found: the reading at run start and the `turnEnd` value are both wrapped (a failing provider or service
    yields null / is logged), the goals helper keeps the plain flavor's behaviour and adds the stamp, and the row read
    falls back to the conversation's own goals when the row cannot be read.

## Fixes after the knowledge pass (before the release, by the builders)

- FIXED: the read memo of ddd-clouddrive could answer a node a parallel tool call had moved or renamed in a child
  process (a finding of ddd-clouddrive's pass). New port `AgentProcessReadCachesInvalidator` and
  `AgentProcessReadCachesService`: every invalidator forgets its caches at the start of each step and once after the
  forked tool calls of a step joined. Knowledge: trace-and-turn-events.md › "Read caches of the process", CHANGELOG.
  Tests: `tests/Domain/AI/Services/Conversations/OutboundCalls/AgentProcessReadCachesServiceTest.php` (every invalidator
  told and a failing one stops none; the join of a fork tells them once; the step loop tells them at the head of each
  step, before its model call).
- FIXED: two providers that report the same service name add up per route (`AgentOutboundCallCounts::addCounting()`,
  used by `AgentOutboundCallCountsService`); test `AgentOutboundCallCountsServiceTest::testProvidersOfOneServiceAddUpPerRoute`.
- FIXED: the docblock of `AgentEvalAnalyzeCommand::printOptimisationGoalsMismatches()` says 2.19.0; the orphaned
  docblock of `persistRunIdentityIfPersisted()` sits on its method again (above `applyOptimisationGoalsOfCase()`'s own).
- Still a documented limit: `outboundCalls` does not count the calls of forked children and other workers.
