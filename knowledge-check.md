# Knowledge check 0.49.0

Version: 0.49.0
Since: v0.48.1

## Changelog entries

- feat(evals): the drift check of a case (`drift: {tool, args?}`, `AgentEvalDriftCheck`, `AgentEvalCase::KEY_DRIFT`,
  `AgentEvalCase::getDriftCheck()`), run once per case run before the `restore` block and the agent
  (`AgentEvalRunnerService::checkDriftOfCase()`, `AgentEvalRunOptions::$driftCheckedWorkspaceKey`,
  `AgentEvalHarnessToolCall::STEP_DRIFT`); a drifted source → not applicable `sourceDrifted`
  (`AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED`, `AgentEvalNotApplicableReason::SOURCE_DRIFTED_PREFIX`,
  `AgentEvalNotApplicableReason::buildSourceDriftedReason()`, `AgentEvalNotApplicableReason::isSourceDrift()`, run
  line `SKIP`); an error answer or no verdict → precondition not established; a throwing check → `ERROR` row
  (`AgentEvalPreconditionNotEstablishedException::forSourceDrift()`, `AgentEvalPreconditionNotEstablishedException::isSourceDrift()`,
  `AgentEvalPreconditionNotEstablishedException::buildNotApplicableReason()`). —
  `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md: case key table (row `drift`),
  section "The drift check" (answer table incl. the throwing row, the exception's API, eval-selection runs no check).
- feat(evals): harness-only tool packages (`AgentEvalHarnessPackagesProvider`, tag
  `ai.agent_eval_harness_packages_provider`; `AgentEvalHarnessPackagesService`;
  `AgentEvalRunnerService::getHarnessPackageClasses()` adds them to every skill's packages, the restore bracket and the
  state check use it). — evaluation-fixtures.md "The drift check" (last paragraph: never bind such a package to a skill;
  a host without a provider reaches every skill's packages only), "The state check after the run" (packages sentence),
  "Full class names".

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentEvalCase::KEY_DRIFT` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::getDriftCheck()` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalDriftCheck` | src/Domain/AI/Entities/Evals/AgentEvalDriftCheck.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalHarnessPackagesProvider` | src/Domain/AI/Services/Eval/AgentEvalHarnessPackagesProvider.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalHarnessPackagesService` | src/Domain/AI/Services/Eval/AgentEvalHarnessPackagesService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalHarnessToolCall::STEP_DRIFT` | src/Domain/AI/Entities/Evals/AgentEvalHarnessToolCall.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED` | src/Domain/AI/Entities/Evals/AgentEvalNotApplicableReason.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalNotApplicableReason::SOURCE_DRIFTED_PREFIX` | src/Domain/AI/Entities/Evals/AgentEvalNotApplicableReason.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalNotApplicableReason::buildSourceDriftedReason()` | src/Domain/AI/Entities/Evals/AgentEvalNotApplicableReason.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalNotApplicableReason::isSourceDrift()` | src/Domain/AI/Entities/Evals/AgentEvalNotApplicableReason.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPreconditionNotEstablishedException::buildNotApplicableReason()` | src/Domain/AI/Exceptions/Evals/AgentEvalPreconditionNotEstablishedException.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPreconditionNotEstablishedException::forSourceDrift()` | src/Domain/AI/Exceptions/Evals/AgentEvalPreconditionNotEstablishedException.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPreconditionNotEstablishedException::isSourceDrift()` | src/Domain/AI/Exceptions/Evals/AgentEvalPreconditionNotEstablishedException.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunOptions::$driftCheckedWorkspaceKey` | src/Domain/AI/Entities/Evals/AgentEvalRunOptions.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::checkDriftOfCase()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change;
  `ddd-module-agents-observability-specialist` already routes "eval fixtures (case keys, expect)" and "an eval case is
  written or run".
- References and READMEs updated: evaluation-fixtures.md — section "The drift check" now names every new public
  symbol, both eval-tools flavors and their entry points, the once-per-run guard, the run line `restore drift …`, a
  fourth answer row (a throwing check is an `ERROR` row, not a skip), that eval-selection runs no drift check, and that
  the agent is offered only skill-bound packages (never bind a harness package to a skill; a host without a provider
  behaves as before). "The state check after the run" names the harness-only packages beside every skill's packages.
- Stale knowledge removed: the state-check sentence "every tool package of every skill, as for `restore`" (now plus
  the harness-only packages); the CHANGELOG's "a check that fails … is a precondition not established" split into an
  error answer (N/A) and a throwing check (ERROR). The misplaced docblock of `AgentEvalCase::getRestore()` (it sat above
  the new `getDriftCheck()`) is moved back. No package links to the replaced text.
- `ddd-standards`: no token, link, secret, env variable or setting; the drift URL is a case argument handed to the
  module's tool (the fetch itself is the module's, behind `GuardedHttpFetchService` there).
- Trigger questions:
  - "An eval-tools case measured on a live team page fails because the page now has more pictures; how do I make such a
    change skip the case instead of failing it?" → `ddd-module-agents-observability-specialist`
    (evaluation-fixtures.md "The drift check").
  - "My module ships a tool only the eval harness may call (a restore helper or a drift probe); how does the harness
    reach it without the agent ever seeing it?" → `ddd-module-agents-observability-specialist`
    (evaluation-fixtures.md, `AgentEvalHarnessPackagesProvider`).

## Review findings

No blocking finding.

- (a) holds: harness-only packages enter only `AgentEvalRunnerService::getHarnessPackageClasses()`
  (src/Domain/AI/Services/Eval/AgentEvalRunnerService.php:1017), used only by harness calls: the restore bracket
  (:682), the state check (:1006, src/Symfony/Commands/Agents/AgentEvalToolsCommand.php:652) and the drift check
  (:1049). Every tool offer to a model — main loop, delegation children, the live voice agent, the dispatch's
  reachability check (src/Domain/AI/Services/Conversations/Agent/AgentToolCallDispatchService.php:659) — resolves
  packages through the skill binding (`AISkill::getPackagesForSkill()` / `getPackageClassesBySkillName()`, config
  `AI.skillPackages`); the HTTP MCP controller serves its declared packages only. The guard is the binding: a module
  that binds its harness package to a skill would expose it; the provider's docblock asks the package's tools to refuse
  non-harness calls (`AgentToolCallProvenance::$isEvalHarnessCall`), which is the module's duty, not checked here.
- (b) holds: an error answer or a missing `drifted` → `AgentEvalPreconditionNotEstablishedException` (N/A row with the
  tool's text, `AgentEvalDriftCheck::refuseCaseOfDriftedSource()`, AgentEvalDriftCheck.php:67-100); an unknown tool (`JsonRpcError` from the executor) or a throwing
  executor propagates and becomes an `ERROR` row (AgentEvalToolsCommand.php:680-685, :775-780), never a pass, never a
  suite crash; the judged path lifts the case's tool block before rethrowing (AgentEvalJudgedRunService.php:239-244).
  The reference stated "an error → preconditionNotEstablished" for both; corrected to name the throwing case.
- (c) holds: `runSim()` checks after the tool block and the workspace (AgentEvalJudgedRunService.php:239),
  `runSimWithRestore()` before the bracket (:274) and `runSim()` then skips by `$driftCheckedWorkspaceKey`. New tests
  in tests/Domain/AI/Services/Eval/AgentEvalJudgedRunServiceRunTest.php: drifted source skipped before driver, judge
  and agent with no case block left; a throwing check reaches the caller with the block lifted; a judged restore case
  checks once before the bracket.
- (d) holds: without a tagged provider `AgentEvalHarnessPackagesService::findHarnessPackageClasses()` is empty and
  `getHarnessPackageClasses()` equals every skill's packages (new test
  `testWithoutAHarnessPackagesProviderTheHarnessReachesEverySkillsPackagesOnly`); a case without `drift` returns from
  `checkDriftOfCase()` before any call. `Services\Eval\` is a public service namespace, so the `getService()` fetch
  resolves in a compiled host container.
- Minor: eval-selection calls `run()` directly and never checks drift (documented); the drift line is reported only
  after a call that returned (a throwing call leaves no `restore drift` line, the ERROR row carries the message).
