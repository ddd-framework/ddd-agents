import type { UrlStateAdapter } from "@mgamadeus/ddd-admin-ui/logic";
import type { PageLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import type { ReactNode } from "react";
import type { AgentEvalsApi } from "../evals/agent-evals-api";
import type { AgentEvalFollowUpReference } from "../evals/agent-evals-types";
import { AGENT_EVAL_RUN_URL_KEYS, AgentEvalRunScreen } from "../evals/AgentEvalRunScreen";
import type { AgentQualityApi } from "./agent-quality-api";

/** The URL keys of the screen: the verdict filter and the page of the cases (1-based). */
export const AGENT_QUALITY_EVAL_RUN_URL_KEYS = AGENT_EVAL_RUN_URL_KEYS;

export interface AgentQualityEvalRunScreenProps {
  /** `createAgentQualityApi(…)` of the host. */
  api: Pick<AgentQualityApi, "useQualityEvalRunQuery">;
  /** The id of the recorded run (the host's route parameter). */
  evalRunId: number;
  /** Where the verdict filter and the page live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** Before the title: the host's link back to the quality screen. */
  backLink?: ReactNode;
  headerActions?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The link of the conversation a case drove; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** Cases per page (default 50, at most 500). */
  pageSize?: number;
  /** The host's display name of a model by its catalog name ("GPT-6 Luna"); null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** Since 3.19.0: `createAgentEvalsApi(…)` of the host, for the live state and the stop (`AgentEvalRunScreen`). */
  evalsApi?: Pick<AgentEvalsApi, "useEvalRunProgressQuery" | "useStopEvalRunMutation" | "useEvalSuitesQuery"> & Partial<Pick<AgentEvalsApi, "useEvalFollowUpSelectionQuery">>;
  /** Since 3.19.0: the agent's display name in the cost lines. */
  agentName?: string;
  /** Since 3.19.0: the host's start screen with a follow-up ("Prepare rest run", "Prepare repeat"). */
  buildEvalRunStartHref?: (followUp: AgentEvalFollowUpReference) => string | null;
  /** Since 3.19.0: the host's name of an account (who started or stopped the run). */
  describeAccount?: (accountId: number) => string | null;
}

/**
 * One recorded evaluation run: what ran and how its cases ended, and its cases with a verdict filter and pages. Since
 * 3.19.0 the props of before on `AgentEvalRunScreen` (`api` is its `qualityApi`): the run's state and outcome, its cost
 * against the cap, and with `evalsApi` the live progress and the stop.
 */
export const AgentQualityEvalRunScreen = ({ api, ...props }: AgentQualityEvalRunScreenProps) => <AgentEvalRunScreen qualityApi={api} {...props} />;
