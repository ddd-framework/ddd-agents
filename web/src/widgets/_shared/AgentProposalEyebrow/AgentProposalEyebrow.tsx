import { Text } from "../../../provider/components";
import { findAgentDisplayName, showsProposalEyebrow } from "../../../provider/environment";

/** The colour of the line: the host's role `--agents-proposal-eyebrow-color`, unset the muted text colour. */
export const AGENT_PROPOSAL_EYEBROW_COLOR = "var(--agents-proposal-eyebrow-color, var(--agents-fg-light))";

export interface AgentProposalEyebrowProps {
  testId?: string;
}

/**
 * The line above a widget in which the agent proposes a step: "<agent> suggests" with the app's name of the agent
 * (`AgentsEnvironment.agentDisplayName`), "Suggested by the agent" without one. Coloured by the role
 * `--agents-proposal-eyebrow-color`, shared by every widget that proposes; hidden when the app sets
 * `AgentsEnvironment.showsProposalEyebrow` to false.
 */
export const AgentProposalEyebrow = (props: AgentProposalEyebrowProps) => {
  const { testId } = props;
  if (!showsProposalEyebrow()) return null;
  const agentName = findAgentDisplayName();
  if (agentName === null) {
    return (
      <Text role="caption" weight="medium" color={AGENT_PROPOSAL_EYEBROW_COLOR} testId={testId}>
        Suggested by the agent
      </Text>
    );
  }
  return (
    <Text role="caption" weight="medium" color={AGENT_PROPOSAL_EYEBROW_COLOR} replacements={{ agentName }} testId={testId}>
      {"%agentName% suggests"}
    </Text>
  );
};
