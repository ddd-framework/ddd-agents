import type { ReactElement, ReactNode } from "react";

/**
 * The host's tooltip around a trigger of a chat-window part (`AgentModelPicker`, `TraceViewModeMenu`): it gets the
 * trigger and its label and returns the trigger wrapped in the host's tooltip. With it the trigger carries no native
 * `title`; its accessible name stays `aria-label`.
 */
export type AgentChatPartTooltipRenderer = (trigger: ReactElement, label: string) => ReactNode;
