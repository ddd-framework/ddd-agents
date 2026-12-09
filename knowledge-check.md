# Knowledge check 0.47.0

Version: 0.47.0
Since: v0.46.2

## Changelog entries

- feat(connections)!: permissions management of the connections. — `ddd-module-agents-tools-specialist` ›
  references/agent-connections.md › "Permissions management (since 0.47.0)", per part:
  - Purpose (`AgentConnection::$purpose`, `AgentConnection::PURPOSE_PENDING`, a row of before follows its ownership,
    `AgentConnectionsService::findPurposeOfConnection()`, `AgentConnectionsService::isPurposeChoicePending()`) — "Purpose".
  - Presets (`AgentConnectionsConfiguration::getPurposePreset()`, `purposePresets`), purpose change and its preview,
    revert through the purpose flow — "Presets", "History and revert".
  - The personal cap (`AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE`) — "The personal cap" (this pass:
    a release of before at SEND_BY_RULE asks for a yes now, TEAM for a shared team account) and "Share ceilings"
    (this pass: the effective level names the cap).
  - Approver rule (`approverRule`, `isOnlyTheConnectionOwnerApproving()`) — "Who approves".
  - The owner's explicit request (`AgentConnectionAccess::KIND_OWNER_REQUEST`, `ownerRequestAllowed`,
    `confirmsInDirectMessage`, `mayUseOnOwnerRequest()`) — "The owner's explicit request".
  - Main connection of the released space, history (`AgentConnectionPermissionChange`, failed write to the issues log)
    — "Presets", "History and revert".
  - Services, the tool `proposeConnectionPermission`, `AdminAgentConnectionPermissionsTrait`, host hooks
    `describeAccount()`, `describeAgentSpace()`, `describeAgentSpaceMembers()` — "Refusals and proposals", "Routes",
    "Host hooks of the permission screens", "Value objects"; the model side in the agent skill
    `config/app/AI/Skills/Agent/Connections/Overview.md`.
  - Read boundaries, `MailLabelsAgentConnectionAdapter`, `isListAvailable` — "Read boundaries".
  - Chat widgets `ConnectionPermissionRefusal`, `ConnectionReleaseApproval`, `ConnectionStepOutcome`, `onOwnerRequest` —
    `ddd-module-agents-widgets-specialist` › references/widget-classes-and-wire-names.md, the widgets' own `.md` files.
  - Slack cards (`AgentConnectionChatPermissionCardsService`, `AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED`,
    seven days) — "Slack permission cards"; slack-colleague-mode.md.
  - Web views of `@mgamadeus/ddd-agents/admin` — `ddd-module-agents-specialist` › references/admin-exports.md
    (this pass: the cross-skill link replaced by a skill reference, it failed the skill-format contract test).
  - Data step `app:agent:connections:backfill-purposes` — `ddd-module-agents-observability-specialist` ›
    references/console-commands.md; agent-connections.md; host-duties.md.
  - Host duties and DDL — `ddd-module-agents-specialist` › references/host-duties.md (this pass: `viewerAccountId`, the
    cap on released personal rows of before with TEAM as the way out, the protected `injectReadAlongSignal()`).
- fix(connections): read-along entry takes the reading thread
  (`AgentConnectionInboundService::injectReadAlongSignalIntoThread()`) — `ddd-module-agents-tools-specialist` ›
  references/slack-colleague-mode.md › "Read along".

## New symbols

283 new public symbols since v0.46.2 (92 members of classes the tag had): 241 named by the knowledge, 42 left out by
the existing `knowledge-check.json` patterns (request/response DTOs, props, API option and argument types).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist`: description
  "capability ceilings" → "connection permissions" (1,018 characters, quoted, no `#`), and a routing row for the
  permissions management (purpose, pending sign-in, personal cap, approver, owner's request, history, read boundaries,
  mail labels, `proposeConnectionPermission`, Slack cards, admin routes; symptoms "a new connection that is never
  used", "a released personal account suddenly asks for a yes"). Every SKILL.md description is at most 1,024
  characters and quoted.
- References and READMEs updated in this pass: agent-connections.md ("Share ceilings", "The personal cap"),
  host-duties.md, admin-exports.md (link), CHANGELOG host duties (the cap on legacy ACCOUNT_GRANTED releases, TEAM for
  shared team accounts; the backfill stores PERSONAL for them).
- Stale knowledge: "Share ceilings" said the effective level is the lower of ceiling and level only (now also the
  personal cap); fixed. slack-colleague-mode.md still names `injectReadAlongSignal()` for the inbound path: it exists
  (protected), correct as an internal name. No renamed or removed symbol found elsewhere.
- `ddd-standards`: no own token or HMAC format (the card token is a random nonce compared with `hash_equals`), no env
  variable, settings in config (`purposePresets`).
- Trigger questions:
  - "A colleague connected his Gmail, but the agent never uses it — and our shared team mailbox released to the
    support space asks for approval since the update. Why?" → `ddd-module-agents-tools-specialist` (agent-connections,
    "Purpose": PURPOSE_PENDING until the purpose dialog; "The personal cap": set TEAM).
  - "Who confirms when someone asks the agent in a Slack thread to send through the owner's account, and how does the
    owner take back a permission change?" → `ddd-module-agents-tools-specialist` (agent-connections, "Who approves",
    "The owner's explicit request", "History and revert").

## Review findings

- RESOLVED before the tag (was blocking, (b)) — the fix stores every owner-requested SEND/CREATE with its click card whatever `byButtonInChat` says, refuses where no card can reach the owner (`OwnerConsentVerdict::FAILURE_NO_CLICK_CARD`, `AgentConnectionChatStepCardsService::findReasonWithoutDirectMessageCard()`) and records `OWNER_CLICK` / `DRAFT_NO_CLICK` / `EVALUATION_HARNESS`; `AgentConnectionOwnerRequestCardClickTest` runs the real consent path with `byButtonInChat` off. Original finding: the owner's explicit request does not always need the owner's direct-message click.
  `AgentConnectionOperationsService::runOwnerRequestedStep()` (src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php:707)
  goes through `OwnerConsentsService::requireOwnerConsentForStep()`; the stored step with its direct-message card
  (`AgentStepChatCard::pendingDirectMessage()`, src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php:175)
  exists only when `isStepConfirmedByButton()` holds
  (src/Domain/AI/Services/Conversations/Agent/OwnerConsentsService.php:808), i.e. `AI.ownerConsent.stepConfirmation.byButtonInChat`
  on — package default false (src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentSettings.php:32,
  config/app/AI/ownerConsent.php:27) — and not on a phone line. Otherwise the decision model reads the owner's typed
  yes in the conversation (in a Slack thread: in the thread others read) and SEND/CREATE reach the provider without a
  click; the history then still records `DIRECT_MESSAGE` (AgentConnectionOperationsService.php:714-719). The
  CHANGELOG ("every send and create waits for the owner's confirmation … as a direct message card … at every level")
  and agent-connections.md:1022 promise more. `AgentConnectionOwnerRequestConfirmationTest` stubs
  `requireOwnerConsentForStep()` and does not see this. Fix the code (force the stored step for
  `confirmsInDirectMessage`) or narrow the docs and the history value. Not reachable: a standing mandate (no
  connection tool carries `MCPToolRequiresOwnerConfirmation`, so `ownerConsentCoveringMandateActionClass` stays null),
  unattended runs (refused first), an approved request (opened only on the release path).
- (a) holds: `isPurposeChoicePending()` checks only the marker and only with the columns
  (AgentConnectionsService.php:417); `findPurposeOfConnection()` returns the ownership's purpose for a null or unknown
  value (:368); the only skip is in `resolveConnectionForCapability()` (:1593); only `createPendingConnection()` writes
  the marker, for a new non-agent-owned row (:1934).
- (c) holds: `answerPermissionButton()` checks owner/asker, then age (`MAXIMUM_CARD_AGE_SECONDS` 604800; a card
  without `postedAt` counts as old), then claims the card with a conditional UPDATE marker PERMISSION_CARD →
  PERMISSION_CARD_ANSWERED (`AgentConnectionThreadMessagesService::claimPermissionCardAnswer()`); every card option is
  in `CARD_OPTIONS`; a refused click is answered ephemerally to the clicker only.
- (d) holds with one note: the purpose revert refuses a from-value outside `PURPOSES` (pending/null) and calls
  `setPurpose()` with no ticked lines, so raises in the preview are skipped (AgentConnectionPermissionSettingsService.php:446-452).
  It "raises" only as an `AgentConnectionRefusedException` (a 4xx refusal) for a non-revertible entry or missing
  schema, by design. Resolved: the preview now names it (`FIELD_PERSONAL_CAP_LIFTED`). Was: reverting PERSONAL → TEAM/AGENT lifts the personal cap itself, so a stored
  release ceiling above SEND_WITH_APPROVAL takes effect again without a preview line naming it.
- (e) holds: `getEffectiveLevel()` caps every KIND_RELEASE access of a PERSONAL purpose (AgentConnectionsService.php:352),
  and the purpose reads the ownership without the columns; the cell editor and the refusal limit use the same purpose
  check (AgentConnectionPermissionSettingsService.php:195, AgentConnectionOperationsService.php:903). A pending
  connection is uncapped but never resolved.
- CHANGELOG: DDL matches the generated models (six nullable columns, `accessKind`, the new table with FK cascade and
  the three entity indexes). Host duty added in this pass for the cap on legacy ACCOUNT_GRANTED releases.

## Checks

- `php tests/Support/bin/phpunit.php`: before this pass 10,351 tests with 1 failure
  (`DeveloperSkillFormatTest::testEveryReferenceAndTemplateIsLinkedAndEveryLinkResolves`, the out-of-skill link in
  admin-exports.md); after it 10,351 tests, 61,834 assertions, OK (392 skipped without a database; 8 deprecations,
  2 notices, none failing).
- `vendor/bin/ddd-knowledge-check release --since v0.46.2 --dir .` (composer.json version set to 0.47.0 for the run,
  restored after): 283 new symbols, 241 named, 42 left out with a reason, 0 not named; consistency 7,590 symbols and
  250 links, 0 findings; OK.
