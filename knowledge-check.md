# Knowledge check 2.23.0

Version: 2.23.0
Since: v2.22.0

## Changelog entries

- **fix: tool call metrics (follow-ups of 2.22.0).** A call that throws or times out keeps the metrics it reported before (`ToolCall::applyReportedMetrics()` runs in the clean-up of the execution; the dispatch stores the row FAILED with them). A metric key needs a package prefix (`<package>.<name>`, `ToolCallMetric::normalizeMetricKey()`), a negative value is dropped, and `ToolCallMetrics::findMetric()` trims the key like a report. A call's own row stores no `callCount` (`ToolCallMetric::$callCount` is null for one call, `ToolCallMetric::getCallCount()`; rows stored with `callCount: 1` read the same). Documented: steps run by an owner's click, eval-harness calls and direct console calls store no metrics (no tool row). — .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md › "Tool call metrics" (zero or more, the prefix rule, the trimmed lookup, `callCount` only on a sum, stored on a throw or timeout, the calls that store none); `AgentToolCallProvenance::reportMetric()` docblock
- **feat(web): a click on a file card's picture or text opens its preview.** `DriveFiles` rows and `AttachedFiles` chips without the design language get ONE preview button over picture and text (`drive-files-widget-preview`, `attached-files-widget-preview`); `WidgetListRow` gains `primaryAction`; `WidgetListRow` `note`; `Button` `tabIndex`; the shared `PrimaryActionButton`; i18n key "Preview" (existing). — web/src/widgets/DriveFilesConversationWidget/DriveFilesConversationWidget.md (description and section "The tile, name and facts line are the preview"); .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md (`AttachedFilesStrip` row); web/README.md › "Drive file cards (`DriveFiles`)" (paragraph added in this pass)
- **fix: a picture of a set is called and booked once on the worker path.** The call started ahead now applies the png type of a named folder (`AgentImageGenerationService::applyPictureTypeOfNamedFolder()`), and the item's turn always takes the started call (a mismatch is a warning with both fingerprints), never a second provider call. — .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md › set run paragraph ("the item's ONE provider call and ONE booking")
- Host / operator: no setting, no schema change; no method signature changed; one public property type changed (`ToolCallMetric::$callCount` `int` → `?int`); a bare metric key or a negative value is now dropped (behaviour change for packages that reported bare keys); the preview button adds a tab stop and test ids; old ledgers hold double bookings for set pictures with a `folder` since 2.13.0. — CHANGELOG › Unreleased › Host / operator (the property type, the metric-key behaviour change and the tab stop written in this pass)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentImageGenerationService::applyPictureTypeOfNamedFolder()` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `ToolCallMetric::getCallCount()` | src/Domain/AI/Entities/Conversations/Messages/Metrics/ToolCallMetric.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |
| `ToolCallMetric::normalizeMetricKey()` | src/Domain/AI/Entities/Conversations/Messages/Metrics/ToolCallMetric.php | .claude/skills/ddd-module-agents-observability-specialist/references/trace-and-turn-events.md |

npm: no new export. `PrimaryActionButton` and the type `WidgetListRowPrimaryAction` are internal to the package
(not re-exported by `widgets/_shared/modern/index.ts` or an entry); `WidgetListRow` and `WidgetListRowProps` were
exported before and gain the optional `primaryAction` prop. i18n: no new key after the accessibility fix (the button reads the existing key "Preview"; "Preview %name%" is gone).

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.22.0..HEAD` (cdfaa681), `## Unreleased`, the
observability, tools and widgets skills and their references, `web/README.md` and the `DriveFiles` widget doc, against
`ToolCallMetric`, `ToolCallMetrics`, `AgentToolCallProvenance::reportMetric()`,
`AgentToolCallExecutionService::runToolCallWithExecutionRecords()` (the clean-up), `ToolCall::applyReportedMetrics()`,
`AgentImageGenerationService` (`runProviderCallOfRequest()`, `startImageCallAheadOfToolRun()`,
`takeImageCallStartedAhead()`, `completeImageCallStartedAhead()`), `AgentImageCallAhead::buildRequestFingerprint()`,
`AgentToolRunSetsService` (`startCallOfItem()`, `scheduleOneMoreTryWhenTheCallFailed()`, `driveItemTurn()`),
`PrimaryActionButton`, `WidgetListRow`, `DriveFileCardRow` and `AttachedFilesStrip`.

- Skills new or updated, their `description` triggers: no new skill, no description change. The observability
  description names "tool-call outcomes and metrics" since 2.22.0; the tools question table routes AI images and
  picture sets; the widgets skill routes file chips through chat-window-parts.md.
- References and READMEs updated: trace-and-turn-events.md, image-generation.md, chat-window-parts.md and the
  `DriveFiles` widget doc in the change; in this pass web/README.md › "Drive file cards" (the preview button,
  `WidgetListRow` `primaryAction`) and the CHANGELOG Host / operator part (property type, metric-key behaviour change,
  tab stop). All 3 new public symbols are named.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The 2.22.0 text "an invalid key — `ToolCallOutcomeText::normalizeKey()` — is dropped" and "`callCount`" on
  every call is replaced in trace-and-turn-events.md; the "matched by `AgentImageCallAhead::buildRequestFingerprint()`"
  text (a mismatch dropped the started call) is replaced in image-generation.md. The 2.22.0 knowledge pass's three
  metric findings (lost on a throw, `callCount` stored, calls outside the executor undocumented) are fixed or
  documented by this release. turn-trace-and-inspect.md › outcome keys still names `ToolCallOutcomeText::normalizeKey()`
  for outcome keys, which is right (outcome keys need no prefix). A repo-wide search finds no other text on these
  points. `ddd-standards`: nothing concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "My tool reports `reportMetric('latencyMs', 120)` but `--tool-metrics` shows nothing; and a call that timed out
    has no metrics at all — why?" → `ddd-module-agents-observability-specialist` › SKILL.md question table →
    trace-and-turn-events.md › "Tool call metrics" (`<package>.<name>`, `ToolCallMetric::normalizeMetricKey()`, stored
    in the clean-up, so on a throw too since 2.23.0).
  - "A picture set into a folder books two `AI.ImageGeneration` rows per picture and the turn cost brake trips
    early — is the call started ahead used?" → `ddd-module-agents-tools-specialist` › SKILL.md question table (AI
    images, picture sets) → image-generation.md › set run (`applyPictureTypeOfNamedFolder()`, the turn always takes
    the started call, the warning naming both fingerprints).
  - "Clicking the name or thumbnail of a drive file card in the chat should open the preview, like the eye button —
    and my own widget row needs the same" → `ddd-module-agents-widgets-specialist` › chat-window-parts.md /
    web/README.md › "Drive file cards" (`drive-files-widget-preview`, `WidgetListRow` `primaryAction`).
- Signatures (`git diff v2.22.0 -- src`): no public or protected method signature changed or removed; one public
  property type changed, `ToolCallMetric::$callCount` `int` → `?int` (no reader in the package outside the metric
  classes; named in the Host / operator part). The metric-key rule is a behaviour change for a package that reported
  bare keys: they are dropped silently (named in the Host / operator part).
- Review of the change (code, not knowledge), findings for the builders:
  - Double-call fix, adoption keyed per item: yes. The started calls are kept by the item's tool-run conversation id
    (`$imageCallsStartedAheadByConversationId`) and taken once (`takeImageCallStartedAhead()` unsets), so a call
    started for another item is never handed over. A set item is a model-less tool run that executes the same
    `toolArguments` the start was built from, so prompt, count and size are the same by construction; the only way to
    a mismatch is a host override of how the turn builds its request (a subclass adding a style suffix, another size
    or format). Then the item silently gets the picture of the started request (only a warning in the log): a wrong
    prompt/size/format, and in a named folder the file extension comes from the result
    (`getFileExtension()`), which may differ from the announced png path. Accepted trade-off (paid once vs. right
    request); low risk. A second `generateImages` call in the same item conversation would find nothing to take and
    call the provider itself (correct).
  - Double-call fix, a failed started call: tried once more, not twice. `scheduleOneMoreTryWhenTheCallFailed()` takes
    the failed call, marks `isRetrySpent` and starts it again after the pause; the turn of that item runs with
    `isRetryOfToolRunSpentBySetRun()` true, so the delegation tool run adds no retry of its own; a failed retry is
    taken by the turn and thrown as the call's error. At most two provider calls, a failed one books nothing. A start
    refused before the send (`startRefusal`) is thrown by the turn, not retried. No finding.
  - File cards, accessibility: no nested interactive elements (the preview button holds the tile, the name and the
    meta line; `DriveFileTile`, `AttachedFileThumb` and `StatusChip` carry no control; download, show in drive and
    remove stay beside it). Enter and Space act on key down with `preventDefault()` and `event.repeat` ignored, so one
    press acts once; a native `<button type="button">`. Findings (minor): (1) two tab stops per row for the same
    action — the preview button and the eye / new-tab button both call `preview`, so a keyboard user tabs through a
    duplicate; (2) the button's `aria-label` ("Preview <name>") replaces its content as the accessible name, so the
    facts line, the store's state chip (e.g. a scan or removed state) and the failure text inside it are no longer
    read when the button is focused; the failure `role="alert"` sits inside a button (announced, but an alert inside a
    control is unusual). Moving the state chip and the failure out of the button, or naming them with
    `aria-describedby`, would keep them reachable.
  - Metrics on a throw, double store: no. `ToolCall::applyReportedMetrics()` assigns the provenance's set (replace,
    not add) and runs once, in the clean-up; the success path no longer calls it. A forked child or background job
    hands the row over through `adoptOutcomeOf()`, which also assigns. Only if a statement before it in the same
    `finally` throws (`forgetLivePhase()`) are the metrics skipped; minor.
