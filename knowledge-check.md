# Knowledge check 0.14.0

Version: 0.14.0
Since: v0.13.0

## Changelog entries

- **Design roles for a host's design language (web).** New optional `--agents-*` roles, each read with today's look as — web/README.md › Stylesheet and theme (design roles); .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md › Times in the chat and the host's look
- **Follow-up meta tools join on demand.** `check_delegations`, `message_sub_agent`, `wait_for_sub_agents` join the — .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md, .claude/skills/ddd-module-agents-context-specialist/references/tool-delivery-and-cold-skill-drop.md, .claude/skills/ddd-module-agents-context-specialist/SKILL.md (option `offersMetaToolFollowUpsFromTheStart`), .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md, .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md
- **`wait_for_sub_agents` without wasted calls.** It is offered only on a turn run-end notifications alone opened while — .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md
- **The widget kit rides the skill `Agent.Widgets`.** The base prompt's `Widgets` section keeps the core (that widgets — .claude/skills/ddd-module-agents-context-specialist/references/what-the-model-sees.md, .claude/skills/ddd-module-agents-widgets-specialist/references/composed-view-nodes.md, .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md, .claude/skills/ddd-module-agents-skills-and-purposes-specialist/SKILL.md and templates/skillPackages.php
- **Sub-skill candidates on every root.** `baseSubSkillCandidateNames` is read on every root, no longer only on a base — .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md, .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/catalog-binding-overrides-and-lint.md
- **The application decides who sees what of the turn trace.** New override point — .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md § 3, .claude/skills/ddd-module-agents-observability-specialist/SKILL.md, .claude/skills/ddd-module-agents-specialist/references/override-points.md, .claude/skills/ddd-module-agents-specialist/references/host-duties.md
- **Third trace level `RESULT`** (`AgentTraceOptions::DETAIL_LEVEL_RESULT`, order RESULT < STEPS < DEBUG): the answers — .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md § 3
- **`traceViewPolicy` reaches the client** on `AIConversationGetResponseDto` (the conversation read; null on the write — .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md § 3 and § 9, .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md § 8–9
- The hooks `isAgentDebugAllowed()`, `findAllowedTraceDetailLevel()` (`AgentConversationTraceTrait`) and — .claude/skills/ddd-module-agents-observability-specialist/references/turn-trace-and-inspect.md § 3 (migration), .claude/skills/ddd-module-agents-specialist/references/host-duties.md, .claude/skills/ddd-module-agents-specialist/references/override-points.md
- **Web: the trace view policy on the client.** `ConversationTraceLevel` gains `RESULT`; `ConversationTraceViewPolicy` — web/README.md › The trace of a turn in the chat; .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md § 1, § 2 (who sees which view mode), § 8, § 9
- **Web: a host frames the canvas** (`AgentsEnvironment.canvasLayout`, `AgentsCanvasLayout`): `showsCloseButton`, — web/README.md (canvas layout table, the canvas's name); .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md › A canvas inside a host's frame; .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md (description)
- **Behavior for every host.** The steps head and the Short chip of a turn name — .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md › Times in the chat and the host's look; .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md (`ToolStepGroup` row); .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md; web/README.md
- **Date and time in the chat** (web, opt-in). `AgentChat` / `AgentChatController` / `ConversationView` take — web/README.md › Date and time in the message list; .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md; .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md (call marker)
- **The owner deletes a conversation softly.** `DELETE /conversations/{id}` (`AgentConversationWritesTrait`) calls — .claude/skills/ddd-module-agents-specialist/SKILL.md (route, schema first, host read filters), .claude/skills/ddd-module-agents-specialist/references/tables-and-persisted-names.md, .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md, .claude/skills/ddd-module-agents-loop-specialist/references/run-claims-release-and-recovery.md
- **Reply language of words without a language.** Owner words that carry none (a greeting, the agent's or product's — .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md (words without a language); .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md (`configuredLanguage`)
- **The work plan as a tree with a detail view** (web + trace). `AgentTraceTaskPlanItem` carries `shownStatus`, — .claude/skills/ddd-module-agents-observability-specialist/references/trace-value-objects.md, .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md, .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md § 10 (plan titles) and § 12
- **Voice: a refused session reaches the log.** `AgentVoiceSessionsTrait` logs the provider's refusal at ERROR (was — .claude/skills/ddd-module-agents-voice-specialist/SKILL.md (error table, 502), .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md
- Theme: `--agents-view-modes-track` sets the rail of the view mode switch (`TraceViewModeSwitch`); unset it is the 6 % — web/README.md › Stylesheet and theme
- docs: the knowledge names everything 0.12.0 and 0.13.0 added (`knowledge-check.json`, gate `check --since v0.11.13` — the references named in the entry (.claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md, .claude/skills/ddd-module-agents-specialist/references/admin-views.md, admin-exports.md, .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md, trace-value-objects.md)
- docs: knowledge pass for 0.14.0 (`knowledge-check.md`, gate `check --since v0.13.0` green): the trace view policy — this file

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentMetaToolFollowUps` | src/Domain/AI/Entities/Conversations/Agent/Tools/AgentMetaToolFollowUps.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentTraceTaskPlanItemDeclaration` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceTaskPlanItemDeclaration.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-value-objects.md |
| `AgentTraceTaskPlanItemDeclarations` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceTaskPlanItemDeclarations.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-value-objects.md |
| `AgentTraceTaskPlanRejection` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceTaskPlanRejection.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-value-objects.md |
| `AgentTraceTaskPlanRejections` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceTaskPlanRejections.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-value-objects.md |
| `AgentTraceViewPolicy` | src/Domain/AI/Entities/Conversations/Trace/AgentTraceViewPolicy.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AgentTraceViewPolicyService` | src/Domain/AI/Services/Conversations/Trace/AgentTraceViewPolicyService.php | .claude/skills/ddd-module-agents-observability-specialist/SKILL.md |
| `AgentsCanvasLayout` | web/public-api.json | web/README.md |
| `CONVERSATION_TRACE_LEVELS` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `CanvasLabelContext` | web/public-api.json | web/README.md |
| `ConversationTraceTaskPlanItemDeclaration` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceTaskPlanRejection` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `ConversationTraceViewPolicy` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `MESSAGE_TIME_PAUSE_MS` | web/public-api.json | web/README.md |
| `MessageTimeFormat` | web/public-api.json | web/README.md |
| `MessageTimeMarks` | web/public-api.json | web/README.md |
| `MessageTimesMode` | web/public-api.json | web/README.md |
| `TRACE_VIEW_MODE_OF_LEVEL` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanDetailTarget` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanDrawer` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanDrawerProps` | web/public-api.json | left out: *Props |
| `TaskPlanMark` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanNodeState` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanSegments` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanTree` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TaskPlanTreeNode` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `TraceTaskPlanRejection` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTraceTaskPlanItemDeclaration` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `WireTraceTaskPlanRejection` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `buildMessageTimeMarks` | web/public-api.json | web/README.md |
| `buildTaskPlanTree` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `clampTraceViewMode` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `createMessageTimeFormat` | web/public-api.json | web/README.md |
| `defaultTraceViewModeOfPolicy` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `formatCallLength` | web/public-api.json | .claude/skills/ddd-module-agents-voice-specialist/references/routes-ring-tools-and-admin.md |
| `mapWireTraceTaskPlanRejections` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `mapWireTraceViewPolicy` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `readDefaultExpandedKeys` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `readNeighbours` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `readShownStatus` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `readVisibleNodes` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `resolveAllowedTraceViewModes` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `traceLevelOfViewMode` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `traceViewModesOfPolicy` | web/public-api.json | .claude/skills/ddd-module-agents-observability-specialist/references/web-trace-exports.md |
| `useCanvasLabel` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `useMessageTimeFormat` | web/public-api.json | web/README.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.0 changes: every `## Unreleased` entry read against `git diff
v0.13.0..HEAD` and the sources in `src/` and `web/src/`; `ddd-knowledge-check check --since v0.13.0` and the
`DeveloperSkill` contract tests of the package run before and after.

- Skills new or updated, their `description` triggers:
  - `ddd-module-agents-widgets-specialist`: description names a canvas in a host frame (`canvasLayout`, `useCanvasLabel`)
    and message times (`messageTimes`); triggers "a host frames or names the canvas", "the chat shows message times or
    takes the host's look (--agents-* roles)". Its reference table row of interaction contracts names canvas framing,
    `messageTimes`, the 30 s turn length, the `m:ss min` call length and the design roles.
  - `ddd-module-agents-specialist`: description names the owner's soft delete (`deletedAt`), trigger "an owner deletes
    a conversation" (other wording shortened to stay within 1,024 characters); body names the read filters a host uses
    (`DBAIConversations::restrictToConversationsNotDeletedByOwner()`, `AIConversation::isDeletedByOwner()`).
  - `ddd-module-agents-tools-specialist`: description no longer holds a tag-like `external/<id>` (doc lint).
  - `ddd-module-agents-voice-specialist`: provider error codes in the error table written as values, not code names.
  - Unchanged and checked: observability (trace levels RESULT/STEPS/DEBUG, `AgentTraceViewPolicyService`, "who sees
    which trace level is decided"), decisions-and-guards (reply language), autonomy (`wait_for_sub_agents`), context
    (meta tools, `offersMetaToolFollowUpsFromTheStart`), skills-and-purposes (sub-skills, `Agent.Widgets` binding), loop
    (task plan).
- References and READMEs updated:
  - `web/README.md`: the trace view policy pieces (`traceViewModesOfPolicy`, `defaultTraceViewModeOfPolicy`,
    `TRACE_VIEW_MODE_OF_LEVEL`, `traceLevelOfViewMode`, `CONVERSATION_TRACE_LEVELS`), `MessageTimesMode`,
    `MessageTimeMarks`, `MessageTimeFormat`, `CanvasLabelContext`.
  - observability › web-trace-exports: reader line; levels RESULT/STEPS/DEBUG (was STEPS or DEBUG); new table "who sees
    which view mode" (`TraceViewModeSwitch`, `resolveAllowedTraceViewModes`, `traceViewModesOfPolicy`,
    `defaultTraceViewModeOfPolicy`, `clampTraceViewMode`, `TRACE_VIEW_MODE_OF_LEVEL`, `traceLevelOfViewMode`);
    `CONVERSATION_TRACE_LEVELS`, `ConversationTraceViewPolicy` in the contract, `mapWireTraceViewPolicy` in the wire
    mappers.
  - widgets › interaction-contracts: contents line names its two new sections; `MIN_SHOWN_TURN_DURATION_MS` and the day
    separator's wrapper `span` (`daySeparatorLabel`) for every host.
  - loop › task-plan-and-long-tasks § 10: plan titles cut at a word (`TaskPlan::TITLE_MAX_CHARS` 120,
    `TaskPlan::shortenTitle()`, `TaskPlan::readShownTitle()`).
  - observability › trace-value-objects, tools › agent-files-and-connected-drives, main › admin-exports: reader lines
    the doc lint accepts; values that are no code names (amounts, a file name pattern, a route query, sheet ranges, a
    Next.js link, a clock format) written as plain text.
  - `knowledge-check.json`: `DriveImportsService` listed as a consistency exception (a class of the file store module
    ddd-clouddrive, not a dependency of this package).
  - `CHANGELOG.md` › Unreleased: a docs entry for this pass.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): web-trace-exports said a
  read is `STEPS` or `DEBUG` (now three levels, RESULT included); the breaking and behaviour changes stand in
  `## Unreleased` with what a host does (schema `AIConversations.deletedAt` before the code; trace hooks → same-path
  `AgentTraceViewPolicyService`; turn length from 30 s, call length `m:ss min`; day separator text in its own `span`).
  No symbol was renamed or removed since v0.13.0 (`writtenEvidenceIsInconclusiveForFirstMessage()` is deprecated, not
  removed; `isVerboseAllowed` deprecated, fallback only).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Only admins may see tool arguments in the chat trace; how?" → `ddd-module-agents-observability-specialist`
    (description: "who sees which trace level is decided") › turn-trace-and-inspect § 3; also main skill › override-points.
  - "We overrode `isAgentDebugAllowed()`; it no longer works" → observability › turn-trace-and-inspect § 3 (migration);
    main › host-duties.
  - "Our view mode switch must hide Verbose for some readers" → web/README.md › The trace of a turn in the chat;
    observability › web-trace-exports § 2.
  - "Our app draws its own tabs around the canvas; hide the package's close button and name the tab" → widgets skill
    (description: canvasLayout, useCanvasLabel) › interaction-contracts › A canvas inside a host's frame → web/README.md.
  - "Show dates and times in the chat" → widgets skill (description: message times) › interaction-contracts → web/README.md
    › Date and time in the message list.
  - "Our e2e test reads `19s` on the call marker and fails" / "the turn length vanished on short turns" → widgets ›
    interaction-contracts › Times in the chat; voice › routes-ring-tools-and-admin; CHANGELOG Unreleased.
  - "Restyle the chat to our design language" → widgets description (--agents-* roles) › interaction-contracts →
    web/README.md › Stylesheet and theme.
  - "The owner deleted a conversation; our own list still shows it" → main skill (description: an owner deletes a
    conversation) › body: `restrictToConversationsNotDeletedByOwner()`, schema first.
  - "The agent answered 'hey' in the wrong language" → `ddd-module-agents-decisions-and-guards-specialist` (reply
    language) › decision-sites › Words without a language; fixture key `configuredLanguage` in observability ›
    evaluation-fixtures.
  - "`wait_for_sub_agents` is missing from the tools" / "meta tools cost too much" → autonomy › delegation-and-sub-agents;
    context (description: meta tools) › what-the-model-sees.
  - "The ComposedView kit is no longer in the base prompt" → context › what-the-model-sees; skills-and-purposes (binding
    `AISkill::AGENT_WIDGETS`).
  - "Plan titles end mid-word" / "show the plan as a tree with details" → loop › task-plan-and-long-tasks § 10;
    observability › web-trace-exports (`TaskPlanPane`, `TaskPlanDrawer`).
  - "A voice call answers 502 provider_unavailable" → voice description (502 provider_unavailable) › error table: the
    ERROR log line carries the provider's code.
- Findings and fixes: `check --since v0.13.0` started with 9 web names not named and 2 consistency findings
  (`DriveImportsService`); the `DeveloperSkill` contract tests had 3 failures (tools description with a tag, 4
  references without a reader line, 11 backticked values that are no declarations). All fixed in the knowledge (one
  documented exception in `knowledge-check.json`); no source code changed.
