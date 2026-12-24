# AgentConnections

**Reader:** host developer

External accounts the agent works with: mailboxes (Google, IMAP/SMTP), calendars, contacts, drives (Google Drive,
native Docs/Sheets/Slides) and a team chat (Slack). Off by default (`AI.agentConnections.enabled`, every adapter off).

## Contents

1. [Files](#files)
2. [Rules the code keeps](#rules-the-code-keeps)
3. [Drives of a connection](#drives-of-a-connection)
4. [Mail attachments as files](#mail-attachments-as-files-0270)
   and [files, forwards and signatures of outgoing mails](#files-forwards-and-signatures-of-outgoing-mails-0430)
5. [Locks and counters of the connections](#locks-and-counters-of-the-connections-0241)
   and [provider errors and the auto-pause](#provider-errors-and-the-auto-pause-0270)
6. [Host hooks](#host-hooks)
7. [Share ceilings](#share-ceilings-0232)
   and [release to every space of an account](#release-to-every-space-of-an-account)
8. [Connection board: revoked grants, main connection, levels as data](#connection-board-revoked-grants-main-connection-levels-as-data-0250)
9. [Committed values instead of env](#committed-values-instead-of-env-0211)
10. [Inbound: the transport and its worker](#inbound-the-transport-and-its-worker)
11. [Firewall](#firewall)
12. [Permissions management](#permissions-management-since-0470)
13. [Tests](#tests)

## Files

| Area | Where |
|---|---|
| Entities, sets, value objects (connection, permission, release, credentials, address, account link, thread, trigger, action audit and its targets, approval request, inbound event; boundaries, ceilings, step arguments, level requests; adapter VOs) | `src/Domain/AI/Entities/Connections/**` |
| Repositories and generated models | `src/Domain/AI/Repo/DB/Connections/` |
| Services: the connections, the gate (`AgentConnectionOperationsService`), approvals, connect flows, inbound, thread replies, triggers, read cache, Drive and contacts | `src/Domain/AI/Services/Connections/` |
| Adapters (FAKE, Google, IMAP/SMTP, Slack) and their clients | `src/Domain/AI/Services/Connections/Adapters/**` |
| Inbound worker message and handler | `src/Domain/AI/MessageHandlers/Connections/` |
| MCP packages (`agent.connections.overview`, `.mail`, `.calendar`, `.contacts`, `.files`, `.documents`, `.chat`) | `src/Presentation/Mcp/Client/Connections/` |
| Admin endpoints trait, public Slack events trait | `src/Presentation/Api/Admin/Connections/`, `src/Presentation/Api/Public/Connections/` |
| Commands: sweep, Slack Socket Mode, FAKE seed | `src/Symfony/Commands/Agents/AgentConnections*` |
| Config, skills | `config/app/AI/agentConnections.php`, `config/app/AI/Skills/Agent/Connections/` |

## Rules the code keeps

- **One gate.** Every provider call goes through `runRead()` / `runOutwardStep()`: usable connection, audience rule
  (a connection private to its owner never in a conversation others read), level, stage guard (outside production
  only allow-listed recipients and internal channels, unless the stage sets `nonProductionAllowsEveryRecipient`; an evaluation harness call only through FAKE), limits, then the
  owner's consent (attended) or an approval request (unattended). Provider calls are invokable objects
  (`AgentConnectionProviderCall`), never closures; reads may be served from the connection-keyed read cache.
- **Eval runs write real accounts only when allowed.** In an eval run a write through a real provider (a draft
  included) is refused at the outward call, after the owner's step, by `requireEvalExternalWriteAllowed()` in
  `executeStep()` and before a draft in `runRead()`, unless the case allows the tool (`allowExternalWrites`); a FAKE
  connection (provider `FAKE` and `FakeAgentConnectionAdapter`) writes. A tool with `#[AgentConnectionToolOperation]`
  is not blocked by name in an eval run, so its write must go through `runOutwardStep()` (or `runRead()` for a
  draft); a direct call of an adapter's write method bypasses the block. Observability skill, eval-safety.md
  ("Writes to connected accounts").
- **A level lower here than set** (`listConnections`): `AgentConnectionSummaryDto::$lowerLevelNote`
  (`AgentConnectionsService::explainLowerLevel()`) names the reason and what helps — a connection only for its owner
  in a conversation others read (continue in the personal space, or the space-wide visibility), no release to this
  space, or the release's ceiling — in the application's names of the two visibility options (`getOwnerFacingText()`
  keys `visibility.ownerOnly`, `visibility.agentSpace`), so the agent never says "someone must switch access on".
  A release that does not share the capability reads "shared with this space (…) without MAIL (it shares FILES at
  READ there)"; each release reason adds that raising the connection's own level alone does not lift the limit. The
  level gate of a step (`AgentConnectionOperationsService::requireLevel()`, `buildLevelGapGuidance()`) refuses with
  the same reason whenever the connection's own level would suffice, and names "Its owner raises the level" only
  when the connection's own level is below the step (both, when both hold).
  The note states facts only ("What helps: …"): `listConnections` is an untrusted read and its whole result is
  screened, so "tell the owner exactly this" sits in the platform note
  (`AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE`, beside `STAGE_RECIPIENTS_GUIDANCE_LINE` for
  drafts to refused recipients when a connection's `recipients` is not "any address").
- **Whom a send reaches, per connection** (`listConnections`): `AgentConnectionSummaryDto::$recipients`, built by
  `AgentConnectionOperationsService::describeRecipientsOfConnection()` from the send path's own checks
  (`requireStageGuard()`, `requireEvalOutboundGuard()`, `EvalOutboundRecipientsService::findAllowedTestEmailTargets()`
  and `EvalOutboundRecipientsService::findAllowedTestPhoneNumbers()`):
  `AgentConnectionOperationsService::RECIPIENTS_ANY_ADDRESS` ("any address") for a FAKE connection and for
  production outside eval context; outside production a real connection "only" the stage allow-list (addresses; numbers
  under `text messages: …`) and `posts: only <internal channels>`, "any address" when the stage sets
  `nonProductionAllowsEveryRecipient`; in eval context only the test inboxes ("any address
  at <domain>" per test domain) and test numbers, `shares: none`, `posts: none` (both lists together: what both let
  through); `AgentConnectionOperationsService::RECIPIENTS_NONE_IN_EVAL_HARNESS` for a harness call through a real
  connection. Null on the admin screens. The refusals name the connection
  (`AgentConnectionOperationsService::STAGE_RECIPIENT_REFUSED`, `EVAL_RECIPIENT_REFUSED`, the harness and chat
  refusals), so neither the list nor a refusal reads as a rule of every connection. The line is shown in clear to
  everyone in whose conversation the connection is usable (as the stage note before it was): the stage allow-list,
  the internal channel ids and, in eval context, the test inboxes and numbers; `STAGE_RECIPIENT_REFUSED` carries the
  whole stage allow-list (numbers included) into the refusal and its audit row. Keep personal addresses off a stage's
  allow-list. The line is a description only: the guards decide each send, so a wrong line never lets a send through.
- **Chat channels as name and id** (0.31.0). The chat tools take a channel's id (`channelId`); the model often has
  only the name a person gave the channel. `listConnections` fills `AgentConnectionSummaryDto::$chatChannels` for a
  connection with CHAT above OFF here: the channels a chat tool accepts here as name, id and what the CHAT level here
  allows (`"Sales" = C-SALES (READ, SEND), C-OTHER (READ)`; SEND from SEND_WITH_APPROVAL up;
  `AgentConnectionsOverviewMCPPackage::CHAT_CHANNELS_NONE_RELEASED` when none is released). The set is the one the
  tools check (`AgentConnectionsBaseMCPPackage::findReleasedChatChannelIds()`: the CHANNEL boundary of the reach, else
  the connection's configured addresses), behind the same gates: a connection that is not usable (another stage, not
  connected, paused after provider errors), not reachable here (space, audience) or at CHAT OFF here lists none (null). Names are the `displayName` of the connection's
  addresses (`findChatChannelNamesById()`, the connection settings), the same for every provider (FAKE, Slack): a
  channel released by a boundary without an address shows its id only. In `readChatThread` / `postChatMessage` a
  `channelId` that is no released id but the display name of exactly one released channel (case-insensitive,
  trimmed, a leading `#` ignored) is resolved to that id, and the result's `note` says so
  (`AgentConnectionsChatMCPPackage::resolveReleasedChannelId()`, `buildChannelNameResolvedNote()`). A name is matched
  among the released channels only, so it never reaches another channel; an unknown or ambiguous one is refused with
  the released channels as name and id, after the space and level gates (`refuseChannelOutsideReleasedChannels()`:
  a call that may not use the connection here learns no channel).
- **Credentials are never the agent's** (0.31.0). No tool reads or returns a connection's password, token or key.
  The skill `Agent.Connections.Overview` says so to the model: asked for a credential (or offered one), it says in one
  line that it never sees credentials and that they are entered and changed only in the connection settings; its
  description routes such a request to the skill. A host whose settings screen has another name overrides the skill
  file (same path) and keeps that sentence.
- **Levels** (one ordered enum): OFF, READ, DRAFT, WRITE_WITH_APPROVAL, DELETE_WITH_APPROVAL, SEND_WITH_APPROVAL,
  SEND_BY_RULE; `AgentConnectionPermission::levelNeededFor()` maps an operation. A rule never covers a removal
  (`REMOVING_OPERATIONS`: a delete, and a merge, which deletes its donor); the one exception is a place of a connected
  drive set to `SEND_BY_RULE` under a connection at `SEND_BY_RULE`, which trashes without a yes
  ([agent-files-and-connected-drives.md](agent-files-and-connected-drives.md), "The level of a place";
  `AgentConnectionDrivePlaceLevel::levelsRequireConsentForStep()`).
- **What SEND_BY_RULE covers without asking** (`AgentConnectionOperationsService::findReasonSendByRuleDoesNotCover()`,
  override point; null = covered): a send whose recipients are all internal, or — in an attended run — whose every
  recipient is an address the owner typed in their own text rows of this conversation
  (`AgentConnectionOperationsService::findAddressesNamedByOwner()`; never an address from a tool result, a mail, a file
  or the agent's text). A conversation that members of its space only READ counts like a private one: only the
  conversation's account writes its user TEXT rows (the invariant of the owner's explicit request below), and the step
  must be that account's (acting account = the conversation's account). Never covered for an outside recipient: a
  chat thread others write in or a turn that came in through a chat connection, an unattended run (an approval request
  instead), a turn that read text of third parties (untrusted signals), a removal. When an attended step waits although
  the level is SEND_BY_RULE, the refusal the model reads ends with the reason
  (`AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER`,
  `AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_CHAT_THREAD`,
  `AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_NOT_OWNERS_CONVERSATION`,
  `AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_TARGET`,
  `AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_UNATTENDED`,
  `AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_UNTRUSTED_READ`), so the agent can tell the owner why and
  what lets the next send run (typing the address). Up to 3.25.0 a conversation others read never covered an outside
  recipient (`isReadByOthers()`, kept but no longer read by the rule; an application's override of it no longer
  changes the rule). Rows that are no order of the owner never count: a row the platform wrote, one the injection check
  blocked, and one ANOTHER ACCOUNT typed — an application whose
  owner rule lets a parent account or a colleague write into a conversation (`AgentAccountRightsService::applyAccountReadRightsOfReader()`)
  gets such rows marked at the customer drive when the signed-in account is not the conversation's
  (`AIConversationAgentService::isOwnerRowWrittenByOtherAccount()`, `AgentWorkingState::$otherAccountWrittenOwnerMessageIndexes`,
  `AgentWorkingState::markOwnerMessageWrittenByOtherAccount()`, `AgentWorkingState::isOwnerMessageWrittenByOtherAccount()`);
  such a row also starts no owner's explicit request (`AgentConnectionOperation::isOwnerRequestCandidate()`). Rows
  written before 3.26.0 carry no mark. A row a verified admin typed while operating the session (impersonation, an
  admin login on the owner's session, the admin's own conversation, since 3.27.0 the admin console) counts like the owner's own: the admin stamp
  (`AgentWorkingState::findAdminAccountIdOfOwnerMessage()`) only records who typed, and such a row never carries the other-account mark (3.26.2; 3.26.0 skipped every stamped row, 3.26.1 those of an admin who is not the conversation's account). An application with a write path outside the customer drive overrides
  `findReasonSendByRuleDoesNotCover()`.
- **Reach.** The owner of a mode-1 connection; anyone else only through an active release to an agent space the
  application says the account belongs to (`isAccountMemberOfAgentSpace()`, fail closed; the list of usable
  connections and the access of one connection ask the bulk hook `findMemberAgentSpaceIds()` once for every released
  space). Every reach names its
  `AgentConnectionReach`: a tool `inSpace(callProvenance->agentSpaceId)` (only a release to the conversation's own
  space counts), the admin screens and approval answers `acrossMemberSpaces()`, a trigger `inSpace(null)`. A release
  caps each capability (`AgentConnectionCapabilityCeilings`) and names what the space gets (0.21.0): a capability the
  ceilings do not name stays OFF there, and `releaseToAgentSpace()` (`POST connections/{id}/release`) without
  `capabilityCeilings`, or with ceilings that leave every capability OFF after the application's limits, is refused
  (400). Since the connections redesign `POST …/settings` carries name and pause only; the service share
  `setVisibility()` AGENT_SPACE (a connect-time share, tools) names what the space gets with
  `sharedCapabilities`, each at the ceiling of the host hook `buildShareCeilingsOfCapabilities()` (default READ,
  through `buildReadCeilingsOfCapabilities()`), lowered afterwards to the connection's own level
  (`buildCappedShareCeilingsOfCapabilities()`; see [Share ceilings](#share-ceilings-0232)); left out (null) or an empty
  list is refused, as is a capability the connection does not have. A share chosen at connect time
  (`shareTargetAgentSpaceId`; the request's `visibility` / `targetAgentSpaceId`, or what the host seam
  `resolveConnectShareTarget()` answers, still checked by `resolveShareTarget()`) releases the capabilities picked at
  the start (`capabilities`) that the grant covers, through the same `setVisibility()`
  (`AgentConnectionConnectsService::shareConnectionChosenAtConnect()`). The account page's step pickers tick nothing by default and name the drive roots that go
  along with Files, the folder release shares FILES alone, the IMAP connect sends `sharedCapabilities: ["MAIL"]`; a
  release for released drive roots only is FILES alone and does not make the connection AGENT_SPACE, see
  agent-files-and-connected-drives.md. A release also narrows boundaries
  (`AgentConnectionScopeBoundaries`, kinds FOLDER, LABEL, CALENDAR, CONTACT_LABEL, CONTACT_SOURCE; disjoint = nothing).
  Both are typed sets in JSON columns, also on the wire.
- **The application's highest level per capability** (0.21.0). `AI.agentConnections` `capabilityLevelCeilings`
  (capability => level, e.g. `['FILES' => 'READ']`; OFF = not offered; not named = no limit) is lowered further per
  provider by `adapters.<PROVIDER>.capabilityLevelCeilings`, never raised
  (`AgentConnectionsConfiguration::getCapabilityLevelCeiling()`; an unknown configured value counts as OFF, fail
  closed). `AgentConnectionsService::findHighestAllowedLevel()` answers it per connection; a host with a rule per
  account, ownership or provider overrides it at the same path. It is enforced on the OAuth connect (a capability not
  offered is not asked for at the provider; none left = refused) and on the grant's covered capabilities, on reconsent
  and `setLevel()` (a higher level is refused: `requireLevelAllowed()`), on every release and share (each ceiling
  lowered: `capCeilingsToAllowedLevels()`), on the initial levels (`ensurePermissions()`), and at read time for a
  level stored before the limit (`getEffectiveLevel()`). The connection detail carries `allowedLevels`
  (`AgentConnectionLevelRequests`, per capability); the step pickers of the account page offer nothing above
  it (the stored level stays shown).
- **Tools above the application's ceiling are not offered.** Every tool of a connection package declares the
  operation of its main step: `#[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_CREATE)]` (optional
  second argument: the capability, default the package's `CAPABILITY`). Its needed level is
  `AgentConnectionPermission::levelNeededFor()` of that operation without people reached (`getNeededLevel()`), the
  same mapping the runtime check applies; a call that reaches people may need more at run time, never less.
  `ToolDefinitions::forPackages()` drops a tool whose needed level is above the application-wide ceiling of its
  capability (`getCapabilityLevelCeiling($capability)` WITHOUT a provider;
  `ToolDefinitions::withoutToolsAboveCapabilityLevelCeilings()`): no tool schema, no skill tool line
  (`AISkill::getToolNames()`), no `load_tool` catalog entry, no "Capabilities restricted for this user" line
  (`AISkills::buildRestrictedCapabilitiesMarkdown()`). Example `['FILES' => 'READ']`: Agent.Connections.Documents
  keeps its five read tools; Agent.Connections.Files has none left.
  - **A skill left without tools** (`AISkill::isEmptiedByCapabilityLevelCeilings()`: it has tools and the ceiling
    drops all of them) is not offered (`AISkills::filterByCapabilityLevelCeilings()`, offer step
    `capabilityLevelCeilings` in `OfferedSkillCatalog`, also in `AIConversationEntitlement::filterSkills()`) and not
    listed as restricted: its instructions describe only steps the application never allows, and nobody can grant
    them. A skill without tools (knowledge only) is never dropped by this.
  - **Only the application-wide ceiling.** A ceiling of one adapter (`adapters.<PROVIDER>.capabilityLevelCeilings`)
    and a host override of `findHighestAllowedLevel()` differ per connection; the tools stay offered and a call is
    refused at run time, as before.
  - Read from the configuration on every build (the tool catalog memo holds code only); without a ceiling nothing
    changes. `forPackages(..., applyCapabilityLevelCeilings: false)` gives the full catalog (surface documents,
    tool-call comparisons, the agent-relevant flag scan).
  - **Declaration and step agree:** `AgentConnectionsBaseMCPPackage::createOperation()` throws a `LogicException`
    (`requireOperationWithinToolDeclaration()`) when a step's capability differs from the tool's declaration or its
    operation needs more than the declared one, before anything runs. A host's own connection package declares its
    tools the same way; a tool without a declaration is never dropped and never checked.
  - **The skill prose follows.** The connection skills wrap every passage that names a tool above a typical READ
    ceiling in `<!-- ifToolOffered: … --> … <!-- else --> … <!-- endif -->` (Documents: edit, create, comment;
    Files: trash; Mail: send, else drafts only, else read only; Calendar: create and change, cancel; Contacts: writes, merge and delete;
    Chat: post; Overview: the `sendMail` sentence; Agent.Files: "as a new Google Sheet / Doc"), decided at load time
    against the offered tools, so neither the model nor a host's lint of the effective text
    (`AISkillsService::getAISkillByName()`) sees a hidden tool. Their routing texts (`shortDescription`,
    `decisionCriteria`, `description`) follow through the frontmatter key `whenToolsNotOffered`: Documents, Agent.Files
    and Calendar under READ and DRAFT (no write), Calendar also under WRITE_WITH_APPROVAL (no cancel); Chat under every ceiling below SEND_WITH_APPROVAL (no post); Mail
    under READ (read only) and DRAFT to DELETE_WITH_APPROVAL (drafts, no send); Contacts under READ and DRAFT (read
    only) and WRITE_WITH_APPROVAL (no merge, no delete); Files under WRITE_WITH_APPROVAL (no trash; below it the skill
    has no tool and is not offered). A host with its own copy of one of these files adds the key from the package file.
    Syntax: skill `ddd-module-agents-skills-and-purposes-specialist`, reference skill-file-format, "Passages gated on
    an offered tool" and "Routing texts when tools are not offered".
  - **Routing between the sub-skills** of `Agent.Connections.Overview` (listed Contacts first): Contacts is the skill
    for a person ("who is X", the e-mail address or phone of X, a recipient known only by name); Mail names no contact
    tool and loads Contacts for an unknown recipient. A host with its own copy of Mail or Contacts takes over these
    texts (0.26.1). Contacts and the root's `description` and `decisionCriteria` name the address book of the
    connected Google or Microsoft account: who a person the owner writes or meets with is, and that person's e-mail
    address ("address" = e-mail address, not a postal one) or phone (0.26.2).
  - **Routing against the host's own person skills.** A host with skills over its own people (partners, teams,
    accounts, customers) shares the words "who is X" and "address of X" with Contacts, and the catalog decides by
    description alone. The host disambiguates in ITS skill, never in the package's: its `description` (the end, where
    the decision model keeps a "not for" tail) names what its people are ("a partner of this application by name or
    number, its postal address") and says what is not for it ("a person the owner corresponds with, their e-mail
    address or phone: → Agent.Connections.Contacts (under Agent.Connections.Overview)"); its body sends a person it
    does not find there to Contacts when connections are offered (Overview and Contacts in one `load_skills` call). The
    tail names the root: the catalog shows only `Agent.Connections.Overview`, never the sub-skill Contacts, and a tail
    naming Contacts alone is not followed (0.26.3). Recipe: skill `ddd-module-agents-skills-and-purposes-specialist`,
    reference writing-good-agent-skills, "Host person skills beside the connection contacts".
  - **A capability OFF here.** A connection whose capability `listConnections` shows at OFF in this conversation (not
    released to the space, "Only for me" in a conversation others read; `lowerLevelNote` says why) still resolves for
    its owner: the tool of the step runs into the gates of `AgentConnectionOperationsService::runRead()`, which refuse
    before any provider call or cached read. In a conversation others read, a connection without access here is
    refused by the audience gate (`requireAudienceFits()`: its owner sees `ContinueInPersonalSpace`, a shared chat
    thread no button); otherwise the level gate (`requireLevel()`) refuses and shows its owner
    `ExtendConnectionPermission`. Anyone but the connection's owner gets the refusal text only. A tool that checks a
    boundary of the release before its read or step (the channel of `readChatThread` / `postChatMessage`, the calendar
    of the calendar tools, the contacts scope, the drive reach of the drive tools) runs these gates first where the
    acting account has no access here (`AgentConnectionsBaseMCPPackage::requireConnectionGatesBeforeBoundary()`,
    `AgentConnectionOperationsService::requireConnectionUsableHere()`, 0.30.1), so a shared space answers with the
    audience refusal and its button, never "not released". The Overview and Mail skills and
    `AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE` tell the model to call the tool anyway, never
    to skip the request, and to point to a button only when the refusal says one is shown (0.26.2).
  - A host that hid such tools with a tool overlay requiring a right nobody holds drops that overlay: it put every
    tool into the restricted block of every conversation, as if an administrator could grant it.
- **Scopes (Google).** The connect asks for the read scopes of the chosen capabilities plus identity, and with levels
  chosen at the connect also their scopes ("Levels at the connect" below). A level whose
  scopes are missing is refused with `AgentConnectionConsentRequiredException` (409 `consent_required`) until a
  reconsent (`POST …/oauth/start` with `connectionId` and `requestedLevels`,
  `AgentConnectionConnectsService::startOAuthReconsent()`) granted them; the gate refuses a tool the same way and shows
  the owner `ExtendConnectionPermission`. A reconsent of a disconnected (REVOKED) connection is refused with 409
  `connection_revoked` (connect again; the web's reconnect is a new connect); without `requestedLevels` it asks again
  for the connection's current levels above OFF (renewing a consent the provider lost; 0.21.4: each lowered to what
  the application allows now, `findHighestAllowedLevel()`, one allowed only at OFF left out), and with none left it is
  refused (400). Map: `GoogleAgentConnectionAdapter::SCOPES_BY_CAPABILITY_AND_LEVEL` (cumulative), broader grants cover narrower ones (`SCOPE_IMPLICATIONS`).
- **Levels at the connect.** A new OAuth connect may name its levels per capability (`POST …/oauth/start` with
  `requestedLevels` and without `connectionId`; seam `resolveConnectLevelRequests()`;
  `AgentConnectionConnectsService::startOAuthConnectWithLevels($provider, $ownership, $accountId, $capabilities,
  AgentConnectionLevelRequests $levelRequests, $displayName, $loginHint, $agentSpaceId = null, $visibility = null,
  $targetAgentSpaceId = null)`). The one consent asks for the scopes of every level beside the read scopes of
  `capabilities` (empty `capabilities` with levels = only the capabilities the levels name). An unknown capability or
  level, or a level above what the application allows (`requireLevelAllowed()`, the same ceilings as a raise), refuses
  the start (400) before a row or a consent exists. The levels travel in the signed state (`requestedLevels`, the
  purpose token of `STATE_JWT_PURPOSE`), never in the callback's query. At the completion
  (`completeOAuthConnectWithLevelShortfalls($provider, $state, $authorizationCode, $browserNonce):
  AgentConnectionOAuthCompletion`) each level is set as chosen, capped at the highest step of the capability not above
  it whose scopes the provider granted (`findHighestGrantedLevelNotAbove()`) and at what the application allows; the
  connection is CONNECTED at what was granted. Each capped level is an `AgentConnectionLevelShortfall` (`capability`,
  `requestedLevel`, `grantedLevel`, OFF = not even reading) in `AgentConnectionLevelShortfalls` (one per capability;
  `findOfCapability()`, `describeRequestedLevels()`, `toQueryParameterValue()`), on
  `AgentConnectionOAuthCompletion::$levelShortfalls` (`$agentConnection`, `$isReconsent`, `hasLevelShortfalls()`). A
  connect that continues an existing row of the same external account takes the chosen levels in both directions
  (raised or lowered), capped the same way; capabilities not named keep their levels. A level OFF asks for nothing and
  sets OFF. The callback redirects with `connected=<id>&levelShortfalls=<capability>:<requested>:<granted>,…`
  (`AgentConnectionLevelShortfalls::QUERY_PARAMETER`, seam `buildOAuthCallbackCompletedUrl()`); the host screen names
  them in its own words (web: `parseAgentConnectLevelShortfalls()`, `AGENT_CONNECT_LEVEL_SHORTFALLS_PARAMETER`, type
  `AgentConnectionLevelShortfall`). Without levels everything is as before (`startOAuthConnect()` asks for the read
  scopes, the covered capabilities start at READ). A reconsent keeps its rule: a level not granted in full is not set;
  `completeOAuthConnect()` still throws its refusal (`AgentConnectionConnectsService::buildReconsentShortfallsRefusal()`),
  `AgentConnectionConnectsService::completeOAuthConnectWithLevelShortfalls()` answers it as data, the callback still
  answers `connectError=…` and adds `levelShortfalls`. The widget's button calls the host's
  `AgentsEnvironment.openConnectionPermissions(target)` (npm root entry) with an `AgentsConnectionPermissionTarget`
  (`connectionId`, `capability` MAIL / CALENDAR / CONTACTS / FILES / CHAT, `level` the step needs, e.g.
  `SEND_WITH_APPROVAL`): it opens the app's connection settings with that level preselected, which takes effect only once
  the owner raised it there; a host without the hook gets no button (the widget renders nothing). The block also
  carries `currentLevel`, `connectionName` and `isAllowedByApplication` (`withLevels()`): the widget draws the level
  ladder and states a level the application does not offer without a button. Both forms open with the line
  "%agentName% suggests" (`AgentsEnvironment.showsProposalEyebrow`, colour `--agents-proposal-eyebrow-color`).
- **Owner widgets of the gate.** A tool call without `connection` among several fitting connections and no default
  shows the owner `ConnectionPicker` (`AgentConnectionChoiceRequiredException` from `resolveConnectionForCapability()`,
  caught in `AgentConnectionsBaseMCPPackage::resolveConnection()`; attended, once per owner message, at least two that
  can do the step at the tool's declared level); the pick names the connection id, "always use this one" makes it the
  default at turn open. An expired, paused, failing or disconnected connection shows `ConnectionStatus` (live, with
  reconnect) where it blocks a step (`requireUsableConnection()`, an expiry in `callProvider()`); `showConnections`
  writes the overview. A writing tool may hand a typed proposal (`AgentConnectionOperation::$stepProposalWidget`, a
  `StepProposalConversationWidget`) or a typed preview (`$stepPreview`, an `AgentStepPreview`) to the gate: the owner
  confirms that instead of the two lines; unattended, the proposal is written bound to the approval request.
  `appendWidgetOncePerOwnerMessage()` is the public once-per-message writer for a call that has no operation yet.
  The mail tools: `searchMail` writes `MailMessages` and `readMailThread` writes `MailThread` (snapshots, once per call
  and connection, attended only; the result says so with `MAIL_MESSAGES_SHOWN` / `MAIL_THREAD_SHOWN`). The model's
  result of `readMailThread` still carries every body (`bodyText`, under the untrusted reading rule of its platform
  note): `MAIL_THREAD_SHOWN` forbids only the unasked repeat and lets the model quote or summarise a mail when the
  owner asks (read it out, what does it say); the owner's pick
  of a thread on `MailMessages` is a `MailMessagesPick` and the agent then reads that thread. `sendMail` hands
  `MailDraftPreviewConversationWidget::forOperation()` as the step's proposal, with `inReplyToSubject` from one
  audited, best-effort read of the thread (a refused or failing read leaves it empty and never blocks the send);
  `draftMail` shows the saved draft as a `SAVED` preview (`MAIL_DRAFT_SAVED_SHOWN`), never a consent's evidence.
  **A reply sent as a new mail.** A `draftMail` or `sendMail` without `threadId` and `inReplyToInternetMessageId`
  whose `to` names the sender of a thread this conversation read gets
  `AgentConnectionsMailMCPPackage::NEW_MAIL_TO_THREAD_SENDER_NOTE` as a platform note line: it goes out as a NEW mail,
  and the note names the thread id and the `inReplyToInternetMessageId` of the sender's newest mail in it. The threads
  are the conversation's own completed `readMailThread` calls (`findThreadIdsReadInConversation()`: the tool-call rows
  of `AgentToolCallProvenance::$conversationMessages`, newest first, at most
  `AgentConnectionsMailMCPPackage::MAX_READ_THREADS_CHECKED_FOR_NEW_MAIL_NOTE` (3),
  a read on another named connection skipped; a side that names no connection counts, and the re-read on the call's
  connection does not find a thread of another mailbox); the senders come from a read of each thread through the gate
  on the call's connection (`buildNewMailToThreadSenderNote()`): `runRead()` with its level and audience checks, one
  audit row per read, cached by the connection read cache (`AgentConnectionReadCacheService::DEFAULT_TTL_SECONDS`,
  per connection and access, not per turn), so a draft and then a send of the same mail ask the provider once. The
  `readMailThread` tool's own read is not cached, so the note's first re-read always asks the provider. Addresses are
  compared without case and display name. The note quotes only text of the platform and of the call: the sender's address as the `to` names it,
  the thread id of the conversation's own read, and the sender's internet message id only when it matches
  `AgentConnectionsMailMCPPackage::QUOTABLE_INTERNET_MESSAGE_ID_PATTERN` (RFC 5322 msg-id characters, at most 100 on
  each side of the `@`; else a fallback text names where to find it); never a subject, display name or body. A
  `sendMail` that waits for the owner's yes carries the note on its `OwnerConsentMissingException`
  text. The note never stops the mail; no conversation (the HTTP mount), a failed read or no match = no note (only a
  lost run claim or the tool's time limit, `AgentRunClaimLostException` / `AgentToolExecutionTimeoutException`, still
  reach the loop).
- **Contact widgets.** In an attended run `findContacts` and `listContactGroupMembers` write `ContactsList`, `getContact`
  writes `ContactCard` (once per owner message, `appendWidgetOncePerOwnerMessage()`); the result then carries
  `AgentConnectionsContactsMCPPackage::CONTACTS_LIST_SHOWN` / `CONTACT_CARD_SHOWN`, so the model writes one line and
  does not list the people again. `markSameEmail()` links the hits of a search: hits that share an address (primary
  or not, case folded) carry `sameEmailAs` (a hint, the other hits' names), and those whose display names also agree
  after folding (case, accents, whitespace: `foldContactName()`; a hit without a name never agrees) carry
  `samePersonAs` as well. Hits linked by `samePersonAs` are ONE person (in two address books, or twice in one), never a
  choice: a search over every connection lists the main or default connection's first (`findConnectionsMainFirst()`),
  and the result's note carries `SAME_PERSON_NOTE` (use the first, name another only where its fields differ, never ask
  which one). Hits that share only the address (two people on `info@…`, a family address) stay different people: the
  note carries `SHARED_EMAIL_NOTE` (ask which one, never guess a recipient). The Contacts skill says the same; the
  `ContactsList` widget's rows keep `sameEmailAs` as a grouping hint only. Nothing is merged unless the owner asks for
  that merge (0.26.3).
  `updateContact` reads the contact first (`readOne()`, an audited READ under the tool's name) for the before values
  and binds the step to an etag: the one the model passed from `getContact`, or, when it passed none, the etag of that
  read (`resolveEtagOfContactUpdate()`), so the step's content hash and the provider's `If-Match` carry the state the
  owner approves and a change made after it still refuses the step. A passed etag that is not the current one is
  refused before a step is stored (`AgentConnectionsContactsMCPPackage::CONTACT_CHANGED_SINCE_READ`), a contact whose
  read carries no etag and no passed one names `getContact` (`AgentConnectionsContactsMCPPackage::CONTACT_ETAG_MISSING`) (0.26.5).
  Each contact write hands a `ContactChangeProposal` to the gate
  (`$stepProposalWidget`); a merge's gains and losses come from `AgentConnectionContactMergesService::findMergeGains()`
  and `findMergeLosses()`, a label change names at most 25 people per direction (one read per person, the rest counted).
  Label names cost one extra audited groups read, only where a widget shows them. `AgentConnectionContact` carries
  `addresses`, `birthday`, `websites` and `webLink` (Google: the read mask also asks addresses, birthdays and urls) and
  the type of each e-mail, number and address by index (`emailAddressTypes`, `phoneNumberTypes`, `addressTypes`;
  `findValueType()`, `findTypeOfValue()`); a write sends the types, and `updateContact` keeps the type of a value that
  stays (`replaceTypedValues()`). The write tools take an optional `reason`, shown on the proposal.
- **Calendar tools and widgets.** `listAgenda` reads several calendars of one connection (default: every released
  calendar with readable events, `AgentConnectionCalendar::canListEvents()`; one SEARCH read per calendar), merged by
  start, at most 100; without `calendarIds` it names the calendars it left out (not released, or busy times only) in
  the result and in the widget's `omittedCalendars`. `findFreeSlots` computes free slots from `getFreeBusy` in `AgentConnectionCalendarFreeSlotsService`
  (`findFreeSlots()` with an `AgentConnectionCalendarFreeSlotQuery`, giving `AgentConnectionCalendarFreeSlots` of
  `AgentConnectionCalendarFreeSlot`; `mergeBusyPeriods()` for the widget): merged busy periods, a wall-clock day window in
  the conversation's time zone (else the primary calendar's), a quarter-hour grid, spread over the days, at most 12.
  `updateCalendarEvent` and `cancelCalendarEvent` read the event first (`getCalendarEvent()`, an audited READ) for the
  before values and the etag; the update writes only the step's `AgentConnectionStepArguments::$fieldNames` and is refused when the etag changed
  meanwhile (also when an approved request runs later). The cancel deletes under the etag the step was approved on
  (Google: `If-Match`, a 412 refuses): a step held for the owner's click is asked anew when the event changed (the
  step's target key, `AgentConnectionOperation::getContentHash()`, carries the etag), an approved request is refused
  instead of cancelling the event as it is then (`CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ`, the event
  named by id). Both tools are marked `MCPToolReturnsUntrustedContent` (they read a foreign event); a refusal that quotes
  its title marks it, and their owner-confirmation refusal carries the reading rule in the platform note. A host's own
  `CalendarAgentConnectionAdapter` implements `getCalendarEvent()`, `updateCalendarEvent()` and
  `cancelCalendarEvent(AgentConnectionCalendarEvent)` (0.26.0). The event carries `attendeeDetails`
  (`AgentConnectionCalendarAttendees` of `AgentConnectionCalendarAttendee`, `isSelf` marks the connected account) and
  `notifyAttendees`; the step's recipients are `getNotifiedAddresses()` (the account itself never), so a change
  without telling the attendees needs WRITE_WITH_APPROVAL, one that tells them SEND_WITH_APPROVAL; a cancel is a
  removal and always waits for a yes. In an attended run `listAgenda` and `listCalendarEvents` write `CalendarAgenda`,
  `findFreeSlots` writes `CalendarFreeSlots` (once per owner message, `appendWidgetOncePerOwnerMessage()`; a widget
  that cannot be written never fails the read); the result then carries
  `AgentConnectionsCalendarMCPPackage::AGENDA_SHOWN` / `FREE_SLOTS_SHOWN`. The owner's slot pick arrives as a widget
  click (`CalendarSlotPick`); it approves nothing: the agent proposes the event with `createCalendarEvent`. Each event
  write hands a `CalendarEventProposal` to the gate (`$stepProposalWidget`). A free/busy answer names the calendars
  that did not answer (`AgentConnectionBusyPeriods::$unreadableCalendarIds`): their busy times are missing, never
  free; the result says so (`FREE_BUSY_UNREADABLE`) and `findFreeSlots` is refused when none answered. Before a create
  or a move the tool reads the target calendar's free/busy for the event's window (one audited READ under the write
  tool's name) and, for a calendar of the account's own (`AgentConnectionCalendar::isOwnedByAccount()`), its events in
  that window for titles: the proposal's `conflicts`. The Google update runs `events.patch` under `If-Match` on the
  etag the step read (`patchGoogleEventIfUnchanged()`; a 412 is the same refusal as a changed etag).
  The guidance lines of `findFreeSlots` and `getCalendarFreeBusy` (`FREE_SLOTS_SHOWN`,
  `AgentConnectionsCalendarMCPPackage::FREE_BUSY_UNREADABLE_GUIDANCE`) ride in the platform note; `note` keeps the
  facts (`FREE_BUSY_UNREADABLE`, "No free slot …"). Both are untrusted READ tools, so their whole result is screened
  for injections, and the guidance ("then propose the event … with createCalendarEvent", "Tell the owner") inside it
  read as an instruction aimed at an AI and got a free-slots result removed.
- **Calendar invitations.** `AgentConnectionsCalendarMCPPackage::listCalendarInvitations()` (SEARCH, untrusted: titles and organizer names are foreign)
  reads one calendar (default `primary`) between `fromTime` and `toTime` (default now and
  `AgentConnectionsCalendarMCPPackage::DEFAULT_INVITATION_RANGE_DAYS` (28) days; at most
  `AgentConnectionsCalendarMCPPackage::MAX_INVITATION_RANGE_DAYS` (92)) through `listCalendarEvents()` and keeps the open invitations: `AgentConnectionCalendarInvitations` of
  `AgentConnectionCalendarInvitation` (`fromCalendarEvent()`: the account's own entry, `isSelf`, answers `needsAction`,
  the account does not organize the event, it is not cancelled; `addOpenInvitationOfEvent()` lists a series once by its
  earliest occurrence with `occurrenceCount`, `getInvitationKey()`, `findByEventId()`), on the result's
  `calendarInvitations`. In an attended run it writes `CalendarInvitations` (once per owner message and
  `connectionId` + range) and adds `AgentConnectionsCalendarMCPPackage::INVITATIONS_SHOWN` to the platform note; the click
  (`CalendarInvitationsConversationWidget::ANSWERED_SENTENCE`, read as `CalendarInvitationAnswerPick`) answers nothing.
  `AgentConnectionsCalendarMCPPackage::answerCalendarInvitation()` (`#[AgentConnectionToolOperation(OPERATION_UPDATE)]`, `MCPToolEffect::WRITE`, outward,
  untrusted: it reads the event) takes `eventId`, `response` (`accepted`, `tentative`, `declined`;
  `AgentConnectionCalendarInvitationAnswer::normalizeResponseStatus()`, else `UNKNOWN_RESPONSE`), an optional
  `comment` (`normalizeComment()`, at most `MAX_COMMENT_CHARACTERS` 500; none keeps the entry's own), `scope`
  (`SCOPE_THIS_EVENT` default, `SCOPE_SERIES`) and `notifyOrganizer` (default true). It reads the event
  (`readEventToAnswer()`, an audited READ): THIS_EVENT on the series' own event is refused (`AgentConnectionsCalendarMCPPackage::INVITATION_IS_SERIES`),
  SERIES on an event that does not repeat too (`AgentConnectionsCalendarMCPPackage::INVITATION_NOT_IN_SERIES`, an unknown scope `AgentConnectionsCalendarMCPPackage::INVITATION_UNKNOWN_SCOPE`); SERIES on an occurrence reads and answers
  the series' event (`recurringEventId`). `AgentConnectionCalendarInvitationAnswer::requireAnswerableSelfAttendee()`
  refuses an event without the account's own entry (`NOT_AN_ATTENDEE`) and one the account organizes
  (`ORGANIZER_OF_EVENT`), before a step exists; the same answer again is no step (`AgentConnectionsCalendarMCPPackage::INVITATION_ALREADY_ANSWERED`). The
  step is a CALENDAR UPDATE without recipients: it changes the account's own entry only and reaches no new address
  (the organizer who invited gets the reply), so it needs WRITE_WITH_APPROVAL and goes through the usual gate (owner's
  consent attended, an approval request unattended, a level rule at SEND_BY_RULE). The consent shows the generic step
  widget with `approvalSummary` and `approvalContent`, the event title escaped (`UnsafeNameCharacters`). The payload is
  `AgentConnectionStepArguments::$calendarInvitationAnswer` (`AgentConnectionCalendarInvitationAnswer`: `calendarId`,
  `eventId` — the occurrence, or the series' event —, `scope`, `responseStatus`, `comment`, `notifyOrganizer`, `etag`,
  `selfAddress`; `isForSeries()`, `getSendUpdates()`); a null answer is left out of the stored form, so the content
  hash of every other step is unchanged. `executeStep()` runs it on an adapter implementing the optional
  `CalendarInvitationsAgentConnectionAdapter::answerCalendarInvitation()` (`GoogleCalendarAgentConnectionAdapterTrait::answerCalendarInvitation()`, `FakeCalendarAgentConnectionAdapterTrait::answerCalendarInvitation()`; a host's own calendar
  adapter without it keeps working and refuses the tool with "cannot do this"). Google reads the event, compares the
  etag (`EVENT_CHANGED_SINCE_READ` with `answer`), checks the entry again on the event as it is now, and patches with
  `attendeesOmitted: true` and the account's own entry only (cloned, `responseStatus` and `comment` changed:
  `findGoogleSelfAttendee()`), under `If-Match` (`patchGoogleEventIfUnchanged()` with the step name `answer`), with
  `sendUpdates` `all` (organizer told) or `none`; no other attendee and no field of the event is sent. The FAKE adapter
  changes the `isSelf` entry of the event, or of the series' event and every occurrence naming it, records
  `CALENDAR:ANSWER` and gives each answered event a new etag. `AgentConnectionCalendarAttendee::$comment` carries an
  attendee's comment (foreign text). The stage recipient rule decides whether the organizer is told, never whether
  the answer runs: when the step is built, `AgentConnectionOperationsService::isRecipientAllowedByStageGuard()` (the
  rule of `requireStageGuard()`: always in production, through a FAKE connection and with
  `nonProductionAllowsEveryRecipient`; else only an address on `nonProductionAllowedRecipients`, an unknown organizer
  fails closed) is asked for the event's organizer. Not allowed: `notifyOrganizer` becomes false
  (`sendUpdates=none`), `AgentConnectionCalendarInvitationAnswer::$isOrganizerNotificationWithheldByStage` is set, and
  the step's content and the result's `note` carry
  `AgentConnectionCalendarInvitationAnswer::ORGANIZER_NOT_TOLD_BY_STAGE_RULE`. The decision is stored with the step,
  so an approved request runs exactly what was shown. An explicit `notifyOrganizer: false` needs no check; the eval
  guards (no real write in an eval run unless allowed) stay as for every step.
- **Adapters by capability.** The Google adapter and the fake adapter keep one trait per capability in
  `src/Domain/AI/Traits/Connections/`: `GoogleMailAgentConnectionAdapterTrait`, `GoogleCalendarAgentConnectionAdapterTrait`,
  `GoogleContactsAgentConnectionAdapterTrait` (beside the drive trait), and `FakeMailAgentConnectionAdapterTrait`,
  `FakeCalendarAgentConnectionAdapterTrait`, `FakeContactsAgentConnectionAdapterTrait`. The classes keep the provider
  plumbing (OAuth, token refresh, `getAuthorizedClient()`), the public constants (`CONTACT_READ_MASK` …) and the shared
  helpers; a host's same-path subclass of an adapter overrides a method as before.
  A drive write's typed preview comes from `AgentConnectionDriveStepsService::buildStepPreview()` (asked by the gate
  after the consent lines): `DRIVE_ITEM_CHANGE` with the change (`findStepPreviewChange()`: the step kind, or
  `PREVIEW_CHANGE_CREATE_FILE` for `createFile`), drive and folder, the item the gate read for the step
  (`AgentConnectionFileTargetPlace::$item`; nothing is read for the preview), the new name, the target folder, the start
  of a text (`PREVIEW_TEXT_EXCERPT_CHARACTERS`, 600) or comment (`PREVIEW_COMMENT_EXCERPT_CHARACTERS`, 300), the cells of
  a sheet write (`PREVIEW_MAXIMUM_ROWS` 20 × `PREVIEW_MAXIMUM_CELLS_PER_ROW` 10, each `PREVIEW_CELL_CHARACTERS` 60) and
  the names of a batch copy (`PREVIEW_MAXIMUM_ITEM_NAMES` 5); rows, texts and names are cut until the JSON fits
  `AgentStepPreview::MAX_DATA_BYTES`. Names in it are escaped (`<U+202E>`, Core's `UnsafeNameCharacters`; agent-files-and-connected-drives.md, "Names with unsafe characters"). A host's own file step gets it by setting `stepKind` like the package's.
  A mail message (`AgentConnectionMailMessage`) carries `fromName`, `isUnread`, `hasAttachments`, `attachments`
  (`AgentConnectionMailAttachments` of `AgentConnectionMailAttachment`, id = the MIME part id) and `webLink`: Google
  from the UNREAD label, the parts with a filename and `buildMailThreadWebLink()` (a saved draft:
  `buildMailDraftWebLink()`); IMAP from `\Seen` and `BODYSTRUCTURE` (`ImapClient::fetchFlagsAndBodyStructure()`,
  parsed by `ImapFetchResponseParser`: quoted strings, literals, at most 24 levels and 50 attachments), no link; the
  fake adapter from its fixture keys. The fake mailbox's `searchMail` reads the Gmail operators the Mail skill teaches
  (`FakeMailSearchQuery`: from:, to:, cc:, subject:, filename:, is:unread / is:read / is:starred / is:important,
  has:attachment, in:inbox (a fixture mail without labels counts as in the inbox) / in:sent / in:anywhere, label:,
  after: / before:, newer_than: / older_than: from the run's clock, quoted phrases, plain words, "-" negation, OR and
  {…}); an unknown operator, an operator without a value (`is:`) or an unreadable value (also a date that is no
  calendar day) is dropped and never empties the result, an overflowing `newer_than:` / `older_than:` is clamped, the
  query is read up to `MAX_QUERY_LENGTH` characters and braces `MAX_BRACE_DEPTH` levels deep, a date filter keeps a mail without `sentAt`. Its thread read cuts each body to
  `GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS` like the real adapters (0.26.2). Every fake mail has a
  date, as a real one has from its Date header: a fixture mail without a readable `sentAt` is dated before the
  run's clock cut to the full hour, `DERIVED_SENT_AT_STEP_SECONDS` (an hour) apart in fixture order, the last one
  newest (`findFixtureMailsWithSentAt()`), counted back from the fixture's own mail count
  (`FakeAgentConnectionAdapter::findFixtureMailCount()`, taken when the world is seeded or read from the fixture,
  before any mail the fake adapter sends), so a sent mail moves none of them; a sent mail is dated at the clock. The
  dates are fixed under a pinned clock (a recorded run, a test); on the wall clock they move with its hour. The fake address book counts a label's
  members from the fixture contacts that carry it (`labels`, My Contacts only) as the provider's `memberCount` does;
  a larger `memberCount` of the fixture stays (0.26.3).
- **Outward steps** carry `AgentConnectionStepArguments` (one typed payload per kind); an approval stores
  `toStoredJson()` and runs exactly that. The per-recipient limit counts `AgentConnectionActionTargets` by exact
  target. Tools that may write a widget (the gated ones) are not `MCPToolParallelSafe`; a widget is written once per
  owner message (`appendOwnerWidgetOnce`, from the stored rows). Both writers, `appendOwnerWidgetOnce()` and
  `appendWidgetOncePerOwnerMessage()`, write nothing in a fork-join child
  (`AgentToolCallProvenance::$isInParallelToolCallChild`): a parallel-safe read that reaches a gate there (`findFiles`
  and its skipped connected drives; `listFiles`, `readDocument` or `readDocuments` on a connected drive) gets the
  gate's text without a button, and the operation notes it (`AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall`,
  set only where the same call on its own would write the button: `wouldWriteWidgetOncePerOwnerMessage()` runs the
  writer's checks without writing — no chat thread, a row `AIConversationMessagesService::findToolRowDeliveryWithoutRow()`
  would deliver (no evaluation harness, delegation child or phone line), not yet shown for this owner message). Only
  `findFiles` turns that into "ask again on its own"; a
  host tool that calls `appendWidgetOncePerOwnerMessage()` from a parallel-safe method gets `false` there (0.26.3).
- **Approvals** run at most once: a conditional `UPDATE … WHERE status = OPEN`; expired requests are refused and
  expired by the sweep; an approved step runs the stored arguments after a content-hash check.
- **OAuth** binds the consent to the starting browser (HttpOnly nonce cookie, hash in the signed state) and uses PKCE.
  The state is a JWT of the purpose `agents.connection-oauth` (`AgentConnectionConnectsService::STATE_JWT_PURPOSE`;
  Core's `JWTPayload`, key derived from `APP_SECURITY_JWT_SIGNING_KEY`), valid 15 minutes; a login token or a token of another purpose
  is refused as state.
- **Rows that change concurrently** (error counters, status, thread answers, trigger stamps, settings) are written with
  conditional DQL updates or `updatePartialIgnoringRights()`, never a full-row update.

## Drives of a connection

A drive connection is reached only below its ACTIVE roots (`AgentConnectionDriveRoot`: a folder or a shared drive,
or a rule `ALL_SHARED_DRIVES` / `WHOLE_ACCOUNT` / `MY_DRIVE`), each released to agent spaces. The whole My Drive
(`MY_DRIVE`, 0.24.0) stays with a connection its owner alone sees unless the host hook `mayShareWholeMyDriveRoot()`
allows a share (below). The base file tools of `Agent.Files`
(`findFiles`, `listFiles`, `readDocument`, `readDocuments`, `copyFiles`, `showFiles`) read and copy them; the
connection packages add the writes (`Agent.Connections.Files`: `createFile`, `renameFile`, `moveItem`,
`trashDriveItem`) and the native Google documents (`Agent.Connections.Documents`). Item arguments take the reference
`external/<id>`, a `drivespaces/<name>/…` path or a bare provider id. Roots and their ways, rule roots, the reference
resolvers, the listeners (`AgentConnectionDriveItemWrittenListener`, `AgentConnectionDriveRootsChangedListener`),
the batch copy (`STEP_COPY_BATCH`, `CopyingDriveAgentConnectionAdapter`), listed vs usable connections and the sheet
range key: [Agent.Files and connected drives](agent-files-and-connected-drives.md).

Each root may carry its own FILES level (`AgentConnectionDriveRoot::$filesLevel`: read only, write with consent, write
without consent; null = as the connection), never above the connection's: `runOutwardStep()` refuses a write in a
read-only place, asks in a place with consent even where a rule would write, and writes without a yes in a place
without consent while the connection is at SEND_BY_RULE (the untrusted-read guard still asks). A person's own write
(`runPersonStep()`, a screen or a drive package) in a read-only place is refused with 403
(`AgentConnectionPlaceReadOnlyException`); with or without consent it goes through (the click is the yes); a screen
hides those actions through `AgentConnectionDrivePlaceLevelsService::findPersonFilesLevelOfItem()`. The owner changes it
with `POST /driveRoots/{driveRootId}/filesLevel`: [The level of a place](agent-files-and-connected-drives.md#the-level-of-a-place).

## Mail attachments as files (0.27.0)

An attachment of a connected mailbox is the file `mail/<connectionId>-<messageId>-<part>` (a message id of any form
round-trips, escaped as `_XX`; an attachment without a reference says why in `fileReferenceUnavailableReason`) of the package's file source
`mail` (`AgentConnectionMailAttachmentFileSourceService`, reference `AgentConnectionMailAttachmentReference`). The mail
tools print it per attachment (`fileReference`); `copyFiles` saves it into a drive folder, `readDocument(s)` reads it,
`viewImages` shows a picture. Each read passes the gate as a mail read (level READ or higher, usable, audience,
labels), the cap `mailAttachmentMaxBytes` (default 25 MiB) holds before the bytes are fetched, and the facts are
measured from the bytes. Audience: INTERNAL for a mailbox shared with a space for MAIL, else PERSONAL (also when the
connection is shared only for its calendar or drive).
Details, the call scope and the flow-rule override for hosts on the audience rule:
[file sources in the drive tools](file-sources-in-the-drive-tools.md#mail-attachments-the-packages-own-source-mail-0270).

**Host step:** an application's own mail adapter (a class implementing `MailAgentConnectionAdapter`) implements
`readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent`:
look the part up again in the mail by the listed part id, refuse over the cap with
`AgentConnectionMailAttachmentContent::buildTooLargeText()` (before the fetch when the size is known, and after),
return null for a missing mail or part. An application with a file source of its own named `mail` renames it.

The guidance lines of the mail reads ("the owner sees this thread", the attachment references) and of the agenda
reads go into the platform note (`AgentConnectionResultMcpResponseDto::addPlatformNoteLine()`), never into the result
the injection screen reads; `note` keeps what happened.

## Files, forwards and signatures of outgoing mails (0.43.0)

**Files on a mail.** `draftMail` and `sendMail` take `files`: references or drive paths a result gave (a drive file, a
mail attachment `mail/…`, a chat file), at most `operationLimits.mailMaxFiles` (10) and `mailFilesMaxBytes` (25 MB)
together (skill `ddd-module-agents-specialist`, host limit settings reference).
`AgentConnectionMailFilesService::addFilesToDraft()` resolves each through the resolver shared with the Slack post
files (`AgentConnectionOutgoingFilesService`: `resolveFile()`, `readFile()`, `requireFileFlowAllowed()`; its
`AgentConnectionOutgoingFile` / `AgentConnectionOutgoingFiles` carry the facts) and asks the flow rule before a byte is
read: target store `mail` (`buildFileFlowTargetOfMail()`), audience INTERNAL when every recipient is internal
(`areAllRecipientsInternal()`, `AI.agentConnections.internalEmailDomains`), else SHARED. A recipient counts as
internal only as the connection's own address or ONE well-formed address of an internal domain
(`AgentConnectionOperationsService::isInternalRecipientAddress()`, also the check of a SEND_BY_RULE step): a list in
one value (`a@outside.example, b@team.example`) or a display-name form counts as outside. The draft keeps name, type, size
and the sha256 of the bytes as read from the source (`AgentConnectionMailDraft::$attachments`,
`AgentConnectionMailDraftAttachments` of `AgentConnectionMailDraftAttachment`), and these are part of the step content
hash the owner says yes to. At send, `attachUploads()` reads the bytes again into `AgentConnectionMailUploads`
(`AgentConnectionMailUpload`; `AgentConnectionMailDraft::setUploads()` / `getUploads()` / `hasAttachments()`). It
refuses a file whose bytes are no longer the ones the owner said yes to (`isContentAsDrafted()`: the same sha256, or
the same size when the draft has no hash; `FILE_CHANGED_SINCE_DRAFT`). A file refused by size or audience is named with
its reason, and the agent offers a drive link instead (`SHARE_INSTEAD_HINT`).

**Forward and sender.** `forwardOfMessageId` / `forwardOfThreadId` put a read mail below the text
(`AgentConnectionsMailMCPPackage::buildForwardedText()`, `AgentConnectionMailDraft::$forwardOfMessageId`,
`$quotedText`), add "Fwd:" to the subject and attach the mail's files (origin "Mail attachment"; pictures of its text
are left out; `withoutOriginalAttachments` leaves out all files). `fromAddress` (`AgentConnectionMailDraft::$fromAddress`) sends as an address the
mailbox lists (`AgentConnectionMailSendAsAddresses` of `AgentConnectionMailSendAsAddress`); an address it does not list
is refused. `describeDraftExtras()` writes the line of the result that names the files, the forwarded mail and the
signature.

**MIME.** `AgentConnectionMimeMessageBuilder::build()` writes the raw mail for Gmail, SMTP and the fake mailbox. It
nests multipart/mixed › multipart/related (pictures referenced by content id) › multipart/alternative only where such
parts exist, so a mail without files keeps its earlier form. The text part is `buildTextBody()` (the signature as a `-- ` block), the HTML part
`buildHtmlDocument()`. File names come in both forms (`buildAsciiFileName()`, `buildRfc2231FileName()`); a name whose header line would
pass `MAXIMUM_HEADER_LINE_LENGTH` (900) is folded, its RFC 2231 form in sections of at most `RFC2231_SECTION_LENGTH`
encoded characters (`buildRfc2231FileNameSections()`: `filename*0*=UTF-8''…`, never cut inside a `%XX`), header values
lose every control character (`cleanHeaderValue()`), base64 lines are `BASE64_LINE_LENGTH` long, and every mail carries
`COMPOSED_BY_AGENT_HEADER` (`X-Agent-Composed: yes`; a read mail with it is `AgentConnectionMailMessage::$isComposedByAgent`
and never counts as the owner's own text). A draft whose files were not read is refused. Gmail uploads a mail above
`GoogleMailAgentConnectionAdapterTrait::GMAIL_RAW_UPLOAD_THRESHOLD_BYTES` (4 MB) as a multipart upload and refuses one above
`GMAIL_MAXIMUM_MESSAGE_BYTES` (35 MB).

**Reading the parts of a mail.** An attachment carries `$isInline`, `$contentId` and `$isMessage`
(`AgentConnectionMailAttachment::withPlacement()`, `isInlinePart()`). A part without a name gets one
(`buildGeneratedFileName()`: `image-<part>.<ext>`, `<subject>.eml`, cleaned like every attachment name). A forwarded mail
(`message/rfc822`) is one attachment whose text `readDocument` reads (`MimeTextExtractor::describeMessage()`,
`findDecodedPart()`, `findAttachmentNames()`; a string parser, HTML through `SafeXml`).

**Signatures.** One `AgentConnectionMailSignature` per connection and send-as address (`AgentConnectionMailSignatures`;
`source` GMAIL or MANAGED, `isAutoAppendEnabled`, the current version) and append-only versions
(`AgentConnectionMailSignatureVersion` / `AgentConnectionMailSignatureVersions`: html, text, origin, evidence
`AgentConnectionMailSignatureEvidence`, layout, logo). The entity services are `AgentConnectionMailSignaturesService` and
`AgentConnectionMailSignatureVersionsService`; the logic is `AgentConnectionMailSignatureService`. Both repositories
let only the connection's owner read, and creates and writes go through the service with rights off, after the
connection gate or the admin manage check.

| Tool | Effect | What it does |
|---|---|---|
| `deriveMailSignature` | READ | reads the last `operationLimits.mailSignatureDerivationMailCount` (40, 5 … 100: `SIGNATURE_DERIVATION_DEFAULT_MAILS`, `…_MINIMUM_MAILS`, `…_MAXIMUM_MAILS`) sent mails of the owner (`SentMailsAgentConnectionAdapter::readSentMails()`) and returns their closing blocks as `AgentConnectionMailSignatureVariants` of `AgentConnectionMailSignatureVariant` (`deriveVariants()`, `findProposed()`), with what is missing; widget `MailSignatureProposal` |
| `proposeMailSignatureDesign` | READ | lays out lines the mails, the provider or the owner gave (`SIGNATURE_LINES_UNKNOWN` refuses others) as PLAIN, LOGO_LEFT, COLOR_BAR (`buildDesign()`; every value escaped, accent contrast checked against light and `DARK_BACKGROUND`) into `AgentConnectionMailSignatureDesigns` of `AgentConnectionMailSignatureDesign`; widget `MailSignatureDesign` |
| `setMailSignature` | MAIL:UPDATE | the owner's yes to the exact before and after (`AgentConnectionStepArguments::$mailSignatureChange`, `AgentConnectionMailSignatureChange`, widget `MailSignatureChange`, kinds SET and REVERT); `executeChange()` runs it after the yes; with GMAIL also Gmail's `sendAs` signature (`MailSignaturesAgentConnectionAdapter::updateSendAsSignature()`) |

The notes `SIGNATURE_DERIVED_NOTE`, `SIGNATURE_PROPOSAL_SHOWN` and `SIGNATURE_DESIGNS_SHOWN` go to the model with the results.

- **Auto-append:** once an address has a current version, `draftMail` and `sendMail` append it once
  (`applyToDraft()`: the text as a `-- ` block, the HTML below the body; `AgentConnectionMailDraft::$signatureText`,
  `$signatureHtml`, `$signatureVersionId`). It is not appended when the body already ends with it, when auto-append is off, or with
  `withoutSignature`. The model never writes a signature itself (Mail skill).
- **HTML:** the package's layouts escape every value and take a logo only as the part `LOGO_CONTENT_ID` of the mail or an https address.
  Foreign HTML (a person's, the provider's) goes through `sanitizeForeignHtml()`: Core's `Datafilter::sanitizeHtml()`,
  with tracking pixels removed before and after it (`removeTrackingPixels()`, `isTrackingPixel()`: an img of at most
  `TRACKING_PIXEL_MAXIMUM_EDGE` px, or hidden by its style). Over `MAXIMUM_SIGNATURE_HTML_BYTES` it is refused. It is
  sanitised again right before a version is kept.
- **Gmail:** `GoogleMailAgentConnectionAdapterTrait::listSendAsAddresses()` / `updateSendAsSignature()` (only for an
  address of `sendAs`) need `gmail.settings.basic` (`GoogleAgentConnectionAdapter::MAIL_SIGNATURE_SCOPES`,
  `isMailSignatureScopeGranted()`). No level includes this scope. It is asked only by a reconsent with
  `withMailSignaturePermission` (with `include_granted_scopes`), so existing grants keep working without it, read their
  signature and keep MANAGED ones. A change made in Gmail becomes a version `READ_FROM_PROVIDER` (`syncFromProvider()`).
- **IMAP** reads sent mails from the credentials' `sentFolder` (default `Sent`) and keeps MANAGED signatures only;
  the fake mailbox implements both ports (`FakeMailAgentConnectionAdapterTrait::readSentMails()`,
  `listSendAsAddresses()`, `updateSendAsSignature()`).
- **Before the DDL** of the two tables (`AgentConnectionMailSignatureSchemaService::hasMailSignatureTables()`): no
  signature is read or appended, every write (`setMailSignature`, revert, auto-append, loading from the provider) is
  refused with the missing tables named (`requireSignatureTables()`), mails go out as before; the installation check
  warns.
- **Admin:** `AdminAgentConnectionMailSignaturesTrait` (routes: skill `ddd-module-agents-specialist`, admin views
  reference); the list
  (`AgentConnectionMailSignatureOverviews` of `AgentConnectionMailSignatureOverview`) compares with the provider only
  for an account that may change the connection; the test mail goes only to a send-as address of the mailbox.

**Members by full name** (0.43.0): the draft `AgentConnectionMailDraft::$quotedText`, `AgentConnectionMailDraft::$signatureHtml`,
`AgentConnectionMailDraft::$signatureVersionId`, `AgentConnectionMailDraft::buildTextBody()`,
`AgentConnectionMailDraft::getUploads()`, `AgentConnectionMailDraft::hasAttachments()`; the parts
`AgentConnectionMailAttachment::$isInline`, `AgentConnectionMailAttachment::$contentId`,
`AgentConnectionMailAttachment::$isMessage`, `AgentConnectionMailAttachment::isInlinePart()`,
`AgentConnectionMailAttachment::buildGeneratedFileName()`, `MimeTextExtractor::findAttachmentNames()`,
`MimeTextExtractor::findDecodedPart()`; the MIME builder
`AgentConnectionMimeMessageBuilder::buildAsciiFileName()`, `AgentConnectionMimeMessageBuilder::buildRfc2231FileName()`,
`AgentConnectionMimeMessageBuilder::buildRfc2231FileNameSections()`, `AgentConnectionMimeMessageBuilder::MAXIMUM_HEADER_LINE_LENGTH`,
`AgentConnectionMimeMessageBuilder::RFC2231_SECTION_LENGTH`,
`AgentConnectionMimeMessageBuilder::buildHtmlDocument()`, `AgentConnectionMimeMessageBuilder::BASE64_LINE_LENGTH`,
`AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER`; the tools
`AgentConnectionsMailMCPPackage::proposeMailSignatureDesign()`, `AgentConnectionsMailMCPPackage::setMailSignature()`,
`AgentConnectionsMailMCPPackage::describeDraftExtras()`, `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_DEFAULT_MAILS`,
`AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_MINIMUM_MAILS`, `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_MAXIMUM_MAILS`,
`AgentConnectionsMailMCPPackage::SIGNATURE_DERIVED_NOTE`, `AgentConnectionsMailMCPPackage::SIGNATURE_PROPOSAL_SHOWN`,
`AgentConnectionsMailMCPPackage::SIGNATURE_DESIGNS_SHOWN`, `AgentConnectionsMailMCPPackage::SIGNATURE_LINES_UNKNOWN`; the
limits `AgentLimitSettings::MAIL_MAX_FILES`, `AgentLimitSettings::MAIL_FILES_MAX_BYTES`,
`AgentLimitSettings::MAIL_SIGNATURE_DERIVATION_MAIL_COUNT`; the adapters
`GoogleMailAgentConnectionAdapterTrait::readSentMails()`, `GoogleMailAgentConnectionAdapterTrait::updateSendAsSignature()`,
`FakeMailAgentConnectionAdapterTrait::listSendAsAddresses()`, `FakeMailAgentConnectionAdapterTrait::updateSendAsSignature()`,
`GoogleAgentConnectionAdapter::isMailSignatureScopeGranted()`; the preview
`MailDraftPreviewConversationWidget::$fromAddress`, `MailDraftPreviewConversationWidget::$quotedText`,
`MailDraftPreviewConversationWidget::$signatureText`, `MailDraftPreviewConversationWidget::isFilledField()`.

**Host step:** an application's own mail adapter implements `SentMailsAgentConnectionAdapter` to offer
`deriveMailSignature`, and `MailSignaturesAgentConnectionAdapter` for provider signatures; without them the tools say
so, and MANAGED signatures still work.

## Provider errors and the auto-pause (0.27.0)

A connection pauses itself after `limits.pauseAfterConsecutiveErrors`
(`AgentConnectionsService::PAUSE_AFTER_CONSECUTIVE_ERRORS_LIMIT`; default
`AgentConnectionsService::DEFAULT_PAUSE_AFTER_CONSECUTIVE_ERRORS`, 5; `AgentConnectionsService::getPauseAfterConsecutiveErrors()`)
failures in a row towards its provider; a success resets the count.

**One rule for every caller.** `AgentConnectionsService::recordProviderCallFailure($agentConnection, $failure,
$context)` decides a failed provider call, the same for the gate's `callProvider()` and for every caller outside it
(the trigger poll, the thread reply, the approval post). It returns one of the `FAILURE_OUTCOME_*` constants and
checks, along the exception chain and by type only, never by message:

1. a refused grant renewal (`AgentConnectionGrantRevokedException`, Core's `OauthTokenRefreshRefusedException`):
   the row becomes GRANT_REVOKED (`AgentConnectionsService::FAILURE_OUTCOME_GRANT_REVOKED`);
2. an ended access (`AgentConnectionExpiredException`): EXPIRED (`AgentConnectionsService::FAILURE_OUTCOME_EXPIRED`);
3. a failure on our side (`AgentConnectionsService::isInternalProviderCallFailure()`, the classes of
   `AgentConnectionsService::INTERNAL_FAILURE_CLASSES`): logged to the issues log at WARNING, counter, status and row
   untouched (`AgentConnectionsService::FAILURE_OUTCOME_NOT_COUNTED`);
4. everything else counts and pauses at the limit (`AgentConnectionsService::FAILURE_OUTCOME_COUNTED`).

| Counts (and pauses at the limit) | Ours: never counted |
|---|---|
| an error answer: an IMAP NO or BAD, an SMTP error code, a Slack `ok: false`, a token endpoint's `error`, an HTTP 4xx/5xx, a rate limit (429) | `AgentConnectionInternalFailureException`: the Google token refresh lock held by another call; `AgentConnectionResponseTooLargeException`, the IMAP client's cap on an answer |
| the network and transport layer: connect refused or timed out, DNS failure, TLS failure, a socket the remote side closed, a read timeout (an IMAP or SMTP connect that failed, Guzzle's `ConnectException`) | `AgentConnectionCredentialsUnavailableException`: no stored credentials, a system secret not set in this stage, a key that does not decrypt them |
| a failed token refresh (Core's `OauthTokenRefreshFailedException`, with or without an answer) | `AgentConnectionMailAttachmentTooLargeException`: the attachment cap |
| the provider's refusals carried by a plain `AgentConnectionRefusedException` outside the gate: a refused IMAP or SMTP login, a mail host that does not resolve | the refusals of our own flow: `AgentConnectionChoiceRequiredException`, `AgentConnectionApprovalPendingException`, `AgentConnectionConsentRequiredException`, `EvalOutboundRecipientBlockedException` |
| | Core's `CacheCapabilityUnavailableException` (a cache that cannot hold locks), bugs (`Error`, `LogicException`) |

Inside the gate an `AgentConnectionRefusedException` stays what it was: an audited guard refusal, not counted. Outside
the gate a changed password, a dead host or a revoked grant thus stops the trigger polls: the connection pauses or
gets its status. `recordProviderError()` still counts unconditionally, for a host that already decided. The tool's
error text says which case it was ("answered with an error" or "failed on our side"). The tool's time limit
(`AgentToolExecutionTimeoutException`, also behind an adapter's wrapper) and a lost run claim are no provider failure:
the gate rethrows them as they are, uncounted. The wrapper `AgentConnectionProviderException` names its causes' classes
(at most `AgentConnectionProviderException::MAX_CAUSES_IN_ISSUES_GROUP`) and the provider's status in its issues group (`AgentConnectionProviderException::getIssuesGroupDiscriminator()`,
Core's `IssuesGroupDiscriminatorInterface`), so different provider errors never merge into one group. A host adapter throws
`AgentConnectionInternalFailureException` for a failure of its own around the provider call; an application widens
the list by overriding `isInternalProviderCallFailure()`.

**When a paused connection is used:** a connection paused by its provider's errors (PAUSED with the counter at the
limit, `AgentConnectionsService::isPausedAfterProviderErrors()`; a pause or resume by a person resets the counter) is
refused with `AgentConnectionOperationsService::buildPausedAfterProviderErrorsText()` (paused after repeated errors of
its provider, the last error, resume in the connection settings) and the ConnectionStatus widget with reason `ERROR`
(last error, Settings button). A connection a person paused keeps reason `PAUSED` and its refusal. There is no push or
mail notice for connection states; the owner learns it when the connection is next used, and on the connection
screens.

**The last error on the screens (0.33.2).** `AgentConnection::$lastErrorText` keeps the provider's words (English,
shortened). The connection summary (`AgentConnectionSummaryDto`, list and detail of the admin routes, `listConnections`)
carries beside it `AgentConnectionSummaryDto::$lastErrorKind` from `AgentConnection::getLastErrorKind()`: by the status
first (`AgentConnection::LAST_ERROR_KIND_GRANT_REVOKED`, `AgentConnection::LAST_ERROR_KIND_EXPIRED`), then by the
provider's code in the text (`AgentConnection::LAST_ERROR_KIND_MERGED` for a row merged on a reconnect,
`AgentConnection::LAST_ERROR_KIND_MISSING_SCOPE`, `AgentConnection::LAST_ERROR_KIND_RATE_LIMITED`,
`AgentConnection::LAST_ERROR_KIND_AUTHORIZATION`, `AgentConnection::LAST_ERROR_KIND_ITEM_NOT_FOUND` such as Slack's
`message_not_found`), else `AgentConnection::LAST_ERROR_KIND_PROVIDER_ERROR`; null without a stored error. A CONNECTED
system connection whose secret is not set in this stage shows `AgentConnection::LAST_ERROR_KIND_SYSTEM_SECRET_MISSING`
instead (see "The secret of a system connection is read through the configured variable"). Nothing is
persisted for it (no DDL). The admin screens show a translated summary per kind (an older server without the field:
the generic one) and the provider's text only as a detail or tooltip.

## Locks and counters of the connections (0.24.1)

Two things of the connections need a cache that every web and worker process shares and that takes locks and counters:
the token refresh lock of the Google adapter (`agentConnectionTokenRefresh_<id>`, with the active database scope in
front in a worker that switches tenant databases: parallel calls wait for one refresh
and read its stored token) and the generation counter of the read cache (`AgentConnectionReadCacheService`:
`invalidateConnection()` bumps it with `increment()`, `remember()` reads it with `getCounter()` — one key space, and
the cached results live in the same cache). `AgentConnectionLockCacheService::getLockAndCounterCache()` picks the group:

1. `AI.agentConnections.lockCacheGroup` when set (`AgentConnectionsConfiguration::getLockCacheGroup()`);
2. else `redis` (Redis or Valkey) when Core has settings for that group (`Cache::getCacheConfig()` is not empty);
3. else Core's default group.

A cache may still refuse every lock and counter: APCu loaded but switched off for the CLI (`apc.enable_cli=0`, PHP's
default and the usual production image) answers every `acquireLock()` with null and every `increment()` with an
exception. The probes `canCacheHoldLocks()` (a lock under a fresh key, released at once) and `canCacheCount()` (a
fresh counter stepped, read back, deleted) tell that apart from a lock another process holds; only a yes is
remembered per cache instance. Then:

| Cache | Token refresh | Read cache |
|---|---|---|
| takes locks and counters | under the lock; a held lock is waited for (250 ms steps, up to 20 s, then "Another call is refreshing the Google token …") | served by generation; an invalidation reaches the next read in every process |
| refuses them | without the lock, at once (two parallel refreshes are harmless: the last stored token wins; a refresh token the other one rotated is re-read before a refusal counts as `GRANT_REVOKED`) | bypassed: every read asks the provider; `invalidateConnection()` never throws |

Before 0.24.1 a worker without APCu failed every due refresh after 20 s, and the generation was read with `get()`
from another key space than `increment()` wrote, so it stayed 0 and an invalidation never took effect (after a change
of level, visibility, pause or disconnect a read could be answered from the cache for up to 120 s; a changed boundary,
release or release ceiling already changes the key through the access fingerprint, `AgentConnectionAccess::fingerprint()`).
Override points: `GoogleAgentConnectionAdapter::getRefreshLockCache()`, `canCacheHoldLocks()`, `waitForRefreshLock()`,
`acquireRefreshLock()`, `refreshAndStoreAccessTokenWhenDue()`; `AgentConnectionReadCacheService::findGeneration()`,
`getCounterCache()`, `getResultCache()`; `AgentConnectionLockCacheService::resolveLockAndCounterCacheGroup()`. The
generation is read by `findGeneration()` (null when the cache cannot count); the protected reader of 0.24.0 is gone,
so a subclass that overrode it is no longer called (CHANGELOG `## 0.24.1`).

Limits a host should know:

- **Only a shared group invalidates across processes and hosts.** Without `lockCacheGroup` and without a `redis` group
  the default group is APCu: one host, and in a CLI worker with `apc.enable_cli=0` nothing at all. A change made in
  such a worker (or on another web host) does not reach the results a web host cached; they age out within
  `DEFAULT_TTL_SECONDS` (120 s). The reach itself is never stale (it is part of the key). Set a shared group when the
  connections run on more than one process.
- **A remembered yes is kept for the process.** When the shared cache fails later (an outage), the refresh treats the
  refused lock as held: it waits up to 20 s and fails as before 0.24.1, it does not fall back to a lockless refresh.
  A refusal is never remembered, so a cache that recovers is used again at once.
- **The voice lease and the narrator lock use the `redis` group, not `lockCacheGroup`.** Both probe a fresh lock the
  same way (their own protected `canCacheHoldLocks()`, a probe key beside the lock key, TTL 1 s, released at once):
  the attach lease of the voice session worker attaches without the lease, and the narrator of the activity lines
  narrates without the lock. Without the lease nothing keeps a second worker off a live session (a redelivered attach
  message while the first worker still runs would double the sideband); a host that runs voice calls configures the
  `redis` group. Without the narrator lock on a cache that also stores nothing, the hourly narrator caps are not
  counted either: each dispatched narration makes its one narrator call.
- **Probe keys never stay.** `AgentConnectionLockCacheService::PROBE_KEY_PREFIX` plus a random suffix: a lock probe
  lives 1 s and is released at once, a counter probe lives 5 s and is deleted at once.

## Host hooks

`AgentConnectionsService`: `isAccountMemberOfAgentSpace`, `findMemberAgentSpaceIds` (bulk: the member spaces of a
list, in its order; default the single check per space; a host whose membership is one query overrides it, same
answer as the single check), `findShareableAgentSpaceIdsOfAccount`, `mayShareToAgentSpace`,
`findAgentSpaceIdsCoveredByAccountSpacesRelease` / `isAgentSpaceCoveredByAccountSpacesRelease` (the spaces a release
to every space of an account covers, asked at every read, fail closed;
[release to every space of an account](#release-to-every-space-of-an-account)), `findAllMemberAgentSpaceIdsOfAccount` (every
space of an account, so the management reach tests only the reader's spaces; default null),
`findHighestAllowedLevel` (the application's limit per capability, above), `buildShareCeilingsOfCapabilities` (the
level of each capability a share gives a space, [Share ceilings](#share-ceilings-0232)), `mayShareWholeMyDriveRoot`
(protected, 0.24.0: whether a share of the whole connection to a space may keep the whole My Drive as a root; default
false, so `MY_DRIVE` is only for a connection its owner alone sees; asked when the root is added and on every share
while it is active, a refusal is a 400 (adding the root names the spaces, a share the root and the account); it
covers `MY_DRIVE` only, never `WHOLE_ACCOUNT`, which `releaseToAgentSpace()` refuses for every share, connect time
included (`requireNoWholeAccountDriveRootForShare()`; a host that wants the whole drive in a space shares `MY_DRIVE`
and `ALL_SHARED_DRIVES`); the top folder of My Drive by its real id is never a folder root or `FOLDER` line
(`requireNoWholeMyDriveAmongFolderItemIds()`); details in
[Agent.Files and connected drives](agent-files-and-connected-drives.md#drive-roots-of-a-connection)), `isConversationReadByOthers`,
`getOwnerFacingText` (the widget reasons in the host's language). `AgentConnectionInboundService`:
`findAccountIdByVerifiedEmail`, `accountHoldsRight`, `findAgentSpaceForInboundConversation` (since 0.32.0 by
default, for a direct message with the bot only, the space that owns the system connection,
`AgentConnection::$agentSpaceId`, when the speaking account is a member of it (`isAccountMemberOfAgentSpace()`); the
space row is read by the protected `AgentConnectionInboundService::findAgentSpaceIgnoringRights()`, and
`AgentConnectionInboundService::isDirectMessageOfNewConversation()` tells the hook whether the opening event is a
direct message. Since 0.33.0 the hook is asked ONLY for a direct message: a channel or thread conversation never
reaches it. Such a conversation works in a space only when the channel's address names one (`AgentConnectionAddress::$agentSpaceId`,
INTERNAL only, the writer a member; [the Slack colleague mode](slack-colleague-mode.md#the-space-guard)); otherwise it
stays at account level: the channel's readers are not the space's members, and a conversation in the space can bring
space content into the channel — connections released to the space (drives, mail) and recalled conversations of the
space (`AgentConversationRecallService::mayContentFlowInto()`). A host that overrode the hook for channels sets
`agentSpaceId` on the channel's address instead; a connection the host owns and a non-member keep account level).
`AdminAgentConnectionsTrait`: `throwForbiddenUnlessConnectionsAccessAllowed`, `mayManageSystemConnections`,
`findSystemConnectionsAgentSpaceId`, `mayLinkChatUserToAccount`, the choices of the channel and link forms
(0.32.0: `findAddressRightChoices`, `findAddressPurposeChoices`, `findAccountLinkChoices`, `mayUnlinkChatUserFromAccount`,
[Slack channels and people](#slack-channels-and-people-of-the-admin-screens-0320)), and the protected seams of its routes (0.21.0), each
changing one rule without copying the action: `isProviderOffered($provider, $account)` (0.21.4: whether this mounted
controller offers a provider, e.g. GOOGLE only for one work context; default every configured one. Asked for the list's
`connectableProviders` (the screen shows only offered connect buttons), the OAuth start, a reconsent (by the
connection's own provider, not the request's), the IMAP connect and the Slack bot connect; otherwise
`requireProviderOffered()` refuses with 400 `provider_not_offered` before anything starts),
`resolveConnectCapabilities()` (what a new OAuth connect asks for; the service still drops what the application does not offer), `resolveConnectLevelRequests()` (the levels a new OAuth connect sets, default the request's `requestedLevels`; each still checked by `requireLevelAllowed()`), `resolveConnectShareTarget()` (0.21.3: visibility and
target space of a new OAuth connect as `AgentConnectionShareTarget::of($visibility, $targetAgentSpaceId)`, default the
request's fields; fix the target per work context, create the space first, or throw, e.g. a `ConflictException` when
the context already has a connection; the service still checks the share), `resolveReconsentLevelRequests()` (the
levels of an incremental consent; each still checked by `requireLevelAllowed()`; an empty set asks again for the
current levels), `buildReleaseCeilings()` (the ceilings of
`POST …/release`; still capped and refused when nothing is left), `buildOAuthCallbackReturnUrl()` (0.21.1: where the browser
lands after the consent, default public base URL + `settingsPagePath`; must answer a URL of the application),
`buildOAuthCallbackCompletedUrl()` (the return URL of a completed consent: `connected=<id>` and `levelShortfalls`; a
reconsent not granted in full `connectError=…`). A class
method of the same name replaces the trait method. The connection detail reads addresses and account links through
`AgentConnectionsService::findAddressesOfConnection()` / `findAccountLinksOfConnection()` (0.21.3, without rights;
a host or a route test overrides or replaces the service; the trait's `findRowsOfConnection()` is deprecated). A
level above the application's limit is refused with 400 (`AgentConnectionRefusedException`): the request names
something not offered; 403 stays for the caller's own rights. Rights: `AgentConnectionsAccountRights` (use, manage
own, manage system).

## Share ceilings (0.23.2)

A share of the whole connection to a space (`setVisibility()` AGENT_SPACE, the settings route and the share chosen at
connect time alike) asks ONE protected hook for the ceiling of each shared capability:
`AgentConnectionsService::buildShareCeilingsOfCapabilities(AgentConnection $agentConnection, array $sharedCapabilities,
int $targetAgentSpaceId, int $sharedByAccountId): AgentConnectionCapabilityCeilings`. It gets the named capabilities
(upper case, each one the connection has above OFF), the checked target space and the sharing account.

- **Default:** READ for each (`buildReadCeilingsOfCapabilities()`), as before 0.23.2.
- **The clamp after the hook:** `buildCappedShareCeilingsOfCapabilities()` lowers every answered level to the
  connection's own level of that capability, itself capped by `findHighestAllowedLevel()`. A hook may answer
  WRITE_WITH_APPROVAL for a connection at READ: the share stores READ. The ceiling is stored at share time; a level the
  owner raises later reaches the space only with the next share (the effective level is the lower of the stored
  ceiling and the connection's current level, `getEffectiveLevel()`; since 0.47.0 a personal connection's release is
  capped further at "… with approval", see "The personal cap").
- A capability the hook leaves out or answers OFF is not shared; one it adds beyond the named ones is ignored; nothing
  left is refused (`AgentConnectionRefusedException`, 400; at connect time "Connected as …, but not shared: …").
- **At connect time** a new connection's levels are READ when the connect names no levels (the consent asks for read
  scopes only), so a lifted share chosen there is READ; it reaches the lifted level when the owner raises the
  connection's levels and shares again. A connect with levels ("Levels at the connect") sets them before the share,
  so the share chosen there is clamped to the levels granted at that consent.
  Exception: a connect of an external account the owner has already connected continues that existing row with its
  levels (`completeOAuthConnect()`, `ensurePermissions()` keeps existing levels; levels chosen at that connect replace
  the named ones, capped at the grant), so a share chosen there gets the lifted level at once, clamped to those levels.
- **Override:** a same-path subclass of the service (`App\Domain\AI\Services\Connections\AgentConnectionsService`,
  reached through the container; skill `ddd-module-agents-specialist` › "Overrides by same-path subclass"). It
  extends `DDD\Domain\AI\Services\Connections\AgentConnectionsService` and imports `AgentConnection`,
  `AgentConnectionPermission` and `AgentConnectionCapabilityCeilings` from `DDD\Domain\AI\Entities\Connections`.
  Example, mail, files and calendar at WRITE_WITH_APPROVAL, everything else at READ:

```php
protected function buildShareCeilingsOfCapabilities(AgentConnection $agentConnection, array $sharedCapabilities, int $targetAgentSpaceId, int $sharedByAccountId): AgentConnectionCapabilityCeilings
{
    $levelsByCapability = [];
    foreach ($sharedCapabilities as $sharedCapability) {
        $levelsByCapability[$sharedCapability] = in_array($sharedCapability, [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_CALENDAR], true)
            ? AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL
            : AgentConnectionPermission::LEVEL_READ;
    }
    return AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability);
}
```

- **Who says yes to a write in the shared space** (unchanged by the hook; the same holds for a release through
  `POST …/release` and for drive roots released above READ): attended, the person whose conversation runs the step
  gives the consent (`OwnerConsentsService`), not the connection's owner; unattended, an approval request opens and
  `AgentConnectionApprovalRequestsService::mayApprove()` lets the requesting account answer, or any account that
  reaches the connection at WRITE_WITH_APPROVAL or higher (with a lifted share: every member of a space it is shared
  with at that level). The connection's owner is not asked. A host that wants the owner's yes keeps the capability at
  READ or narrows `mayApprove()`.
- **A hook that answers SEND_BY_RULE** (on a connection at that level) removes the yes for what a rule covers, also in
  the shared space and unattended: a step without recipients (a file write, an own event) or with internal recipients
  only (`internalEmailDomains`, the connection's own address, an INTERNAL chat channel; each recipient one well-formed
  address, `isInternalRecipientAddress()`) runs at once
  (`AgentConnectionOperationsService::runOutwardStep()`, `isCoveredByRule()`); a removal waits for a yes (except in a
  drive place set to `SEND_BY_RULE`, see Levels). Lift
  to WRITE_WITH_APPROVAL or SEND_WITH_APPROVAL to keep a person's yes on every write.
- **The package's screens** still say "for reading only" where a team gets an account (web texts); a host that lifts shares
  says so in its own words. `listConnections` and `explainLowerLevel()` read the stored ceiling and need no change.

## Release to every space of an account

"All spaces" beside "certain spaces": `AgentConnectionsService::releaseToAccountSpaces()` (route
`POST connections/{id}/releaseToAccountSpaces`, `AdminAgentConnectionAccountSpacesReleasePostRequestDto`) releases the
connection to every space the signed-in account may share it with, those created later included. Taken back with
`revokeAccountSpacesRelease()` (`POST connections/{id}/releaseToAccountSpaces/revoke`).

- **One row, no space.** `AgentConnectionRelease::TARGET_ACCOUNT_SPACES` (`'ACCOUNT_SPACES'`, `isToAccountSpaces()`),
  `agentSpaceId` NULL, `grantedByAccountId` is the account whose spaces it covers
  (`findAccountIdWhoseSpacesAreCovered()`). No column of its own, no DDL. At most one active release of this kind per
  connection: a new one replaces it (the per-space main marks carried over).
- **Resolved when read.** The covered spaces come from the host hook `findAgentSpaceIdsCoveredByAccountSpacesRelease()`
  (names them; default `findShareableAgentSpaceIdsOfAccount()` of that account, each allowed by
  `mayShareToAgentSpace()`) or `isAgentSpaceCoveredByAccountSpacesRelease()` (tests one space; default: the list names
  it). Asked at every read, so a space created later is covered without a new row and a space the account may no
  longer share with is not. Fail closed: a space left out is not covered, a throwing hook covers nothing (logged as a
  warning). Membership still gates every reach (`isAccountMemberOfAgentSpace()`).
- **Which path asks which hook.** Every read of ONE space asks only `isAgentSpaceCoveredByAccountSpacesRelease()`,
  never the list: the access and the tool call in a space (`getAccessOfAccount()` with `AgentConnectionReach::inSpace()`),
  the connection lists of a turn in a space, `findEffectiveReleasesToAgentSpace()`, the main connection
  (`findMainConnectionOfAgentSpace()`, `setMainConnectionOfAgentSpace()`), the drive roots and folder steps of a space
  (`findReleaseCoveringDriveRoot()`, `findTeamFolderLevelsOfSpace()`), the space's release when a place level or read
  boundary changes (`findWholeReleaseToSpace()`, `releaseToAgentSpace()`). Only list views ask
  `findAgentSpaceIdsCoveredByAccountSpacesRelease()`: the admin detail (`accountSpacesReleaseAgentSpaceIds`), the shared
  spaces (`findWholeShareAgentSpaceIds()` and the root checks built on it), the permission places and choice table, the
  drive answer, the purpose change. A host with hundreds of spaces per account overrides the one-space hook (enough for
  every turn) and answers the list for its list views. Where one space is read across every connection, `findAccountIdsWhoseSpacesMayIncludeAgentSpace()`
  (HOST HOOK, default null = every active such release) names the granting accounts whose releases are loaded
  (`findActiveAccountSpacesReleases(?array $grantedByAccountIds)`); an account left out covers nothing there.
- **The management reach** (`AgentConnectionReach::acrossMemberSpaces()`, the person's connection lists) grows with
  the reader once the host names the reader's spaces: `findAllMemberAgentSpaceIdsOfAccount()` (HOST HOOK, default null)
  answers every space the account is a member of. With that list, each space is confirmed by `findMemberAgentSpaceIds()`
  (a space too many changes nothing), only the releases of the accounts `findAccountIdsWhoseSpacesMayIncludeAgentSpace()`
  names for one of those spaces are loaded (null for any space: every such release), and each is tested per member
  space with `isAgentSpaceCoveredByAccountSpacesRelease()` — the list hook is not asked. Same answer as the listing
  path. Without the list (default) every active such release is loaded and listed with
  `findAgentSpaceIdsCoveredByAccountSpacesRelease()`. Fail closed: a member space the hook leaves out is not reached
  there, a throwing hook reaches nothing (logged as a warning).
- **Not limited to a kind of account, no space needed.** Who may create it is the host hook
  `mayReleaseToAccountSpaces()` (default: the owner of a connection of an account; never a system connection), refused
  otherwise (`This account cannot release this connection to its spaces.`). An account without any space yet (spaces
  created on first use) may create it; no space is listed at creation, each one is covered when it is read.
- **Same ceilings and boundaries as a release to one space:** each ceiling capped by `findHighestAllowedLevel()`, at
  least one capability above OFF, no root of the whole account (`requireNoWholeAccountDriveRootForShare()`), no
  `FOLDER` boundary of the whole My Drive. At read time a space where a whole My Drive root is not allowed gets nothing, and while a root of
  the whole account stands no space is covered (a root of the whole account is refused while the release stands).
- **Precedence: a space's own release defines it, in both directions.** In a space with an active release of the whole
  connection (`TARGET_AGENT_SPACE`, not drive roots only) that release holds — levels, boundaries, main marks — lower or
  higher than the release to every space ("lower rights per project"). Every other covered space gets the release to
  every space. A team share of drive roots stands beside it (it does not shadow it; of the two the higher ceiling
  counts). Revoking the release to every space leaves every release to one space; `revokeReleases()` of one space
  never touches it (only `revokeReleases()` of all, i.e. "only for me", ends it too).
- **Projections.** Reads go through `findEffectiveReleasesOfConnection($connection, ?$onlyAgentSpaceId)` (the stored
  releases to single spaces, then one read-only projection per covered space without its own release:
  `AgentConnectionRelease::projectedToAgentSpace()`, `isProjection()`, `projectedFromReleaseId`, no id),
  `findEffectiveReleasesOfConnectionForReach()` and `findEffectiveReleasesToAgentSpace()` (every connection's releases
  that hold in one space). `findActiveReleasesOfConnection()` stays the stored rows (writes use it); a projection is
  never written (`persistRelease()` throws `LogicException`). Readers that know it: the access (`getAccessOfAccount()`),
  the connection lists (`findConnectionsOfAccountInStatuses()`, one query for `findActiveAccountSpacesReleases()`), the
  shared spaces (`findWholeShareAgentSpaceIds()`), the main connection, the root that covers a drive root
  (`findReleaseCoveringDriveRoot()`), the team FILES levels, place levels and folder steps of the drive answer
  (`AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelsOfSpace()`), the places of the permission profile
  (`findWholeReleaseToSpace()` answers the projection), the choice table, the purpose change (its covered spaces are
  places: a preset without places ends the release to every space, the personal purpose lists their main marks).
- **Main connection per covered space.** The release names no single space, so its ceiling keeps the mark per space:
  `AgentConnectionCapabilityCeiling::$mainInAgentSpaceIds` (JSON, empty on every other release and on old rows);
  `setMainConnectionOfAgentSpace()` on a covered space writes it there
  (`AgentConnectionCapabilityCeilings::withMainCapabilityInAgentSpace()`), the projection reads it as
  `isMainInAgentSpace`. One main per space and capability across both kinds. A release to every space never becomes
  main by itself (the purpose's main rule runs for releases to one space).
- **Changing one covered space** through the permission screens: a place level or a read boundary of such a space
  writes a release to that one space (the same levels, the change applied) which then defines it; taking the last
  capability out of a covered space is refused (take back the release to every space instead). A folder's own step for
  a team (`setTeamFolderLevel()`) needs a release to that one space first.
- **Detail answer.** `AdminAgentConnectionGetResponseDto::$releases` lists the stored row (`targetType` ACCOUNT_SPACES);
  `$accountSpacesReleaseAgentSpaceIds` the spaces it holds in now. Web: `AgentConnectionReleaseTargetType`,
  `AgentConnectionAccountSpacesReleaseArg`, the optional hooks `useReleaseAgentConnectionToAccountSpacesMutation` /
  `useRevokeAgentConnectionAccountSpacesReleaseMutation`.
- **Names.** Service: `AgentConnectionsService::releaseToAccountSpaces()`,
  `AgentConnectionsService::revokeAccountSpacesRelease()`, `AgentConnectionsService::findActiveAccountSpacesReleases()`,
  `AgentConnectionsService::findActiveAccountSpacesReleaseOfConnection()`,
  `AgentConnectionsService::findEffectiveReleasesOfConnection()`,
  `AgentConnectionsService::findEffectiveReleasesOfConnectionForReach()`,
  `AgentConnectionsService::findEffectiveReleasesToAgentSpace()`, the hooks
  `AgentConnectionsService::findAgentSpaceIdsCoveredByAccountSpacesRelease()` and
  `AgentConnectionsService::isAgentSpaceCoveredByAccountSpacesRelease()`,
  `AgentConnectionsService::findAccountIdsWhoseSpacesMayIncludeAgentSpace()`,
  `AgentConnectionsService::findAllMemberAgentSpaceIdsOfAccount()`,
  `AgentConnectionsService::mayReleaseToAccountSpaces()`. Entity: `AgentConnectionRelease::isToAccountSpaces()`,
  `AgentConnectionRelease::findAccountIdWhoseSpacesAreCovered()`, `AgentConnectionRelease::projectedToAgentSpace()`,
  `AgentConnectionRelease::isProjection()`, `AgentConnectionRelease::$projectedFromReleaseId`; ceilings:
  `AgentConnectionCapabilityCeilings::withMainCapabilityInAgentSpace()`,
  `AgentConnectionCapabilityCeilings::withMainAgentSpaceIdsOf()` (keeps the per-space marks of a release written
  again), `AgentConnectionCapabilityCeilings::projectedToAgentSpace()`. Routes:
  `AdminAgentConnectionsTrait::releaseAgentConnectionToAccountSpaces()`,
  `AdminAgentConnectionsTrait::revokeAgentConnectionAccountSpacesRelease()`.

## Connection board: revoked grants, main connection, levels as data (0.25.0)

- **A refused refresh is `GRANT_REVOKED`, not `EXPIRED`.** `AgentConnection::STATUS_GRANT_REVOKED`: the provider
  refused to renew the grant (OAuth `invalid_grant` / `unauthorized_client` at Google,
  `GoogleAgentConnectionAdapter::REFUSED_REFRESH_ERRORS`; `token_revoked`, `invalid_auth`, `account_inactive` at
  Slack, `SlackAgentConnectionAdapter::REVOKED_GRANT_ERRORS` — not `not_authed`, which means no token was sent: a
  configuration error, a provider error like `token_expired` or `missing_scope`; Core's
  `OauthTokenRefreshRefusedException`). The adapter throws `AgentConnectionGrantRevokedException` (a subclass of
  `AgentConnectionExpiredException`, so an existing catch still holds); the gate's `callProvider()` marks the row
  (`AgentConnectionsService::markGrantRevoked()`: a conditional DQL update from CONNECTED, PAUSED or EXPIRED; a
  disconnected row stays REVOKED), audits `grant revoked` and refuses with
  `AgentConnectionOperationsService::buildGrantRevokedText()`; `requireUsableConnection()` refuses such a row with the
  same text. `EXPIRED` stays for a grant without a refresh token. A transient failure (5xx, 429, Core's
  `OauthTokenRefreshFailedException`, any other token error) keeps the status and counts toward the auto-pause
  ([provider errors and the auto-pause](#provider-errors-and-the-auto-pause-0270)). Before refusing, the Google adapter re-reads the stored secrets (`refreshAndStoreAccessTokenWhenDue()`, under the
  refresh lock or without it on a cache that refuses locks): a token another process rotated meanwhile is used instead
  (no false revoke). `AgentConnection::RECONNECT_NEEDED_STATUSES` /
  `needsReconnect()` name both states; the connection lists (`findUsableConnectionsOfAccount()`, `findListedConnectionsOfAccount()`) list it like EXPIRED, the
  screens offer the reconnect (`needsAgentConnectionReconnect()`, label "Access revoked"); the consent of the reconnect
  (`completeOAuthConnect()`: a reconsent of the row, or a new connect of the same external account, which continues the
  row) sets it `CONNECTED` again with a new grant and a cleared error count. Rows stored as EXPIRED before
  (also a refused refresh then) read as before. Not to be confused with `STATUS_REVOKED` (disconnected here, secrets
  deleted).
- **Main connection per space and capability.** No table: a flag on the ceiling of the connection's release to the
  space (`AgentConnectionCapabilityCeiling::$isMainInAgentSpace`, JSON in `capabilityCeilings`; a stored ceiling
  without it reads false). `AgentConnectionsService::setMainConnectionOfAgentSpace($agentConnection, $agentSpaceId,
  $capability, $isMain, $changedByAccountId)` (route `POST connections/{connectionId}/main`, body `agentSpaceId`,
  `capability`, `isMain`; same rights as sharing with that space: `requireManageableConnection()`, then
  `findShareableAgentSpaceIdsOfAccount()` and `mayShareToAgentSpace()`, else 400) needs an active release to the space
  with the capability above OFF; setting it clears the mark on the other connections' releases to that space
  (`findActiveReleasesToAgentSpace()`), also on a connection another account owns (the main connection is the space's
  choice); unchanged is a no-op; the change is an audited settings change. With both hooks at their defaults no account
  may share and so none may set a main connection: the route needs the host's overrides that sharing needs. A release
  written again for the space (`releaseToAgentSpace()`, a roots-only release) keeps the mark of every capability it
  still releases (`AgentConnectionCapabilityCeilings::withMainCapabilitiesOf()`); `normalized()` and the fingerprint
  of the read cache leave it out (it changes no access). Ending the share of the whole connection with the space
  revokes that release and drops the mark; a roots-only release written then does not carry it. Resolution without a named connection
  (`resolveConnectionForCapability(…, $agentSpaceId)`, the tools pass the conversation's space): the only connection
  offering the capability, then the space's main one (`findMainConnectionOfAgentSpace()`), then the owner's standard
  account of the capability (`isOwnerMainOfCapability()`: `AgentConnectionPermission::$isMain`, the main mark of the
  place "owner", set with `POST /main` and `agentSpaceId` null or `setOwnerMainOfCapability()`, one per owner and
  capability; it replaced the per-connection `isDefaultForItsCapabilities`, data step
  `app:agent:connections:redesign-data-step`; the connection picker widget marks it as the default per capability, the
  MCP connections summary's and the status view's `isDefault` say "standard account of any capability",
  `isOwnerMainOfAnyCapability()`), else the refusal "Several … name one". Summary field `mainInAgentSpaces`
  (`AgentConnectionMainMarks` of `AgentConnectionMainMark` {agentSpaceId, capability}, agentSpaceId null = the owner's
  place; `findMainMarksOfConnection()` over the spaces the reach admits); the drive answer's `mainFilesAgentSpaceIds`.
- **The account page (connections redesign).** Links the package builds open `<settingsPagePath>/<id>/<tab>`
  (`AgentConnectionsConfiguration::buildConnectionPageUrl()`, tabs `CONNECTION_PAGE_TAB_*`); a refusal link carries
  `refusal=<REFUSED history id>` (`AgentConnectionOperation::$refusalChangeId`). The permission link (the refusal
  widget's `permissionLink`, the Slack cards' "Why?" / "Choose a level", "view in the admin" of an owner's card,
  `AgentConnectionPermissionProposalsService::buildProfileLink()`) takes its path from the protected hook
  `AgentConnectionPermissionProposalsService::buildPermissionPagePath(AgentConnection $agentConnection): string`,
  default `<settingsPagePath>/<id>/rights`; a host whose permissions page has another route overrides it at the same
  path (the query `capability`, `place`, `cell`, `refusal` stays). Routes: `POST connections/purposes/confirm`
  (purpose only, no level: `confirmPurpose()`), `GET connections/{id}/actions` (paged log), `POST
  driveRoots/{id}/teamLevel` (a folder's FILES step for a team: `FOLDER_LEVEL` line of that release,
  `AgentConnectionsService::setTeamFolderLevel()`; the gate `requireTeamFolderLevel()`; drive answers `placeLevels`),
  profile rows `steps` (`AgentConnectionPermission::LEVEL_STEPS`). `POST connections/{id}/level` is gone. The sweep
  ends sign-ins abandoned for a day (`endAbandonedSignIns()`).
  - *Tabs and links:* `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS`,
    `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_CHANNELS`, `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_PEOPLE`,
    `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_FOLDERS`, `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_SIGNATURE`,
    `AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_HISTORY` (the path segment after `<id>/`); the web side routes them with `AgentConnectionAccountScreen` (admin views, admin exports).
  - *Purposes of older accounts:* `AdminAgentConnectionPermissionsTrait::confirmAgentConnectionPurposes()` takes
    `AgentConnectionPurposeConfirmations` of `AgentConnectionPurposeConfirmation` {connectionId, purpose};
    `AgentConnectionPermissionSettingsService::requirePurposeConfirmable()` checks every one first (one refusal stores
    nothing), `AgentConnectionPermissionSettingsService::confirmPurpose()` stores the purpose and one PURPOSE history
    entry without `fromValue` (not revertible), never a level.
  - *Steps:* `AgentConnectionPermission::stepsOfCapability()` (the levels a picker offers for a capability, lowest
    first, one per distinct meaning), `AgentConnectionPermission::stepOfLevel()` (the step a stored level shows as),
    `AgentConnectionPermissionRow::$steps`.
  - *Owner's standard account:* `AgentConnectionsService::setOwnerMainOfCapability()` (refused without an owner or for
    a capability the connection does not offer), `AgentConnectionsService::isOwnerMainOfCapability()`,
    `AgentConnectionsService::isOwnerMainOfAnyCapability()`; `AgentConnectionChoiceTable::$placeKey` (`owner` or
    `space-<id>`, `GET connections/choice?ownPlace=1`). Data step: `AgentConnectionsService::moveLegacyDefaultsToOwnerPlace()`
    reads the old column `AgentConnectionsService::LEGACY_DEFAULT_COLUMN` only while it exists and answers
    `AgentConnectionLegacyDefaultMoves` of `AgentConnectionLegacyDefaultMove` {agentConnectionId, ownerAccountId,
    capability, result}; the command `app:agent:connections:redesign-data-step` prints them (dry run, `--apply`).
  - *Folder step per team:* `AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL` (a system kind, dropped by
    `normalized()`), `AgentConnectionScopeBoundary::ofFolderLevel()`, `AgentConnectionScopeBoundary::isFolderLevelLine()`,
    `AgentConnectionScopeBoundary::$level`; `AgentConnectionScopeBoundaries::findFolderLevel()` (null = as the account),
    `AgentConnectionScopeBoundaries::withFolderLevel()`, `AgentConnectionScopeBoundaries::withFolderLevelsOf()` (a
    replacing release keeps the lines). Route `AdminAgentConnectionDrivesTrait::setAgentConnectionDriveRootTeamLevel()`;
    the release it writes: `AgentConnectionsService::findReleaseCoveringDriveRoot()` (none: 400, share the folder or the
    account with the team first). The step only lowers: null = as the account, OFF refused (stop sharing instead), a
    step above the connection's FILES level refused, above the team's FILES ceiling refused for a whole-account share;
    a folders-only release then follows the account and pins every other folder at the old ceiling as its own line.
    History kind FOLDER_RELEASE. The gate (a FILES write through a
    release in a space; reads and the owner's own reach unchanged; below the needed level a refusal with the limit
    RELEASE):
    `AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelOfOperation()` and
    `AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelsOfSpace()` (drive root id => step). The drive answers:
    `AgentConnectionDriveRoot::$placeLevels` (`AgentConnectionDriveRootPlaceLevels` of `AgentConnectionDriveRootPlaceLevel`
    {placeKey, agentSpaceId, filesLevel, effectiveFilesLevel}), filled by `AgentConnectionDriveReleasesService::fillPlaceLevels()`.
  - *Action log:* `AdminAgentConnectionsTrait::listAgentConnectionActions()` (`limit` 1–200, `offset`, `totalCount`)
    reads `AgentConnectionActionsService::findPageOfConnection()` and `AgentConnectionActionsService::countOfConnection()`.
  - *Abandoned sign-ins:* `AgentConnectionsService::endAbandonedSignIns()` ends IN_PROGRESS rows older than
    `AgentConnectionsService::ABANDONED_SIGN_IN_SECONDS` (one day): deleted when nothing references them, else REVOKED;
    run by `app:agent:connections:sweep`. `GET connections` no longer lists IN_PROGRESS rows.
- **Levels as data.** `AgentConnectionSummaryDto::$capabilityLevels` (`AgentConnectionCapabilityLevels` of
  `AgentConnectionCapabilityLevel` {capability, level, ceiling}, `buildCapabilityLevels()`): the level the account may
  use here and its cap (the application's `findHighestAllowedLevel()` lowered to the ceiling of the share that reaches
  the account; the owner's own access is uncapped, no access is OFF). The text `levels` stays; `listConnections` (the
  model's tool) sends the text only (`summarize(…, withCapabilityLevels: false)`).
- **Account labels of the drive answer.** `AdminAgentConnectionDrivesTrait::findAccountLabelsOfDriveRoots($account,
  $accountIds, ?AgentConnection $agentConnection = null)` defaults to `buildAccountLabelsFromConnectionIdentity()`: the
  owner of a person's connection labelled with the stored `externalAddress` (the e-mail; never the connection's own
  name); other accounts and a system connection get none. A host override with the two-parameter signature keeps
  working.
- **Where a drive root lies** (`path`, `section`, `lastCheckedAt` of a root):
  [Agent.Files and connected drives](agent-files-and-connected-drives.md#where-a-root-lies-0250).

## Slack channels and people of the admin screens (0.32.0)

The admin screens of the agent's Slack bot (a SLACK connection that is `AGENT_OWNED`) read the bot's workspace and
manage its channels and links. Every route asks `requireConnectionsAccount()` first (the host's
`throwForbiddenUnlessConnectionsAccessAllowed()`), then `requireManageableConnection()` (the system right); the two
workspace reads also need the Slack bot (`requireSlackSystemConnection()`, else 400).

| Route | What |
|---|---|
| `GET connections/{id}/slack/channels?refresh` | the workspace's channels (`AgentConnectionSlackChannels`): name, private, shared with another organisation, member count, `botIsMember`; a released one with `addressId` and `lastActiveAt`; `botJoinedAt` and `isArchived` from workspace events; plus `workspaceRead` and the bot's `botName` (the handle of `/invite @…`) |
| `GET connections/{id}/slack/users?refresh` | the workspace's people (`AgentConnectionSlackUsers`; no bots, no Slackbot, no deleted users): name, e-mail (with `users:read.email`), guest; a linked one with `accountLinkId`, `accountId`, `verificationMethod`, `lastWithBotAt` |
| `GET connections/{id}/addressChoices` | the host's choices of the forms (`AgentConnectionAddressChoices`): `rightChoices`, `purposeChoices`, `accountChoices` |
| `POST connections/{id}/addresses/remove` | takes the release of a channel back (`externalAddress`): `AgentConnectionConnectsService::removeAddress()` deletes the row and audits it (SETTINGS); 404 `address_not_found` |
| `POST connections/{id}/accountLinks/remove` | unlinks a chat user (`externalUserId`): `AgentConnectionInboundService::unlinkAccount()` deletes the link and audits it (UNLINK); 404 `account_link_not_found` |

`GET /connections` carries `channelsOverviews` (`AgentConnectionChannelsOverviews`): per Slack bot the released
channel count and the released channels with a posting use other than NONE (`AgentConnectionChannelsOverview::ofAddresses()`).

- **The reads** (`AgentConnectionSlackWorkspaceService::readChannels()` / `readUsers()`) go through the Slack adapter:
  `SlackAgentConnectionAdapter::listWorkspaceChannels()` (`conversations.list` public and private, not archived, plus
  `users.conversations` for the bot's membership) and `listWorkspaceUsers()` (`users.list`), cursor pages of
  `WORKSPACE_PAGE_SIZE`, at most `WORKSPACE_MAXIMUM_PAGES`. They are merged with the stored releases and links: a
  released channel or a link the read did not return is still listed (from the stored row). Last activity is derived,
  not stored: `AgentConnectionThreadsService::findLastInboundByChannelOfConnection()` /
  `findLastInboundByOpeningAccountOfConnection()` and `AgentConnectionActionTargetsService::findLastDoneByTargetOfConnection()`
  (`AgentConnectionLastActivities`). No entity or schema change.
- **Cache.** A read is kept in the connections' lock and counter cache for `KEEP_SECONDS` (a day) and served without a
  provider call for `FRESH_SECONDS` (5 minutes); `refresh` asks Slack again. The bot's identity (`auth.test`) is kept
  for `BOT_NAME_SECONDS` (`findBotIdentity()`, `findBotName()`). The marks of the bot's workspace events (when it
  joined or left a channel, see below) are kept apart for `AgentConnectionSlackWorkspaceService::CHANNEL_EVENTS_SECONDS`
  (30 days) and laid over every read, so a refresh does not lose "invited today".
- **Rate limits.** A 429 (its `Retry-After`) or Slack's `ratelimited` throws `AgentConnectionRateLimitedException`
  (an `AgentConnectionProviderException`; `getRetryAfterSeconds()`, default `DEFAULT_RETRY_AFTER_SECONDS`, capped at
  `MAXIMUM_RETRY_AFTER_SECONDS`). It is counted once (`recordProviderCallFailure()`), the wait is kept: until it ends
  no read of the connection asks Slack, also not with `refresh`; the answer is the last read with `isStale`, status
  RATE_LIMITED and `retryAfterSeconds`.
- **Missing scopes degrade, never fail.** Without `channels:read` / `groups:read` (channels) or `users:read` (people)
  Slack answers `missing_scope`: `AgentConnectionMissingScopeException` (`getNeededScopes()`, Slack's `needed`). The
  read answers the stored rows only, status MISSING_SCOPE with `missingScopes` and a note to install the app again;
  not counted against the connection, no error. Another failure is counted and answers UNAVAILABLE (with the last
  read, stale, when there is one).
- **Workspace events.** With the bot events `member_joined_channel`, `member_left_channel`, `channel_created`,
  `channel_rename`, `group_rename`, `channel_archive`, `group_archive`, `channel_unarchive`, `group_unarchive`
  (`SlackAgentConnectionAdapter::WORKSPACE_CHANGE_EVENTS`) the adapter parses an inbound of kind
  `AgentConnectionInbound::KIND_WORKSPACE_CHANGE` (`workspaceChange`, `occurredAt`); every other event type stays
  IGNORED. `AgentConnectionInboundService::handle()` hands it to
  `AgentConnectionSlackWorkspaceService::applyWorkspaceChange()`: the bot joining or leaving a channel flips
  `botIsMember` in the cached read at once and keeps the time (`botJoinedAt` while it is a member: "invited today,
  21:40"); another member's join or leave is ignored; a created, renamed, archived or unarchived channel drops the
  cached read; an archived released channel is shown `isArchived` (Slack leaves archived channels out of the read).
  Never a conversation, no Slack call except the bot's own id (cached). An installation without these events keeps
  the cache times above.
- **Names are foreign text.** Channel and user names are Slack's: the screens show them as plain text; where a
  channel's `displayName` reaches the model or a consent card (`findChatChannelNamesById()`) it is escaped with
  Core's `UnsafeNameCharacters::escapeUnsafeNameCharacters()`.
- **The post card names the channel.** `postChatMessage` shows "Post into #support" and "It reaches #support."
  instead of the id: `AgentConnectionsBaseMCPPackage::findChannelLabel()` takes the released address's display name,
  else (Slack) `AgentConnectionSlackWorkspaceService::findChannelName()` (the cached channel read, else
  `SlackAgentConnectionAdapter::findChannelName()` — `conversations.info` once, kept for a day; nothing while a 429's
  wait runs; a miss kept 5 minutes; never counted), escaped with `UnsafeNameCharacters`; the id when no name is known.
  The name goes into `AgentConnectionOperation::$recipientLabels` (the consent line) and the approval summary; the
  target, the rules and the stage guard keep the id (`recipients`). The step's content hash (the step arguments) is
  unchanged, but the click checks the lines hash (`AgentStepConfirmation::computeLinesHash()`, target key and the two
  lines): a post card shown before the update and clicked after it does not run on that click but is shown anew with
  the name. An approval request opened before keeps its old summary with the id.
- **Host hooks** (protected in `AdminAgentConnectionsTrait`, empty by default — the package names no right or purpose):
  `findAddressRightChoices()` (the account rights a channel may require; none: the form offers "every linked admin"),
  `findAddressPurposeChoices()` (the purposes a new conversation of a channel starts as; none: the admin's own chat),
  `findAccountLinkChoices()` (the accounts a chat user may be linked to; default the signed-in account alone, the rule
  of `mayLinkChatUserToAccount()` — widen both together). Choices are `AgentConnectionAddressChoice::of($value,
  $label, $description)`.
- **Posting use and behaviour are independent** (since 0.33.0). A channel's posting use (APPROVALS, REPORTS,
  ESCALATIONS) is stored as sent (`AgentConnectionAddress::setBehaviourAndPostingUse()`, used by
  `AgentConnectionConnectsService::upsertAddress()`) and read by `AgentConnectionAddress::getEffectivePostingUse()`
  whatever the behaviour; the behaviours of 0.32 read as WATCH. The approval requests (`findApprovalChannels()`) and
  the channel overview of the list use it; reports and escalations have no package reader yet. Behaviours, the space
  of a channel and everything the agent does in a channel: [the Slack colleague mode](slack-colleague-mode.md).
- **Unlinking.** `POST connections/{id}/accountLinks/remove` does not ask `mayLinkChatUserToAccount()` (whoever manages the bot may take a
  link back); a host that limits it overrides `AdminAgentConnectionsTrait::mayUnlinkChatUserFromAccount()` (default
  true; false answers 403).
- **The list's overview is management.** `channelsOverviews` is filled only for an account with the system right
  (`mayManageSystemConnections()`); a space member who sees the bot through a release gets none. The same holds for
  the detail (`GET connections/{id}`, `AdminAgentConnectionsTrait::buildDetail()`): `addresses` (each channel's
  required right, purpose, audience) and `accountLinks` (chat user → account) are filled only for an account that may
  manage the connection (`AdminAgentConnectionsTrait::mayManageConnection()`, the rule of the write routes); an account
  that reads it through a release gets the detail with both null. The web screens read them with `wireElementsOf()`
  and show an empty list.

The pieces by name:

| Piece | Names |
|---|---|
| routes (actions of `AdminAgentConnectionsTrait`) | `AdminAgentConnectionsTrait::listAgentConnectionSlackChannels()`, `AdminAgentConnectionsTrait::listAgentConnectionSlackUsers()`, `AdminAgentConnectionsTrait::listAgentConnectionAddressChoices()`, `AdminAgentConnectionsTrait::removeAgentConnectionAddress()`, `AdminAgentConnectionsTrait::unlinkAgentConnectionAccount()` |
| answers of the reads | `AgentConnectionSlackChannelsRead` (`channels`, `workspaceRead`, `botName`), `AgentConnectionSlackUsersRead` (`users`, `workspaceRead`), one row each `AgentConnectionSlackChannel` / `AgentConnectionSlackUser`; how the read went `AgentConnectionSlackWorkspaceRead` (`AgentConnectionSlackWorkspaceRead::STATUS_READ`, `STATUS_MISSING_SCOPE`, `STATUS_RATE_LIMITED`, `STATUS_UNAVAILABLE`; `missingScopes`, `retryAfterSeconds`, `isStale`, `readAt`, `note`) |
| the adapter | `SlackAgentConnectionAdapter::listWorkspaceChannels()`, `SlackAgentConnectionAdapter::listWorkspaceUsers()`, `SlackAgentConnectionAdapter::WORKSPACE_CHANNEL_TYPES` (public and private channels), `SlackAgentConnectionAdapter::WORKSPACE_PAGE_SIZE`, `SlackAgentConnectionAdapter::WORKSPACE_MAXIMUM_PAGES`, `SlackAgentConnectionAdapter::WORKSPACE_CHANGE_EVENTS` |
| last activity | `AgentConnectionLastActivity` (a key and its time) in `AgentConnectionLastActivities`; `AgentConnectionThreadsService::findLastInboundByChannelOfConnection()`, `AgentConnectionThreadsService::findLastInboundByOpeningAccountOfConnection()` (keyed by the account id), `AgentConnectionActionTargetsService::findLastDoneByTargetOfConnection()`; `AgentConnectionThreadsService::toDateTime()` reads an aggregate's time on either database |
| workspace events | `AgentConnectionInbound::KIND_WORKSPACE_CHANGE`, `AgentConnectionInbound::$workspaceChange` (`AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_JOINED`, `AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_LEFT`, `AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED`, `AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED`, `AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED`), `AgentConnectionInbound::$occurredAt` (Slack's `event_time`) |

## Committed values instead of env (0.21.1)

Values that are no secret may be committed in `config/app/AI/agentConnections.php`; each wins over its environment
variable, which stays the fallback: `publicBaseUrl` (else `publicBaseUrlEnvironmentVariable`, default `APP_PUBLIC_URL`,
`AgentConnectionsConfiguration::DEFAULT_PUBLIC_BASE_URL_ENVIRONMENT_VARIABLE`;
`AgentConnectionsConfiguration::getPublicBaseUrl()`; commit it only when the application has one host: with a host
per stage or dev workspace leave it empty and set the environment variable per stage). Settings only (no environment
variable, a value per stage in a stage file): `adapters.GOOGLE.clientId` (`AgentConnectionAdapterSettings::$clientId`)
and the stage allow-list `nonProductionAllowedRecipients` (a list of addresses,
`AgentConnectionsConfiguration::getNonProductionAllowedRecipients()`) with its switch `nonProductionAllowsEveryRecipient`
(boolean, default false; `AgentConnectionsConfiguration::isEveryRecipientAllowedOutsideProduction()`, only an explicit
`true` counts): true lets every recipient through outside production as in production (mail and message addresses,
shares, chat channels; `listConnections` then says "any address"), for a test workspace in its stage file only. No
effect in production; the eval guard (`AI.evalOutboundRecipients`) and the FAKE rules are unchanged. Secrets stay in the environment, each named by
its config key: the encryption key of the credentials (`credentialsKeyEnvironmentVariable`, default
`AI_AGENT_CONNECTIONS_ENCRYPTION_KEY`, `AgentConnectionsConfiguration::DEFAULT_CREDENTIALS_KEY_ENVIRONMENT_VARIABLE`;
carried over unchanged from an older name, else every stored credential is unreadable), the Google client secret and the Slack tokens
(`AI_AGENT_CONNECTIONS_GOOGLE_CLIENT_SECRET`, `AI_AGENT_CONNECTIONS_SLACK_BOT_TOKEN`,
`AI_AGENT_CONNECTIONS_SLACK_SIGNING_SECRET`, `AI_AGENT_CONNECTIONS_SLACK_APP_TOKEN`).
**The secret of a system connection is read through the configured variable.** A system connection (AGENT_OWNED,
the Slack bot) keeps no secret: its credentials row (`AgentConnectionCredentials::TYPE_ENVIRONMENT_REFERENCE`) stores
the name of the environment variable it was made with. That stored name is not authoritative: at every read
`AgentConnectionCredentialSetsService::readSecrets()` takes the variable the adapter is configured with now
(`AgentConnectionAdapterSettings::getSystemSecretEnvironmentVariable()`, the Slack `botTokenEnvironmentVariable`; the
only adapter with a system secret), then the stored name when the configured one has no value — a connection made
before a rename, logged once per process and connection as a warning naming both variables, never a value. With
neither set the read throws `AgentConnectionCredentialsUnavailableException` naming both
(`AgentConnectionCredentialSetsService::SYSTEM_SECRET_NOT_SET_UNDER_EITHER_NAME`). Such a connection is not usable
though its status stays CONNECTED: `AgentConnection::isUsable()` asks `AgentConnection::isSystemSecretUnreadable()`
(`AgentConnectionCredentialSetsService::findSystemSecretUnreadableText()`: an environment lookup of the configured
variable, the row read only when that one is empty), the gate refuses a step before the provider is asked, and the
connection lists (`AgentConnectionsOverviewMCPPackage::summarize()`) show `lastErrorKind`
`AgentConnection::LAST_ERROR_KIND_SYSTEM_SECRET_MISSING` with the variable names as `lastErrorText` (computed for
the summary, never stored; the admin screens have no summary of their own for this kind yet and show the generic
provider-error summary with the names as the detail). Logs, errors and findings name variables, never a value. No data step:
stale rows heal themselves, new rows store the configured name. `app:agent:check-installation` lists them (check
`connectionSystemSecrets`, `AgentConnectionSystemSecretsInstallationCheckService`: a stale stored name as WARNING,
neither variable set as BLOCKING). The pieces a host subclass or check can use:
`AgentConnectionCredentialSetsService::findConfiguredSystemSecretVariableName()`,
`AgentConnectionCredentialSetsService::findStoredSystemSecretVariableName()`,
`AgentConnectionCredentialSetsService::isSystemSecretReadable()`,
`AgentConnectionCredentialSetsService::buildSystemSecretNotSetText()` (one name:
`AgentConnectionCredentialSetsService::SYSTEM_SECRET_NOT_SET`).

`oAuthCallbackPath` (`getOAuthCallbackPath()`) is the path of the OAuth callback when the application mounts the
connection routes under another prefix: it starts with `/`, holds `%s` exactly once (the provider in lower case) and
must match the mounted route and the redirect URI registered at the provider; any other value falls back to
`AgentConnectionConnectsService::CALLBACK_PATH`.

## Inbound: the transport and its worker

An adapter that receives events (Slack: the Events API route or Socket Mode) only verifies and parses a delivery;
`AgentConnectionInboundDispatchService` hands every event to a worker as an `AgentConnectionInboundMessage`. Its
handler `AgentConnectionInboundHandler` binds to the transport `agent_connections_inbound`
(`AgentConnectionsMessengerTransports::INBOUND`, `AsMessageHandler(fromTransport: …)`). The application adds, before
it switches the Slack adapter on:

- the transport `agent_connections_inbound` in `messenger.yaml` (`max_retries: 0`: the handler never throws);
- its routing line, `AgentConnectionsMessengerTransports::ROUTING_BY_MESSAGE_CLASS`;
- a consumer in the worker list (one process, `min: 1`).

The blocks are in the agent skill's messenger template and in the package's example worker list (`examples/workers.yaml`). Without them every
mention, direct message and approval button is lost without an error: the event is received and answered with 200,
but no worker ever handles it. `app:agent:check-installation` reports each missing piece as an ERROR (check
`connectionsInbound`, `AgentConnectionsInboundInstallationCheckService`) while an adapter with inbound is enabled.

**Dropped events are logged.** An event no worker gets is one line, never message text or user content:
`AgentConnectionDroppedInbound::describe()` gives "Dropped SLACK event message:message_changed: IGNORED (SUBTYPE),
workspace T123" (event type and workspace id kept to safe characters, cut at
`AgentConnectionDroppedInbound::MAXIMUM_NAME_LENGTH`). The reasons: `AgentConnectionDroppedInbound::REASON_IGNORED`
with the adapter's reason (`AgentConnectionInbound::$ignoredReason`: `AgentConnectionInbound::IGNORED_BOT_MESSAGE`,
`AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON` (records of 0.40.1 only),
`AgentConnectionInbound::IGNORED_SUBTYPE`, `AgentConnectionInbound::IGNORED_NO_USER`,
`AgentConnectionInbound::IGNORED_NO_CHANNEL`, `AgentConnectionInbound::IGNORED_EVENT_TYPE_NOT_HANDLED`,
`AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED`), `AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION`
(no system connection of the provider for the event's workspace: none connected, or a foreign team) and, in Socket
Mode, `AgentConnectionDroppedInbound::REASON_ENVELOPE_TYPE_NOT_HANDLED` (the socket's own envelopes,
`SlackSocketModeRunner::QUIET_ENVELOPE_TYPES`, are never logged). The event type is
`AgentConnectionInbound::$providerEventType` (`message:<subtype>` for a subtype). The Events API path writes the line at
debug level to the application logger (`AgentConnectionInboundDispatchService::logDroppedInbound()`, protected); the
Socket Mode command prints it with `-v` (`AgentConnectionInboundDispatchService::getDroppedInboundsOfLastDispatch()`,
`AgentConnectionDroppedInbounds`). Every drop is an entry of `app:agent:connections:inbound-drops` with its level
(`warning` or `debug`); a drop that may have cost a person's message is level `warning` and also a WARNING of the
issues log:
[the Slack colleague mode](slack-colleague-mode.md#why-the-agent-does-not-answer-in-a-channel).

**The system connection of an event:** the provider's connections with ownership `AGENT_OWNED`, `environment` equal to
`AgentConnectionsConfiguration::getCurrentStage()` (the stage variable from the process environment, the env files,
then `$_SERVER`) and a status other than REVOKED (`AgentConnectionsService::findOfStage()`), and of those the one whose
`externalAccountId` equals the event's workspace (Slack `team_id`). The app id and the inbound mode take no part.

## Firewall

The OAuth callback `GET …/oauth/{provider}/callback` and the Slack events route are public in the application's
firewall: the signed state plus the browser cookie, and the Slack signature, are their authentication. A callback
moved by `oAuthCallbackPath` is made public at its own path.

## Permissions management (since 0.47.0)

What a connection is for decides its starting profile, who approves and whether it may act in a space. Everything
below holds before the DDL as well: a missing column reads as the state of before
(`AgentConnectionPermissionsSchemaService`, the repositories through `AgentConnectionPermissionsSchemaRepoTrait`), a
route that would write a missing column answers 409 with the missing columns.

### Purpose

| Rule | Where |
|---|---|
| A connection is `AgentConnection::PURPOSE_PERSONAL`, `AgentConnection::PURPOSE_AGENT` or `AgentConnection::PURPOSE_TEAM` (`AgentConnection::PURPOSES`), stored in `AgentConnection::$purpose` beside, never instead of, the ownership | `AgentConnection` |
| A new connection of a personal sign-in stores `AgentConnection::PURPOSE_PENDING` and is not used until its person chooses (`AgentConnectionsService::isPurposeChoicePending()`); a system connection is prefilled AGENT. The column holds `AgentConnection::PURPOSE_COLUMN_VALUES` | `AgentConnectionsService::createPendingConnection()` |
| A stored null is a row of before: it reads the purpose of its ownership (`AgentConnectionsService::findPurposeOfOwnership()`: agent-owned AGENT, else PERSONAL), exactly as before the column existed; nothing waits for a data step | `AgentConnectionsService::findPurposeOfConnection()` (null only while pending) |
| `AgentConnection::$purposeConfirmedAt` and `AgentConnection::$purposeConfirmedByAccountId`: a person confirmed it; empty = "not sorted yet" on the screens (`AgentConnectionsService::isPurposeConfirmed()`) | |
| The optional data step `app:agent:connections:backfill-purposes` (`--dryRun`) stores the ownership's purpose on rows of before and writes the history (`AgentConnectionsService::backfillPurposesFromOwnership()`, answer `AgentConnectionPurposeBackfill`); it changes no behaviour | `AgentConnectionsBackfillPurposesCommand` |

### Presets

`AgentConnectionsConfiguration::DEFAULT_PURPOSE_PRESETS`, replaced per purpose whole by `purposePresets.<PURPOSE>` of
`AI.agentConnections` and read as `AgentConnectionPurposePreset` through `AgentConnectionsConfiguration::getPurposePreset()`
(an unknown level counts as READ). A preset sets the level per capability, the places (`PLACES_NONE`,
`PLACES_SHAREABLE_SPACES`, `PLACES_OWNING_SPACE`), whether a release follows the connection, the approver rule, the
main mark (`MAIN_NEVER`, `MAIN_ALWAYS`, `MAIN_IF_NO_AGENT_MAIN`) and the switch "on your explicit request". Defaults:
AGENT is the standard way for spaces (released wide, the asker approves, main once released); PERSONAL gives no space
anything (its owner approves, the switch on); TEAM goes to its own space (the asker approves).
`AgentConnection::$presetPurpose` keeps the preset a profile last took; the profile lists its deviations from it
(`AgentConnectionsService::findPresetPurposeOfConnection()`).

A purpose change (`AgentConnectionPermissionSettingsService::previewPurposeChange()`, `setPurpose()`) applies every
lowering at once and only the raises a person ticked; the preview names what lapses (open approvals, schedules that
stop, main marks). Leaving PERSONAL (also by a revert) ends the personal cap: a line
`AgentConnectionPermissionChangeLine::FIELD_PERSONAL_CAP_LIFTED` per space and capability names the level the release's
stored ceiling gives again (shown, never ticked).

### The personal cap

A personal connection acts in a space at most "… with approval": `AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE`
caps every release of a connection whose purpose (`findPurposeOfConnection()`) is PERSONAL, in `getEffectiveLevel()`
and in the cell editor (`setPlaceLevel()` refuses more). It holds whatever the schema state: a row of before is
personal by its ownership. So an ACCOUNT_GRANTED connection released to a space at SEND_BY_RULE before 0.47.0 asks for
a yes there now; a shared team account that should keep acting by rule gets the purpose TEAM
(`POST connections/{connectionId}/purpose`), which the cap does not touch.

### Who approves

`AgentConnection::$approverRule` (`AgentConnection::APPROVER_RULES`: `AgentConnection::APPROVER_OWNER`,
`AgentConnection::APPROVER_ASKER`); null = the preset's default (`AgentConnection::getEffectiveApproverRule()`,
`AgentConnectionsService::findApproverRuleOfConnection()`, `AgentConnectionsService::hasStoredApproverRule()`). With
OWNER a step another person asked for waits for the connection's owner
(`AgentConnectionOperationsService::needsConnectionOwnersApproval()`,
`AgentConnectionApprovalRequestsService::isOnlyTheConnectionOwnerApproving()`): the asker cannot confirm it, the owner
gets the approval (in Slack as a direct message).

### The owner's explicit request

The owner of a personal connection asks, in a conversation others read, for ONE creating or sending step with it.

| Rule | Where |
|---|---|
| The access `AgentConnectionAccess::KIND_OWNER_REQUEST` (`AgentConnectionAccess::asOwnerRequest()`) carries `AgentConnectionAccess::$ownerRequestCapability` and `AgentConnectionAccess::$ownerRequestOperation`; it admits only `AgentConnectionAccess::OWNER_REQUEST_OPERATIONS` (DRAFT, SEND, CREATE, never a read; `AgentConnectionAccess::admitsOperation()`, `AgentConnectionOperation::isOperationAdmittedByAccess()`) | `AgentConnectionAccess` |
| The reach carries the request (`AgentConnectionReach::withOwnerRequest()`: `AgentConnectionReach::$ownerRequestedConnectionId`, `AgentConnectionReach::$ownerRequestedCapability`, `AgentConnectionReach::$ownerRequestedOperation`) only when the tool call named the connection (`AgentConnectionOperation::$isConnectionNamedByCall`) and the turn's message is the acting account's own text (`AgentConnectionOperation::isOwnerRequestCandidate()`) | `AgentConnectionOperation::getReach()` |
| Invariant behind it: only the account a conversation belongs to writes its user TEXT rows; in a chat thread every person has a conversation of their own | `AgentConnectionOperation::isOwnerRequestCandidate()` |
| Ownership, purpose and the switch (`AgentConnection::$ownerRequestAllowed`, null = the preset's default; `AgentConnectionsService::isOwnerRequestAllowed()`) are checked by the host hook `AgentConnectionsService::mayUseOnOwnerRequest()` | gate |
| Only a DRAFT runs without a click. SEND and CREATE always wait for the owner's confirmation of exactly this step, at every level, SEND_BY_RULE and a covering rule included: the request goes through the owner consent with `OwnerConsentRequest::$confirmsInDirectMessage`, so in a chat thread the card is a direct message only the owner sees (`AgentStepChatCard::pendingDirectMessage()`, `AgentStepChatCard::$isDirectMessage`, `AgentStepChatCard::isPosted()`). Unattended runs are refused | `AgentConnectionOperationsService` |
| The confirmation is always the owner's click on the stored step, whatever `AI.ownerConsent.stepConfirmation.byButtonInChat` says: the consent service stores every such step with its card and never asks the decision model; where no card is possible it answers `OwnerConsentVerdict::FAILURE_NO_CLICK_CARD`. The operations service refuses up front where no card can reach the owner (the phone line, a chat thread whose chat cannot send the owner a direct message with a button: `AgentConnectionChatStepCardsService::findReasonWithoutDirectMessageCard()`); a typed yes in the thread never answers such a card. History value: `AgentConnectionOperationsService::OWNER_REQUEST_CONFIRMED_BY_CLICK`, `AgentConnectionOperationsService::OWNER_REQUEST_DRAFT_WITHOUT_CLICK`, `AgentConnectionOperationsService::OWNER_REQUEST_EVALUATION_HARNESS` | `AgentConnectionOperationsService`, `OwnerConsentsService` |
| The proposal shows the buttons to the owner alone (`StepProposalConversationWidget::markOnOwnerRequest()`); the others read only the outcome line (`ConnectionStepOutcomeConversationWidget`, the model note `AgentConnectionsBaseMCPPackage::OWNER_REQUEST_OUTCOME_NOTE`) | |
| The audit row names how the account reached the connection: `AgentConnectionAction::$accessKind` (`AgentConnectionOperation::$accessKind`, `AgentConnectionOperation::$accessOfOperation`, `AgentConnectionOperationsService::findAccessOfOperation()`) | |

Every outward step's answer names the account it went out from (`AgentConnectionsBaseMCPPackage::ACCOUNT_USED_NOTE`;
`AgentConnectionsBaseMCPPackage::ACCOUNT_NOT_OWN_NOTE` when it is not the person's own).

### Refusals and proposals

A step refused for a permission reason in a place gets the explainer's chain as a widget
(`AgentConnectionOperationsService::buildPermissionRefusalWidget()`, only for gaps of the place:
`AgentConnectionOperationsService::PLACE_LIMIT_KINDS`); the model is told to say the reason in one or two sentences
(`AgentConnectionOperationsService::PERMISSION_REFUSAL_SHOWN`, in a chat thread
`AgentConnectionOperationsService::PERMISSION_REFUSAL_CARD_FOLLOWS`). The first way out is another connection "for the
agent" that may act there (`AgentConnectionsService::findAgentConnectionThatMay()`). The tool
`AgentConnectionsOverviewMCPPackage::proposeConnectionPermission()` (`AgentConnectionPermissionProposalsService`)
proposes the smallest permission that lets the step run and never changes one; the owner decides on a
`ConnectionReleaseApprovalConversationWidget` or by direct message.

The way out "through your own account" (`AgentConnectionOperationsService::canOwnerRequestRunStep()`) is named only
for a creating or sending operation (`AgentConnectionAccess::OWNER_REQUEST_OPERATIONS`; never a change, a removal or a
read) and only when the connection's own level and the application's ceiling reach the step: the request skips the
release of the place, never those two, so a calendar on READ gets no such offer. It asks the gate's own hook
`AgentConnectionsService::mayUseOnOwnerRequest()` (a host that forbids or narrows the request there gets no offer) and
offers nothing in an unattended run, where the gate refuses the request. The wording follows the kind of step:
only a SEND (a mail, a chat post) says "send it"; every other step is worded neutrally. Model and owner read the same
question (`AgentConnectionOperationsService::buildOwnerRequestOfferQuestion()`, owner-facing keys `ownerRequest.offer`
for a send, `ownerRequest.offerStep` otherwise); the widget and the Slack cards decide by
`ConnectionPermissionRefusalConversationWidget::isSendStep()` (web: `isSendStep()` in the payload module, keys
"Yes, do it through my own account …" and "Do it with …").

### Slack permission cards

`AgentConnectionChatPermissionCardsService` turns each refusal row of a chat thread into a card (or, for the owner's
own step, an ephemeral offer only the owner sees; `SlackAgentConnectionAdapter::postBlocks()`,
`SlackAgentConnectionAdapter::postEphemeralBlocks()`, buttons through `SlackAgentConnectionAdapter::buildButtonElement()`,
a link button by `AgentConnectionChatButton::$url`). A button value `permission:<token>:<option>` arrives with
`SlackAgentConnectionAdapter::PERMISSION_OPTION_PREFIX`. Card rows are thread messages with
`AgentConnectionThreadMessage::MARKER_PERMISSION_CARD`.

- Only the owner clicks release, decline and "through my own account"; only the asker clicks "send from the agent's
  connection" and "ask the owner". Another person's click is answered to them alone and changes nothing.
- A card answers ONE click: the first allowed click marks it `AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED`
  by a conditional update (`AgentConnectionThreadMessagesService::claimPermissionCardAnswer()`; both markers:
  `AgentConnectionThreadMessage::PERMISSION_CARD_MARKERS`); a later click, and any click on a card older than
  `AgentConnectionChatPermissionCardsService::MAXIMUM_CARD_AGE_SECONDS`, says so to the clicking person only.
- A button that stands for the person's own words starts their turn as their own message
  (`AgentConnectionInboundService::startTurnFromButton()`).
- Every text that names the step comes in two forms: a send keeps "Send from", "send it", "nothing was sent"; any
  other step takes the `…Step…` key of the same text (`permissions.slack.useAgentConnectionStepButton`,
  `…useAgentConnectionStepMessage`, `…declinedAgentStepOffer`, `…ownAccountOnceStepMessage`, `…ownerRequestOfferStep`,
  `…releaseRequestOnlyOnceStep`, `…dismissedStep`). Built by `AgentConnectionChatPermissionCardsService::buildUseAgentConnectionMessage()`,
  `AgentConnectionChatPermissionCardsService::buildUseAgentConnectionButtonLabel()`,
  `AgentConnectionChatPermissionCardsService::buildOwnAccountOnceMessage()` and
  `AgentConnectionChatPermissionCardsService::buildOwnerRequestOfferText()`.

### History and revert

Every change of purpose, preset, level, release, main mark, approver, switch, read boundary and application ceiling,
every refusal a person can act on and every use on request is an `AgentConnectionPermissionChange` (set
`AgentConnectionPermissionChanges`) written by `AgentConnectionPermissionChangesService`. What led to it is the trigger
the caller sets (`AgentConnectionsService::usePermissionChangeTrigger()` returns the previous one to restore,
`AgentConnectionsService::getPermissionChangeTrigger()`); a release value reads as
`AgentConnectionsService::describeReleaseValue()`. A failed history write never fails the change it describes: it goes
to the issues log and the entry is null. A revert (`AgentConnectionPermissionSettingsService::revert()`) is a new entry
naming the one it takes back; a purpose goes back through `setPurpose()` with lowerings only and never to "not chosen". The
stored `placeLabel` (the server's English description of the place) is data for logs and the CSV export; the web
history and the refusal notice name a team by the client's team name and date a row by `changeHistory.createdTime`.

### Read boundaries

"Narrow the reading" per capability and place: `AgentConnectionReadBoundary` (values `AgentConnectionReadBoundaryValue`;
the connection's own boundary in "only me", the release's in a space), written by
`AgentConnectionPermissionSettingsService::setReadBoundary()`; release boundaries are stored with
`AgentConnectionsService::persistReleaseScopeBoundaries()`. The picker reads
`AgentConnectionPermissionProfilesService::findReadBoundaryChoices()` (`AgentConnectionReadBoundaryChoices`): mail
labels of an adapter that implements `MailLabelsAgentConnectionAdapter` (`GoogleMailAgentConnectionAdapterTrait::listMailLabels()`,
label names escaped like every name of the mailbox's owner; `FakeMailAgentConnectionAdapterTrait::listMailLabels()`
answers `FakeMailAgentConnectionAdapterTrait::DEFAULT_FIXTURE_MAIL_LABELS` without fixture labels; VOs
`AgentConnectionMailLabel`, `AgentConnectionMailLabels`), calendars, contact groups, drive roots, channels. A provider
whose list fails answers `isListAvailable` false (free entry stays) and the failure is recorded on the connection,
never a server error.

### Host hooks of the permission screens

`AgentConnectionsService::describeAccount()` (default "Account #<id>"), `AgentConnectionsService::describeAgentSpace()`
(default "Space #<id>"), `AgentConnectionsService::describeAgentSpaceMembers()` (one short line, null = nothing), and
`AgentConnectionsService::mayUseOnOwnerRequest()` above.

### Value objects

All in `src/Domain/AI/Entities/Connections/Permissions/`. Object lists are ObjectSets: on the wire `{elements: [...]}`.

| Value object | Its lists (set) | Built by |
|---|---|---|
| `AgentConnectionPermissionProfile` | places `AgentConnectionPermissionPlaces` (`AgentConnectionPermissionPlace`), rows `AgentConnectionPermissionRows` (`AgentConnectionPermissionRow`), deviations `AgentConnectionPermissionDeviations` (`AgentConnectionPermissionDeviation`) | `AgentConnectionPermissionProfilesService::buildProfile()` |
| `AgentConnectionPermissionRow` | cells `AgentConnectionPermissionCells` (`AgentConnectionPermissionCell`: the effective level and the limit that caps it) | same |
| `AgentConnectionPermissionExplanation` | limits `AgentConnectionPermissionLimits` (`AgentConnectionPermissionLimit`, the three in the gate's order), ways out `AgentConnectionPermissionWayOuts` (`AgentConnectionPermissionWayOut`) | `AgentConnectionPermissionProfilesService::explain()` |
| `AgentConnectionPermissionChangePreview` | lines `AgentConnectionPermissionChangeLines` (`AgentConnectionPermissionChangeLine`), lapsing approvals `AgentConnectionApprovalRequests` | `AgentConnectionPermissionSettingsService` |
| `AgentConnectionChoiceTable` | rows `AgentConnectionChoiceRows` (`AgentConnectionChoiceRow`: allowed and not allowed `AgentConnectionChoiceEntries` of `AgentConnectionChoiceEntry`) | `AgentConnectionPermissionProfilesService::buildConnectionChoice()` |
| `AgentConnectionApplicationCeiling` | provider levels `AgentConnectionCapabilityCeilings`, capped connections `AgentConnectionCappedLevels` (`AgentConnectionCappedLevel`) | `AgentConnectionPermissionProfilesService::buildApplicationCeilings()` |
| `AgentConnectionReadBoundary`, `AgentConnectionReadBoundaryChoices` | values / choices `AgentConnectionReadBoundaryValues` | see read boundaries |
| `AgentConnectionPurposePreset`, `AgentConnectionLevelName` (a level's name per capability), `AgentConnectionPermissionName` (a name the history shows), `AgentConnectionPurposeBackfill` | — | presets, history, backfill |

### Routes

`AdminAgentConnectionPermissionsTrait`, mounted beside `AdminAgentConnectionsTrait` by a host that shows the
permission screens (the `./admin` screens ask `hasAgentConnectionPermissionsApi`). Same access hooks as the connections.

| Method | Path | Summary |
|---|---|---|
| GET | `/connections/permissions` | the profiles of the connections the account sees (or `connectionIds`) |
| GET | `/connections/presets` | the presets of the purposes |
| GET | `/connections/choice` | which connection the agent takes per capability in one space |
| GET | `/connections/{connectionId}/profile` | the profile of one connection |
| GET | `/connections/{connectionId}/purpose/preview` | the lines of a purpose change |
| POST | `/connections/{connectionId}/purpose` | set the purpose (ticked raises only) |
| GET | `/connections/{connectionId}/placeLevel/preview` | what a place level change does |
| POST | `/connections/{connectionId}/placeLevel` | set one cell |
| POST | `/connections/{connectionId}/readBoundary` | set a read boundary |
| GET | `/connections/{connectionId}/readBoundary/choices` | what the picker offers |
| POST | `/connections/{connectionId}/approver` | set who approves |
| POST | `/connections/{connectionId}/ownerRequest` | the switch "on your explicit request" |
| GET | `/connections/{connectionId}/explain` | why a cell holds what it holds |
| GET | `/connections/permissionChanges` | the history, filtered |
| GET | `/connections/permissionChanges/export` | the history as CSV |
| POST | `/connections/permissionChanges/{permissionChangeId}/revert` | take one entry back |
| GET | `/connections/ceilings` | the application's ceilings |

## Tests

`tests/Domain/AI/Connections/`: the gate and levels, reach, scopes and consent, limits, approval answers, OAuth state and
nonce, trigger runs, typed settings, mail sender checks, drive documents, contacts, the application's limits per
capability and releases that name nothing (`AgentConnectionCapabilityLevelCeilingsTest`), the share ceiling hook on
both share paths (`AgentConnectionShareCeilingsHookTest`), the bulk membership hook
(`AgentConnectionMemberAgentSpacesTest`), the release to every space of an account: covered spaces, a space created
later, a hook that says no or throws, precedence of a release to one space, revoking, the main mark per space, team
shares and the whole-account root, old rows, the management reach tested per member space with the same answer and the main mark written on the release loaded by its id (`AgentConnectionAccountSpacesReleaseTest`; on both engines
`tests/Integration/Connections/AgentConnectionAccountSpacesReleaseDatabaseTest.php`), committed values and the callback path (`AgentConnectionsCommittedValuesTest`);
the whole My Drive as a root: the rule (`DriveRootRulesTest`), the search over the own drive and new folders
(`DriveMyDriveRootSearchTest`), the reach through shares (`AgentConnectionAccessDriveRulesTest`), the corpus of the
Google search (`GoogleDriveWorkspaceClientTest`), owner alone by default and the host hook, the real id of My Drive's top folder
as a folder root, settings boundary and release boundary (fail closed without the id), the whole account at a share
chosen at connect time (`AdminAgentConnectionDrivesTraitTest`); the connection board (0.25.0): a refused refresh vs
an expired grant vs a transient failure, Google's refusal codes, old EXPIRED rows, a refused refresh and a transient
failure on a cache that refuses locks, a refresh token rotated meanwhile (`AgentConnectionGrantRevokedTest`),
the resolution order, one main connection per space and capability, its rights and refusals, the mark kept on a
release written again, an old ceiling without the flag, the levels with their caps (`AgentConnectionMainConnectionTest`),
the main route's rights, the place of each root and a provider that answers nothing, the default account labels
(`AdminAgentConnectionDrivesTraitTest`); the Slack screens (0.32.0): the workspace reads merged with releases and
links, the cache and refresh, missing scopes (not counted), a 429 (counted once, the wait kept), removal, unlink, the
host's choices, the access hook on every route (`AdminAgentConnectionSlackTraitTest`), the workspace events
(`AgentConnectionSlackWorkspaceEventsTest`), paging, 429 and `missing_scope` of the adapter
(`SlackAgentConnectionAdapterTest`). Database-free doubles in
`tests/Support/Connections/` (`InMemoryAgentConnectionsService`, `BoardAgentConnectionsService`,
`ProviderCallAgentConnectionOperationsService`, `LimitTestAgentConnectionOperationsService`,
`ClaimTestApprovalRequestsService`, `RecordingTriggersRunService`, `SlackWorkspaceAgentConnectionsService`,
`TestAgentConnectionSlackWorkspaceService`, `ScriptedSlackAgentConnectionAdapter`).
