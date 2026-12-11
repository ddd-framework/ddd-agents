import { createContext, type ReactNode, useContext } from "react";
import type { AgentConnectionDetailResponse, AgentConnectionPermissionProfile, AgentConnectionSummary } from "../agent-connections-types";
import type { AgentConnectionAccountTab, AgentConnectionsHrefs } from "./agent-connection-account-values";

/** What the parts of one account page share: the account, its detail and profile, the host's links. */
export interface AgentConnectionAccountContextValue {
  connection: AgentConnectionSummary;
  detail: AgentConnectionDetailResponse | undefined;
  profile: AgentConnectionPermissionProfile | null;
  /** The viewer may change the account (its owner, or the system right for the agent's own). */
  mayChange: boolean;
  hrefs: AgentConnectionsHrefs;
  /** Opens another tab of the page (the host writes the address). */
  openTab: (tab: AgentConnectionAccountTab, query?: Readonly<Record<string, string>> | null) => void;
  /** The tabs the account has: a link to a missing one is not offered. */
  tabs: readonly AgentConnectionAccountTab[];
  /** The list has a tab "Standard-Accounts" (there is a choice). */
  hasStandardTab: boolean;
}

const AgentConnectionAccountContext = createContext<AgentConnectionAccountContextValue | null>(null);

export const AgentConnectionAccountProvider = ({ value, children }: { value: AgentConnectionAccountContextValue; children: ReactNode }) => (
  <AgentConnectionAccountContext.Provider value={value}>{children}</AgentConnectionAccountContext.Provider>
);

export const useAgentConnectionAccount = (): AgentConnectionAccountContextValue => {
  const value = useContext(AgentConnectionAccountContext);
  if (value === null) throw new Error("The parts of an account page render inside AgentConnectionAccountScreen.");
  return value;
};
