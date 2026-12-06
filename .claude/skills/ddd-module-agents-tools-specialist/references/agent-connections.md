# AgentConnections

**Reader:** host developer

External accounts the agent works with: mailboxes (Google, IMAP/SMTP), calendars, contacts, drives (Google Drive,
native Docs/Sheets/Slides) and a team chat (Slack). Off by default (`AI.agentConnections.enabled`, every adapter off).

## Contents

1. [Files](#files)
2. [Rules the code keeps](#rules-the-code-keeps)
3. [Drives of a connection](#drives-of-a-connection)
4. [Host hooks](#host-hooks)
5. [Committed values instead of env](#committed-values-instead-of-env-0211)
6. [Firewall](#firewall)
7. [Tests](#tests)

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
  only allow-listed recipients and internal channels; eval runs only through FAKE), limits, then the owner's consent
  (attended) or an approval request (unattended). Provider calls are invokable objects
  (`AgentConnectionProviderCall`), never closures; reads may be served from the connection-keyed read cache.
- **A level lower here than set** (`listConnections`): `AgentConnectionSummaryDto::$lowerLevelNote`
  (`AgentConnectionsService::explainLowerLevel()`) names the reason and what helps — a connection only for its owner
  in a conversation others read (continue in the personal space, or the space-wide visibility), no release to this
  space, or the release's ceiling — in the application's names of the two visibility options (`getOwnerFacingText()`
  keys `visibility.ownerOnly`, `visibility.agentSpace`), so the agent never says "someone must switch access on".
  The note states facts only ("What helps: …"): `listConnections` is an untrusted read and its whole result is
  screened, so "tell the owner exactly this" sits in the platform note
  (`AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE`, beside `STAGE_RECIPIENTS_GUIDANCE_LINE` for
  drafts to refused recipients outside production).
- **Levels** (one ordered enum): OFF, READ, DRAFT, WRITE_WITH_APPROVAL, DELETE_WITH_APPROVAL, SEND_WITH_APPROVAL,
  SEND_BY_RULE; `AgentConnectionPermission::levelNeededFor()` maps an operation. A rule never covers a removal
  (`REMOVING_OPERATIONS`: a delete, and a merge, which deletes its donor).
- **Reach.** The owner of a mode-1 connection; anyone else only through an active release to an agent space the
  application says the account belongs to (`isAccountMemberOfAgentSpace()`, fail closed; the list of usable
  connections and the access of one connection ask the bulk hook `findMemberAgentSpaceIds()` once for every released
  space). Every reach names its
  `AgentConnectionReach`: a tool `inSpace(callProvenance->agentSpaceId)` (only a release to the conversation's own
  space counts), the admin screens and approval answers `acrossMemberSpaces()`, a trigger `inSpace(null)`. A release
  caps each capability (`AgentConnectionCapabilityCeilings`) and names what the space gets (0.21.0): a capability the
  ceilings do not name stays OFF there, and `releaseToAgentSpace()` (`POST connections/{id}/release`) without
  `capabilityCeilings`, or with ceilings that leave every capability OFF after the application's limits, is refused
  (400). A share through `POST …/settings` (`setVisibility()` AGENT_SPACE) names what the space gets with
  `sharedCapabilities`, each at most READ — `buildReadCeilingsOfCapabilities()`; left out (null) or an empty list is
  refused, as is a capability the connection does not have. A share chosen at connect time
  (`shareTargetAgentSpaceId`; the request's `visibility` / `targetAgentSpaceId`, or what the host seam
  `resolveConnectShareTarget()` answers, still checked by `resolveShareTarget()`) releases the capabilities picked at
  the start (`capabilities`) that the grant covers, each at most READ. The sharing dialog and the levels drawer tick nothing by default and name the drive roots that go
  along with Files, the drive dialog shares FILES alone, the IMAP connect sends `sharedCapabilities: ["MAIL"]`; a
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
  (`AgentConnectionLevelRequests`, per capability); the levels drawer and the drive scope dialog offer nothing above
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
    Files: trash; Mail: send, else drafts only, else read only; Calendar: create; Contacts: writes, merge and delete;
    Chat: post; Overview: the `sendMail` sentence; Agent.Files: "as a new Google Sheet / Doc"), decided at load time
    against the offered tools, so neither the model nor a host's lint of the effective text
    (`AISkillsService::getAISkillByName()`) sees a hidden tool. Their routing texts (`shortDescription`,
    `decisionCriteria`, `description`) follow through the frontmatter key `whenToolsNotOffered`: Documents, Agent.Files
    and Calendar under READ and DRAFT (no write); Chat under every ceiling below SEND_WITH_APPROVAL (no post); Mail
    under READ (read only) and DRAFT to DELETE_WITH_APPROVAL (drafts, no send); Contacts under READ and DRAFT (read
    only) and WRITE_WITH_APPROVAL (no merge, no delete); Files under WRITE_WITH_APPROVAL (no trash; below it the skill
    has no tool and is not offered). A host with its own copy of one of these files adds the key from the package file.
    Syntax: skill `ddd-module-agents-skills-and-purposes-specialist`, reference skill-file-format, "Passages gated on
    an offered tool" and "Routing texts when tools are not offered".
  - A host that hid such tools with a tool overlay requiring a right nobody holds drops that overlay: it put every
    tool into the restricted block of every conversation, as if an administrator could grant it.
- **Scopes (Google).** The connect asks for the read scopes of the chosen capabilities plus identity. A level whose
  scopes are missing is refused with `AgentConnectionConsentRequiredException` (409 `consent_required`) until a
  reconsent (`POST …/oauth/start` with `connectionId` and `requestedLevels`,
  `AgentConnectionConnectsService::startOAuthReconsent()`) granted them; the gate refuses a tool the same way and shows
  the owner `ExtendConnectionPermission`. A reconsent of a disconnected (REVOKED) connection is refused with 409
  `connection_revoked` (connect again; the web's reconnect is a new connect); without `requestedLevels` it asks again
  for the connection's current levels above OFF (renewing a consent the provider lost; 0.21.4: each lowered to what
  the application allows now, `findHighestAllowedLevel()`, one allowed only at OFF left out), and with none left it is
  refused (400). Map: `GoogleAgentConnectionAdapter::SCOPES_BY_CAPABILITY_AND_LEVEL` (cumulative), broader grants cover narrower ones (`SCOPE_IMPLICATIONS`). The widget's button calls the host's
  `AgentsEnvironment.openConnectionPermissions(target)` (npm root entry) with an `AgentsConnectionPermissionTarget`
  (`connectionId`, `capability` MAIL / CALENDAR / CONTACTS / FILES / CHAT, `level` the step needs, e.g.
  `SEND_WITH_APPROVAL`): it opens the app's connection settings with that level preselected, which takes effect only once
  the owner raised it there; a host without the hook gets no button (the widget renders nothing).
- **Outward steps** carry `AgentConnectionStepArguments` (one typed payload per kind); an approval stores
  `toStoredJson()` and runs exactly that. The per-recipient limit counts `AgentConnectionActionTargets` by exact
  target. Tools that may write a widget (the gated ones) are not `MCPToolParallelSafe`; a widget is written once per
  owner message (`appendOwnerWidgetOnce`, from the stored rows).
- **Approvals** run at most once: a conditional `UPDATE … WHERE status = OPEN`; expired requests are refused and
  expired by the sweep; an approved step runs the stored arguments after a content-hash check.
- **OAuth** binds the consent to the starting browser (HttpOnly nonce cookie, hash in the signed state) and uses PKCE.
  The state is a JWT of the purpose `agents.connection-oauth` (`AgentConnectionConnectsService::STATE_JWT_PURPOSE`;
  Core's `JWTPayload`, key derived from `JWT_HASH_KEY`), valid 15 minutes; a login token or a token of another purpose
  is refused as state.
- **Rows that change concurrently** (error counters, status, thread answers, trigger stamps, settings) are written with
  conditional DQL updates or `updatePartialIgnoringRights()`, never a full-row update.

## Drives of a connection

A drive connection is reached only below its ACTIVE roots (`AgentConnectionDriveRoot`: a folder or a shared drive,
or a rule `ALL_SHARED_DRIVES` / `WHOLE_ACCOUNT`), each released to agent spaces. The base file tools of `Agent.Files`
(`findFiles`, `listFiles`, `readDocument`, `readDocuments`, `copyFiles`, `showFiles`) read and copy them; the
connection packages add the writes (`Agent.Connections.Files`: `createFile`, `renameFile`, `moveItem`,
`trashDriveItem`) and the native Google documents (`Agent.Connections.Documents`). Item arguments take the reference
`external/<id>`, a `drivespaces/<name>/…` path or a bare provider id. Roots and their ways, rule roots, the reference
resolvers, the listeners (`AgentConnectionDriveItemWrittenListener`, `AgentConnectionDriveRootsChangedListener`),
the batch copy (`STEP_COPY_BATCH`, `CopyingDriveAgentConnectionAdapter`), listed vs usable connections and the sheet
range key: [Agent.Files and connected drives](agent-files-and-connected-drives.md).

## Host hooks

`AgentConnectionsService`: `isAccountMemberOfAgentSpace`, `findMemberAgentSpaceIds` (bulk: the member spaces of a
list, in its order; default the single check per space; a host whose membership is one query overrides it, same
answer as the single check), `findShareableAgentSpaceIdsOfAccount`, `mayShareToAgentSpace`,
`findHighestAllowedLevel` (the application's limit per capability, above), `isConversationReadByOthers`,
`getOwnerFacingText` (the widget reasons in the host's language). `AgentConnectionInboundService`:
`findAccountIdByVerifiedEmail`, `accountHoldsRight`, `findAgentSpaceForInboundConversation`.
`AdminAgentConnectionsTrait`: `throwForbiddenUnlessConnectionsAccessAllowed`, `mayManageSystemConnections`,
`findSystemConnectionsAgentSpaceId`, `mayLinkChatUserToAccount`, and the protected seams of its routes (0.21.0), each
changing one rule without copying the action: `isProviderOffered($provider, $account)` (0.21.4: whether this mounted
controller offers a provider, e.g. GOOGLE only for one work context; default every configured one. Asked for the list's
`connectableProviders` (the screen shows only offered connect buttons), the OAuth start, a reconsent (by the
connection's own provider, not the request's), the IMAP connect and the Slack bot connect; otherwise
`requireProviderOffered()` refuses with 400 `provider_not_offered` before anything starts),
`resolveConnectCapabilities()` (what a new OAuth connect asks for; the service still drops what the application does not offer), `resolveConnectShareTarget()` (0.21.3: visibility and
target space of a new OAuth connect as `AgentConnectionShareTarget::of($visibility, $targetAgentSpaceId)`, default the
request's fields; fix the target per work context, create the space first, or throw, e.g. a `ConflictException` when
the context already has a connection; the service still checks the share), `resolveReconsentLevelRequests()` (the
levels of an incremental consent; each still checked by `requireLevelAllowed()`; an empty set asks again for the
current levels), `buildReleaseCeilings()` (the ceilings of
`POST …/release`; still capped and refused when nothing is left), `resolveSharedCapabilities()` (the
`sharedCapabilities` of a share through `POST …/settings`), `buildOAuthCallbackReturnUrl()` (0.21.1: where the browser
lands after the consent, default public base URL + `settingsPagePath`; must answer a URL of the application). A class
method of the same name replaces the trait method. The connection detail reads addresses and account links through
`AgentConnectionsService::findAddressesOfConnection()` / `findAccountLinksOfConnection()` (0.21.3, without rights;
a host or a route test overrides or replaces the service; the trait's `findRowsOfConnection()` is deprecated). A
level above the application's limit is refused with 400 (`AgentConnectionRefusedException`): the request names
something not offered; 403 stays for the caller's own rights. Rights: `AgentConnectionsAccountRights` (use, manage
own, manage system).

## Committed values instead of env (0.21.1)

Values that are no secret may be committed in `config/app/AI/agentConnections.php`; each wins over its environment
variable, which stays the fallback: `publicBaseUrl` (else `publicBaseUrlEnvironmentVariable`, default `PUBLIC_URL`;
`AgentConnectionsConfiguration::getPublicBaseUrl()`; commit it only when the application has one host: with a host
per stage or dev workspace leave it empty and set the environment variable per stage), `adapters.GOOGLE.clientId`
(else the client id variable; `AgentConnectionAdapterSettings::$clientId`). Secrets (client secret, credentials key) stay in the environment.
`oAuthCallbackPath` (`getOAuthCallbackPath()`) is the path of the OAuth callback when the application mounts the
connection routes under another prefix: it starts with `/`, holds `%s` exactly once (the provider in lower case) and
must match the mounted route and the redirect URI registered at the provider; any other value falls back to
`AgentConnectionConnectsService::CALLBACK_PATH`.

## Firewall

The OAuth callback `GET …/oauth/{provider}/callback` and the Slack events route are public in the application's
firewall: the signed state plus the browser cookie, and the Slack signature, are their authentication. A callback
moved by `oAuthCallbackPath` is made public at its own path.

## Tests

`tests/Domain/AI/Connections/`: the gate and levels, reach, scopes and consent, limits, approval answers, OAuth state and
nonce, trigger runs, typed settings, mail sender checks, drive documents, contacts, the application's limits per
capability and releases that name nothing (`AgentConnectionCapabilityLevelCeilingsTest`), the bulk membership hook
(`AgentConnectionMemberAgentSpacesTest`), committed values and the callback path (`AgentConnectionsCommittedValuesTest`). Database-free doubles in
`tests/Support/Connections/` (`InMemoryAgentConnectionsService`, `LimitTestAgentConnectionOperationsService`,
`ClaimTestApprovalRequestsService`, `RecordingTriggersRunService`).
