# Knowledge check 3.20.1

Version: 3.20.1
Since: v3.20.0

## Changelog entries

- **Eval runs: a case ended by a stop is NOT_RUN, not an error.** A running case whose child the stop ended before it left a result (stop on the run, signal, time limit) is stored NOT_RUN with the reason "run stopped" (`AgentEvalSuiteCommand::collectRowOfCaseEndedByStop()`), is not charged the default unit for unmeasured cases (its cost was never measured) and no longer lowers the pass rate; the REST follow-up runs it again. A child that ends without a result on its own (ceiling, crash) stays an error and is charged as before. — .claude/skills/ddd-module-agents-observability-specialist/references/metrics-and-cost.md (unmeasured-case charge: a case ended by the stop is NOT_RUN, not charged; `collectRowOfCaseEndedByStop()`, `isNotRunForStop()`)
- **Eval run progress: finished counts only case runs with a verdict.** `AgentEvalSuiteRunProgress::$casesFinished` leaves out the case runs not run and skipped (they keep their own counts), so a stopped run reads "stopped after 13 of 263" instead of "263 of 263". The web computes finished from the verdict counts, also for an older server's progress. — .claude/skills/ddd-module-agents-specialist/references/admin-views.md (the progress fields: `casesFinished` counts verdict rows only) and .claude/skills/ddd-module-agents-specialist/references/admin-exports.md (`EvalRunProgressFigures`)
- **Eval screens: the charged amount is counted once.** The stored `totalCostInUSD` and the progress's `costSoFarInUSD` already hold the charged amount; `evalRunProgressFiguresOf()` no longer adds it again (`costAgainstCapInUSD` = the total, `costSoFarInUSD` = the measured part, new `chargedCostInUSD`, `skipped`). The backend's projection was right and is unchanged. — .claude/skills/ddd-module-agents-observability-specialist/references/metrics-and-cost.md (live record: `costSoFarInUSD` already holds the charge, never add `chargedCostInUSD`) and .claude/skills/ddd-module-agents-specialist/references/admin-exports.md (`EvalRunProgressFigures`, `evalRunProgressFiguresOf`)
- **Eval screens: server date-times are UTC.** `wireMomentOf()` reads a value without a zone as UTC: the elapsed and remaining time of a running run are no longer off by the viewer's zone offset. — .claude/skills/ddd-module-agents-specialist/references/admin-exports.md (`wireMomentOf`: no zone = UTC) and .claude/skills/ddd-module-agents-specialist/references/admin-views.md (date-times UTC without a zone)
- **Eval screens: run list, kind and wording.** The run list has one column head and the same columns on every row; a run without a label names its id once (list and active run card). The "Cases" tile names what the run covers (`AGENT_EVAL_RUN_KIND_LABELS`, `evalRunKindLabelOf()`, e.g. "Evaluation suites") instead of the console command, also in the quality screen's newest-run tile. A run without a judged case reads "No case run judged yet." while it runs and "No case run was judged." after it ended, in place of the lower-case fragment "no judged case". — .claude/skills/ddd-module-agents-specialist/references/admin-exports.md (`AGENT_EVAL_RUN_KIND_LABELS`, `evalRunKindLabelOf`); layout and wording are screen behaviour, no knowledge beyond the exports

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_EVAL_RUN_KIND_LABELS` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |
| `AgentSpaceMoveTarget` | web/public-api.json | web/README.md |
| `ConversationAgentSpaceMovePreview` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ConversationApplicationAgentSpaceMove` | web/public-api.json | web/README.md |
| `WireConversationAgentSpaceMovePreviewResponse` | web/public-api.json | web/README.md |
| `WireConversationApplicationAgentSpaceMoveResponse` | web/public-api.json | web/README.md |
| `evalRunKindLabelOf` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; ddd-module-agents-specialist and ddd-module-agents-observability-specialist updated in references only, their descriptions already route eval runs, eval cost and the eval admin screens
- References and READMEs updated: .claude/skills/ddd-module-agents-observability-specialist/references/metrics-and-cost.md, .claude/skills/ddd-module-agents-specialist/references/admin-exports.md, .claude/skills/ddd-module-agents-specialist/references/admin-views.md. The AgentSpaceMove types in the new-symbols table were exported in 3.20.0 already (only the public-api.json manifest caught up); they are named in web/README.md and chat-window-parts.md
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): metrics-and-cost.md no longer says a stopped child is charged; `AgentEvalSuiteRunProgress::$casesFinished` docblock and admin-views.md agree (verdict rows only); no symbol renamed or removed
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "I stopped an eval run: why are the running cases NOT_RUN and not charged, and why does the screen show 13 of 263 finished?" → ddd-module-agents-observability-specialist (metrics-and-cost.md), then ddd-module-agents-specialist (admin-views.md / admin-exports.md)
