import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { useCallback, useMemo } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import { usePermissionsApi } from "../permissions/use-permissions-api";

/**
 * The name of a team (agent space) by its id, on the client: the teams the viewer may choose (`GET connections/choice`,
 * the list Standard-Accounts reads too), else the host's name of the shared admin space. Never the server's English
 * description of a space. `null` when the id is not known here.
 */
export const useAgentConnectionTeamNameOf = (): ((agentSpaceId: number | null | undefined) => string | null) => {
  const { t } = useTranslate();
  const { sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const teamsQuery = permissionsApi.useChoiceQuery({});
  const names = useMemo(() => {
    const map = new Map<number, string>();
    for (const space of wireElementsOf(teamsQuery.data?.agentSpaces)) if (space.referenceId != null && space.label) map.set(space.referenceId, space.label);
    return map;
  }, [teamsQuery.data]);
  return useCallback(
    (agentSpaceId: number | null | undefined) => {
      if (agentSpaceId == null) return null;
      const name = names.get(agentSpaceId);
      if (name !== undefined) return name;
      if (agentSpaceId === sharedAgentSpaceId && texts.sharedAgentSpaceName) return texts.sharedAgentSpaceName;
      return t("Team #%id%", { context: "agent-connection-account", replacements: { id: agentSpaceId } });
    },
    [names, sharedAgentSpaceId, texts.sharedAgentSpaceName, t],
  );
};
