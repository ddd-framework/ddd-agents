import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EntityListPage, PageToolbar } from "@mgamadeus/ddd-admin-ui/page";
import type { ReactNode } from "react";
import { AgentConnectionsPanel, type AgentConnectionsPanelProps } from "./AgentConnectionsPanel";

export interface AgentConnectionsScreenProps extends Omit<AgentConnectionsPanelProps, "renderFrame" | "className"> {
  /** Default "Connections". Already translated. */
  title?: ReactNode;
  /** Default: one sentence on what the connections are, with the agent's name. Already translated. */
  description?: ReactNode;
  /** Further page actions before "Add connection". */
  headerActions?: ReactNode;
}

/**
 * The page of the connections: the page header (title, description, "Add connection" as the one primary action) around
 * `AgentConnectionsPanel`, whose parts fill the list page (the result of a provider's return and the status filters
 * under the header, search and view toggle as the list's toolbar, the tiles or the table as its body). Every prop of
 * the panel applies. A host mounts it on the route the provider returns to and renders it inside `<Suspense>` when its
 * adapters read the URL. A permission view (profile, comparison, history, ceilings) replaces the list page; it brings its
 * own heading and the way back.
 */
export const AgentConnectionsScreen = ({ title, description, headerActions, ...panel }: AgentConnectionsScreenProps) => {
  const { t } = useTranslate();
  const agentName = panel.texts?.agentName ?? t("The agent", { context: "agent-connection-agent-name" });
  return (
    <AgentConnectionsPanel
      {...panel}
      renderFrame={({ addMenu, banner, filters, toolbar, body, overlays, permissionActions, view }) =>
        view === "permissions" ? (
          // a permission view brings its own heading and way back
          <div className="flex min-w-0 flex-col gap-4 p-4 md:p-6" data-slot="agent-connections-permissions">
            {banner}
            {body}
            {overlays}
          </div>
        ) : (
          <EntityListPage
            title={title ?? t("Connections")}
            description={description ?? t("Your accounts %agentName% works with for you. Per capability you decide whether it only reads, asks first or acts on its own.", { replacements: { agentName } })}
            headerActions={
              <PageToolbar primaryAction={addMenu("default")}>{headerActions}</PageToolbar>
            }
            belowHeader={
              <div className="grid gap-3">
                {banner}
                {/* the permission views (compare, main connections, history, presets, ceilings) in their own row: in
                    the header they squeezed the title at desktop width */}
                {permissionActions ? <div className="flex flex-wrap items-center gap-2" data-slot="agent-connections-permission-actions">{permissionActions}</div> : null}
                {filters}
              </div>
            }
            toolbar={toolbar}
          >
            {body}
            {overlays}
          </EntityListPage>
        )
      }
    />
  );
};
