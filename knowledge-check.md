# Knowledge check 2.0.2

Version: 2.0.2
Since: v2.0.1

## Changelog entries

- fix(eval): `{{ref:<kind>:<name>}}` references are resolved signed in as the case's account (the scope's owner) — `AgentEvalRunnerService::resolveRecordReferencesOfCase()` authenticates it through `AuthService` and signs the account of before in again in `finally`. A host resolver that reads with rights (`resolveRecordReference()`) now finds the rights-scoped records of that account; before, it ran in the process's own context and found none. — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md ("Record references": resolved signed in as the scope's owner, the previous account signed in again); docblocks of `AgentEvalRunnerService::resolveRecordReferencesOfCase()`, `AgentEvalRunHooksService::resolveRecordReference()`, `AgentEvalRecordReference`; references/console-commands.md (`app:agent:eval-selection`: "as its account", added by this pass).
- fix(eval): a reference that does not resolve fails the case (eval-tools both flavors, eval-suite, eval-selection, `runCase()`) with an error naming it — "record reference {{ref:entry:Gone}} does not resolve: no entry named 'Gone' in this scope (read as account 5)" — instead of ending it as not applicable (`preconditionNotEstablished`). New `AgentEvalRecordReferenceNotResolvedException` (no subclass of `AgentEvalPreconditionNotEstablishedException`). What a host sees differently: such cases count as FAIL / ERROR rows in results and summaries, no longer as N/A. — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md ("Record references": an unresolved reference FAILS the case, `AgentEvalRecordReferenceNotResolvedException`, the error text); references/console-commands.md (`app:agent:eval-selection`: the stale "makes the case not applicable" replaced by this pass); docblock of `AgentEvalRecordReferenceNotResolvedException` (why it is no subclass of the precondition exception).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentEvalRecordReferenceNotResolvedException` | src/Domain/AI/Exceptions/Evals/AgentEvalRecordReferenceNotResolvedException.php | .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md, references/evaluation-fixtures.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: none new; the fix falls under the existing triggers of `ddd-module-agents-observability-specialist` (eval fixtures, app:agent:eval-*); no description change needed.
- References and READMEs updated: `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md ("Record references", with the change); references/console-commands.md (`app:agent:eval-selection`, by this pass). The table rows of building-evaluation-in-the-host.md and `ddd-module-agents-specialist` › references/override-points.md name `resolveRecordReference()` without the outcome and still hold. No README names record references.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): console-commands.md said an unresolved reference makes an eval-selection case not applicable; now it fails the case. A grep over `.claude`, README.md, AGENTS.md and `src` docblocks finds no other "not applicable" for an unresolved reference (the N/A rows left in evaluation-fixtures.md are drift, setup and world-build outcomes, unchanged). No symbol renamed or removed; `AgentEvalPreconditionNotEstablishedException` stays for those preconditions. The diff adds no own variant of a `ddd-standards` concern (no token, link format, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "My eval case with `{{ref:entry:…}}` now fails with 'record reference … does not resolve' instead of N/A — why, and which account does the resolver read as?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures, Record references); "My host `resolveRecordReference()` reads with rights and finds nothing — in whose name is it called?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures; override point in `ddd-module-agents-specialist` › override-points).
