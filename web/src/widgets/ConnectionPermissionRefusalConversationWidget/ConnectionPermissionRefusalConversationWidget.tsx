import { useMemo, useRef, useState } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Button, Icon, Text } from "../../provider/components";
import { escapePlainTextForText, getAgentDisplayName, isViewerTheAccount } from "../../provider/environment";
import { useAgentsLinkNavigation } from "../../provider/link-navigation";
import { textKey } from "../../provider/text-key";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { CONNECTION_CAPABILITY_NAME, CONNECTION_LEVEL_NAME, isConnectionLevel } from "../_shared/connections/connection-values";
import {
  AGENT_CONNECTION_MESSAGE_KEY,
  AGENT_CONNECTION_STEP_MESSAGE_KEY,
  type ConnectionPermissionLimit,
  type ConnectionPermissionRefusalPayload,
  isSendStep,
  OWNER_REQUEST_MESSAGE_KEY,
  OWNER_REQUEST_STEP_MESSAGE_KEY,
  parseConnectionPermissionRefusalPayload,
} from "./connection-permission-refusal-payload";
import styles from "./ConnectionPermissionRefusalConversationWidget.module.scss";

const TEST_ID = "connection-permission-refusal-widget";

/** The name of each limit of the chain; the release names its place. */
const LIMIT_NAME: Readonly<Record<ConnectionPermissionLimit["kind"], string>> = {
  CONNECTION_LEVEL: textKey("Level of the connection"),
  RELEASE: textKey("Release for %place%"),
  APPLICATION_CEILING: textKey("Ceiling of the application"),
};

/**
 * `ConnectionPermissionRefusal` (written by the connection gate, never by the model): a step through a connection was
 * refused here for a permission reason. "Permission · not released here" with the connection and the place, the
 * chain of the three limits (the connection's level, the release of the place, the application's ceiling; each
 * "enough" or "stops"), "Already works there: <connection for the agent>", and the ways out:
 * - "Once through my own account": only when the block offers it and only to the connection's owner
 *   (`AgentsEnvironment.viewerAccountId`; without it the backend's gating holds: it offers it only to the owner). The
 *   click posts the owner's OWN message (`sendMessageToChat`), which the backend reads as the owner's request;
 * - "From <agent>'s account": when a connection "for the agent" may do it there, for the person who asked; posts their
 *   message naming that connection;
 * - "View the permission": the deep link into the connection's profile (`AgentsEnvironment.onNavigate`).
 * An `OWNER_REQUEST_OFFER` block (a chat thread's offer) shows only the owner's line and button.
 */
export const ConnectionPermissionRefusalConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive } = props;
  const parsedPayload = useMemo(() => parseConnectionPermissionRefusalPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no connection and capability" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ConnectionPermissionRefusal refusal={parsedPayload} interactive={interactive !== false} />;
};

interface ConnectionPermissionRefusalProps {
  refusal: ConnectionPermissionRefusalPayload;
  interactive: boolean;
}

const ConnectionPermissionRefusal = (props: ConnectionPermissionRefusalProps) => {
  const { refusal, interactive } = props;
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const { sendMessageToChat } = useConversationWidgetContext();
  const { openLink } = useAgentsLinkNavigation();
  const [sentChoice, setSentChoice] = useState<"OWNER" | "AGENT" | null>(null);
  const isSendingRef = useRef(false);
  const canAct = interactive && !isEmailRender && sentChoice === null;
  const showsOwnerRequest = refusal.offersOwnerRequest && refusal.ownerAccountId !== null && isViewerTheAccount(refusal.ownerAccountId);
  const showsAgentConnection = refusal.agentConnection !== null && isViewerTheAccount(refusal.askerAccountId);
  const placeLabel = refusal.placeLabel ?? texts.translate("this place");
  const capabilityName = texts.translate(CONNECTION_CAPABILITY_NAME[refusal.capability] ?? refusal.capability);

  const describeLevel = (level: string, kind: ConnectionPermissionLimit["kind"]): string => {
    if (level === "FOLLOWS_CONNECTION") return texts.translate("As the connection");
    if (level === "OFF" && kind === "RELEASE") return texts.translate("Not released");
    return isConnectionLevel(level) ? texts.translate(CONNECTION_LEVEL_NAME[level]) : level;
  };

  const send = async (choice: "OWNER" | "AGENT", message: string) => {
    if (isSendingRef.current || sentChoice !== null) return;
    isSendingRef.current = true;
    try {
      const result = await sendMessageToChat(message);
      if (result !== false) setSentChoice(choice);
    } finally {
      isSendingRef.current = false;
    }
  };

  const ownerRequestButton = showsOwnerRequest ? (
    <Button
      size="small"
      variant="primary"
      icon="user"
      onClick={() =>
        void send("OWNER", texts.translate(isSendStep(refusal) ? OWNER_REQUEST_MESSAGE_KEY : OWNER_REQUEST_STEP_MESSAGE_KEY, { connectionId: refusal.connectionId }))
      }
      disabled={!canAct}
      testId={`${TEST_ID}-owner-request`}
    >
      Once through my own account
    </Button>
  ) : null;

  if (refusal.kind === "OWNER_REQUEST_OFFER") {
    if (!showsOwnerRequest) return null;
    return (
      <WidgetSurface testId={TEST_ID} compact>
        <div className={styles.offer}>
          <Text role="help" testId={`${TEST_ID}-offer`}>
            Shall I do it through your own account? Only this one step; you confirm it yourself.
          </Text>
          {ownerRequestButton}
        </div>
      </WidgetSurface>
    );
  }

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <CapabilityMark provider={refusal.provider} capability={refusal.capability} testId={`${TEST_ID}-capability`} />
          <div className={styles.headText}>
            <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-kicker`}>
              Permission · not released here
            </Text>
            <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
              {escapePlainTextForText(`${capabilityName} · ${refusal.connectionName} · ${placeLabel}`)}
            </Text>
          </div>
        </div>
        {refusal.limits.length > 0 ? (
          <ol className={styles.chain} data-testid={`${TEST_ID}-chain`}>
            {refusal.limits.map((limit) => (
              <li key={limit.kind} className={styles.limit} data-stops={!limit.isEnough} data-testid={`${TEST_ID}-limit-${limit.kind}`}>
                <Icon name={limit.isEnough ? "check" : "lock"} size="small" />
                <span className={styles.limitText}>
                  <Text role="help" replacements={{ place: placeLabel }}>
                    {LIMIT_NAME[limit.kind]}
                  </Text>
                  <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                    {escapePlainTextForText(describeLevel(limit.level, limit.kind))}
                  </Text>
                </span>
                <WidgetStatusChip tone={limit.isEnough ? "success" : "danger"}>{limit.isEnough ? "Enough" : "Stops"}</WidgetStatusChip>
              </li>
            ))}
          </ol>
        ) : null}
        {refusal.agentConnection !== null ? (
          <Text role="help" replacements={{ connection: refusal.agentConnection.name }} testId={`${TEST_ID}-agent-connection`}>
            {"Already works there: %connection%"}
          </Text>
        ) : null}
        {sentChoice !== null ? (
          <Text role="help" color="var(--agents-fg-light)" testId={`${TEST_ID}-sent`}>
            {sentChoice === "OWNER" ? "Asked through your own account." : "Asked from the agent's account."}
          </Text>
        ) : null}
        <div className={styles.actions}>
          {ownerRequestButton}
          {showsAgentConnection ? (
            <Button
              size="small"
              variant={showsOwnerRequest ? "default" : "primary"}
              icon="ai"
              replacements={{ agent: getAgentDisplayName() }}
              onClick={() =>
                void send(
                  "AGENT",
                  texts.translate(isSendStep(refusal) ? AGENT_CONNECTION_MESSAGE_KEY : AGENT_CONNECTION_STEP_MESSAGE_KEY, {
                    connectionName: refusal.agentConnection?.name ?? "",
                    connectionId: refusal.agentConnection?.connectionId ?? 0,
                  }),
                )
              }
              disabled={!canAct}
              testId={`${TEST_ID}-agent-account`}
            >
              {"From %agent%'s account"}
            </Button>
          ) : null}
          {refusal.permissionLink !== null && !isEmailRender ? (
            <Button
              size="small"
              variant="muted"
              icon="lockOpen"
              onClick={(event) => openLink(refusal.permissionLink ?? "", event)}
              testId={`${TEST_ID}-permission`}
            >
              View the permission
            </Button>
          ) : null}
        </div>
      </div>
    </WidgetSurface>
  );
};
