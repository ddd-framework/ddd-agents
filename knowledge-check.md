# Knowledge check 0.14.5

Version: 0.14.5
Since: v0.14.4

## Changelog entries

- **Fixed: a tool call reads rows as stored** — .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md (5. step 8: the reset after the renewal, forked calls, inline and async sub-agents); .claude/skills/ddd-module-agents-tools-specialist/SKILL.md (Traps: lazily loaded relations, no state through a loaded entity); .claude/skills/ddd-module-agents-loop-specialist/SKILL.md (trap "A worker reads stale entities"); .claude/skills/ddd-module-agents-observability-specialist/references/debugging-a-turn.md (Tool timings: the parts of `ToolCall::$loopOverheadMs`)

## New symbols

- `AIConversationAgentService::forgetLoadedEntitiesBeforeToolCall()` (protected) — architecture-of-a-turn.md step 8,
  tools SKILL.md traps, loop SKILL.md traps, CHANGELOG.
- `ToolCall::$loopOverheadMs` part `forgetLoaded` — architecture-of-a-turn.md step 8, debugging-a-turn.md (Tool
  timings), CHANGELOG.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.5 change: the `## Unreleased` entry and the touched references read
against `git diff v0.14.4..HEAD` (one commit) and the code they name
(`AIConversationAgentService::forgetLoadedEntitiesBeforeToolCall()`, the tool-call loop of `appendTurn()` with its
fork-join branch, `AgentToolCallForkJoinService` and `AgentExecuteToolCallCommand`, `AIConversationDelegationSpawnService`
(inline vs async sub-agents), `ToolCall::$loopOverheadMs`, `AIConversationTurnTimings`, and in mgamadeus/ddd
`AppMessageHandler::resetWorkerStateForNewJob()` / `renewDatabaseConnection()`,
`EntityManagerFactory::getInstantiatedScopes()` / `getExistingInstance()`, present since the package's floor 3.48.0);
`ddd-knowledge-check check` run after the pass.

- Skills new or updated, their `description` triggers: no description changed; the loop description already routes
  "adding a loop step" and the tools description the tool traps.
- References and READMEs updated: architecture-of-a-turn.md, debugging-a-turn.md; tools and loop SKILL.md traps;
  CHANGELOG completed (below).
- Stale knowledge removed: the tools trap "a lazily loaded relation keeps the previous call's filter" was only still
  true for instances that outlive the reset; reworded (within one call, and on the loop's own conversation and
  account or an instance a tool keeps). The trap "default query options leak between the calls of one turn" stays
  true (the reset does not touch them). No skill listed the parts of a tool call's `loopOverheadMs`; the list was
  added to debugging-a-turn.md.
- Trigger questions:
  - "A tool reads an old value another call of the same turn changed / saves a stale copy back" → tools SKILL.md
    Traps; architecture-of-a-turn.md step 8.
  - "What is `forgetLoaded` in a tool call's loop overhead?" → debugging-a-turn.md (Tool timings).
  - "Does a parallel (forked) call or a sub-agent get the reset?" → architecture-of-a-turn.md step 8.
- Findings and fixes:
  - Forked calls: the child process (`app:agent:execute-tool-call`) starts with empty registries and does not run
    the reset itself; the parent runs renewal and reset when it reaches the forked call at the join, so the stamps of
    a forked call measure the parent's join. Documented in step 8 and debugging-a-turn.md.
  - Delegates: an inline (sync) sub-agent turn runs the same loop and resets before each of its calls, inside the
    delegating call; async sub-agents run as their own worker jobs. Documented in step 8 and the CHANGELOG.
  - CHANGELOG: the forked and inline-sub-agent behaviour and the host action (pass ids, not entities kept across
    calls) added.
- Open points:
  - The `ToolCall::$loopOverheadMs` docblock in src lists the parts without `forgetLoaded` (code comment, not changed
    in this docs pass).
  - Unlike the connection renewal, the reset is not skipped while a transaction is open on a connection; harmless as
    long as no transaction spans tool calls (the loop's comment says none is expected to).
  - The CHANGELOG names mgamadeus/ddd 3.52.0 for read-your-own-writes inside one call; that version is not tagged yet,
    the name must match the Core release.
