import { createContext, type ReactNode, useContext } from "react";
import type { AgentConnectionPermissionsLocation } from "./agent-connection-permissions-values";

/** How the permission views move between each other and reach the panel's actions (reconnect, the provider's consent, sharing). */
export interface AgentConnectionPermissionsNavigation {
  /** The open view, `null` = the list. */
  location: AgentConnectionPermissionsLocation | null;
  navigate: (location: AgentConnectionPermissionsLocation | null) => void;
  /** Reconnects a connection (the panel's reconnect at the provider); absent = not offered here. */
  reconnect?: (connectionId: number) => void;
  /** Asks the provider for the consent a level needs (the levels drawer with that level suggested); absent = not offered. */
  requestConsent?: (connectionId: number, capability: string, level: string) => void;
  /** Releases a connection to one more space (the panel's sharing dialog, "Add space" in the profile); absent = not offered. */
  addSpace?: (connectionId: number) => void;
}

const PermissionsNavigationContext = createContext<AgentConnectionPermissionsNavigation | null>(null);

export const PermissionsNavigationProvider = ({ navigation, children }: { navigation: AgentConnectionPermissionsNavigation; children: ReactNode }) => (
  <PermissionsNavigationContext.Provider value={navigation}>{children}</PermissionsNavigationContext.Provider>
);

/** The navigation of the permission views; outside the panel a view navigates nowhere. */
export const usePermissionsNavigation = (): AgentConnectionPermissionsNavigation => useContext(PermissionsNavigationContext) ?? { location: null, navigate: () => undefined };
