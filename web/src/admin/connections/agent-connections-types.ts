import type { AdminWireChangeHistory, AdminWireSet } from "../wire/admin-wire";

/** A level of one capability (`AgentConnectionPermission::LEVEL_*`), lowest first. */
export type AgentConnectionLevel = "OFF" | "READ" | "DRAFT" | "WRITE_WITH_APPROVAL" | "DELETE_WITH_APPROVAL" | "SEND_WITH_APPROVAL" | "SEND_BY_RULE";

/** A capability of a connection (`AgentConnectionPermission::CAPABILITY_*`). */
export type AgentConnectionCapability = "MAIL" | "CALENDAR" | "CONTACTS" | "FILES" | "CHAT" | "MESSAGING";

/** Who sees a connection (`AgentConnectionsService::VISIBILITY_*`). */
export type AgentConnectionVisibility = "OWNER_ONLY" | "AGENT_SPACE";

/** One capability with a level (`AgentConnectionLevelRequest`). */
export interface AgentConnectionCapabilityLevel {
  capability: AgentConnectionCapability;
  level: AgentConnectionLevel;
}

/** A capability and level as the wire carries them (`AgentConnectionLevelRequest`): plain strings. */
export interface AgentConnectionLevelRequest {
  capability?: string;
  level?: string;
}

/**
 * A level asked for at an OAuth consent that the provider did not grant in full (`AgentConnectionLevelShortfall`): the
 * connection works at `grantedLevel` (`OFF` = not even reading). The callback carries them in `levelShortfalls`.
 */
export interface AgentConnectionLevelShortfall {
  capability: AgentConnectionCapability;
  requestedLevel: AgentConnectionLevel;
  grantedLevel: AgentConnectionLevel;
}

/** One boundary line of a connection or release (`AgentConnectionScopeBoundary`). */
export interface AgentConnectionScopeBoundary {
  kind?: "FOLDER" | "LABEL" | "CALENDAR" | "CONTACT_LABEL" | "CONTACT_SOURCE" | (string & {});
  value?: string;
}

/**
 * The state of a connection (`AgentConnection::STATUS_*`). `EXPIRED` and `GRANT_REVOKED` (the provider refused to renew
 * the grant: the access was taken back there) both ask the owner to connect again; `REVOKED` is a connection
 * disconnected here.
 */
export type AgentConnectionStatus = "IN_PROGRESS" | "CONNECTED" | "EXPIRED" | "GRANT_REVOKED" | "PAUSED" | "REVOKED" | "ERROR";

/** Per capability the level usable here and its effective cap (`AgentConnectionCapabilityLevel`), as the wire carries them. */
export interface AgentConnectionCapabilityLevelEntry {
  capability?: string;
  level?: string;
  /** The cap of the level here: the application's capability ceilings and the ceiling of the share that reaches the viewer. */
  ceiling?: string;
}

/** One agent space in which a connection is the main connection of one capability (`AgentConnectionMainMark`). */
export interface AgentConnectionMainMark {
  /** null = the owner's own conversations. */
  agentSpaceId?: number | null;
  capability?: string;
}

/** One connection as the screens see it (`AgentConnectionSummaryDto`). */
export interface AgentConnectionSummary {
  connectionId: number;
  name?: string | null;
  /** `GOOGLE`, `IMAP`, `SLACK`, … (the adapter's provider name). */
  provider?: string | null;
  externalAddress?: string | null;
  /** `ACCOUNT_GRANTED` (an account's own connection) or `AGENT_OWNED` (a system connection of the agent). */
  ownership?: string | null;
  ownerAccountId?: number | string | null;
  connectedByAccountId?: number | string | null;
  /** `OWNER_ONLY` or `AGENT_SPACE`. */
  visibility?: string | null;
  /** `AgentConnectionStatus`; an unknown value is shown as needing attention. */
  status?: AgentConnectionStatus | (string & {}) | null;
  /** Per capability the level the asking account may use: `"MAIL=DRAFT (draft); CALENDAR=READ (read, free/busy)"`. */
  levels?: string | null;
  /** Why a level here is lower than the connection's own and what would help; null when nothing is lower. */
  lowerLevelNote?: string | null;
  /** The same levels as data, per capability with its cap (since 0.25.0); absent from an older server. */
  capabilityLevels?: AdminWireSet<AgentConnectionCapabilityLevelEntry> | null;
  /** The agent spaces and capabilities in which this connection is the main one (since 0.25.0). */
  mainInAgentSpaces?: AdminWireSet<AgentConnectionMainMark> | null;
  scopeBoundaries?: AdminWireSet<AgentConnectionScopeBoundary> | null;
  /** Not sent since 2.0.0: the owner's standard account is `isMain` of the owner's cell in the permission profile. */
  isDefault?: boolean;
  /** The provider's last error as written: a detail (tooltip); the screens show the summary of `lastErrorKind`. */
  lastErrorText?: string | null;
  /** The kind of the last error (`GRANT_REVOKED`, `EXPIRED`, `MERGED`, `AUTHORIZATION`, `MISSING_SCOPE`, `RATE_LIMITED`, `ITEM_NOT_FOUND`, `PROVIDER_ERROR`; since 0.33.2, absent from an older server). */
  lastErrorKind?: string | null;
  /** Offsetless UTC (`Y-m-d H:i:s`). */
  lastUsedAt?: string | null;
  connectedAt?: string | null;
}

/** `GET /connections`. */
export interface AgentConnectionsResponse {
  connections: AgentConnectionSummary[];
  /** The providers that can be connected here (switched on and configured). */
  connectableProviders: string[];
  /** Whether the account may manage the agent's system connections. */
  mayManageSystemConnections: boolean;
  /** The spaces the account may share a connection with. */
  shareableAgentSpaceIds: number[];
  /** Per Slack connection of the agent its released channels and the ones it posts to (since 0.32.0; absent from an older server). */
  channelsOverviews?: AdminWireSet<AgentConnectionChannelsOverview> | null;
}

export interface AgentConnectionPermission {
  id?: number | string | null;
  agentConnectionId?: number | null;
  capability?: string | null;
  level?: string | null;
  grantedByAccountId?: number | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** One ceiling of a release (`AgentConnectionCapabilityCeiling`); `isMainInAgentSpace` since 0.25.0. */
export interface AgentConnectionCapabilityCeiling extends AgentConnectionLevelRequest {
  /** The connection is the main one of this capability in the release's space. */
  isMainInAgentSpace?: boolean;
  /** On a release to every space of an account (`ACCOUNT_SPACES`): the covered spaces it is the main one of this capability in. Absent from an older server. */
  mainInAgentSpaceIds?: number[];
}

/**
 * The target kind of a release: one agent space, or every space the granting account may share the connection with
 * (those created later included; resolved by the server when it is read). A value the client does not know is kept.
 */
export type AgentConnectionReleaseTargetType = "AGENT_SPACE" | "ACCOUNT_SPACES" | (string & {});

export interface AgentConnectionRelease {
  id?: number | string | null;
  agentConnectionId?: number | null;
  targetType?: AgentConnectionReleaseTargetType | null;
  /** The space of an `AGENT_SPACE` release; null on an `ACCOUNT_SPACES` release (its spaces: `accountSpacesReleaseAgentSpaceIds` of the detail). */
  agentSpaceId?: number | null;
  capabilityCeilings?: AdminWireSet<AgentConnectionCapabilityCeiling> | null;
  scopeBoundaries?: AdminWireSet<AgentConnectionScopeBoundary> | null;
  grantedByAccountId?: number | null;
  revokedAt?: string | null;
  revokedByAccountId?: number | null;
  changeHistory?: AdminWireChangeHistory | null;
}

export interface AgentConnectionAddress {
  id?: number | string | null;
  agentConnectionId?: number | null;
  externalAddress?: string | null;
  displayName?: string | null;
  role?: string | null;
  audience?: string | null;
  behaviour?: string | null;
  postingUse?: string | null;
  requiredAccountRight?: string | null;
  purposeName?: string | null;
  /** WATCH: minutes after the agent's last own post or mention during which it keeps reading. */
  watchCooldownMinutes?: number | null;
  /** WATCH / ALWAYS: the agent may answer a message without a mention when it is clearly meant for it. */
  answersWithoutMention?: boolean | null;
  /** The agent space the channel's conversations work in; INTERNAL channels only, `null` = none. */
  agentSpaceId?: number | null;
}

export interface AgentConnectionAccountLink {
  id?: number | string | null;
  agentConnectionId?: number | null;
  externalUserId?: string | null;
  externalDisplayName?: string | null;
  accountId?: number | null;
  verifiedAt?: string | null;
  verificationMethod?: string | null;
}

export interface AgentConnectionAction {
  id?: number | string | null;
  agentConnectionId?: number | null;
  capability?: string | null;
  operation?: string | null;
  toolName?: string | null;
  aiConversationId?: number | null;
  actingAccountId?: number | null;
  target?: string | null;
  outcome?: string | null;
  /** The server's words on the outcome (English): a detail (tooltip); the log shows the label of `outcome`. */
  outcomeText?: string | null;
  agentConnectionApprovalRequestId?: number | null;
  providerFeeUsd?: number | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** `GET /connections/{connectionId}` and the answer of every write on one connection. */
export interface AgentConnectionDetailResponse {
  connection: AgentConnectionSummary;
  permissions?: AdminWireSet<AgentConnectionPermission> | null;
  releases?: AdminWireSet<AgentConnectionRelease> | null;
  /**
   * The spaces the active `ACCOUNT_SPACES` release holds in now: every space it covers without a release of its own
   * (a release to one space defines its space). Empty without such a release; absent from an older server.
   */
  accountSpacesReleaseAgentSpaceIds?: number[];
  addresses?: AdminWireSet<AgentConnectionAddress> | null;
  accountLinks?: AdminWireSet<AgentConnectionAccountLink> | null;
  actions?: AdminWireSet<AgentConnectionAction> | null;
  /** The scopes the provider granted. */
  grantedScopes?: string[];
  /** Per capability the highest level the provider's grant covers; a higher level needs a consent first. */
  grantedLevels?: AgentConnectionLevelRequest[];
  /** Per capability the highest level the application allows; no level above it can be set, consented to or released. */
  allowedLevels?: AdminWireSet<AgentConnectionLevelRequest> | null;
}

export interface AgentConnectionIdArg {
  connectionId: number;
}

/**
 * `POST /connections/{connectionId}/settings`: name and pause only (sharing: `release` / `placeLevel`; reading limits:
 * `readBoundary`; the standard account: `main`). A field that is not sent stays as it is.
 */
export interface AgentConnectionSettingsArg extends AgentConnectionIdArg {
  displayName?: string | null;
  /** Pause (true) or resume (false); every provider, only between CONNECTED and PAUSED. */
  paused?: boolean | null;
}

/**
 * `POST /connections/{connectionId}/main`: makes the connection the standard of a capability in one place (`isMain`
 * true; the former standard there is cleared), or clears that (false). `agentSpaceId` null = the owner's own
 * conversations.
 */
export interface AgentConnectionMainArg extends AgentConnectionIdArg {
  agentSpaceId: number | null;
  capability: string;
  isMain: boolean;
}

/** `POST /connections/{connectionId}/release`. */
export interface AgentConnectionReleaseArg extends AgentConnectionIdArg {
  agentSpaceId: number;
  /** What the space gets, each lowered to what the application allows; a capability not named stays OFF (required: left out, or nothing above OFF, is refused). */
  capabilityCeilings?: { elements: AgentConnectionLevelRequest[] } | null;
  scopeBoundaries?: { elements: AgentConnectionScopeBoundary[] } | null;
}

/**
 * `POST /connections/{connectionId}/releaseToAccountSpaces`: to every space the signed-in account may share the
 * connection with, those created later included ("all spaces" beside "certain spaces"). Replaces the connection's
 * release of this kind; a release to one space keeps its own levels in its space.
 */
export interface AgentConnectionAccountSpacesReleaseArg extends AgentConnectionIdArg {
  /** What every covered space gets, each lowered to what the application allows; a capability not named stays OFF (required: left out, or nothing above OFF, is refused). */
  capabilityCeilings?: { elements: AgentConnectionLevelRequest[] } | null;
  scopeBoundaries?: { elements: AgentConnectionScopeBoundary[] } | null;
}

/** `POST /oauth/{provider}/start`: a connect (name, capabilities, visibility) or, with `connectionId`, more scopes for higher levels. */
export interface AgentConnectionOAuthStartArg {
  /** The provider in lower case (`google`). */
  provider: string;
  capabilities?: string[];
  displayName?: string | null;
  loginHint?: string | null;
  systemConnection?: boolean;
  visibility?: AgentConnectionVisibility | null;
  targetAgentSpaceId?: number | null;
  connectionId?: number | null;
  /**
   * With `connectionId`: the levels a reconsent asks for. Without (a new connect): the level per capability the
   * connection gets, asked for in the one consent and set at the completion capped at what the provider granted; a
   * level above what the application allows refuses the start. Empty: the capabilities the grant covers start at READ.
   */
  requestedLevels?: AgentConnectionLevelRequest[];
}

export interface AgentConnectionOAuthStartResponse {
  connectionId: number;
  /** The consent screen the browser opens. */
  authorizationUrl: string;
  /** The redirect URI that must be registered at the provider. */
  redirectUri: string;
}

/** `POST /connections/imap`. */
export interface AgentConnectionImapArg {
  displayName?: string | null;
  fromAddress: string;
  username: string;
  password: string;
  imapHost: string;
  imapPort?: number;
  smtpHost: string;
  smtpPort?: number;
  draftsFolder?: string | null;
  systemConnection?: boolean;
}

/** `POST /system/slack`. */
export interface AgentConnectionSlackArg {
  displayName?: string | null;
}

/** `POST /connections/{connectionId}/addresses`. */
export interface AgentConnectionAddressArg extends AgentConnectionIdArg {
  externalAddress: string;
  displayName?: string | null;
  behaviour?: string;
  postingUse?: string;
  audience?: string;
  requiredAccountRight?: string | null;
  purposeName?: string | null;
  /** WATCH: the cooldown in minutes (the server's default 60). */
  watchCooldownMinutes?: number;
  /** WATCH / ALWAYS: answers without a mention when a message is clearly meant for the agent. */
  answersWithoutMention?: boolean;
  /** The agent space of the channel's conversations; INTERNAL only, set only by a member; `null` = none. */
  agentSpaceId?: number | null;
}

/** `POST /connections/{connectionId}/accountLinks`. */
export interface AgentConnectionAccountLinkArg extends AgentConnectionIdArg {
  externalUserId: string;
  accountId: number;
}

/** One answer a person may give to an approval request (`AgentConnectionApprovalOption`). */
export interface AgentConnectionApprovalOption {
  /** `AgentConnectionApprovalRequest::OPTION_*`; the `option` of the answer route. */
  key?: string;
  label?: string;
}

export interface AgentConnectionApprovalRequest {
  id?: number | string | null;
  agentConnectionId?: number | null;
  accountId?: number | null;
  aiConversationId?: number | null;
  toolName?: string | null;
  capability?: string | null;
  operation?: string | null;
  summary?: string | null;
  content?: string | null;
  options?: AdminWireSet<AgentConnectionApprovalOption> | null;
  status?: string | null;
  answeredByAccountId?: number | null;
  answeredVia?: string | null;
  answeredAt?: string | null;
  expiresAt?: string | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** `GET /approvals?includeAnswered`. */
export interface AgentConnectionApprovalsArg {
  includeAnswered?: boolean;
}

export interface AgentConnectionApprovalsResponse {
  approvalRequests?: AdminWireSet<AgentConnectionApprovalRequest> | null;
}

/** `POST /approvals/{approvalRequestId}/answer`. */
export interface AgentConnectionApprovalAnswerArg {
  approvalRequestId: number;
  option: string;
}

/** How a root came to a drive connection (`AgentConnectionDriveRoot::WAY_*`). */
export type AgentConnectionDriveRootWay = "OWN_IDENTITY" | "RELEASED_TO_AGENT" | "PERSON_ROOT" | "PICKER";

/**
 * `AgentConnectionDriveRoot::STATUS_*`. `REVOKED`: taken away by a person (`revokedByAccountId`, `revokedAt`); `LOST`:
 * gone at the provider (`revokedAt` is when it was noticed, no account). Only `ACTIVE` roots are used by the agent.
 */
export type AgentConnectionDriveRootStatus = "ACTIVE" | "UNASSIGNED" | "REVOKED" | "LOST";

/**
 * A root that is a rule, not one item (no `itemId`): `ALL_SHARED_DRIVES` = every shared drive the account sees, new ones
 * automatically; `WHOLE_ACCOUNT` = the account's own drive and every shared drive, only while the connection is visible
 * to its owner alone; `MY_DRIVE` = the account's whole own drive, new folders in it automatically, only while the
 * connection is visible to its owner alone unless the application allows it for a share
 * (`myDriveRootShareableAgentSpaceIds`). Offered only where the drive answers list it in `supportedRootKinds`.
 */
export type AgentConnectionDriveRootRuleKind = "ALL_SHARED_DRIVES" | "WHOLE_ACCOUNT" | "MY_DRIVE";

/**
 * What a root is at the provider (`AgentConnectionDriveRoot::KIND_*`), or a rule; `UNKNOWN` for a row stored before the
 * kind was kept.
 */
export type AgentConnectionDriveRootKind = "SHARED_DRIVE" | "FOLDER" | "FILE" | "UNKNOWN" | AgentConnectionDriveRootRuleKind;

/** The part of the drive a root lies in (`AgentConnectionDriveRoot::SECTION_*`). */
export type AgentConnectionDriveRootSection = "MY_DRIVE" | "SHARED_DRIVE" | "SHARED_WITH_ME";

/** One root of a drive connection (`AgentConnectionDriveRoot`): a folder, shared drive or file the agent may use. */
export interface AgentConnectionDriveRoot {
  id?: number | string | null;
  agentConnectionId?: number | null;
  /** The provider's folder, shared drive or file id. */
  itemId?: string | null;
  itemName?: string | null;
  rootKind?: AgentConnectionDriveRootKind | (string & {}) | null;
  releaseWay?: AgentConnectionDriveRootWay | (string & {}) | null;
  status?: AgentConnectionDriveRootStatus | (string & {}) | null;
  /** The provider's role of the agent's identity on the item (reader, commenter, writer, fileOrganizer). */
  providerRole?: string | null;
  grantedByAccountId?: number | null;
  /** Release to the agent: the releasing person's own connection whose token created the share. */
  sourceAgentConnectionId?: number | null;
  /** When it was revoked by a person, or noticed as lost at the provider. */
  revokedAt?: string | null;
  /** The person who revoked it; none for a root lost at the provider. */
  revokedByAccountId?: number | null;
  /**
   * False or absent: every agent space the connection is shared with uses the root. True: only the spaces of its active
   * releases (`AgentConnectionDriveRootRelease`), none = no space; the owner's own use is not affected.
   */
  restrictedToAgentSpaces?: boolean | null;
  /** Where the root lies ("My Drive › Marketing › Flyer"); null when the provider did not answer, for the rules other than `MY_DRIVE` and for ended roots (since 0.25.0). */
  path?: string | null;
  /** The part of the drive it lies in; null for the rules `ALL_SHARED_DRIVES` and `WHOLE_ACCOUNT` or when not known (since 0.25.0). */
  section?: AgentConnectionDriveRootSection | (string & {}) | null;
  /** Offsetless UTC (`Y-m-d H:i:s`): when the provider last confirmed the root; null = not known (since 0.25.0). */
  lastCheckedAt?: string | null;
  /**
   * The FILES level of the place (`AgentConnectionDrivePlaceFilesLevel`); null or absent = as the connection. The agent
   * reads there at `READ`, writes (a delete included) only after a yes at `WRITE_WITH_APPROVAL`, writes without a yes at
   * `SEND_BY_RULE` while the connection's own level is `SEND_BY_RULE`. A person's own write (upload, new folder, copy
   * into, rename, move, trash) is refused at `READ` (403, `reasonCode` `PLACE_READ_ONLY`), the other levels let it through.
   */
  filesLevel?: AgentConnectionDrivePlaceFilesLevel | (string & {}) | null;
  /** The level the agent works with in the place: the lower of its own level and the connection's FILES level. */
  effectiveFilesLevel?: string | null;
  /**
   * Whether a write of the agent in the place (create, rename, move, copy into) asks for a yes: `true` asks, `false`
   * writes without asking (an untrusted read in the turn still makes it ask), `null` or absent = the agent does not
   * write there (read-only place, connection below a write, root not active). Computed by the agent's gate itself.
   */
  writesNeedConsent?: boolean | null;
  /**
   * Whether a delete (trash) of the agent in the place asks for a yes, as `writesNeedConsent`. Tells apart two places
   * that both write without asking: left as a `SEND_BY_RULE` connection (`true`: a delete still asks) and set to
   * `SEND_BY_RULE` (`false`). `null` or absent = the agent does not delete there.
   */
  deletesNeedConsent?: boolean | null;
  /** One line per recipient: the owner, then each team (since the connections redesign; absent from an older server). */
  placeLevels?: AdminWireSet<AgentConnectionDriveRootPlaceLevel> | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/**
 * One recipient of a folder (`placeLevels` of a drive root, since the connections redesign): the owner's own
 * conversations (`placeKey` "owner") or one team (`space-<id>`), with the folder's own step there.
 */
export interface AgentConnectionDriveRootPlaceLevel {
  placeKey?: string;
  agentSpaceId?: number | null;
  /** The folder's own step for this recipient as stored; null = "wie der Account". */
  filesLevel?: AgentConnectionDrivePlaceFilesLevel | (string & {}) | null;
  /** What the agent works with there in this folder (the lowest of the account, the team's share and the folder's steps). */
  effectiveFilesLevel?: string | null;
}

/** `POST /driveRoots/{driveRootId}/teamLevel`: the folder's own step for one team; null = "wie der Account". */
export interface AgentConnectionDriveRootTeamLevelArg {
  driveRootId: number;
  agentSpaceId: number;
  /** A FILES level (READ, WRITE_WITH_APPROVAL, DELETE_WITH_APPROVAL, SEND_WITH_APPROVAL, SEND_BY_RULE); null = "wie der Account". */
  filesLevel: string | null;
}

/** The levels a place of a connected drive may take; null = as the connection. */
export type AgentConnectionDrivePlaceFilesLevel = "READ" | "WRITE_WITH_APPROVAL" | "SEND_BY_RULE";

/** What an active rule root stands for now (`AgentConnectionDriveRootRuleResolution`). */
export interface AgentConnectionDriveRootRuleResolution {
  agentConnectionDriveRootId: number;
  rootKind?: AgentConnectionDriveRootRuleKind | (string & {}) | null;
  /** How many shared drives the rule covers now; `null` when the provider could not be asked. */
  resolvedDriveCount?: number | null;
  /** The shared drives it covers, for the whole account the account's own drive first. */
  resolvedItems?: AgentConnectionDriveItemsPage | null;
}

/** One release of a root to one agent space (`AgentConnectionDriveRootRelease`); `revokedAt` empty = active. */
export interface AgentConnectionDriveRootRelease {
  id?: number | string | null;
  agentConnectionDriveRootId?: number | null;
  agentConnectionId?: number | null;
  agentSpaceId?: number | null;
  grantedByAccountId?: number | null;
  revokedAt?: string | null;
  revokedByAccountId?: number | null;
  /** Its creation is when the root was released. */
  changeHistory?: AdminWireChangeHistory | null;
  /**
   * The FILES level of the space's share as stored: null or absent = as the connection (it follows every change of the
   * connection's FILES level, up and down); else the fixed cap chosen below it. Null on a release taken back and while
   * no release of the connection stands in the space. Absent from an older server.
   */
  teamFilesLevel?: string | null;
  /**
   * What the agent works with in that space on that root: the lowest of the connection's FILES level of now,
   * `teamFilesLevel` and the root's `filesLevel`; `OFF` while no release of the connection stands in the space; null on
   * a release taken back. Absent from an older server.
   */
  effectiveTeamFilesLevel?: string | null;
}

/** The host's label of an agent space or an account named in a drive answer (`AgentInspectLabel`). */
export interface AgentConnectionDriveLabel {
  id: number;
  label?: string | null;
  description?: string | null;
}

/** One item of a connected drive (`AgentConnectionDriveItem`). */
export interface AgentConnectionDriveItem {
  itemId: string;
  name?: string;
  mimeType?: string;
  /** `FOLDER`, `FILE`, `GOOGLE_DOC`, `GOOGLE_SHEET`, `GOOGLE_SLIDES`, `GOOGLE_OTHER`. */
  kind?: string;
  parentIds?: string[];
  sizeBytes?: number | null;
  modifiedAt?: string | null;
  webViewLink?: string | null;
  /** The shared drive the item lives in; for a shared drive itself its own id. */
  driveId?: string | null;
  isTrashed?: boolean;
  canEdit?: boolean;
  canComment?: boolean;
  canShare?: boolean;
  canTrash?: boolean;
  canManageMembers?: boolean;
}

/** A page of drive items; `nextPageToken` continues it. */
export interface AgentConnectionDriveItemsPage {
  elements?: AgentConnectionDriveItem[] | null;
  nextPageToken?: string | null;
}

/**
 * The answer of every drive route: the roots (the ended ones too unless `includeRevoked` was false), their releases to
 * agent spaces, the spaces the viewer may release to and the connection is shared with, the host's labels, the items
 * of a folder or of a search when asked, what happened.
 */
export interface AgentConnectionDriveRootsResponse {
  driveRoots?: AdminWireSet<AgentConnectionDriveRoot> | null;
  /** The releases of the roots to agent spaces, active and taken back (of one root on the releases route). */
  driveRootReleases?: AdminWireSet<AgentConnectionDriveRootRelease> | null;
  /** The agent spaces the viewer may release a root of this connection to; empty = none. */
  releasableAgentSpaceIds?: number[] | null;
  /** The agent spaces the whole connection is shared with (what a root follows while it is not restricted). */
  connectionAgentSpaceIds?: number[] | null;
  /** The agent spaces that use the connection only for the roots released to them (FILES alone, nothing else). */
  driveRootsOnlyAgentSpaceIds?: number[] | null;
  /** The agent spaces in which this connection is the main connection for files (since 0.25.0). */
  mainFilesAgentSpaceIds?: number[] | null;
  /** `AgentInspectLabels`, an object set; read through `wireElementsOf`. */
  agentSpaceLabels?: AdminWireSet<AgentConnectionDriveLabel> | null;
  /** `AgentInspectLabels`, an object set; read through `wireElementsOf`. */
  accountLabels?: AdminWireSet<AgentConnectionDriveLabel> | null;
  driveItems?: AgentConnectionDriveItemsPage | null;
  /** Per active rule root what it covers now. */
  driveRootRuleResolutions?: AdminWireSet<AgentConnectionDriveRootRuleResolution> | null;
  /** The rule kinds a root of this connection may be added as; absent or empty = single folders and shared drives only. */
  supportedRootKinds?: string[] | null;
  /**
   * The spaces the connection may be shared with (or is shared with) while its root is the whole My Drive (`MY_DRIVE`):
   * those the application allows it for. Empty by default: the whole My Drive stays with a connection its owner alone sees.
   */
  myDriveRootShareableAgentSpaceIds?: number[] | null;
  /** The filters the item search of this connection applies (`AgentConnectionDriveSearchFilterName`); a filter not listed is refused. */
  supportedSearchFilters?: string[] | null;
  /** The connection's own FILES level (`OFF` without one): a place level is never above it. */
  connectionFilesLevel?: string | null;
  /** False until the database has the column of the place levels: every place is as its connection, a change answers 409. */
  placeFilesLevelsAvailable?: boolean | null;
  note?: string | null;
}

/** `GET /connections/{connectionId}/driveRoots?includeRevoked`. */
export interface AgentConnectionDriveRootsArg extends AgentConnectionIdArg {
  /** False: without the ended roots and the releases taken back. Default true. */
  includeRevoked?: boolean;
}

/** `GET /connections/{connectionId}/driveItems/search?query&pageToken`: folders and shared drives by name. */
export interface AgentConnectionDriveItemsSearchArg extends AgentConnectionIdArg {
  /** 2 to 200 characters. */
  query: string;
  /** The `nextPageToken` of the previous page of the same query. */
  pageToken?: string | null;
  /** Changed on or after this day (`Y-m-d`); sent only where `supportedSearchFilters` lists it, like every filter. */
  modifiedFrom?: string | null;
  /** Changed on or before this day (`Y-m-d`, the whole day). */
  modifiedTo?: string | null;
  /** Created on or after this day (`Y-m-d`). */
  createdFrom?: string | null;
  /** Created on or before this day (`Y-m-d`, the whole day). */
  createdTo?: string | null;
  /** Of one of these kinds (`AgentConnectionDriveSearchType`). */
  types?: readonly string[] | null;
  minSizeBytes?: number | null;
  maxSizeBytes?: number | null;
  /** Below this folder or shared drive, at any depth. */
  inFolderId?: string | null;
}

/** `GET /driveRoots/{driveRootId}/releases?includeRevoked`. */
export interface AgentConnectionDriveRootReleasesArg {
  driveRootId: number;
  includeRevoked?: boolean;
}

/** `POST /driveRoots/{driveRootId}/releases`. */
export interface AgentConnectionDriveRootReleaseArg {
  driveRootId: number;
  /** One of `releasableAgentSpaceIds`. */
  agentSpaceId: number;
  /**
   * The FILES level the space gets for its released roots while the whole connection is not shared with it
   * (`READ`, `DRAFT`, `WRITE_WITH_APPROVAL`, …). The connection's own FILES level is stored "as the connection" (the
   * share follows it); a lower level is a fixed cap; a higher one is refused (400). Left out keeps the stored level, "as
   * the connection" for the space's first root.
   */
  filesLevel?: string | null;
}

/** `POST /driveRootReleases/{driveRootReleaseId}/revoke`. */
export interface AgentConnectionDriveRootReleaseRevokeArg {
  driveRootReleaseId: number;
}

/**
 * What the top of a drive lists for the picker (`section` of `driveItems`): the account's own drive, the shared drives
 * it is a member of (one item per drive), or the folders others shared with it.
 */
export type AgentConnectionDriveItemsSection = "MY_DRIVE" | "SHARED_DRIVES" | "SHARED_WITH_ME";

/** `GET /connections/{connectionId}/driveItems?section&folderId&pageToken`. */
export interface AgentConnectionDriveItemsArg extends AgentConnectionIdArg {
  /** The top to list while no folder is named; left out = the server's default, the account's own drive. */
  section?: AgentConnectionDriveItemsSection | null;
  /** The folder or shared drive whose children are listed; with it the section is not sent (the server ignores it). */
  folderId?: string | null;
  pageToken?: string | null;
}

/** `POST /connections/{connectionId}/driveRoots`: one item (`itemId`), or a rule (`rootKind`, no item). */
export interface AgentConnectionDriveRootAddArg extends AgentConnectionIdArg {
  /** The folder or shared drive; left out for a rule. */
  itemId?: string;
  /** Left out = one item (`FOLDER`); a rule only where `supportedRootKinds` lists it. */
  rootKind?: AgentConnectionDriveRootRuleKind;
  /** `PERSON_ROOT` (default), `PICKER`, or `OWN_IDENTITY` (the system right). */
  releaseWay?: "PERSON_ROOT" | "PICKER" | "OWN_IDENTITY";
}

/** `POST /connections/{connectionId}/driveRoots/remove` and `/assign`: one item, or (remove only) the rule root of a kind. */
export interface AgentConnectionDriveRootItemArg extends AgentConnectionIdArg {
  itemId?: string;
  /** Remove only: the active rule root of this kind instead of an item. */
  rootKind?: AgentConnectionDriveRootRuleKind;
}

/** The roles a release to the agent may grant (`AgentConnectionDriveReleasesService::RELEASE_ROLES`). */
export type AgentConnectionDriveReleaseRole = "reader" | "commenter" | "writer" | "fileOrganizer";

/** `POST /connections/{connectionId}/releaseToAgent`: `connectionId` is the releasing person's own connection. */
export interface AgentConnectionReleaseToAgentArg extends AgentConnectionIdArg {
  itemId: string;
  /** The agent's own drive identity (a system connection). */
  agentConnectionId: number;
  role?: AgentConnectionDriveReleaseRole;
}

/** `POST /driveRoots/{driveRootId}/revoke`, `/restrict` and `/followConnection`. */
export interface AgentConnectionDriveRootRevokeArg {
  driveRootId: number;
}

/** `POST /driveRoots/{driveRootId}/filesLevel`: the level of one place; null = as the connection. */
export interface AgentConnectionDriveRootFilesLevelArg {
  driveRootId: number;
  filesLevel: AgentConnectionDrivePlaceFilesLevel | null;
}

/**
 * What the agent does in a released channel (`AgentConnectionAddress::BEHAVIOUR_*`): reads only when asked,
 * watches after a mention until the cooldown ends, or always reads along. Rows of older versions store
 * `ANSWER_MENTIONS` / `MAY_POST` ({@link AgentConnectionAddressLegacyBehaviour}); they act as `WATCH`.
 */
export type AgentConnectionAddressBehaviour = "READ_WHEN_ASKED" | "WATCH" | "ALWAYS";

/** The behaviours stored before the Slack colleague mode; the server reads them as `WATCH`. */
export type AgentConnectionAddressLegacyBehaviour = "ANSWER_MENTIONS" | "MAY_POST";

/** What the agent posts to a channel on its own (`AgentConnectionAddress::USE_*`); independent of the behaviour. */
export type AgentConnectionAddressPostingUse = "NONE" | "REPORTS" | "APPROVALS" | "ESCALATIONS";

/** Whose messages the agent answers in a channel: the team only, or people of another organisation too. */
export type AgentConnectionAddressAudience = "INTERNAL" | "EXTERNAL";

/** Per Slack connection of the list (`AgentConnectionChannelsOverview`, since 0.32.0). */
export interface AgentConnectionChannelsOverview {
  agentConnectionId?: number;
  /** The released channels. */
  releasedChannelCount?: number;
  /** The released channels the agent posts to on its own (a posting use other than `NONE`). */
  postingChannels?: AdminWireSet<AgentConnectionAddress> | null;
}

/** One channel of the bot's Slack workspace (`AgentConnectionSlackChannel`). Its name is Slack's: plain text. */
export interface AgentConnectionSlackChannel {
  channelId: string;
  /** Without `#`. */
  name: string;
  isPrivate?: boolean;
  /** Shared with another organisation (Slack Connect). */
  isExternallyShared?: boolean;
  /** Archived in Slack (known from an event): no longer pickable; a released one stays, marked. */
  isArchived?: boolean;
  memberCount?: number | null;
  /** The bot is a member; `null` when not known (the read was not possible). Only a member channel can be released. */
  botIsMember?: boolean | null;
  /** When the bot was invited into the channel (a Slack event); `null` when not known. Offsetless UTC. */
  botJoinedAt?: string | null;
  /** The connection's address (the release) of the channel; `null` = not released. */
  addressId?: number | null;
  /** When the agent last received or posted something there (released channels). Offsetless UTC. */
  lastActiveAt?: string | null;
}

/** One person of the bot's Slack workspace (`AgentConnectionSlackUser`). Name and e-mail are Slack's: plain text. */
export interface AgentConnectionSlackUser {
  userId: string;
  name: string;
  email?: string | null;
  isGuest?: boolean;
  /** The account link; `null` = not linked. */
  accountLinkId?: number | null;
  accountId?: number | null;
  /** `EMAIL_MATCH` (the same e-mail) or `ADMIN` (linked by hand). */
  verificationMethod?: string | null;
  /** When the linked account last wrote to the bot. Offsetless UTC. */
  lastWithBotAt?: string | null;
}

/** How a workspace read went (`AgentConnectionSlackWorkspaceRead::STATUS_*`). */
export type AgentConnectionSlackWorkspaceStatus = "READ" | "MISSING_SCOPE" | "RATE_LIMITED" | "UNAVAILABLE";

/** How a workspace read went: read, or degraded to the stored rows (scopes missing, Slack asked to wait, unavailable). */
export interface AgentConnectionSlackWorkspaceRead {
  status: AgentConnectionSlackWorkspaceStatus | (string & {});
  /** MISSING_SCOPE: the scopes the Slack app needs (`channels:read`, `groups:read`, `users:read`). */
  missingScopes?: string[];
  /** RATE_LIMITED: seconds until Slack is asked again. */
  retryAfterSeconds?: number | null;
  /** The rows are those of an earlier read. */
  isStale?: boolean;
  /** When the shown read was taken. Offsetless UTC. */
  readAt?: string | null;
  note?: string | null;
}

/** `GET /connections/{connectionId}/slack/channels?refresh`. */
export interface AgentConnectionSlackChannelsResponse {
  channels?: AdminWireSet<AgentConnectionSlackChannel> | null;
  workspaceRead: AgentConnectionSlackWorkspaceRead;
  /** The bot's name in the workspace (the handle of `/invite @…`); `null` when it could not be read. */
  botName?: string | null;
}

/** `GET /connections/{connectionId}/slack/users?refresh`. */
export interface AgentConnectionSlackUsersResponse {
  users?: AdminWireSet<AgentConnectionSlackUser> | null;
  workspaceRead: AgentConnectionSlackWorkspaceRead;
}

/** One choice of the host (`AgentConnectionAddressChoice`): an account right, a purpose, an account to link to. */
export interface AgentConnectionAddressChoice {
  value: string;
  label: string;
  description?: string | null;
}

/** `GET /connections/{connectionId}/addressChoices`: the host's choices; empty sets when it offers none. */
export interface AgentConnectionAddressChoicesResponse {
  rightChoices?: AdminWireSet<AgentConnectionAddressChoice> | null;
  purposeChoices?: AdminWireSet<AgentConnectionAddressChoice> | null;
  accountChoices?: AdminWireSet<AgentConnectionAddressChoice> | null;
}

/** The workspace reads of a Slack connection; `refresh` asks Slack again instead of a read of the last minutes. */
export interface AgentConnectionSlackWorkspaceArg extends AgentConnectionIdArg {
  refresh?: boolean;
}

/** `POST /connections/{connectionId}/addresses/remove`: takes the release of a channel back. */
export interface AgentConnectionAddressRemoveArg extends AgentConnectionIdArg {
  externalAddress: string;
}

/** `POST /connections/{connectionId}/accountLinks/remove`: unlinks a chat user. */
export interface AgentConnectionAccountLinkRemoveArg extends AgentConnectionIdArg {
  externalUserId: string;
}

/** A chat conversation's kind (`AgentConnectionThread::SCOPE_*`): the channel's own, a thread, a direct message. */
export type AgentConnectionChatScope = "CHANNEL" | "THREAD" | "DIRECT";

/** A chat conversation's state: runs, ended after the cooldown (or the thread went quiet), lasting (an ALWAYS channel). */
export type AgentConnectionChatState = "RUNNING" | "ENDED" | "LASTING";

/** How the agent handled one chat message (`AgentConnectionThreadMessage::MARKER_*`). */
export type AgentConnectionChatMarker = "MENTION" | "ADDRESSED_SURE" | "ADDRESSED_UNSURE" | "READ_SILENT" | "FILE_TAKEN" | "CORRECTION" | "AGENT_POST" | "STEP_CARD" | "STEP_APPROVED" | "STEP_CANCELLED";

/** What decided it (`AgentConnectionThreadMessage::DECIDED_BY_*`). */
export type AgentConnectionChatDecidedBy = "MENTION" | "CLASSIFIER" | "FALLBACK" | "SETTINGS" | "STAND_DOWN" | "BUTTON" | "TEXT";

/** One chat conversation of a connection (`AgentConnectionChatConversationSummary`). Times offsetless UTC. */
export interface AgentConnectionChatConversationSummary {
  /** The conversation row: the id of the detail route. */
  agentConnectionThreadId: number;
  /** The agent conversation behind it. */
  aiConversationId: number;
  channelId: string;
  /** `#name` of a named channel. */
  channelLabel?: string | null;
  externalThreadId?: string | null;
  scope: AgentConnectionChatScope | (string & {});
  state: AgentConnectionChatState | (string & {});
  /** The person the conversation belongs to (every turn runs with this account's rights). */
  accountId?: number | null;
  /** The person's name as the chat shows it (newest message); plain text. */
  authorName?: string | null;
  /** The opening message's text, capped; plain text; absent for another person's direct message. */
  title?: string | null;
  /** The space; only for those who may manage the connection. */
  agentSpaceId?: number | null;
  /** The model of the newest answer (`OPENAI.GPT6_LUNA`). */
  aiModelName?: string | null;
  openedAt?: string | null;
  lastInboundAt?: string | null;
  lastAgentActivityAt?: string | null;
  endedAt?: string | null;
  /** The messages read: the rounds people started plus those read along (older rows count more). */
  messagesRead?: number;
  /** The rounds people started in the conversation. */
  roundCount?: number;
  /** The messages read along without an answer. */
  readAlongCount?: number;
  answersPosted?: number;
  filesTaken?: number;
  corrections?: number;
  costInUSD?: number;
}

/** The head numbers over the listed conversations; "today" from midnight (`AgentConnectionChatConversationMetrics`). */
export interface AgentConnectionChatConversationMetrics {
  running?: number;
  today?: number;
  answersToday?: number;
  silentlyReadToday?: number;
  correctionsToday?: number;
  costTodayInUSD?: number;
}

/** A file posted with a chat message (`AgentConnectionChatFile`); the name is the poster's: plain text. */
export interface AgentConnectionChatFile {
  fileId?: string;
  name?: string;
  declaredContentType?: string | null;
  declaredSizeBytes?: number | null;
  /** Where the conversation stored it (`drive/<id>`); `null` = read from the chat on demand. */
  driveReference?: string | null;
}

/** One chat message a conversation read (`AgentConnectionThreadMessage`); text and names are untrusted plain text. */
export interface AgentConnectionChatMessage {
  id?: number | string | null;
  agentConnectionThreadId?: number | null;
  aiConversationId?: number | null;
  externalMessageId?: string | null;
  authorExternalUserId?: string | null;
  authorName?: string | null;
  authorAccountId?: number | null;
  marker?: AgentConnectionChatMarker | (string & {}) | null;
  decidedBy?: AgentConnectionChatDecidedBy | (string & {}) | null;
  /** The classifier's probability that the message is meant for the agent. */
  addressedProbability?: number | null;
  triggersTurn?: boolean | null;
  /** The index of the conversation row the message became (a turn's owner row or the silent signal). */
  conversationMessageIndex?: number | null;
  /** Hidden for another person's direct message. */
  text?: string | null;
  files?: AdminWireSet<AgentConnectionChatFile> | null;
  /** The chat's link to the message. */
  permalink?: string | null;
  postedAt?: string | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** One turn of a chat conversation (`AgentConnectionChatTurnTrace`). */
export interface AgentConnectionChatTurnTrace {
  /** The index of the turn's owner row: the `conversationMessageIndex` of the messages that started it. */
  ownerMessageIndex: number;
  /** The marker of the message that started it, `APPLICATION` for a turn started in the application. */
  trigger?: AgentConnectionChatMarker | "APPLICATION" | (string & {});
  decidedBy?: AgentConnectionChatDecidedBy | (string & {}) | "";
  addressedProbability?: number | null;
  /** The account whose rights the turn ran with. */
  rightsAccountId?: number | null;
  /** The models the turn's steps ran on, in order. */
  aiModelNames?: string[];
  /** The tools the turn called, in order. */
  toolNames?: string[];
  startedAt?: string | null;
  durationSeconds?: number | null;
  costInUSD?: number;
  /** The chat's link to the message that started it. */
  permalink?: string | null;
  /** The round of the agent conversation it is (the number the analysis shows); null when none matches. */
  turnNumber?: number | null;
  /** How many chat messages the turn took. */
  messageCount?: number;
}

/** `GET /connections/{connectionId}/chatConversations` and `…/chatChannels/{channelId}/conversations`. */
export interface AgentConnectionChatConversationsResponse {
  conversations?: AdminWireSet<AgentConnectionChatConversationSummary> | null;
  metrics?: AgentConnectionChatConversationMetrics | null;
  /** Set while the backend's database lacks the chat conversations' schema (its DDL has not run): the list is empty then. */
  schemaMissingNote?: string | null;
  /** The address of the Slack workspace the channel links open in (`https://<workspace>.slack.com/`); null when not known. */
  workspaceUrl?: string | null;
}

/** `GET /connections/{connectionId}/chatConversations/{conversationId}`. */
export interface AgentConnectionChatConversationResponse {
  conversation: AgentConnectionChatConversationSummary;
  /** Oldest first, each with its marker. */
  messages?: AdminWireSet<AgentConnectionChatMessage> | null;
  turns?: AdminWireSet<AgentConnectionChatTurnTrace> | null;
  /**
   * How messages render through the agent chat's renderer (`AgentConnectionChatMessageRendering`); absent from a
   * server before 0.41 and empty where the text is hidden. A message without one keeps its plain text.
   */
  renderings?: AdminWireSet<AgentConnectionChatMessageRendering> | null;
  /** The agent conversation behind the chat conversation (its steps, its change signal); absent from a server before 0.41. */
  aiConversationId?: number | null;
  /** Whether a turn of the conversation runs right now; absent from a server before 0.41. */
  isRunning?: boolean | null;
  /** The conversation in Slack (the thread, else the channel) in its workspace; null for a reader who is no member of the channel. */
  link?: string | null;
  /** Slack has the conversation, the reader is no member of the channel. */
  isLinkHidden?: boolean | null;
  /** Until when the agent reads the place without being mentioned; null when that does not end it. */
  watchedUntil?: string | null;
  /** The other people's conversations of the same thread. */
  peerConversations?: AdminWireSet<AgentConnectionChatConversationSummary> | null;
}

/** How one chat message renders in the admin's transcript, through the agent chat's renderer. */
export interface AgentConnectionChatMessageRendering {
  /** The chat message (`AgentConnectionChatMessage.id`). */
  threadMessageId: number;
  /** `USER`: a person's message (bubble, files as tiles); `ASSISTANT`: the agent's (markdown, widgets read-only). */
  role: "USER" | "ASSISTANT";
  /** The text with its widget blocks, never the envelope the model reads. */
  text: string;
  aiConversationMessageId?: number | null;
  conversationMessageIndex?: number | null;
  /** The stored step of an approval card. */
  stepConfirmationId?: number | null;
  /** The stored step a chat answer (`STEP_APPROVED` / `STEP_CANCELLED`) answered: its card names the answer. */
  answersStepConfirmationId?: number | null;
}

/** One stored step of a chat conversation (`GET …/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}`). */
export interface AgentConnectionChatStepConfirmationArg extends AgentConnectionChatConversationArg {
  stepConfirmationId: number;
}

/** The step lines of a chat conversation's running turn, read-only (`GET …/chatConversations/{conversationId}/activity`). */
export interface AgentConnectionChatActivityArg extends AgentConnectionChatConversationArg {
  /** The message that started the turn the lines follow; absent: the newest turn. */
  turnMessageId?: number | null;
}

/** The filters of `GET /connections/{connectionId}/chatConversations`; each sent only with a value. */
export interface AgentConnectionChatConversationsArg extends AgentConnectionIdArg {
  channelId?: string | null;
  scope?: AgentConnectionChatScope | null;
  state?: AgentConnectionChatState | null;
  accountId?: number | null;
  aiModelName?: string | null;
  /** From this time (ISO 8601). */
  from?: string | null;
  /** Until this time (ISO 8601). */
  to?: string | null;
  /** Default 100 on the server. */
  limit?: number | null;
}

/** `GET /connections/{connectionId}/chatChannels/{channelId}/conversations`. */
export interface AgentConnectionChatChannelConversationsArg extends AgentConnectionIdArg {
  channelId: string;
  limit?: number | null;
}

/** `GET /connections/{connectionId}/chatConversations/{conversationId}`. */
export interface AgentConnectionChatConversationArg extends AgentConnectionIdArg {
  /** `agentConnectionThreadId` of the list. */
  conversationId: number;
}

/** What opens in place of the tabs of a Slack connection: the conversations of one channel, or one conversation (`agentConnectionThreadId`). */
export type AgentConnectionSlackChatView = { kind: "channel"; channelId: string } | { kind: "conversation"; conversationId: number; turnNumber?: number | null };

// ---- Permissions management (since the permissions release, `AdminAgentConnectionPermissionsTrait`) ----------------------------------

/** What an account is for, chosen by a person (`AgentConnection::PURPOSE_*`); `null` = not chosen yet. */
export type AgentConnectionPurpose = "PERSONAL" | "AGENT" | "TEAM";

/** Who approves a step another person asked for (`AgentConnection::APPROVER_*`). */
export type AgentConnectionApproverRule = "OWNER" | "ASKER";

/** What a place may get of one capability: a level, `OFF` (not released) or `FOLLOWS_CONNECTION` (a space follows the connection). */
export type AgentConnectionPlaceLevel = AgentConnectionLevel | "FOLLOWS_CONNECTION";

/** A place of a profile: `owner` (the owner's own conversations) or `space-<id>` (an agent space; its chat channels inherit). */
export type AgentConnectionPlaceKey = "owner" | `space-${number}`;

/** The limit that caps one cell (`AgentConnectionPermissionCell::LIMIT_*`). */
export type AgentConnectionCellLimitKind =
  | "SAME"
  | "RELEASE"
  | "NOT_RELEASED"
  | "APPLICATION_CEILING"
  | "OWNER_ONLY"
  | "PROVIDER_CONSENT"
  | "RESTING"
  | "OWN_FOLDER_RELEASE"
  | "PERSONAL_IN_SPACE"
  | "NOT_APPLICABLE"
  | "STAYS_WITH_OWNER";

/** How a place reaches a connection (`AgentConnectionPermissionPlace::MODE_*`). */
export type AgentConnectionPlaceMode = "ALWAYS" | "FOLLOWS" | "LIMITED" | "NOT_RELEASED" | "NOT_APPLICABLE";

/** One place of a profile (`AgentConnectionPermissionPlace`). */
export interface AgentConnectionPermissionPlace {
  placeKey?: string;
  /** `OWNER_ONLY` or `AGENT_SPACE`. */
  kind?: string;
  agentSpaceId?: number | null;
  label?: string;
  /** Who works there, in the application's words. */
  description?: string | null;
  mode?: AgentConnectionPlaceMode | (string & {});
  mayChange?: boolean;
  /** The space holds only drive roots of the connection (a folder release), not the connection itself. */
  hasOnlyFolderReleases?: boolean;
}

/** What one capability allows in one place (`AgentConnectionPermissionCell`). */
export interface AgentConnectionPermissionCell {
  placeKey?: string;
  agentSpaceId?: number | null;
  /** The level that holds here; `null` = the place does not apply. */
  effectiveLevel?: string | null;
  limitKind?: AgentConnectionCellLimitKind | (string & {});
  /** The release stores no cap: it follows the connection up and down. */
  isFollowing?: boolean;
  /** The release's own ceiling (`null` = none, or "follows"). */
  releaseCeiling?: string | null;
  /** The highest level a person may give this place. */
  highestSelectableLevel?: string;
  /** The operations the owner may still ask for here on request (`DRAFT`, `SEND`, `CREATE`); empty = none. */
  ownerRequestOperations?: AdminWireSet<string> | null;
  isMain?: boolean;
  mayChange?: boolean;
  /** What the agent may read here ("narrow the reading"); `null` = the place gets nothing or the capability has no boundary. */
  readBoundary?: AgentConnectionReadBoundary | null;
}

/** The boundary kind that narrows the reading of a capability (`AgentConnectionScopeBoundary::KIND_*`). */
export type AgentConnectionReadBoundaryKind = "LABEL" | "CALENDAR" | "CONTACT_LABEL" | "FOLDER" | "CHANNEL";

/** One value of a read boundary with its name (`AgentConnectionReadBoundaryValue`). */
export interface AgentConnectionReadBoundaryValue {
  /** The provider's id (what the boundary stores). */
  value?: string;
  /** The name a person reads; the id when none is known. */
  label?: string;
}

/** What the agent may read of one capability in one place (`AgentConnectionReadBoundary`, since the permissions release). */
export interface AgentConnectionReadBoundary {
  capability?: string;
  kind?: AgentConnectionReadBoundaryKind | (string & {});
  /** Empty = all. */
  values?: AdminWireSet<AgentConnectionReadBoundaryValue> | null;
  isAll?: boolean;
  /** A space: the connection's own boundary of the same kind holds there too. */
  isNarrowedByConnection?: boolean;
  mayChange?: boolean;
  /** The connection's own folders are its drive roots: changed with the drives. */
  isManagedByDriveRoots?: boolean;
}

/** What can be picked to narrow the reading (`AgentConnectionReadBoundaryChoices`). */
export interface AgentConnectionReadBoundaryChoices {
  capability?: string;
  kind?: AgentConnectionReadBoundaryKind | (string & {});
  choices?: AdminWireSet<AgentConnectionReadBoundaryValue> | null;
  /** The provider lists the values (else only free entry). */
  isListAvailable?: boolean;
  allowsFreeEntry?: boolean;
}

/** `GET /connections/{id}/readBoundary/choices?capability=`. */
export interface AgentConnectionReadBoundaryChoicesArg extends AgentConnectionIdArg {
  capability: string;
}

export interface AgentConnectionReadBoundaryChoicesResponse {
  choices?: AgentConnectionReadBoundaryChoices | null;
}

/** `POST /connections/{id}/readBoundary`: the values of one place; empty = all. */
export interface AgentConnectionReadBoundaryArg extends AgentConnectionIdArg {
  placeKey: string;
  capability: string;
  values: readonly string[];
}

/** The name of one level of one capability (`AgentConnectionLevelName`). */
export interface AgentConnectionLevelName {
  capability?: string;
  level?: string;
  label?: string;
}

/** The starting profile of one purpose (`AgentConnectionPurposePreset`). */
export interface AgentConnectionPurposePreset {
  purpose?: AgentConnectionPurpose | (string & {});
  /** The level per capability (`capability`, `level`). */
  levels?: AdminWireSet<AgentConnectionLevelRequest> | null;
  /** `NONE`, `SHAREABLE_SPACES`, `OWNING_SPACE`. */
  places?: string;
  releaseFollowsConnection?: boolean;
  approverRule?: AgentConnectionApproverRule | (string & {});
  /** `NEVER`, `ALWAYS`, `IF_NO_AGENT_MAIN`. */
  becomesMain?: string;
  ownerRequestAllowed?: boolean;
}

/** `GET /connections/presets`. */
export interface AgentConnectionPresetsResponse {
  presets?: AdminWireSet<AgentConnectionPurposePreset> | null;
  levelNames?: AdminWireSet<AgentConnectionLevelName> | null;
}

/** One connection in the table "which connection does the agent take" (`AgentConnectionChoiceEntry`). */
export interface AgentConnectionChoiceEntry {
  agentConnectionId?: number;
  label?: string;
  provider?: string | null;
  externalAddress?: string | null;
  purpose?: string | null;
  effectiveLevel?: string;
  limitKind?: string;
  isMain?: boolean;
  /** Not released there, but its owner may ask for one creating or sending step. */
  isOwnerRequestOnly?: boolean;
  ownerLabel?: string | null;
  mayChange?: boolean;
}

/** One capability of the choice table (`AgentConnectionChoiceRow`). */
export interface AgentConnectionChoiceRow {
  capability?: string;
  mainConnection?: AgentConnectionChoiceEntry | null;
  allowedConnections?: AdminWireSet<AgentConnectionChoiceEntry> | null;
  notAllowedConnections?: AdminWireSet<AgentConnectionChoiceEntry> | null;
}

/** "Which connection does the agent take?" in one space (`AgentConnectionChoiceTable`). */
export interface AgentConnectionChoiceTable {
  /** Null for the owner's own conversations (`ownPlace`). */
  agentSpaceId?: number | null;
  /** `owner` or `space-<id>`. */
  placeKey?: string | null;
  agentSpaceLabel?: string;
  agentSpaceDescription?: string | null;
  rows?: AdminWireSet<AgentConnectionChoiceRow> | null;
}

/** `GET /connections/choice?agentSpaceId=`. */
export interface AgentConnectionChoiceArg {
  /** True: the table of the viewer's own conversations (C4b). */
  ownPlace?: boolean;
  /** Absent = the first space the connections reach. */
  agentSpaceId?: number | null;
}

export interface AgentConnectionChoiceResponse {
  choice?: AgentConnectionChoiceTable | null;
  /** The spaces a table can be shown for (`kind` AGENT_SPACE). */
  agentSpaces?: AdminWireSet<AgentConnectionPermissionName> | null;
}

/** One capability of a profile, or a drive root with a release of its own as a sub-row (`AgentConnectionPermissionRow`). */
export interface AgentConnectionPermissionRow {
  capability?: string;
  /** The steps a picker offers for this capability, lowest first, one per distinct meaning (since the connections redesign). */
  steps?: string[] | null;
  /** The level set on the connection. */
  connectionLevel?: string;
  /** The connection's level after the application's ceiling and the provider's consent. */
  ownLevel?: string;
  ownLimitKind?: AgentConnectionCellLimitKind | (string & {});
  /** The provider scopes the set level still misses. */
  missingScopes?: AdminWireSet<string> | null;
  /** The levels the viewer may set (the application's ceiling). */
  allowedLevels?: AdminWireSet<string> | null;
  /** A sub-row: the drive root (folder) with a release of its own. */
  driveRootId?: number | null;
  driveRootLabel?: string | null;
  /** One per place, in the order of the profile's places. */
  cells?: AdminWireSet<AgentConnectionPermissionCell> | null;
}

/** One line where a profile differs from its preset (`AgentConnectionPermissionDeviation`). */
export interface AgentConnectionPermissionDeviation {
  /** `LEVEL`, `PLACE`, `APPROVER`, `OWNER_REQUEST`. */
  field?: string;
  capability?: string | null;
  agentSpaceId?: number | null;
  presetValue?: string | null;
  currentValue?: string | null;
}

/** The permission profile of one connection (`AgentConnectionPermissionProfile`). */
export interface AgentConnectionPermissionProfile {
  agentConnectionId: number;
  label?: string;
  provider?: string | null;
  externalAddress?: string | null;
  status?: AgentConnectionStatus | (string & {});
  ownership?: string;
  /** `null` = not chosen yet: the connection stays unused. */
  purpose?: AgentConnectionPurpose | (string & {}) | null;
  /** A person confirmed the purpose ("not sorted yet" when false). */
  isPurposeConfirmed?: boolean;
  isViewerOwner?: boolean;
  mayChange?: boolean;
  ownerAccountId?: number | null;
  ownerLabel?: string | null;
  places?: AdminWireSet<AgentConnectionPermissionPlace> | null;
  rows?: AdminWireSet<AgentConnectionPermissionRow> | null;
  approverRule?: AgentConnectionApproverRule | (string & {});
  isApproverRuleDefault?: boolean;
  presetPurpose?: string | null;
  deviations?: AdminWireSet<AgentConnectionPermissionDeviation> | null;
  /** The path "on your explicit request" exists (a personal connection). */
  isOwnerRequestAvailable?: boolean;
  isOwnerRequestAllowed?: boolean;
  lastErrorKind?: string | null;
  cappedCapabilities?: AdminWireSet<string> | null;
  consentMissingCapabilities?: AdminWireSet<string> | null;
}

/** One purpose to confirm (`POST /connections/purposes/confirm`): stores the answer only, no level changes. */
export interface AgentConnectionPurposeConfirmation {
  connectionId: number;
  purpose: AgentConnectionPurpose;
}

export interface AgentConnectionPurposesConfirmArg {
  confirmations: AgentConnectionPurposeConfirmation[];
}

/** `GET /connections/{connectionId}/actions`: "the agent's steps", newest first. */
export interface AgentConnectionActionsArg extends AgentConnectionIdArg {
  limit?: number;
  offset?: number;
}

export interface AgentConnectionActionsResponse {
  actions?: AdminWireSet<AgentConnectionAction> | AgentConnectionAction[] | null;
  totalCount?: number;
}

/** One line of a purpose change, a preset reset or one cell (`AgentConnectionPermissionChangeLine`). */
export interface AgentConnectionPermissionChangeLine {
  /** The key a request names to take the line. */
  lineKey?: string;
  /** `LEVEL`, `PLACE`, `APPROVER`, `MAIN`, `OWNER_REQUEST`, `PERSONAL_CAP_LIFTED` (shown, never ticked: the cap of a personal account in a space ends with the purpose). */
  field?: string;
  capability?: string | null;
  agentSpaceId?: number | null;
  placeLabel?: string | null;
  fromValue?: string | null;
  toValue?: string | null;
  /** Widens what the agent may do: offered, never applied silently. */
  isRaise?: boolean;
  isOptional?: boolean;
}

/** What a change does before the click (`AgentConnectionPermissionChangePreview`). */
export interface AgentConnectionPermissionChangePreview {
  agentConnectionId?: number;
  fromPurpose?: string | null;
  toPurpose?: string | null;
  lines?: AdminWireSet<AgentConnectionPermissionChangeLine> | null;
  /** The open approvals of the connection that lapse. */
  lapsingApprovals?: AdminWireSet<AgentConnectionApprovalRequest> | null;
  /** The titles of the schedules that stop and report the reason. */
  stoppingSchedules?: AdminWireSet<string> | null;
  /** The capabilities whose main connection in a space this one stops being. */
  lostMainCapabilities?: AdminWireSet<string> | null;
  /** A release to a space may be kept (a narrower purpose). */
  canKeepReleases?: boolean;
}

/** One of the three limits of a level in one place (`AgentConnectionPermissionLimit`). */
export interface AgentConnectionPermissionLimit {
  /** `CONNECTION_LEVEL`, `RELEASE`, `APPLICATION_CEILING`. */
  kind?: string;
  level?: string;
  isEnough?: boolean;
  reasonKind?: string | null;
  detail?: string | null;
}

/** One way out of a refusal (`AgentConnectionPermissionWayOut`). */
export interface AgentConnectionPermissionWayOut {
  /** `USE_AGENT_CONNECTION`, `RELEASE`, `OWNER_REQUEST`, `CONTINUE_PERSONAL`, `ASK_OWNER`, `PROVIDER_CONSENT`, `VIEW_CEILINGS`, `RAISE_LEVEL`. */
  kind?: string;
  agentConnectionId?: number | null;
  connectionLabel?: string | null;
  connectionAddress?: string | null;
  level?: string | null;
}

/** One entry of the permission history (`AgentConnectionPermissionChange`). */
export interface AgentConnectionPermissionChange {
  id?: number | string | null;
  agentConnectionId?: number | null;
  /** `PURPOSE`, `PRESET`, `LEVEL`, `RELEASE`, `FOLDER_RELEASE`, `MAIN_CONNECTION`, `APPROVER`, `OWNER_REQUEST_SWITCH`, `APPLICATION_CEILING`, `ACCESS`, `REFUSED`, `ON_REQUEST`. */
  kind?: string;
  capability?: string | null;
  agentSpaceId?: number | null;
  placeLabel?: string | null;
  fromValue?: string | null;
  toValue?: string | null;
  neededValue?: string | null;
  limitKind?: string | null;
  trigger?: string;
  changedByAccountId?: number | null;
  actingAccountId?: number | null;
  operation?: string | null;
  note?: string | null;
  hasEffect?: boolean;
  aiConversationId?: number | null;
  toolName?: string | null;
  revertsChangeId?: number | null;
  revertedAt?: string | null;
  created?: string | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** "Why may the agent not do this here?" as data (`AgentConnectionPermissionExplanation`). */
export interface AgentConnectionPermissionExplanation {
  agentConnectionId?: number;
  connectionLabel?: string;
  capability?: string;
  placeKey?: string;
  agentSpaceId?: number | null;
  placeLabel?: string | null;
  /** The level the step needed (`null` = no step named). */
  neededLevel?: string | null;
  effectiveLevel?: string;
  /** The three limits in the gate's order. */
  limits?: AdminWireSet<AgentConnectionPermissionLimit> | null;
  /** The limit that stops; `null` = nothing stops. */
  stoppingLimitKind?: string | null;
  changeableByAccountId?: number | null;
  changeableByLabel?: string | null;
  isChangeableByNobody?: boolean;
  isViewerAbleToChange?: boolean;
  waysOut?: AdminWireSet<AgentConnectionPermissionWayOut> | null;
  /** The last change of the connection's level that made no difference here. */
  changeWithoutEffect?: AgentConnectionPermissionChange | null;
}

/** A connection whose set level is above the application's ceiling (`AgentConnectionCappedLevel`). */
export interface AgentConnectionCappedLevel {
  agentConnectionId?: number;
  label?: string;
  provider?: string | null;
  capability?: string;
  storedLevel?: string;
  effectiveLevel?: string;
}

/** The application's highest level of one capability (`AgentConnectionApplicationCeiling`). */
export interface AgentConnectionApplicationCeiling {
  capability?: string;
  allProvidersLevel?: string;
  /** Per enabled provider: `capability` = the provider's key, `level` = its ceiling. */
  providerLevels?: AdminWireSet<AgentConnectionLevelRequest> | null;
  cappedConnections?: AdminWireSet<AgentConnectionCappedLevel> | null;
}

/** The name of something a history entry names (`AgentConnectionPermissionName`). */
export interface AgentConnectionPermissionName {
  /** `ACCOUNT`, `CONNECTION`, `AGENT_SPACE`. */
  kind?: string;
  referenceId?: number;
  label?: string;
}

/** `GET /connections/permissions?connectionIds=`. */
export interface AgentConnectionPermissionsArg {
  /** Only these profiles (the comparison); absent = every connection the account sees. */
  connectionIds?: readonly number[] | null;
}

export interface AgentConnectionPermissionsResponse {
  profiles?: AdminWireSet<AgentConnectionPermissionProfile> | null;
  mayManageSystemConnections?: boolean;
  cappedCapabilities?: AdminWireSet<string> | null;
  /** The name of every level per capability (since the permissions release). */
  levelNames?: AdminWireSet<AgentConnectionLevelName> | null;
}

/** `GET /connections/{id}/profile` and the answer of every profile write. */
export interface AgentConnectionPermissionProfileResponse {
  profile?: AgentConnectionPermissionProfile | null;
}

/** `GET /connections/{id}/purpose/preview?purpose=`. */
export interface AgentConnectionPurposePreviewArg extends AgentConnectionIdArg {
  purpose: AgentConnectionPurpose;
}

/** `POST /connections/{id}/purpose`: the same purpose again resets the profile to its preset. */
export interface AgentConnectionPurposeArg extends AgentConnectionIdArg {
  purpose: AgentConnectionPurpose;
  /** The keys of the preview's raising lines the person ticked (a lowering always applies). */
  acceptedLineKeys: readonly string[];
  /** A narrower purpose keeps its releases (every step there then needs the owner's yes). */
  keepReleases?: boolean;
}

/** The answer of a purpose preview or write: the preview, and after a write the profile. */
export interface AgentConnectionPermissionChangePreviewResponse {
  preview?: AgentConnectionPermissionChangePreview | null;
  profile?: AgentConnectionPermissionProfile | null;
}

/** `GET /connections/{id}/placeLevel/preview` and `POST /connections/{id}/placeLevel`. */
export interface AgentConnectionPlaceLevelArg extends AgentConnectionIdArg {
  placeKey: string;
  capability: string;
  level: AgentConnectionPlaceLevel;
}

/** `POST /connections/{id}/approver`. */
export interface AgentConnectionApproverArg extends AgentConnectionIdArg {
  approverRule: AgentConnectionApproverRule;
}

/** `POST /connections/{id}/ownerRequest`. */
export interface AgentConnectionOwnerRequestArg extends AgentConnectionIdArg {
  isAllowed: boolean;
}

/** `GET /connections/{id}/explain?capability=&placeKey=&neededLevel=`. */
export interface AgentConnectionExplainArg extends AgentConnectionIdArg {
  capability: string;
  placeKey: string;
  /** The level a step needed (a refusal); absent = explain the cell. */
  neededLevel?: string | null;
}

export interface AgentConnectionExplanationResponse {
  explanation?: AgentConnectionPermissionExplanation | null;
}

/** `GET /connections/permissionChanges`: every filter sent only with a value. */
export interface AgentConnectionPermissionChangesArg {
  /** Only this connection; absent = every connection the account sees, and the application's ceilings. */
  connectionId?: number | null;
  kinds?: readonly string[] | null;
  capability?: string | null;
  agentSpaceId?: number | null;
  /** True: without the refusals. */
  withoutRefusals?: boolean;
  /** From this day on (`YYYY-MM-DD`, inclusive) or a time with offset. */
  since?: string | null;
  /** Up to this day (`YYYY-MM-DD`, the day included) or a time with offset (exclusive). */
  until?: string | null;
  /** Only entries this person changed or the agent acted for. */
  accountId?: number | null;
  /** Default 100 on the server (at most its maximum). */
  limit?: number | null;
  offset?: number | null;
}

export interface AgentConnectionPermissionChangesResponse {
  changes?: AdminWireSet<AgentConnectionPermissionChange> | null;
  names?: AdminWireSet<AgentConnectionPermissionName> | null;
}

/** `POST /connections/permissionChanges/{permissionChangeId}/revert`. */
export interface AgentConnectionPermissionChangeRevertArg {
  permissionChangeId: number;
}

/** `GET /connections/ceilings`. */
export interface AgentConnectionCeilingsResponse {
  ceilings?: AdminWireSet<AgentConnectionApplicationCeiling> | null;
}
