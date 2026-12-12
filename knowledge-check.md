# Knowledge check 2.5.0

Version: 2.5.0
Since: v2.4.0

## Changelog entries

- feat(web): the agent composer bar, always open at the bottom of every page (`AgentComposerBar`, `@mgamadeus/ddd-agents/chat`). The host's mascot left outside a pill (a node or a function of the bar's state `idle | compact | focused | busy`), centred in the content area after `--ddd-content-inset-left`; the short pill while the page scrolls down (every scroller of the page by default, caught in the capture phase on `document`), full again on the way up, at a scroller's top or end, after the scroll rested (`restDelayMs`), under the pointer and with the focus; reduced motion respected. On a phone (≤ 767 px) a band over the window that rests as a 48 px pill beside a shell's menu button and takes the row above the keyboard with the focus. Host options: `onSubmit` (else `startConversation` in `agentSpaceKey`), `onOpenConversation`, `placeholder`, `form="face"` (the mascot alone in the corner), `isHidden`, `isBusy`, `countBadge`, `voiceStartButton`, `firstVisitHint` (once per browser), `keyboardShortcut` (⌘J / Ctrl+J), `inputProps`, `scrollContainer`, `phoneMaxWidthPx`; colours and sizes through the roles `--agents-composer-bar-*`. A page that pins its own bottom bar marks it with `data-agents-page-bottom-bar` (`face`, `hidden`) or calls `useAgentComposerBarPageBottomBar` (`lift`). — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md ("The agent composer bar — `AgentComposerBar`"), SKILL.md routing row; web README › "The agent composer bar" (behaviour, host options).
- feat(web): the bottom-bar contract with a host shell, by documented names only: `body[data-ddd-bottom-bar]` = `rest | composer | other` (absent: no bottom bar), `--ddd-bottom-bar-menu-width`, `--ddd-content-inset-left`, `--ddd-keyboard-inset`, `--ddd-bottom-bar-lift`, `body.agent-modal-open`, the event `ddd-bottom-bar-composer-focus` on `document` and the shell's layer `--layer-chrome` (the band one above it), exported as constants (`DDD_BOTTOM_BAR_ATTRIBUTE`, …, `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT`, `DDD_SHELL_CHROME_LAYER_PROPERTY`, `markDddBottomBarComposerFocus`, `readDddBottomBarState`). The composer dispatches the event on every focus change and sets `composer` on focus and `rest` on blur, only while the attribute is present and never over `other`. The composer publishes `--ddd-composer-band-height` on `<body>` (`DDD_COMPOSER_BAND_HEIGHT_PROPERTY`): the room its band takes at the window's bottom, `0px` while hidden, removed on unmount; a shell pads its content by it. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md ("The agent composer bar — `AgentComposerBar`"), SKILL.md routing row; web README › "The agent composer bar" › "The bottom-bar contract with a host shell".
- feat(web): every package composer marks its editable text with `data-agents-composer-input`; `focusAgentsComposerInput(scope)` focuses one now or once it mounts, `isAgentComposerBarShortcut` / `agentComposerBarShortcutLabel` are the ⌘J / Ctrl+J helpers. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md ("The agent composer bar — `AgentComposerBar`"), SKILL.md routing row; web README › "The agent composer bar" (Keyboard).
- Host steps for the composer bar: web README › "Host adoption of the composer bar" (mount, mascot, options, the shell contract, roles; re-run the text export for "Open the conversation" without a context). No peer range changes. — web README › "Host adoption of the composer bar" (by this pass); chat-window-parts.md points there.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY` | web/public-api.json | web/README.md |
| `AGENTS_COMPOSER_FOCUS_WAIT_MS` | web/public-api.json | web/README.md |
| `AGENTS_COMPOSER_INPUT_ATTRIBUTE` | web/public-api.json | web/README.md |
| `AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE` | web/public-api.json | web/README.md |
| `AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY` | web/public-api.json | web/README.md |
| `AGENT_COMPOSER_BAR_PAGE_EDGE_PX` | web/public-api.json | web/README.md |
| `AGENT_COMPOSER_BAR_REST_DELAY_MS` | web/public-api.json | web/README.md |
| `AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX` | web/public-api.json | web/README.md |
| `AGENT_MODAL_OPEN_CLASS_NAME` | web/public-api.json | web/README.md |
| `AgentComposerBar` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/SKILL.md |
| `AgentComposerBarFirstVisitHint` | web/public-api.json | web/README.md |
| `AgentComposerBarForm` | web/public-api.json | web/README.md |
| `AgentComposerBarInputProps` | web/public-api.json | web/README.md |
| `AgentComposerBarPageBottomBarMode` | web/public-api.json | web/README.md |
| `AgentComposerBarProps` | web/public-api.json | left out: *Props |
| `AgentComposerBarScrollContainer` | web/public-api.json | web/README.md |
| `AgentComposerBarState` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DDD_BOTTOM_BAR_ATTRIBUTE` | web/public-api.json | web/README.md |
| `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DDD_BOTTOM_BAR_CONTRACT_PROPERTIES` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DDD_BOTTOM_BAR_LIFT_PROPERTY` | web/public-api.json | web/README.md |
| `DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY` | web/public-api.json | web/README.md |
| `DDD_BOTTOM_BAR_STATE_COMPOSER` | web/public-api.json | web/README.md |
| `DDD_BOTTOM_BAR_STATE_OTHER` | web/public-api.json | web/README.md |
| `DDD_BOTTOM_BAR_STATE_REST` | web/public-api.json | web/README.md |
| `DDD_COMPOSER_BAND_HEIGHT_PROPERTY` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `DDD_CONTENT_INSET_LEFT_PROPERTY` | web/public-api.json | web/README.md |
| `DDD_KEYBOARD_INSET_PROPERTY` | web/public-api.json | web/README.md |
| `DDD_SHELL_CHROME_LAYER_PROPERTY` | web/public-api.json | web/README.md |
| `DddBottomBarComposerFocusDetail` | web/public-api.json | web/README.md |
| `DddBottomBarState` | web/public-api.json | web/README.md |
| `agentComposerBarShortcutLabel` | web/public-api.json | web/README.md |
| `focusAgentsComposerInput` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `isAgentComposerBarShortcut` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `markDddBottomBarComposerFocus` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `readDddBottomBarState` | web/public-api.json | web/README.md |
| `useAgentComposerBarFirstVisitHint` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentComposerBarPageBottomBar` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |
| `useAgentComposerBarScrollCompact` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-agents-widgets-specialist` updated (no new skill).
  Its description (1023 of 1024 characters, no `#`) names `AgentComposerBar (bottom-bar contract)` and, by this pass,
  the trigger "puts the agent input bar on every page (shrinks on scroll, beside a phone menu button)". The feature
  commit had dropped `ConversationWidgetDelivery`, "A2A push", "the node schema check fails" and "decision rows" to make
  room; this pass dropped "or the picture viewer" (the routing row still names `FileViewer`). Routing row for the
  composer bar present (feature commit).
- References and READMEs updated: with the feature — chat-window-parts.md ("The agent composer bar"), web README ("The
  agent composer bar", parts table row, "The bottom-bar contract with a host shell"), `public-api.json`; by this pass —
  web README "Host adoption of the composer bar" (mount, mascot, options, shell, roles, texts; no peer range change),
  the writer of `--ddd-bottom-bar-lift` (the host, not the shell) in the contract table and in the sentence on
  `DDD_BOTTOM_BAR_CONTRACT_PROPERTIES`, an indentation slip in the Phone bullet, the docblock of
  `DDD_BOTTOM_BAR_LIFT_PROPERTY` (comment only), a CHANGELOG host-steps line.
- Checked in the code: every listed prop exists on `AgentComposerBarProps` (`onSubmit`, `agentSpaceKey`,
  `onConversationStarted`, `onOpenConversation`, `mascot`, `mascotLabel`, `placeholder`, `form`, `isHidden`, `isBusy`,
  `countBadge`, `scrollContainer`, `restDelayMs`, `phoneMaxWidthPx`, `voiceStartButton`, `firstVisitHint`,
  `inputProps`, `inputApiRef`, `keyboardShortcut`, `onKeyboardShortcutWithoutInput`, `testId`); constants 8 / 24 / 700
  / 4000 ms / 767; the contract literals in `ddd-bottom-bar-contract.ts` (pinned by `_ddd-bottom-bar-contract.spec.ts`);
  `markDddBottomBarComposerFocus` dispatches first, writes only while the attribute exists, never over `other`; no
  package code sets `agent-modal-open` (the host's agent window does). No peer range change (`package.json` untouched
  since v2.4.0); `/chat` imports nothing of `/voice` or of `@mgamadeus/ddd-admin-ui`.
- Contract tables compared literally with `@mgamadeus/ddd-admin-ui` README › Shell and navigation › "Bottom bar
  contract": `data-ddd-bottom-bar` = `rest` | `composer` | `other`, `--ddd-bottom-bar-menu-width`,
  `--ddd-content-inset-left`, `--ddd-keyboard-inset`, `--ddd-bottom-bar-lift`, `--ddd-composer-band-height`,
  `agent-modal-open`, `ddd-bottom-bar-composer-focus` (`detail.focused`), `--layer-chrome` (band at
  `calc(var(--layer-chrome, 30) + 1)`): identical names and values on both sides after this pass. Mismatches found and
  fixed: the writer of `--ddd-bottom-bar-lift` (here "the shell", there and in the shell's code the host); the admin-ui
  table lacked the event and `--layer-chrome` and named another writer of `agent-modal-open`; its skill forbade a
  composer to write the attribute itself (fixed in admin-ui 0.17.0's knowledge pass).
- `ddd-standards`: no own token, secret, setting or foreign-input sink; the first-visit hint is a `localStorage` flag,
  no setting.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none renamed or
  removed; the contradictions with the admin-ui package listed above are resolved on both sides.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "We want the agent's input bar open at
  the bottom of every page with our mascot beside it" → `ddd-module-agents-widgets-specialist` ("puts the agent input
  bar on every page", `AgentComposerBar`) › chat-window-parts.md, the composer bar, and the web README's host adoption;
  "The agent input bar should shrink while the page scrolls and grow back at the top" → same skill ("shrinks on
  scroll") › chat-window-parts.md, Scroll shrink; "On phones the agent input sits next to the shell's Menu button and
  must give way to it / to the keyboard" → same skill ("beside a phone menu button", "bottom-bar contract") ›
  chat-window-parts.md, the bottom-bar contract (and `ddd-admin-ui-specialist` from the shell side); "⌘J should focus
  the agent input from anywhere" → same skill › chat-window-parts.md, Keyboard.
