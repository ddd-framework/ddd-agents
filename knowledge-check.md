# Knowledge check 3.5.3

Version: 3.5.3
Since: v3.5.2

## Changelog entries

- **An ordered chat post goes out without a second yes.** `postChatMessage` carries `MCPToolRequiresOwnerConfirmation`; a file the flow rule wants a yes for still asks; the consent step names the place and the files; the gate after an untrusted read lets the tool through into its own step. — skill `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md › "Asking stays" paragraph (the chat post carries the attribute, `AgentConnectionChatPost::hasFileRequiringOwnerConsent()` keeps the card, the consent step line with `AgentConnectionChatPost::findFileNames()`, the `writeAfterUntrustedRead` note pointing at the attribute row of injection-defence.md); skill `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md › "Posts into the own thread" (outside the own thread the order is the consent) and references/agent-connections.md › "The post card names the channel" (the consent step line). The model-facing skill text `config/app/AI/Skills/Agent/Connections/Chat.md` ("What needs the owner's yes") was changed in the code commit.
- **The step card of a chat post shows the whole text.** `AgentStepPreview::KIND_CHAT_POST` carries `text`, `isTextCut`, `connectionName`, `provider`; `ChatPostPreviewBody` draws it; new text keys. — skill `ddd-module-agents-widgets-specialist` › references/widget-classes-and-wire-names.md (the `OwnerStepConfirmation` row: `CHAT_POST`, head, `includesConsequence`, the "Post" button; the web pieces paragraph: `ChatPostPreviewBody`, `parseChatPostPreview()`, test ids `-preview-text`, `-text-cut`, `-files`); `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md › "The approval card in the thread" (the preview data, the cut by `AgentStepPreview::fitsDataLimit()` under `MAX_DATA_BYTES`); web/README.md (step previews: the package draws `DRIVE_ITEM_CHANGE` and `CHAT_POST`); the widget description `OwnerStepConfirmationConversationWidget.md` (changed in the code commit).
- **The owner-order decision carries the questions of the main line** (a part of the ordered work is covered, one part of a swap or transfer is not; `QUESTION_TARGET_COVERED` covers a place named by its everyday name and referred back to; fixture cases `chatPost.*`). — owner-consent.md › the same paragraph (everyday channel name, `QUESTION_TARGET_COVERED`, fixture `OwnerConsent.OwnerOrder.json`); the part-of-the-work and swap rules are prompt criteria of `ArgusAgentOwnerOrderDecision::buildQuestions()` and its class docblock, and the threat-case paragraph of owner-consent.md already names orders of another set as not covered.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionChatPost::findFileNames()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionChatPost.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md, .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentStepPreview::fitsDataLimit()` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepPreview.php | .claude/skills/ddd-module-agents-tools-specialist/references/slack-colleague-mode.md |

`AgentConnectionChatPost::buildStepPreviewData()` gained two optional parameters (`connectionName`, `provider`); the
web side adds `ChatPostPreviewBody`, `parseChatPostPreview()` (named in widget-classes-and-wire-names.md) and the
internal readers `readChatPostHeader` / `readChatPostRunAction` (registered through `PACKAGE_STEP_PREVIEW_*`, not
exported separately).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-decisions-and-guards-specialist`
  (owner-consent.md), `ddd-module-agents-tools-specialist` (slack-colleague-mode.md, agent-connections.md),
  `ddd-module-agents-widgets-specialist` (widget-classes-and-wire-names.md). No new skill, no description change: the
  routing rows already name the owner's order that still got a card (decisions SKILL.md) and the typed step preview
  with `registerStepPreviewBody()` (widgets SKILL.md).
- Checked against the code: the attribute and `$callProvenance->ownerOrderMayConsent = false` for a file requiring consent in
  `AgentConnectionsChatMCPPackage::postChatMessage()`; the consent step line "Post a message into the chat channel …
  with the files …" built from `findFileNames()` (escaped with `UnsafeNameCharacters`); `buildStepPreviewData()` cuts
  the text by a quarter per round until `fitsDataLimit()` holds and sets `isTextCut`; `AgentStepPreview::KINDS` now
  lists `CHAT_POST`; the web head "Post into %channel%" / "Reply in a thread of %channel%" with
  `includesConsequence: true`, the body test ids `owner-step-confirmation-widget-preview-text`, `-text-cut`, `-files`;
  the injection-defence table row "a tool declaring `MCPToolRequiresOwnerConfirmation` | runs into its own consent
  step" is what lets `postChatMessage` through the write gate. All as documented.
- References and READMEs updated: owner-consent.md, slack-colleague-mode.md (two places), agent-connections.md,
  widget-classes-and-wire-names.md (two places), web/README.md; ported from the main line's documentation of the same
  change, limited to what this branch has. README.md (root) describes no chat-post consent; no change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. The old docblock "the package's frontend does not draw it yet" of `KIND_CHAT_POST` was replaced in the code
  commit; the old sentence "connection steps (their tools carry no attribute)" of owner-consent.md was rewritten there
  too. Searched `CHAT_POST`, `postChatMessage`, "does not draw it yet", "their tools carry no" across all .md files
  outside node_modules: the remaining mentions (Agent/Tasks.md, mandates.md, eval-safety.md, the `CONNECTION_CHAT_POST`
  action class in web/README.md) concern scheduled-order permissions and test sinks and stay true.
- ddd-standards: no token, link or HMAC format, no secret, no env variable, no new setting. Untrusted input: file
  names reach the consent line escaped with `UnsafeNameCharacters`; the post text is drawn as plain text
  (`ModelText`), never markup; no new sink.
- Trigger questions (a fresh session picks the right skill):
  - "The owner wrote 'post a thank-you into #support' and still got a card to click — why?" →
    `ddd-module-agents-decisions-and-guards-specialist` (owner-consent.md: since 3.5.3 `postChatMessage` carries
    `MCPToolRequiresOwnerConfirmation`; a file the flow rule wants a yes for, a run without the owner or a chat-thread
    conversation still ask).
  - "The chat post card shows only the channel, not the text I am confirming." →
    `ddd-module-agents-widgets-specialist` (widget-classes-and-wire-names.md: `ChatPostPreviewBody` draws `CHAT_POST`;
    a step stored before 3.5.3 has no `text` and shows its title only).
