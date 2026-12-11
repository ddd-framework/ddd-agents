import { type TranslateFn, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { createContext, type ReactNode, useContext, useMemo } from "react";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { AGENT_CONNECTION_LEVEL_HELP, AGENT_CONNECTION_LEVEL_HELP_CONTEXT, AGENT_CONNECTION_OWNER_ONLY_LABEL, AGENT_CONNECTION_VISIBILITY_CONTEXT, type AgentConnectionsViewer } from "./agent-connection-format";
import type { AgentConnectionsOAuthAdapter } from "./agent-connection-oauth";
import type { AgentConnectionLevel, AgentConnectionVisibility } from "./agent-connections-types";
import { type AgentConnectionLogos, mergeAgentConnectionLogos } from "./connection-logos";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";

/**
 * The texts of the connection screens a host words itself, already translated: the agent's name in the sentences, and
 * what "shared" means here (who works in the space a connection is shared with). Every entry has a generic default.
 */
export interface AgentConnectionsTexts {
  /** The agent's name in sentences ("%agentName% reads, searches and lists."). Default "The agent". */
  agentName?: string;
  /** The name of the visibility `AGENT_SPACE` (badge, choice). Default "For the shared space". */
  sharedVisibilityLabel?: string;
  /** What sharing means, under the visibility choice. */
  sharedVisibilityHelp?: string;
  /** Under the visibility choice of a connect dialog when the account has no space to share with. */
  noShareTargetHelp?: string;
  /** The toast after a connection was shared. */
  sharedToast?: string;
  /** The description of the dialog that connects the agent's Slack bot. */
  slackBotDescription?: string;
  /** The placeholder of the Slack connection's name. */
  slackNamePlaceholder?: string;
  /** The placeholder of the mail address of an IMAP/SMTP mailbox. */
  imapAddressPlaceholder?: string;
  /** The name of the shared space a channel's conversations may work in (the channel form, the conversation head). Default "The shared space". */
  sharedAgentSpaceName?: string;
}

/**
 * The host's bindings of the chat conversation screens of a Slack connection: where an agent conversation opens, and a
 * model's name in words. Both optional: without the first the conversation offers no link to its run, without the
 * second the stored model name reads without its provider prefix.
 */
export interface AgentConnectionsChatBindings {
  /** The host's route of one agent conversation (its inspect screen); `null` = no link. */
  buildConversationHref?: (aiConversationId: number) => string | null;
  /** A model's name in words (`OPENAI.GPT6_LUNA` → "GPT-6 Luna"); `null` = the package's fallback. */
  describeModelName?: (modelName: string) => string | null;
  /**
   * The read-only client of one chat conversation's transcript (`createAgentConnectionChatReadClient`, with the host's
   * change signal): the messages render through the agent chat's renderer and the approval cards read their stored
   * step through it; with its `subscribeToConversationChanges` the conversation follows live. Absent: the messages
   * still render, a card that reads shows that it cannot be read here, the screen reads at an interval.
   */
  buildTranscriptClient?: (args: {
    connectionId: number;
    conversationId: number;
    aiConversationId: number;
    /** Words how a step was answered in the chat, for the card's outcome line: pass it to `createAgentConnectionChatReadClient`. */
    describeAnswerVia?: (answeredVia: string | null) => string | null;
  }) => AgentsConversationClient;
  /** The attributes of the element around the transcript: the selector of the host's mapping of the `--agents-*` colours. */
  transcriptFrameAttributes?: Readonly<Record<`data-${string}`, string>>;
  /**
   * One round of the agent conversation as its analysis shows it ("Follow it": summary, readable steps with their
   * runs, the round's workspace), narrow: the host renders `AgentConversationRoundTrace` with its inspection API.
   * Absent: the view shows the facts of the selected message's turn.
   */
  renderRoundTrace?: (args: { aiConversationId: number; turnNumber: number }) => ReactNode;
}

/** What every part of the connections panel reads: the api, the viewer, the rights, the host's texts, marks and adapters. */
export interface AgentConnectionsContextValue {
  api: AgentConnectionsApi;
  writesAllowed: boolean;
  viewer: AgentConnectionsViewer;
  /** The space a connection is shared with ("shared"), `null` when the account has none. */
  sharedAgentSpaceId: number | null;
  texts: Required<AgentConnectionsTexts>;
  logos: Required<AgentConnectionLogos>;
  oauth: AgentConnectionsOAuthAdapter | null;
  /** The surface a connect started here is stored with (`PendingAgentConnect.surface`). */
  surface: string;
  /** The host's bindings of the chat conversation screens; empty when it gives none. */
  chat: AgentConnectionsChatBindings;
}

const AgentConnectionsContext = createContext<AgentConnectionsContextValue | null>(null);

/** The resolved texts: the host's, else the package's generic ones. */
export const resolveAgentConnectionsTexts = (texts: AgentConnectionsTexts | undefined, t: TranslateFn): Required<AgentConnectionsTexts> => {
  const agentName = texts?.agentName ?? t("The agent", { context: "agent-connection-agent-name" });
  const sharedVisibilityLabel = texts?.sharedVisibilityLabel ?? t("For the shared space", { context: "agent-connection-visibility" });
  return {
    agentName,
    sharedVisibilityLabel,
    sharedVisibilityHelp:
      texts?.sharedVisibilityHelp ??
      t("“%label%”: %agentName% also uses the account in the conversations of everyone working in the shared space, read only at first.", {
        replacements: { label: sharedVisibilityLabel, agentName },
      }),
    noShareTargetHelp: texts?.noShareTargetHelp ?? t("There is no shared space to share with yet."),
    sharedToast: texts?.sharedToast ?? t("Shared with the space"),
    slackBotDescription: texts?.slackBotDescription ?? t("A connection of %agentName% itself, for the shared space. The bot token is set on the server.", { replacements: { agentName } }),
    slackNamePlaceholder: texts?.slackNamePlaceholder ?? "Slack",
    imapAddressPlaceholder: texts?.imapAddressPlaceholder ?? "info@example.com",
    sharedAgentSpaceName: texts?.sharedAgentSpaceName ?? t("The shared space", { context: "agent-connection-space" }),
  };
};

export interface AgentConnectionsProviderProps extends Omit<AgentConnectionsContextValue, "texts" | "logos" | "chat"> {
  texts?: AgentConnectionsTexts;
  logos?: AgentConnectionLogos;
  chat?: AgentConnectionsChatBindings;
  children: ReactNode;
}

const NO_CHAT_BINDINGS: AgentConnectionsChatBindings = {};

/** Hands the panel's api, rights, texts, marks and adapters to its parts. */
export const AgentConnectionsProvider = ({ api, writesAllowed, viewer, sharedAgentSpaceId, texts, logos, oauth, surface, chat = NO_CHAT_BINDINGS, children }: AgentConnectionsProviderProps) => {
  const { t } = useTranslate();
  const { accountId, mayManageSystemConnections } = viewer;
  const value = useMemo<AgentConnectionsContextValue>(
    () => ({
      api,
      writesAllowed,
      viewer: { accountId, mayManageSystemConnections },
      sharedAgentSpaceId,
      texts: resolveAgentConnectionsTexts(texts, t),
      logos: mergeAgentConnectionLogos(logos),
      oauth,
      surface,
      chat,
    }),
    [api, writesAllowed, accountId, mayManageSystemConnections, sharedAgentSpaceId, texts, logos, oauth, surface, chat, t],
  );
  return <AgentConnectionsContext.Provider value={value}>{children}</AgentConnectionsContext.Provider>;
};

export const useAgentConnectionsContext = (): AgentConnectionsContextValue => {
  const value = useContext(AgentConnectionsContext);
  if (value === null) throw new Error("The parts of the connections panel render inside an AgentConnectionsProvider (AgentConnectionsScreen, AgentConnectionAccountScreen and AgentSlackScreen mount one).");
  return value;
};

/** The visibility choices of the connect, levels and sharing dialogs: "Just for me" and the host's name of "shared". */
export const useAgentConnectionVisibilityOptions = (): readonly { value: AgentConnectionVisibility; label: string; translate: false }[] => {
  const { t } = useTranslate();
  const { texts } = useAgentConnectionsContext();
  return useMemo(
    () => [
      { value: "OWNER_ONLY", label: t(AGENT_CONNECTION_OWNER_ONLY_LABEL, { context: AGENT_CONNECTION_VISIBILITY_CONTEXT }), translate: false },
      { value: "AGENT_SPACE", label: texts.sharedVisibilityLabel, translate: false },
    ],
    [t, texts.sharedVisibilityLabel],
  );
};

/** The explanation of a level with the agent's name in it. */
export const useAgentConnectionLevelHelp = (): ((level: AgentConnectionLevel) => string) => {
  const { t } = useTranslate();
  const { texts } = useAgentConnectionsContext();
  return (level) => t(AGENT_CONNECTION_LEVEL_HELP[level], { context: AGENT_CONNECTION_LEVEL_HELP_CONTEXT, replacements: { agentName: texts.agentName } });
};
