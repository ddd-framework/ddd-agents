# Knowledge check 0.18.0

Version: 0.18.0
Since: v0.17.2

## Changelog entries

- **New: an evaluation case clicks the step the agent showed for confirmation.** A `followUpPrompts` entry
  `{"ownerStep": "run"}` or `{"ownerStep": "discard"}` (short form `"[[ownerStep:run]]"`, `"[[ownerStep:discard]]"`;
  `AgentEvalFollowUp`) clicks the newest open step through `AgentStepConfirmationsService::execute()` / `discard()`
  under the evaluation owner, and the runner drives the turn that answers it in its own process (no worker resume). A
  click that clicks nothing fails the case with its reason (`AgentEvalRunOutcome::getRunFailures()`, read by
  `app:agent:eval-tools`; a deterministic gate of the judged run); a run step's outcome stands on the tool call that
  stored it (`AgentEvalOwnerStepClicks`, `AgentEvalOwnerStepClick`, `AgentEvalShownOwnerSteps`,
  `AgentEvalShownOwnerStep`). The judged run's simulated owner clicks by answering `[[ownerStep:run]]`; an application
  with its own `Driver.md` adds that rule. — `ddd-module-agents-observability-specialist` references/evaluation-fixtures.md
  (the `followUpPrompts` row: both forms, the click path, the reasons, the tool-call outcome in memory with the reload
  diagnostics `ownerStepClicks` / `toolCallsWithOwnerStepOutcome`, where the failure shows, `--transient`, an unknown
  click, an example, hosts remove their own click), references/building-evaluation-in-the-host.md (the runner row with
  `sendOwnerFollowUp()`, `clickShownOwnerStep()`, `getOwnerStepClicksOfCase()`; "Driving one case" row "the owner's
  click on a shown step" for a host's own driver; the `runSim()` row; the override points with
  `buildTextOfOwnerStepWidgetShownToOwner()`, `TRANSCRIPT_OWNER_STEP_OPEN` / `TRANSCRIPT_OWNER_STEP_ANSWERED`; the
  `Driver.md` rule below the prompts table) and SKILL.md (task row "Write an evaluation case");
  `ddd-module-agents-decisions-and-guards-specialist` references/owner-consent.md (the click, `resumesConversation`)
- **New:** `AIConversationTurnSignalsService::injectSignal(…, resumesConversation: false)` and
  `AgentStepConfirmationsService::execute()` / `discard()` with `resumesConversation: false` write the signal without a
  resume, for a caller that drives the next turn itself. — `ddd-module-agents-loop-specialist`
  references/message-writes.md (section 6) and references/architecture-of-a-turn.md (the `injectSignal()` row);
  `ddd-module-agents-widgets-specialist` references/interaction-contracts.md (the endpoint always resumes, only server
  code passes the flag); `ddd-module-agents-decisions-and-guards-specialist` references/owner-consent.md
- **Fixed:** after an inline evaluation turn, the signals that waited for a running turn when it started are marked read
  (`AgentEvalRunnerService::markSignalsReadThatWaitedBeforeTheInlineTurn()`). —
  `ddd-module-agents-observability-specialist` references/building-evaluation-in-the-host.md (the runner row, and the
  "Driving one case" row "after an inline turn" with `AIConversationMessagesService::markSignalReadUnlessItsTextChanged()`
  for a host's own driver)
- Hosts that built the click themselves remove it. — references/evaluation-fixtures.md (end of the `followUpPrompts` row)

## New symbols

The classes new since v0.17.2 — `AgentEvalFollowUp`, `AgentEvalOwnerStepClick`, `AgentEvalOwnerStepClicks`,
`AgentEvalShownOwnerStep`, `AgentEvalShownOwnerSteps` — are named in evaluation-fixtures.md and
building-evaluation-in-the-host.md. The new public methods `AgentEvalRunOutcome::getRunFailures()`,
`AgentEvalRunnerService::getOwnerStepClicksOfCase()`, `AgentEvalOwnerStepClicks::applyRunStepResultsToToolCalls()` and
the new parameter `resumesConversation` of `injectSignal()`, `execute()` and `discard()` are named there and in the loop,
widgets and decisions references (see above).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description changes. `ddd-module-agents-observability-specialist`
  already routes "an eval case is written or run"; its task table now names the click ("a case confirms the step the
  agent showed with its Run button … or fails with 'the agent showed no step to click'"). `ddd-module-agents-loop-specialist`
  names `injectSignal` in its description.
- References and READMEs updated: in the change commit evaluation-fixtures.md, building-evaluation-in-the-host.md,
  owner-consent.md, message-writes.md, tool-call-efficiency.md (contents list). In this pass: evaluation-fixtures.md
  (tool-call outcome in memory and its reload diagnostics, a discarded step, where the failure shows, `--transient`,
  example, unknown click throws `InvalidArgumentException`, hosts remove their own click); building-evaluation-in-the-host.md
  (two "Driving one case" rows for a host's own driver: the click with `resumesConversation: false`, and marking the
  waiting signals read after an inline turn; the override point `buildTextOfOwnerStepWidgetShownToOwner()` and its
  transcript constants; the `Driver.md` rule an application with its own driver prompt copies); architecture-of-a-turn.md
  (`injectSignal()` row: `resumesConversation: false`); interaction-contracts.md (the endpoint always resumes);
  observability SKILL.md (task row). README.md, web/README.md and AGENTS.md need no change (they do not describe the
  evaluation follow-ups or the signal entry's parameters).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): `followUpPrompts` was
  described as a list of strings only; fixed in the change commit. The `injectSignal()` row in architecture-of-a-turn.md
  said the conversation is always resumed unless the source owes no work or a running turn picks it up; it now names
  the third exception. No symbol was renamed or removed.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "My eval case answers 'yes, do it' after the agent shows the confirmation step, but the tool never runs and the
    `expect.tool` status stays wrong — how does a case confirm the step?" -> ddd-module-agents-observability-specialist
    -> references/evaluation-fixtures.md (the `followUpPrompts` row: `{"ownerStep": "run"}`).
  - "The judged run's simulated owner keeps typing yes at the Run/Discard step; we have our own Driver.md — what is
    missing?" -> ddd-module-agents-observability-specialist -> references/building-evaluation-in-the-host.md (the
    judged run: the `Driver.md` rule and `TRANSCRIPT_OWNER_STEP_OPEN`).
  - "How do I write a signal into a conversation from server code without dispatching a resume, because my process
    drives the next turn itself?" -> ddd-module-agents-loop-specialist -> references/message-writes.md (section 6) and
    references/architecture-of-a-turn.md (`injectSignal(…, resumesConversation: false)`).
  - "After my inline test turn, the next worker turn answers the same click signal again — why?" ->
    ddd-module-agents-observability-specialist -> references/building-evaluation-in-the-host.md ("Driving one case",
    "after an inline turn").
- Findings and fixes: a host's own driver had no guide for the click and for the waiting signals after an inline turn;
  the new override method and transcript constants of the judged run were unnamed; the outcome application on the tool
  call did not say it is in memory only and that a discarded step leaves the call as stored; all fixed in docs.
  Not a doc fix, for the maintainer: `app:agent:eval-tiers` reads only the conversation of `runCase()` and ignores
  `getRunFailures()` — harmless today because its cases run without `followUpPrompts` (`RUN_CASE_FIELD_NAMES`).
