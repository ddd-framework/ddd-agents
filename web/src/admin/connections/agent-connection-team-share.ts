import { AGENT_CONNECTION_LEVELS, agentConnectionLevelRank } from "./agent-connection-values";
import type { AgentConnectionDriveRootRelease, AgentConnectionLevel } from "./agent-connections-types";

/*
 * The team share of released drive roots, as pure rules without texts, icons or packages: the "as the connection"
 * choice and the FILES levels below the connection's. `./connections/pure`, `./admin/connections-api` and `./admin`
 * export them.
 */

/** The FILES levels a team share of released roots may be fixed at, read only first; "as the connection" is the absence of one. */
export const AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS: readonly AgentConnectionLevel[] = ["READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL"];

/** The choice of the release dialog that stands for "as the connection" (the request leaves `filesLevel` out). */
export const AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION = "AS_CONNECTION";

/**
 * The choices of a team share's FILES level under the connection's FILES level: every fixed level below it, then "as
 * the connection" (a level equal to the connection's is stored as the connection, one above is refused). At `OFF` only
 * "as the connection" (the share then works once the connection has FILES). Without the connection's level (an older
 * server) every fixed level is offered and the server decides.
 */
export const agentConnectionDriveTeamShareFilesLevelChoicesUnder = (connectionFilesLevel: string | null | undefined): string[] => {
  if (connectionFilesLevel == null) return [...AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS, AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION];
  const connectionLevel = AGENT_CONNECTION_LEVELS.find((level) => level === connectionFilesLevel) ?? "OFF";
  const fixedLevels = AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS.filter((level) => agentConnectionLevelRank(level) < agentConnectionLevelRank(connectionLevel));
  return [...fixedLevels, AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION];
};

/**
 * Whether the share of a released root follows the connection: an active release in a space where a release of the
 * connection stands (`effectiveTeamFilesLevel` sent and not `OFF`) whose `teamFilesLevel` is null. False from an older
 * server that sends neither.
 */
export const isAgentConnectionDriveTeamShareAsConnection = (release: Pick<AgentConnectionDriveRootRelease, "teamFilesLevel" | "effectiveTeamFilesLevel" | "revokedAt">): boolean =>
  (release.revokedAt ?? null) === null && (release.teamFilesLevel ?? null) === null && release.effectiveTeamFilesLevel != null && release.effectiveTeamFilesLevel !== "OFF";
