# Knowledge check 0.26.3

Version: 0.26.3
Since: v0.26.2

Patch: five follow-ups of a host's evaluation of the connection skills after 0.26.2 (Calendar, Mail and Overview
pass, Contacts 5/6). New: the value object pair `AgentDriveSkippedConnectionDrive` / `AgentDriveSkippedConnectionDrives`,
`AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()` (and its protected
`findDriveConnectionCandidatesOfCall()`), `AgentDriveStoresService::servesConnectedDrives()`,
`AgentConnectionsContactsMCPPackage::SAME_PERSON_NOTE` and `SHARED_EMAIL_NOTE` (with the protected
`findConnectionsMainFirst()`, `buildSameEmailNotes()` and `foldContactName()`), `AgentConnectionContact::$samePersonAs`,
the fake adapter's `findFixtureMailsWithSentAt()`, `findFixtureMailCount()`, `DERIVED_SENT_AT_STEP_SECONDS` and
`countContactGroupMembers()`, `AgentConnectionOperationsService::wouldWriteWidgetOncePerOwnerMessage()`,
`AIConversationMessagesService::findToolRowDeliveryWithoutRow()`, `AgentExecuteToolCallCommand::executeToolCallAsParallelCall()`, `AgentToolCallProvenance::$isInParallelToolCallChild`,
`AgentToolCallExecutionService::$executesInForkedChildProcess`, `AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`,
`AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT` and `buildGuidanceLine()`. `findFiles` stays
`MCPToolParallelSafe`: a parallel call writes no button and says to ask again on its own. No route, config key, table or column. Changed
texts: `CONTACTS_LIST_SHOWN`, the `ContactsList` widget's `WHEN_TO_USE`, the skills `Agent.Connections.Contacts` and
`Agent.Files` (bodies only, no frontmatter), the 0.26.2 changelog entry (root name, host step).

## Changelog entries

- **Fixed: a host's "not for" tail reaches the connection contacts.** — `ddd-module-agents-skills-and-purposes-specialist`
  references/writing-good-agent-skills.md ("Host person skills beside the connection contacts");
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Routing against the host's own person
  skills")
- **Fixed: one person in two connections is opened, not put to the owner as a choice.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Contact widgets": `sameEmailAs`,
  `samePersonAs`, `SAME_PERSON_NOTE`, `SHARED_EMAIL_NOTE`, `findConnectionsMainFirst()`); the Contacts skill file
- **Fixed: the fake address book counts the members of a label.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("Adapters by capability": the fake adapter's member count)
- **Fixed: every fake mail has a date.** — `ddd-module-agents-tools-specialist` references/agent-connections.md
  ("Adapters by capability": `findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS`)
- **Fixed: `findFiles` names a connected drive it leaves out, with the reason and the owner's button.** —
  `ddd-module-agents-tools-specialist` SKILL.md ("Drive mounts"), references/agent-files-and-connected-drives.md
  ("findFiles": connected drives the gate refuses, no button in a parallel call; the class table:
  `AgentDriveSkippedConnectionDrives`); the Files skill file

## New symbols

- `DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive`, `AgentDriveSkippedConnectionDrives` —
  references/agent-files-and-connected-drives.md
- `AgentConnectionOperationsService::findSkippedConnectionDrivesOfCall()` — references/agent-files-and-connected-drives.md,
  SKILL.md of the tools skill
- `AgentDriveStoresService::servesConnectedDrives()` — references/agent-files-and-connected-drives.md
- `AgentToolCallProvenance::$isInParallelToolCallChild`, `AgentToolCallExecutionService::$executesInForkedChildProcess`,
  `AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`,
  `AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT`, `buildGuidanceLine()` —
  references/agent-files-and-connected-drives.md ("findFiles": a parallel call writes no button)
- `AgentConnectionsContactsMCPPackage::SAME_PERSON_NOTE`, `SHARED_EMAIL_NOTE`, `foldContactName()`,
  `AgentConnectionContact::$samePersonAs` — references/agent-connections.md ("Contact widgets")
- `FakeMailAgentConnectionAdapterTrait::findFixtureMailsWithSentAt()`, `DERIVED_SENT_AT_STEP_SECONDS`,
  `FakeAgentConnectionAdapter::findFixtureMailCount()` — references/agent-connections.md
- `AgentConnectionOperationsService::wouldWriteWidgetOncePerOwnerMessage()`,
  `AIConversationMessagesService::findToolRowDeliveryWithoutRow()` — references/agent-connections.md ("Outward
  steps"), references/agent-files-and-connected-drives.md
- `AgentExecuteToolCallCommand::executeToolCallAsParallelCall()` — references/time-limits-and-parallel-calls.md
- Test support `SkippedDrivesAgentConnectionOperationsService` (tests only)

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.3, since v0.26.2 (commits `331dc8cc`, `c2818dd3`, `a8e1e853`, `bb1d1492`; the docs fixes of this pass on
  top). Read: `git diff v0.26.2..HEAD`, with focus on the fork-join guard of the owner widgets, the skipped-drive lines,
  `markSameEmail()` with `SAME_PERSON_NOTE`, and `findFixtureMailsWithSentAt()`; then the changelog and the touched
  references as the host developer reads them.
- Checks run: `vendor/bin/phpunit` green (9634 tests, 346 skipped, the skill lint included);
  `ddd-knowledge-check release --since v0.26.2` reports only the version of `composer.json` (0.26.2 until the
  release); 2 new symbols, both named; consistency 5787 symbols and 240 links, 0 findings. The frontmatter of
  `Agent/Files.md` and `Agent/Connections/Contacts.md` parses as YAML (unchanged by the commits; descriptions 452 and
  612 characters, `decisionCriteria` 188 and 189, limit 200).
- Verified against the code:
  - Parallel guard: every widget write of `AgentConnectionOperationsService` goes through
    `appendWidgetOncePerOwnerMessage()`, which returns `false` in a fork-join child; `appendOwnerWidgetOnce()` stops
    before it and notes the withheld button. The parallel-safe tools write no widget through `appendWidget()` directly
    (`showFiles`, `showConnections` and the schedule approval are not parallel-safe), so no conversation row is written
    from a child on these paths. The flag is set only by `app:agent:execute-tool-call`, a separate process started
    through Symfony `Process`; a turn worker never runs it, so it cannot reach a non-forked call in production.
  - Skipped drives: the result line carries the connection's name and a fixed reason; the platform note carries the
    gate's refusal (label, capability, levels, audience). No drive is listed or read, no count is given. A member
    (not the connection's owner) gets no button: `offerToExtendPermission()` and `offerToContinueInPersonalSpace()`
    return before the writer, so the parallel hint is not set for a member either.
  - Fake dates: under a pinned clock the derived dates are fixed, and search and thread read agree (test).
  - Skill texts: the Files passage matches the result and note lines (`buildResultLine()`, `buildGuidanceLine()`); the
    Contacts passage matches `SAME_PERSON_NOTE` and `findConnectionsMainFirst()`.
- Read as the host developer: missing were that the guard covers every connection gate reached from a parallel-safe
  read (not only `findFiles`), that a host tool calling `appendWidgetOncePerOwnerMessage()` gets `false` in a child,
  that the in-process command leaves the static set, how `sameEmailAs` links (any shared address, names not
  compared), and that the fake dates move with the wall-clock hour and with each sent mail. Added.
- Skills new or updated, their `description` triggers: no `SKILL.md` description changed. The agent skills
  `Agent.Files` and `Agent.Connections.Contacts` changed in their bodies (by the commits).
- References and READMEs updated in this pass: CHANGELOG.md (`## Unreleased`: "Changed: no owner widget from a
  parallel call", with its host step); tools references/agent-connections.md ("Outward steps": both writers write
  nothing in a child; "Contact widgets": how `markSameEmail()` links; the fake mailbox's dates);
  references/agent-files-and-connected-drives.md (the other parallel-safe reads in a child; where the hint shows).
- Stale knowledge removed: "Tools that may write a widget (the gated ones) are not `MCPToolParallelSafe`" stood
  without the `findFiles` exception; completed.
- Trigger questions (1-2 per feature, a fresh session picks the right skill):
  - "The agent searched the files but never mentioned my private Google Drive." -> ddd-module-agents-tools-specialist
    -> references/agent-files-and-connected-drives.md ("Connected drives the gate refuses").
  - "findFiles says 'ask again on its own to get the button'." -> ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md, references/time-limits-and-parallel-calls.md.
  - "The agent asks which of two identical Anna entries I mean." -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Contact widgets": `sameEmailAs`).
  - "Mails of the evaluation mailbox have no date / the label shows 0 members." -> ddd-module-agents-tools-specialist
    -> references/agent-connections.md (the fake adapter).
- Findings for the code:
  - BLOCKING: `sameEmailAs` turns two different people into one.
    `AgentConnectionsContactsMCPPackage::markSameEmail()` (src/Presentation/Mcp/Client/Connections/AgentConnectionsContactsMCPPackage.php:635)
    links hits on any shared address and never compares names; `SAME_PERSON_NOTE` (same file, line 69) and the
    Contacts skill (config/app/AI/Skills/Agent/Connections/Contacts.md:45) then say "ONE person, never ask which,
    use the first as the recipient", and list phone, organization and address as the differing fields, not the
    name. Two people sharing `info@…` (or a family address as a second e-mail) are merged in the agent's answer, the
    second name dropped, and the first one's primary address chosen as recipient without asking: against "Never
    guess a recipient". Before 0.26.2 they stayed separate. A fix links as one person only when the names agree
    (case and accents folded), else keeps the hint and the question; plus a test with two names on one address.
  - Not blocking: the parallel hint is set before the writer's own checks
    (src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php:469), so "ask again on its own" also
    shows where a call on its own would write no button either (already shown for this owner message, a delegation
    child, the phone line, an evaluation harness call).
  - Not blocking: `AgentExecuteToolCallCommandBudgetBypassTest` runs the command in-process
    (tests/Symfony/Commands/Agents/AgentExecuteToolCallCommandBudgetBypassTest.php:109) and leaves
    `AgentToolCallExecutionService::$executesInForkedChildProcess` at `true` for the rest of the PHPUnit process
    (as `MCPToolExecutorService::$blockedToolNames` before it); a `tearDown()` reset is missing.
  - Not blocking: a refused connected-drive read in a child (`readDocuments`, `listFiles`) gets the gate's text
    without a button and no "ask again" hint; only `findFiles` names it.
  - Not blocking: the derived fake dates count back from the number of mails
    (src/Domain/AI/Traits/Connections/FakeMailAgentConnectionAdapterTrait.php:99-103), so each mail the fake adapter
    sends moves every undated mail one hour earlier within the same run; without a pinned clock they also move with
    the wall-clock hour. Counting back from the undated fixture mails only would keep them stable.
- Re-check of the blocking fix (a17ab55f): holds

## Fixed after the knowledge pass (the blocking finding and the small ones)

- BLOCKING, fixed: `sameEmailAs` no longer merges different people. `markSameEmail()` sets `sameEmailAs` (a hint) on
  hits that share an address and `samePersonAs` only where the display names also agree after folding (case,
  accents, whitespace; `foldContactName()`; a missing name never agrees). `SAME_PERSON_NOTE` names `samePersonAs`;
  hits that share only the address get `SHARED_EMAIL_NOTE` (different people, ask which one), as in 0.26.2.
  `CONTACTS_LIST_SHOWN`, the `ContactsList` widget's `WHEN_TO_USE` and the Contacts skill
  (`Agent/Connections/Contacts.md`, body only) say the same. Tests: two names (and a nameless entry) on one
  `info@` address stay separate and get the question; one name written two ways (accents, case, spaces) is one person
  without a question; the cross-connection case asserts `samePersonAs`.
- Fixed: the parallel hint is set only where a call on its own would show the button.
  `AgentConnectionOperationsService::wouldWriteWidgetOncePerOwnerMessage()` runs the writer's checks without writing
  (no chat thread, `AIConversationMessagesService::findToolRowDeliveryWithoutRow()` — the checks `appendToolRow()`
  now shares —, not yet shown after the owner message: `isWidgetShownAfterOwnerMessage()`). Tests: already shown, and
  an evaluation harness call, name no hint.
- Fixed: the flag no longer leaks. `app:agent:execute-tool-call` restores `$executesInForkedChildProcess` and the two
  evaluation blocks of `MCPToolExecutorService` when it returns (a long-running process may run it in-process, e.g.
  a Messenger worker handling a `RunCommandMessage`; the package itself never does); the budget test resets them in
  `tearDown()` and asserts the restore.
- Fixed: the derived fake dates count back from the fixture's own mail count (`findFixtureMailCount()`, taken at seed
  or fixture load), so a sent mail moves none of them. Test: a send between two searches leaves the dates unchanged
  (fails without the fix).
- Left as noted (not blocking, unchanged): a refused connected-drive read in a child (`readDocuments`, `listFiles`)
  gets the gate's text without a button and no "ask again" hint; the dates still move with the wall-clock hour
  without a pinned clock.
