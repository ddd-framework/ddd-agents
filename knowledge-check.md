# Knowledge check 0.26.5

Version: 0.26.5
Since: v0.26.4

Patch from two findings of a host's evaluation of the connection flows. (1) The evaluation's owner click
(`[[ownerStep:run]]` / `[[ownerStep:discard]]`) and the judged run's transcript knew only `OwnerStepConfirmation`; the
proposal widgets (`MailDraftPreview`, `ContactChangeProposal`, `CalendarEventProposal`) carry the stored step and its
hash too and are now read through one interface. (2) `updateContact` without an `etag` stored no step; the tool now
binds the change to the read it makes anyway. New: `OwnerStepBoundConversationWidget` (`findOwnerStepConfirmationId()`,
`findOwnerStepContentHash()`, implemented by `OwnerStepConfirmationConversationWidget`,
`StepProposalConversationWidget`, narrowed by `MailDraftPreviewConversationWidget`), `AgentEvalShownOwnerStep::fromWidgetBlock()`
and `$widgetType`, `AgentConnectionsContactsMCPPackage::CONTACT_ETAG_MISSING`, `CONTACT_CHANGED_SINCE_READ` and the
protected `resolveEtagOfContactUpdate()`. Changed: `AgentConnectionContactUpdateRequestDto::$etag` is `?string`, not
required. No route, config key, table or column.

## Changelog entries

- **Fixed: the evaluation's owner click reaches every widget bound to a stored step, the proposals included.** —
  `ddd-module-agents-observability-specialist` references/evaluation-fixtures.md (`followUpPrompts`: which widgets a
  click takes, which are no clickable step), references/building-evaluation-in-the-host.md (the owner's click row; the
  transcript override point); `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md (the
  proposal base row: the interface)
- **Changed: `updateContact` without an etag binds the change to the read it makes.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md (contacts: the etag binding, the two refusals);
  the agent skill `Agent.Connections.Contacts` (config/app/AI/Skills/Agent/Connections/Contacts.md: "Read before write")

## New symbols

- `OwnerStepBoundConversationWidget`, `findOwnerStepConfirmationId()`, `findOwnerStepContentHash()` —
  references/widget-classes-and-wire-names.md, references/evaluation-fixtures.md,
  references/building-evaluation-in-the-host.md
- `AgentEvalShownOwnerStep::fromWidgetBlock()`, `AgentEvalShownOwnerStep::$widgetType` —
  references/building-evaluation-in-the-host.md
- `AgentConnectionsContactsMCPPackage::CONTACT_ETAG_MISSING`, `CONTACT_CHANGED_SINCE_READ`,
  `resolveEtagOfContactUpdate()` (protected) — references/agent-connections.md

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.5, since v0.26.4 (commits `0f504810`, `119d18e9`, `7bd9d7f5`; the docs fixes of this pass on top).
  Read: `git diff v0.26.4..HEAD`, with focus on `AgentEvalShownOwnerStep::fromWidgetBlock()`, the runner's
  `clickShownOwnerStep()`, `AgentStepConfirmationsService::execute()` / `discard()` / `requireStepOfOwner()`, the
  step routes of `AgentConversationStepConfirmationsTrait`, `updateContact()` with `resolveEtagOfContactUpdate()` and
  the contacts adapters; then the changelog and the touched references as the host developer reads them.
- Checks run: `vendor/bin/phpunit` green (9661 tests, 58770 assertions, 346 skipped; 8 deprecations, 3 PHPUnit
  deprecations, 46 notices, no failure); `ddd-knowledge-check release --since v0.26.4` (Core 3.62.0, which counts new
  members of existing classes) reports only the version of `composer.json` (0.26.4 until the release); coverage 5 new
  symbols (4 of them members of classes the tag had), 5 named, 0 left out with a reason, 0 not named; consistency
  5831 symbols and 241 links, 0 findings.
- Verified against the code:
  - Same path as the buttons: the click calls `AgentStepConfirmationsService::execute(conversationId, stepId,
    contentHash, ownerAccountId, false)` / `discard(…, false)`, the service methods behind the `execute` / `discard`
    routes; only `$resumesConversation` differs. The service refuses unless the clicking account owns the
    conversation, the step belongs to it and is open and not expired, and the hash matches; it re-hashes the stored
    arguments and supersedes a step whose consent lines changed. The candidate is first read with
    `requireStepOfOwner()` (same conversation, same account) and must be open.
  - Only the step shown: the hash comes from the widget the tool wrote (`buildStepWidget()` → `bindToStep()` with the
    stored id and hash). Every step widget is `IS_WRITTEN_BY_TOOLS_ONLY` (`OwnerStepConfirmation`, the proposal base),
    so a block the model writes is removed and names no step. A widget other than DRAFT `MailDraftPreview`, a proposal
    without its hash and an approval-bound proposal give no shown step (covered by a test).
  - No approval-waiting step: an approval request is its own entity (`approvalRequestId`); `bindToStep()` clears it,
    and the click reaches only an `AgentStepConfirmation` of the conversation.
  - No new production surface: the interface is read only by `AgentEvalShownOwnerStep::fromWidgetBlock()` (runner
    and `AgentEvalJudgedRunService::buildTextOfOwnerStepWidgetShownToOwner()`); no route, DTO, wire field or web
    change; the widget blocks are serialized as before.
  - Etag binding: the etag without a passed one is that of `readOne()` in the same call, the read whose values are the
    "Before" of `approvalContent` and of `ContactChangeProposal::forUpdate()`; the stored step carries it (hash and
    `If-Match`). A later change still fails at run time: the Google adapter sends the etag and maps the provider's
    stale-etag 400 to "changed since it was read"; the fake does the same (covered by a test). A passed etag that
    differs refuses before `createOperation()`, so no step and no audit row of an operation. Both refusal texts are
    constants with no etag, contact data or provider message; the not-writable refusal comes first, so the etag
    refusals tell nothing about a contact the connection may not show.
- Findings (none blocking):
  - Non-blocking, fixed in this pass (comments only): the new `findOwnerStepConfirmationId()` docblock was inserted
    under the docblock of `getProposalFields()` (MailDraftPreviewConversationWidget.php:162), and the two new
    constants under the docblock of `CONTACT_CARD_SHOWN` (AgentConnectionsContactsMCPPackage.php:78); both docblocks
    moved back to their members.
  - Non-blocking: `StepProposalConversationWidget::findOwnerStepConfirmationId()` (StepProposalConversationWidget.php:86)
    does not check `approvalRequestId`; a block with both ids is never written (`bindToStep()` clears it) and the
    click still needs an open stored step of the conversation with its hash.
  - Non-blocking: without a passed etag the step binds to the state at the update call, which can be newer than the
    `getContact` read the model described in text; the proposal widget shows that newer state as "Before", which is
    what the owner approves.
  - CI: the knowledge job checks out Core `v3.50.0` (.github/workflows/ci.yml:51) and runs `check`, so it does not
    count new members of existing classes; it sees only the old counts until the ref moves to `v3.62.0` or later.
    `composer.lock` is not committed; `composer install` resolves `mgamadeus/ddd` `^3.59.0` (vendor only, not the bin).
- Docs fixed in this pass: `AgentEvalFollowUp` docblock (every widget bound to a stored step, not only
  `OwnerStepConfirmation`); widget-classes-and-wire-names.md (a host's own step widget keeps
  `IS_WRITTEN_BY_TOOLS_ONLY`).
