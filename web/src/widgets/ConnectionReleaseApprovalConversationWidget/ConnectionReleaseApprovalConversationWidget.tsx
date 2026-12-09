import { useMemo, useRef, useState } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Button, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { CONNECTION_CAPABILITY_NAME, CONNECTION_LEVEL_NAME, isConnectionLevel } from "../_shared/connections/connection-values";
import {
  buildReleaseApprovedSentence,
  buildReleaseDeclinedSentence,
  type ConnectionReleaseApprovalPayload,
  parseConnectionReleaseApprovalPayload,
} from "./connection-release-approval-payload";
import styles from "./ConnectionReleaseApprovalConversationWidget.module.scss";

const TEST_ID = "connection-release-approval-widget";

/**
 * `ConnectionReleaseApproval` (written by `proposeConnectionPermission` for the connection's owner, never by the model):
 * "Change the release" — before and after, the facts (who approves a step there, what comes with the level, how to
 * take it back) and the consent line, then "Release" and "No". A click posts the stored sentence as the owner's widget
 * click (`injectSignal`); the platform applies exactly that release through the settings before the next turn and the
 * agent repeats the refused step. The widget never changes a permission itself.
 */
export const ConnectionReleaseApprovalConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive } = props;
  const parsedPayload = useMemo(() => parseConnectionReleaseApprovalPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no connection, capability, space and level" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ConnectionReleaseApproval approval={parsedPayload} interactive={interactive !== false} />;
};

interface ConnectionReleaseApprovalProps {
  approval: ConnectionReleaseApprovalPayload;
  interactive: boolean;
}

const ConnectionReleaseApproval = (props: ConnectionReleaseApprovalProps) => {
  const { approval, interactive } = props;
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const { injectSignal } = useConversationWidgetContext();
  const [answer, setAnswer] = useState<"RELEASED" | "DECLINED" | null>(null);
  const [sendFailed, setSendFailed] = useState(false);
  const isSendingRef = useRef(false);
  const placeLabel = approval.placeLabel ?? texts.translate("this place");
  const capabilityName = texts.translate(CONNECTION_CAPABILITY_NAME[approval.capability] ?? approval.capability);
  const describeLevel = (level: string): string => {
    if (level === "FOLLOWS_CONNECTION") return texts.translate("As the connection");
    if (level === "OFF") return texts.translate("Not released");
    return isConnectionLevel(level) ? texts.translate(CONNECTION_LEVEL_NAME[level]) : level;
  };
  const approverText =
    approval.approverRule === "OWNER"
      ? texts.translate("%approver%, for every step", { approver: approval.approverLabel ?? texts.translate("you") })
      : texts.translate("the person who asks");

  const answerWith = async (choice: "RELEASED" | "DECLINED") => {
    if (isSendingRef.current || answer !== null) return;
    isSendingRef.current = true;
    setSendFailed(false);
    try {
      const accepted = await injectSignal(choice === "RELEASED" ? buildReleaseApprovedSentence(approval) : buildReleaseDeclinedSentence(approval));
      if (accepted === false) setSendFailed(true);
      else setAnswer(choice);
    } finally {
      isSendingRef.current = false;
    }
  };

  const showsActions = interactive && !isEmailRender && answer === null;
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <CapabilityMark provider={approval.provider} capability={approval.capability} testId={`${TEST_ID}-capability`} />
          <div className={styles.headText}>
            <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-kicker`}>
              Change the release
            </Text>
            <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
              {escapePlainTextForText(`${capabilityName} · ${approval.connectionName} → ${placeLabel}`)}
            </Text>
          </div>
          {answer !== null ? (
            <WidgetStatusChip tone={answer === "RELEASED" ? "success" : "neutral"}>{answer === "RELEASED" ? "Released" : "Declined"}</WidgetStatusChip>
          ) : null}
        </div>
        <div className={styles.change} data-testid={`${TEST_ID}-change`}>
          <div className={styles.side}>
            <Text role="caption" color="var(--agents-fg-light)">
              Before
            </Text>
            <Text role="help" translate={false} testId={`${TEST_ID}-before`}>
              {escapePlainTextForText(describeLevel(approval.levelBefore))}
            </Text>
          </div>
          <span className={styles.arrow} aria-hidden>
            →
          </span>
          <div className={styles.side}>
            <Text role="caption" color="var(--agents-fg-light)">
              After
            </Text>
            <Text role="help" weight="medium" translate={false} testId={`${TEST_ID}-after`}>
              {escapePlainTextForText(describeLevel(approval.levelAfter))}
            </Text>
          </div>
        </div>
        <dl className={styles.facts}>
          <dt>
            <Text role="caption" color="var(--agents-fg-light)">
              Who approves
            </Text>
          </dt>
          <dd>
            <Text role="help" translate={false} testId={`${TEST_ID}-approver`}>
              {escapePlainTextForText(approverText)}
            </Text>
          </dd>
          <dt>
            <Text role="caption" color="var(--agents-fg-light)">
              What comes with it
            </Text>
          </dt>
          <dd>
            <Text role="help" replacements={{ audience: approval.audienceLabel ?? placeLabel }} testId={`${TEST_ID}-audience`}>
              {"Everybody in %audience% can have me use this account at this level. Reading comes with it."}
            </Text>
          </dd>
          <dt>
            <Text role="caption" color="var(--agents-fg-light)">
              How to take it back
            </Text>
          </dt>
          <dd>
            <Text role="help">In the connection's permissions, any time; every change is in its history.</Text>
          </dd>
        </dl>
        {showsActions ? (
          <>
            <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-consent`}>
              With "Release" you allow this for everybody in this place until you take it back.
            </Text>
            <div className={styles.actions}>
              <Button size="small" variant="default" icon="close" onClick={() => void answerWith("DECLINED")} testId={`${TEST_ID}-decline`}>
                No
              </Button>
              <Button size="small" variant="primary" icon="lockOpen" onClick={() => void answerWith("RELEASED")} testId={`${TEST_ID}-release`}>
                Release
              </Button>
            </div>
          </>
        ) : null}
        {sendFailed ? (
          <Text role="help" color="var(--agents-fg-light)" testId={`${TEST_ID}-send-failed`}>
            Your answer could not be sent. Please try again.
          </Text>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
