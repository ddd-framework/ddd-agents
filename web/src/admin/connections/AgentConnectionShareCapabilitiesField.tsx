import { FormFieldFrame } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Checkbox } from "@mgamadeus/ddd-admin-ui/primitives";
import { useMemo } from "react";
import { AGENT_CONNECTION_CAPABILITY_CONTEXT, AGENT_CONNECTION_CAPABILITY_LABEL, parseAgentConnectionLevels } from "./agent-connection-format";
import { useAgentConnectionsContext } from "./agent-connections-context";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentConnectionCapability, AgentConnectionSummary } from "./agent-connections-types";

/** The capabilities of a connection that a share can release (its own level is above OFF), in the connection's order. */
export const agentConnectionShareableCapabilitiesOf = (connection: AgentConnectionSummary | null): AgentConnectionCapability[] =>
  parseAgentConnectionLevels(connection?.levels)
    .filter((entry) => entry.level !== "OFF")
    .map((entry) => entry.capability);

export interface AgentConnectionShareCapabilitiesFieldProps {
  connection: AgentConnectionSummary;
  /** The capabilities the share releases; nothing is selected until the person picks. */
  selectedCapabilities: readonly AgentConnectionCapability[];
  onSelectedCapabilitiesChange: (selectedCapabilities: AgentConnectionCapability[]) => void;
}

/**
 * "What the space gets" of a share of the whole connection: one checkbox per capability the connection has, none
 * ticked by default, each released at most for reading (`sharedCapabilities` of `POST connections/{id}/settings`).
 * With Files ticked it lists what goes along: every drive root that follows the connection; roots released to single
 * spaces keep their own releases.
 */
export const AgentConnectionShareCapabilitiesField = ({ connection, selectedCapabilities, onSelectedCapabilitiesChange }: AgentConnectionShareCapabilitiesFieldProps) => {
  const { t } = useTranslate();
  const { api } = useAgentConnectionsContext();
  const shareableCapabilities = agentConnectionShareableCapabilitiesOf(connection);
  const isFilesSelected = selectedCapabilities.includes("FILES");
  const rootsQuery = api.useAgentConnectionDriveRootsQuery({ connectionId: connection.connectionId, includeRevoked: false }, { skip: !isFilesSelected });
  const followingRootNames = useMemo(
    () =>
      wireElementsOf(rootsQuery.currentData?.driveRoots)
        .filter((root) => root.status === "ACTIVE" && root.restrictedToAgentSpaces !== true)
        .map((root) => root.itemName || root.itemId || ""),
    [rootsQuery.currentData],
  );

  const toggle = (capability: AgentConnectionCapability, isChecked: boolean) => {
    const others = selectedCapabilities.filter((selected) => selected !== capability);
    onSelectedCapabilitiesChange(isChecked ? [...others, capability] : others);
  };

  return (
    <FormFieldFrame
      label={t("What the space gets", { context: "agent-connection" })}
      description={t("Each ticked area for reading only; you raise a level afterwards. Nothing is shared that you do not tick.")}
    >
      {() => (
        <div className="space-y-2" data-testid="agent-connection-share-capabilities">
          {shareableCapabilities.map((capability) => {
            const checkboxId = `agent-connection-share-${connection.connectionId}-${capability}`;
            return (
              <label key={capability} htmlFor={checkboxId} className="flex items-center gap-2 text-sm">
                <Checkbox id={checkboxId} checked={selectedCapabilities.includes(capability)} onCheckedChange={(checked) => toggle(capability, checked === true)} />
                {t(AGENT_CONNECTION_CAPABILITY_LABEL[capability], { context: AGENT_CONNECTION_CAPABILITY_CONTEXT })}
              </label>
            );
          })}
          {isFilesSelected && rootsQuery.currentData !== undefined && (
            <p className="text-xs text-muted-foreground" data-testid="agent-connection-share-following-roots">
              {followingRootNames.length > 0
                ? t("Folders that go along: %names%. Folders released to single spaces keep their own releases.", { replacements: { names: followingRootNames.join(", ") } })
                : t("No folder follows the connection: only folders released to single spaces are used, each in its spaces.")}
            </p>
          )}
        </div>
      )}
    </FormFieldFrame>
  );
};
