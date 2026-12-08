import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import {
  AGENT_CONNECTION_DRIVE_CONTEXT,
  AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT,
  AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL,
  agentConnectionDrivePlaceFilesLevelChoiceOf,
  agentConnectionDrivePlaceFilesLevelsUnder,
  agentConnectionDriveRootIdOf,
  isAgentConnectionDrivePlaceFilesLevel,
} from "./agent-connection-drives";
import { AGENT_CONNECTION_LEVEL_CONTEXT, AGENT_CONNECTION_LEVEL_LABEL } from "./agent-connection-format";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionDriveRoot, AgentConnectionLevel } from "./agent-connections-types";

export interface AgentConnectionDrivePlaceLevelProps {
  root: AgentConnectionDriveRoot;
  /** The connection's own FILES level (`connectionFilesLevel` of the drives answer); a place is never above it. */
  connectionFilesLevel: string | null | undefined;
  /** True: the control changes the level (`canSetAgentConnectionDrivePlaceFilesLevel`); false: the level is shown only. */
  canChange: boolean;
}

/**
 * "Files here" of one place of a connected drive: read only, write with consent, write without consent or as the
 * connection, and the level the agent works with in it (the lower of the place's and the connection's). Whoever
 * manages the connection changes it; a level above the connection is not offered (the server refuses it).
 */
export const AgentConnectionDrivePlaceLevel = ({ root, connectionFilesLevel, canChange }: AgentConnectionDrivePlaceLevelProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const useSetFilesLevel = api.useSetAgentConnectionDriveRootFilesLevelMutation;
  const driveRootId = agentConnectionDriveRootIdOf(root);
  const name = root.itemName || root.itemId || "";
  const choice = agentConnectionDrivePlaceFilesLevelChoiceOf(root);
  const offeredLevels = agentConnectionDrivePlaceFilesLevelsUnder(connectionFilesLevel);
  const levelLabelOf = (value: string): string =>
    t(AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL[isAgentConnectionDrivePlaceFilesLevel(value) ? value : AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT], { context: AGENT_CONNECTION_DRIVE_CONTEXT });
  const effectiveLevel = root.effectiveFilesLevel ?? null;
  const effectiveLabel = effectiveLevel !== null && effectiveLevel in AGENT_CONNECTION_LEVEL_LABEL ? t(AGENT_CONNECTION_LEVEL_LABEL[effectiveLevel as AgentConnectionLevel], { context: AGENT_CONNECTION_LEVEL_CONTEXT }) : null;

  return (
    <div className="mt-3 flex min-w-0 flex-wrap items-center gap-1.5 border-t pt-2 text-xs" data-testid="agent-connection-drive-place-level" data-files-level={choice}>
      <span className="font-medium text-muted-foreground">{t("Files here", { context: "agent-connection-drive" })}</span>
      {canChange && useSetFilesLevel !== undefined && driveRootId !== null ? (
        <PlaceLevelSelect
          useSetFilesLevel={useSetFilesLevel}
          driveRootId={driveRootId}
          name={name}
          choice={choice}
          offeredLevels={offeredLevels}
          disabled={!writesAllowed}
          levelLabelOf={levelLabelOf}
        />
      ) : (
        <span>{levelLabelOf(choice)}</span>
      )}
      {effectiveLabel !== null && (
        <span className="text-muted-foreground" data-testid="agent-connection-drive-place-effective-level">
          {" · "}
          {t("%agentName% works here at: %level%", { context: "agent-connection-drive", replacements: { agentName: texts.agentName, level: effectiveLabel } })}
        </span>
      )}
      <PlaceConsentLine root={root} agentName={texts.agentName} />
    </div>
  );
};

/**
 * Whether the agent asks before a write and before a delete in the place (`writesNeedConsent`, `deletesNeedConsent`
 * of the drives answer, computed by the agent's gate): tells apart a place left as a connection that writes by rule
 * (a delete still asks) from a place set to write without consent (a delete does not ask). Nothing where the agent
 * does not write, or where the server does not send the facts.
 */
const PlaceConsentLine = ({ root, agentName }: { root: AgentConnectionDriveRoot; agentName: string }) => {
  const { t } = useTranslate();
  const writesNeedConsent = root.writesNeedConsent ?? null;
  const deletesNeedConsent = root.deletesNeedConsent ?? null;
  if (writesNeedConsent === null) return null;
  let consentText: string;
  if (writesNeedConsent) {
    consentText =
      deletesNeedConsent === true
        ? t("%agentName% asks before every write and delete", { context: "agent-connection-drive", replacements: { agentName } })
        : t("%agentName% asks before every write", { context: "agent-connection-drive", replacements: { agentName } });
  } else if (deletesNeedConsent === true) {
    consentText = t("%agentName% writes without asking, asks before deleting", { context: "agent-connection-drive", replacements: { agentName } });
  } else if (deletesNeedConsent === false) {
    consentText = t("%agentName% writes and deletes without asking", { context: "agent-connection-drive", replacements: { agentName } });
  } else {
    consentText = t("%agentName% writes without asking", { context: "agent-connection-drive", replacements: { agentName } });
  }
  return (
    <span
      className="text-muted-foreground"
      data-testid="agent-connection-drive-place-consent"
      data-writes-need-consent={String(writesNeedConsent)}
      data-deletes-need-consent={String(deletesNeedConsent)}
    >
      {" · "}
      {consentText}
    </span>
  );
};

interface PlaceLevelSelectProps {
  useSetFilesLevel: NonNullable<ReturnType<typeof useAgentConnectionsContext>["api"]["useSetAgentConnectionDriveRootFilesLevelMutation"]>;
  driveRootId: number;
  name: string;
  choice: string;
  offeredLevels: readonly string[];
  disabled: boolean;
  levelLabelOf: (value: string) => string;
}

/** The select of the level; each change is stored at once and named in a notice. */
const PlaceLevelSelect = ({ useSetFilesLevel, driveRootId, name, choice, offeredLevels, disabled, levelLabelOf }: PlaceLevelSelectProps) => {
  const { t } = useTranslate();
  const [setFilesLevel, setState] = useSetFilesLevel();
  // a stored level above the connection (the connection was lowered later) stays visible as the current choice
  const values = [AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT, ...offeredLevels.filter((level) => level !== choice), ...(choice !== AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT ? [choice] : [])];
  const orderedValues = [AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT, "READ", "WRITE_WITH_APPROVAL", "SEND_BY_RULE"].filter((value) => values.includes(value));

  const handleChange = async (value: string) => {
    if (value === choice || disabled) return;
    try {
      await setFilesLevel({ driveRootId, filesLevel: isAgentConnectionDrivePlaceFilesLevel(value) ? value : null }).unwrap();
      notify.success(t("“%name%”: %level%", { replacements: { name, level: levelLabelOf(value) } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The level of the place could not be changed")));
    }
  };

  return (
    <Select value={choice} onValueChange={(value) => void handleChange(value)} disabled={disabled || setState.isLoading}>
      <SelectTrigger className="h-7 w-auto min-w-40 text-xs" aria-label={t("Files here", { context: "agent-connection-drive" })} data-testid="agent-connection-drive-place-level-select">
        <SelectValue />
      </SelectTrigger>
      <SelectContent>
        {orderedValues.map((value) => (
          <SelectItem key={value} value={value}>
            {levelLabelOf(value)}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
};
