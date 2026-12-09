import { useMemo } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Icon, Text } from "../../provider/components";
import { escapePlainTextForText, getViewerAccountId } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { type ConnectionStepOutcomePayload, parseConnectionStepOutcomePayload } from "./connection-step-outcome-payload";
import styles from "./ConnectionStepOutcomeConversationWidget.module.scss";

const TEST_ID = "connection-step-outcome-widget";

/** The provider's account name ("Google account"); any other provider reads as "account". */
const PROVIDER_ACCOUNT_NAME: Readonly<Record<string, string>> = {
  GOOGLE: textKey("Google account"),
  MICROSOFT: textKey("Microsoft account"),
};

/** The line by operation, for the owner ("your") and for everybody else (the owner's name). */
const OUTCOME_LINE: Readonly<Record<"SEND" | "DRAFT" | "CREATE", { own: string; other: string }>> = {
  SEND: { own: textKey("Sent through your %account%"), other: textKey("Sent through %owner%'s %account%") },
  DRAFT: { own: textKey("Saved as a draft in your %account%"), other: textKey("Saved as a draft in %owner%'s %account%") },
  CREATE: { own: textKey("Created through your %account%"), other: textKey("Created through %owner%'s %account%") },
};

/**
 * `ConnectionStepOutcome` (written by the connection gate after a step on the owner's explicit request ran, never by
 * the model): one line — "Sent through Anna's Google account to a.huber@… · 1 attachment". The owner reads "your
 * account" (`AgentsEnvironment.viewerAccountId`), everybody else the owner's name. Nothing of the mail itself.
 */
export const ConnectionStepOutcomeConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const parsedPayload = useMemo(() => parseConnectionStepOutcomePayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no connection and operation" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ConnectionStepOutcome outcome={parsedPayload} />;
};

const ConnectionStepOutcome = (props: { outcome: ConnectionStepOutcomePayload }) => {
  const { outcome } = props;
  const texts = useAgentsTexts();
  const viewerAccountId = getViewerAccountId();
  const isOwnerViewing = viewerAccountId !== null && viewerAccountId === outcome.ownerAccountId;
  const lines = OUTCOME_LINE[outcome.operation === "SEND" || outcome.operation === "DRAFT" ? outcome.operation : "CREATE"];
  const accountName = texts.translate(PROVIDER_ACCOUNT_NAME[outcome.provider ?? ""] ?? textKey("account"));
  let line = texts.translate(isOwnerViewing ? lines.own : lines.other, { account: accountName, owner: outcome.ownerLabel ?? texts.translate("the owner") });
  if (outcome.targets.length > 0) line += ` → ${outcome.targets.join(", ")}`;
  if (outcome.attachmentCount > 0) line += ` · ${texts.translate("%count% attachment", { count: outcome.attachmentCount })}`;
  return (
    <WidgetSurface testId={TEST_ID} compact>
      <div className={styles.row}>
        <Icon name="check" size="small" />
        <Text role="help" translate={false} testId={`${TEST_ID}-line`}>
          {escapePlainTextForText(line)}
        </Text>
      </div>
    </WidgetSurface>
  );
};
