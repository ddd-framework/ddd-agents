# Knowledge check 0.35.0

Version: 0.35.0
Since: v0.34.1

A minor release of the web package, no PHP behaviour change. The conversation admin settings become a built-in `admin`
tab of the chat's side pane (`AgentAdminSettingsPane`, a per-browser store): display toggles of the trace, drive
overrides that every start and posted message carries (`adminDriveOverrides` as the query parameters the module's
start and post DTOs already read; the server applies them only while an admin operates the session) and the decision
layer of the shown conversation. `useResizableSplit` / `ResizableSplitHandle` give hosts the package's separator for any
width; `canvasLayout.showsResizeHandle` switches the canvas handle off. No schema, no new route, no setting.

## Changelog entries

- **Added (web): the conversation admin settings as a built-in tab of the side pane.** `AgentSidePaneTab` gains `admin` (label "Settings", text key), offered last by `agentSidePaneTabsOf(content, hasContext, canSeeAdminSettings)` and drawn by `AgentSidePaneBody` only with `canSeeAdminSettings` (default false: hidden). Its body is `AgentAdminSettingsPane` (also usable on its own): display toggles for the trace (`showToolCalls`, `showDelegations`, `showTokens`, `showCost`, `showRequestSnapshot` = "What the model saw", read by `ConversationTurnTrace`), drive overrides (model, budget lift, reply language, skill preload, turn closing, reasoning effort, stall recovery, the two plan-dynamics rows, the kill switch) and the decision layer of the shown conversation (resolved line per row, rows the environment switched off disabled). The tab shows the number of active overrides. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Admin settings — the side pane's `admin` tab" (what it holds, opening it) and "Side pane" (`agentSidePaneTabsOf`, `labels.admin`); SKILL.md task table and description; web/README.md, chat-window parts table (Side pane, Admin settings rows).
- **Added (web):** the per-browser store `useAgentAdminSettings`, `getAgentAdminSettings`, `updateAgentAdminSettings`, `resetAgentAdminSettings`, `normalizeAgentAdminSettings`, `agentAdminDriveOverridesOf`, `countAgentAdminActiveOverrides`, `DEFAULT_AGENT_ADMIN_SETTINGS`, `AGENT_ADMIN_SETTING_CHOICES`, `AGENT_ADMIN_SETTINGS_STORAGE_KEY` (localStorage, every access guarded; without storage it works in memory; an unknown or broken stored value reads as `inherit` / the default). Host override points of the tab (`adminSettings` of `AgentSidePaneBody`): `models` (the model override's list; default the client's `getSelectableModels`), `hiddenSettings` (a hidden setting is set back to its default and not sent), `extraSections` (placed by `position`), `decisionLayer`, `refreshKey`; labels through the host's texts and `labels.admin`. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "The store" and "Host override points"; web/README.md, Admin settings row.
- **Added (web): the chat's drive carries the overrides.** `startConversation` and `postMessage` of the client port take `adminDriveOverrides` (`ConversationAdminDriveOverrides`); `AgentChatController` fills them from the store at every send, the HTTP binding sends them as the query parameters the module's start and post DTOs already read (an override model wins over the picker's; `inherit` sends nothing). The server keeps the lock: the rows, the budget lift and a model off the customer's list apply only while an admin operates the session. The conversation read maps the decision layer an operating admin's read carries: `AgentsConversation.decisionLayer` (`ConversationDecisionLayerStatus`, `mapWireDecisionLayerStatus` in `/client`). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Where the overrides go" and "The decision layer"; skill `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md, "From the web chat"; web/README.md, "Admin drive overrides and the decision layer".
- **Tests (PHP):** the start and post DTOs hand every value the chat sends to the run-settings override, and a non-admin's override is dropped before anything is written (`AdminDriveOverridesOfTheChatTest`). — the test itself (`tests/Presentation/Api/Agents/Conversations/AdminDriveOverridesOfTheChatTest.php`); the lock it proves is taught in chat-window-parts.md, "Where the overrides go", and decision-sites.md ("A customer's values are dropped").
- **Action (host with its own settings popover):** drop the popover and its store; pass `canSeeAdminSettings` (your admin rule) to `agentSidePaneTabsOf(…, …, canSeeAdminSettings)` and `AgentSidePaneBody`, and let the "Admin" pill open the side pane with `setTab("admin")` (its badge: `countAgentAdminActiveOverrides(useAgentAdminSettings())`). A host that sent the overrides itself (through `extraRequestParameters` or its own binding) stops doing so: the package's drive sends them now, a second copy of the same parameter would be appended. Pass your admin list of eligible models as `adminSettings.models` (`AgentAdminSettingsModel`: `name`, `label`, `description` for the metrics line); without it the override offers the customer's picker list. To keep what admins stored, read your old localStorage entry once and hand it to `updateAgentAdminSettings(normalizeAgentAdminSettings(old))` (same field names; rename a `budgetOverride` field to `budgetBypass`). Display toggles now default on, "What the model saw" included. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Admin settings" (code example: tab, body, the pill with `setTab("admin")`, `models`), "Where the overrides go" (one value per parameter name, completed in this pass) and "The store" (`normalizeAgentAdminSettings` for old data, the defaults).
- **Added (web): `useResizableSplit` and `ResizableSplitHandle`** (`/chat`): a vertical separator that drives any width the host passes in (or keeps itself), with `minWidth` / `maxWidth`, the arrows and Home / End, `role="separator"` with `aria-valuenow` / `-min` / `-max` and `aria-orientation`, a double click back to the default, and optionally the width remembered per `storageKey` in localStorage (guarded). Also `clampResizableSplitWidth`, `RESIZABLE_SPLIT_KEY_STEP_PX` and the types `UseResizableSplitOptions`, `ResizableSplit`, `ResizableSplitSeparatorProps`, `ResizableSplitLimit`, `ResizableSplitHandleProps`. The package's canvas handle uses the same hook for its keys, ARIA values and reset (its drag, rubber band and pull-to-close are unchanged). — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Resizable split — `useResizableSplit`, `ResizableSplitHandle`"; web/README.md, Resizable split row.
- **Added (web): `AgentsCanvasLayout.showsResizeHandle`** (default true): `false` switches the package's handle on the edge of a split canvas off; the divider toggle then shows again where `showsDividerToggle` allows it. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, last item of the resizable split section; references/interaction-contracts.md, "A canvas inside a host's frame"; web/README.md, canvasLayout table row `showsResizeHandle`.
- **Action (host with its own handle):** a host that built its own resize handle and hid the package's with CSS can drop both: set `canvasLayout.showsResizeHandle: false` (or keep the package's) and build any other handle with `useResizableSplit` + `ResizableSplitHandle`. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, resizable split section; web/README.md canvasLayout row.
- **Not in the package:** an admin list of all agent-eligible models (the package's model route is the customer's picker list) and the request snapshot switch of a start (`storeRequestSnapshot`) stay the host's. — skill `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md, "Host override points" (`models`: the package has no admin list) — `storeRequestSnapshot` of a start stays as documented in the observability skill (request snapshots).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_ADMIN_SETTINGS_STORAGE_KEY` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AGENT_ADMIN_SETTING_CHOICES` | web/public-api.json | web/README.md |
| `AgentAdminOnOffSetting` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminReasoningEffortSetting` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingName` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsClient` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsHiddenName` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsModel` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsPane` | web/public-api.json | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentAdminSettingsPaneProps` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsSection` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminSettingsSectionId` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminTurnClosingSetting` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `AgentAdminYesNoSetting` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ConversationAdminDriveOverrides` | web/public-api.json | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `ConversationDecisionLayerStatus` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DEFAULT_AGENT_ADMIN_SETTINGS` | web/public-api.json | web/README.md |
| `RESIZABLE_SPLIT_KEY_STEP_PX` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ResizableSplit` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ResizableSplitHandle` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `ResizableSplitHandleProps` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ResizableSplitLimit` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `ResizableSplitSeparatorProps` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `UseResizableSplitOptions` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `agentAdminDriveOverridesOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `clampResizableSplitWidth` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `countAgentAdminActiveOverrides` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `getAgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `mapWireDecisionLayerStatus` | web/public-api.json | web/README.md |
| `normalizeAgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `resetAgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `updateAgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentAdminSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useResizableSplit` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.34.1..HEAD`; the
two commits were rebased onto 0.34.1, the CHANGELOG conflict resolved by hand: the `## Unreleased` block holds both
features, 0.34.1 below it unchanged).

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-widgets-specialist`: the
  description named only "side pane and its admin settings tab"; completed in this pass with `adminDriveOverrides`,
  `useResizableSplit`, `canvasLayout (showsResizeHandle)` and the triggers "a host frames the canvas or resizes a pane",
  "an admin overrides the model or decision rows in the chat" (1,022 characters, no hash character; trimmed: the fence
  syntax and `onInputFilesPasted`, both still in the body's task table).
- References and READMEs updated: chat-window-parts.md (admin settings, resizable split), interaction-contracts.md
  (`showsResizeHandle`), decision-sites.md (from the web chat), web/README.md (drive overrides, canvasLayout row, parts
  table) with the change; in this pass chat-window-parts.md ("Where the overrides go": one value per parameter name;
  the display toggles apply in every chat of the browser) and the CHANGELOG action entry (see the review).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The side pane's tab lists (`Background`, `Work plan`, `Changes`, `Context`) carry `Settings`; no text still
  says the side pane has four tabs or that the canvas handle has its own keyboard code. The CHANGELOG said a host's
  `extraRequestParameters` would append a second copy of a parameter: wrong (`buildUrl` sets one value per name, the
  host's over the package's) — corrected, with a test. Fixed a doc comment the change had moved off
  `mapWireConversation` onto `mapWireDecisionLayerStatus`.
- Standards (`ddd-standards`): no token, signed link or HMAC; no env variable, no setting. Browser storage holds only a
  per-viewer convenience (display toggles, the overrides an admin picked, a split width), every access guarded; the
  authority stays on the server (`AIConversationAgentService::driveConversation()`: rows through
  `AIConversationsService::applyAdminRunSettingsOverride()`, budget through `AIConversationDriveRequest::decideBudgetBypass()`,
  a model off the customer's list only for an operating admin).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How do I show the conversation admin settings in the side pane, only for admins, with our own model list?" →
    `ddd-module-agents-widgets-specialist` ("side pane, admin settings tab") → `canSeeAdminSettings`, `adminSettings.models`.
  - "Our 'Admin' pill should open the settings and show how many overrides are active" → the same skill →
    `setTab("admin")`, `countAgentAdminActiveOverrides(useAgentAdminSettings())`.
  - "An admin wants to force the reasoning effort or switch the decision layer off for the next message from the chat —
    what is sent and who may?" → `ddd-module-agents-widgets-specialist` ("an admin overrides the model or decision rows
    in the chat", `adminDriveOverrides`) → chat-window-parts.md "Where the overrides go"; the server side in
    `ddd-module-agents-decisions-and-guards-specialist` (decision-sites.md).
  - "I need a draggable, keyboard-accessible divider for our history column" → `ddd-module-agents-widgets-specialist`
    ("resizes a pane", `useResizableSplit`).
  - "We draw our own canvas resize handle and hide the package's with CSS" → the same skill ("a host frames the canvas",
    `canvasLayout (showsResizeHandle)`).

## Review of the diff (this pass)

- **Non-admins' overrides are dropped server-side: yes.** The rows: `applyAdminRunSettingsOverride()` returns before any
  write without `$adminIsOperatingSession` (`AdminDriveOverridesOfTheChatTest`). The budget lift:
  `decideBudgetBypass()` ANDs the request's value with the admin flag. The model: `driveConversation()` takes any model
  only for an admin, else `getCustomerSelectableAgentModels()->getModelNameIfSelectable()` (an off-list name is traced
  and ignored).
- **localStorage garbage falls back to the defaults: yes.** `normalizeAgentAdminSettings` keeps only known fields with a
  valid value (a model name over 200 characters reads as the default); broken JSON, a throwing storage and no window
  read as the defaults (specs in `_AgentAdminSettingsPane.spec.tsx`). The split width ignores a stored value that is
  no positive number.
- **Overrides sent twice: no.** The chat passes them once per send; `buildUrl` merges the binding's query and the host's
  `extraRequestParameters` into one object and sets one value per name. Test added
  (`_agents-http-admin-drive-overrides.spec.ts`, "each parameter is sent once").
- **Keyboard and ARIA of the split handle: correct.** `role="separator"`, `aria-orientation="vertical"`,
  `aria-valuemin` / `-max` (rounded, max never below min), `aria-valuenow` (absent while no width is known), focusable
  (`tabIndex` -1 and `aria-disabled` while disabled), arrows by `keyStepPx` the way they point (mirrored on a `start`
  edge), Home / End to the limits, double click resets. The canvas handle keeps its old key semantics (left widens,
  Home = widest) and gains the rounded ARIA values. The handle gets its accessible name from `label` (default "Resize").
- **"What the model saw" on by default: right.** The trace reads the toggles in every chat of the browser, whether the
  host offers the tab or not; off by default would hide the link from every reader who has no tab to switch it back,
  and an admin's pre-release trace showed it. The link stays bound only where the host or chat binds the context opener.
- **`web/public-api.json` after the rebase:** regenerated from the build (`check-package.mjs --write-public-api`) and
  compared: identical to the committed file (see Runs).
- **Fixed (doc):** the `aria-orientation` line of chat-window-parts.md that failed `DeveloperSkillNamesExistTest`;
  the orphaned `/** An AIConversation as the contract's conversation. */` comment.

## Runs

- web `npm run typecheck`: 0 errors.
- web `npm test` (vitest): 321 files, 2856 tests, all green (a first run in parallel with phpunit timed out two unrelated
  specs at 5 s, `_i18n-keys.spec.ts` and `_drive-files.spec.ts`; both green alone and in the full re-run).
- web `npm run build` (clean, i18n-keys check, vite, tsc, package check): green; `check-package.mjs --write-public-api`
  rewrote `web/public-api.json` byte-identical to the committed file — the rebase merged it correctly.
- phpunit, full suite: 9946 tests, 0 failures, 0 errors (372 skipped; deprecations and notices as before). The first run
  had 1 failure, `DeveloperSkillNamesExistTest`: chat-window-parts.md wrote `aria-orientation="vertical"`, read as an
  undeclared name — reworded in this pass.
- `ddd-knowledge-check release --since v0.34.1 --dir .`: 35 new symbols, all named; 6533 symbols and 247 links
  consistent, 0 findings; only complaint the version (`composer.json` names 0.34.1 until the release bump).

## Open points

- The display toggles live per browser, not per viewer: a customer (or an admin acting as one without the tab) in a
  browser where an admin switched a toggle off sees the filtered trace and has no control to switch it back.
- `hiddenSettings` sets a hidden setting back only while the admin tab is mounted; a value stored before the host hid
  it is sent until the tab is opened once (the server still applies it only for an admin).
- The kill switch and the budget lift are sent only when on: unticking them in the tab does not clear the conversation's
  stored value (that is an admin-console action, as documented); the decision layer section shows the stored kill switch.
