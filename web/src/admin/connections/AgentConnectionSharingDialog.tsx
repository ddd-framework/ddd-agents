import { FormDialog, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { useEffect, useState } from "react";
import { AgentConnectionShareCapabilitiesField } from "./AgentConnectionShareCapabilitiesField";
import { agentConnectionVisibilityOf } from "./agent-connection-format";
import { useAgentConnectionsContext, useAgentConnectionVisibilityOptions } from "./agent-connections-context";
import type { AgentConnectionCapability, AgentConnectionSummary, AgentConnectionVisibility } from "./agent-connections-types";

interface AgentConnectionSharingDialogProps {
  /** The connection whose sharing is open, `null` = closed. */
  connection: AgentConnectionSummary | null;
  onClose: () => void;
}

/**
 * "Sharing": who may let the agent use the connection: only its owner, or everyone working in the shared space (a
 * release to that space, read only at first). Sends the visibility alone (`POST connections/{id}/settings`).
 */
export const AgentConnectionSharingDialog = ({ connection, onClose }: AgentConnectionSharingDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const visibilityOptions = useAgentConnectionVisibilityOptions();
  const initial = agentConnectionVisibilityOf(connection);
  const [visibility, setVisibility] = useState<AgentConnectionVisibility>(initial);
  const [sharedCapabilities, setSharedCapabilities] = useState<AgentConnectionCapability[]>([]);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [saveSettings, saveState] = api.useUpdateAgentConnectionSettingsMutation();

  useEffect(() => {
    if (connection === null) return;
    setVisibility(initial);
    setSharedCapabilities([]);
    setSubmitError(null);
  }, [connection, initial]);

  const isSharing = visibility === "AGENT_SPACE";
  const isSubmittable = visibility !== initial && (!isSharing || sharedCapabilities.length > 0);

  const handleSubmit = async () => {
    if (connection === null || !writesAllowed || !isSubmittable) return;
    setSubmitError(null);
    try {
      await saveSettings({
        connectionId: connection.connectionId,
        visibility,
        targetAgentSpaceId: isSharing ? sharedAgentSpaceId : null,
        sharedCapabilities: isSharing ? sharedCapabilities : null,
      }).unwrap();
      notify.success(visibility === "AGENT_SPACE" ? texts.sharedToast : t("Only you see it now"));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("The connection could not be saved"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={connection !== null}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      title={t("Sharing", { context: "agent-connection" })}
      description={connection?.name ?? undefined}
      submitLabel={t("Save")}
      pendingLabel={t("Saving…")}
      isPending={saveState.isLoading}
      isDirty={visibility !== initial}
      submitDisabled={!writesAllowed || !isSubmittable}
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-3">
        <FormErrors error={submitError} />
        <SegmentedControl
          aria-label={t("Visible to", { context: "agent-connection" })}
          value={visibility}
          onValueChange={setVisibility}
          options={visibilityOptions.map((option) => {
            if (option.value === "OWNER_ONLY" && connection?.ownership === "AGENT_OWNED") return { ...option, disabled: true };
            if (option.value === "AGENT_SPACE" && sharedAgentSpaceId === null) return { ...option, disabled: true };
            return option;
          })}
          height={36}
          fullWidth
        />
        <p className="text-sm text-muted-foreground">{texts.sharedVisibilityHelp}</p>
        {connection !== null && isSharing && visibility !== initial && (
          <AgentConnectionShareCapabilitiesField connection={connection} selectedCapabilities={sharedCapabilities} onSelectedCapabilitiesChange={setSharedCapabilities} />
        )}
      </div>
    </FormDialog>
  );
};
