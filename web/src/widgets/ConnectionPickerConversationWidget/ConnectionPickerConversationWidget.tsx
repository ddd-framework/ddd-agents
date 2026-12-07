import { useMemo, useRef, useState } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Checkbox, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { CONNECTION_CAPABILITY_NAME, CONNECTION_LEVEL_NAME, connectionStatusLookOf, isConnectionLevel } from "../_shared/connections/connection-values";
import { ConnectionPickerOptionRow } from "./ConnectionPickerOptionRow/ConnectionPickerOptionRow";
import { buildConnectionPickSentence, type ConnectionPickerOption, parseConnectionPickerPayload } from "./shared/connection-picker-payload";
import styles from "./ConnectionPickerConversationWidget.module.scss";

const TEST_ID = "connection-picker-widget";

/**
 * `ConnectionPicker` (written by a connection tool, never by the model): a step could run through several connections
 * of one capability and none is the default. Each connection with its provider, address and level; the ones that
 * cannot do the step are greyed with the reason. The owner picks one (optionally "always use this one"); the pick is
 * posted as the owner's widget click (`injectSignal`) with the stored sentence the backend reads, and the agent repeats
 * the call through that connection. Once sent, the picker shows what was picked.
 */
export const ConnectionPickerConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const parsedPayload = useMemo(() => parseConnectionPickerPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no capability or no connection" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ConnectionPickerBody picker={parsedPayload} interactive={interactive} />;
};

interface ConnectionPickerBodyProps {
  picker: NonNullable<ReturnType<typeof parseConnectionPickerPayload>>;
  interactive: boolean;
}

const ConnectionPickerBody = ({ picker, interactive }: ConnectionPickerBodyProps) => {
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const { injectSignal } = useConversationWidgetContext();
  const [rememberAsDefault, setRememberAsDefault] = useState(false);
  const [pickedOption, setPickedOption] = useState<ConnectionPickerOption | null>(null);
  const [pendingConnectionId, setPendingConnectionId] = useState<number | null>(null);
  const [sendFailed, setSendFailed] = useState(false);
  const pendingRef = useRef(false);
  const capabilityName = texts.translate(CONNECTION_CAPABILITY_NAME[picker.capability] ?? picker.capability);
  const canPick = interactive && !isEmailRender && pickedOption === null;

  const pick = async (option: ConnectionPickerOption) => {
    if (!canPick || !option.isUsableForStep || pendingRef.current) return;
    pendingRef.current = true;
    setPendingConnectionId(option.connectionId);
    setSendFailed(false);
    try {
      const accepted = await injectSignal(buildConnectionPickSentence(option.connectionId, rememberAsDefault, picker.capability));
      if (accepted !== false) setPickedOption(option);
      else setSendFailed(true);
    } catch {
      setSendFailed(true);
    } finally {
      pendingRef.current = false;
      setPendingConnectionId(null);
    }
  };

  const readUnusableReason = (option: ConnectionPickerOption): string | null => {
    if (option.isUsableForStep) return null;
    if (option.status !== "CONNECTED") return texts.translate(connectionStatusLookOf(option.status).label);
    return texts.translate("Its level is too low for this step");
  };

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <CapabilityMark provider={picker.options[0]?.provider} capability={picker.capability} testId={`${TEST_ID}-capability`} />
          <div className={styles.headText}>
            <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
              Which account should I use?
            </Text>
            {picker.requestSummary !== null ? (
              <Text role="help" color="var(--agents-fg-light)" translate={false} testId={`${TEST_ID}-request`}>
                {escapePlainTextForText(texts.translate(picker.requestSummary.template, picker.requestSummary.replacements))}
              </Text>
            ) : null}
            {picker.neededLevel !== null && isConnectionLevel(picker.neededLevel) ? (
              <Text
                role="caption"
                color="var(--agents-fg-light)"
                replacements={{ level: texts.translate(CONNECTION_LEVEL_NAME[picker.neededLevel]) }}
                testId={`${TEST_ID}-needed-level`}
              >
                {"This step needs: %level%"}
              </Text>
            ) : null}
          </div>
        </div>
        <ul className={styles.options} data-testid={`${TEST_ID}-options`}>
          {picker.options.map((option) => (
            <ConnectionPickerOptionRow
              key={option.connectionId}
              option={option}
              unusableReason={readUnusableReason(option)}
              isPicked={pickedOption?.connectionId === option.connectionId}
              isPending={pendingConnectionId === option.connectionId}
              isDisabled={!canPick || pendingConnectionId !== null}
              onPick={() => void pick(option)}
              testId={`${TEST_ID}-option-${option.connectionId}`}
            />
          ))}
        </ul>
        {pickedOption === null && canPick ? (
          <Checkbox
            checked={rememberAsDefault}
            onChange={() => setRememberAsDefault((remember) => !remember)}
            translate={false}
            label={
              <Text role="help" replacements={{ capability: capabilityName }}>
                {"From now on always use this account for %capability%"}
              </Text>
            }
            testId={`${TEST_ID}-remember`}
          />
        ) : null}
        {pickedOption !== null ? (
          <div className={styles.picked} role="status" data-testid={`${TEST_ID}-picked`}>
            <ConnectionChip name={pickedOption.name} provider={pickedOption.provider} testId={`${TEST_ID}-picked-chip`} />
            <Text role="help" color="var(--agents-fg-light)">
              {rememberAsDefault ? "Picked, and kept as the default from now on." : "Picked for this step."}
            </Text>
          </div>
        ) : null}
        {sendFailed ? (
          <div className={styles.problem} role="alert" data-testid={`${TEST_ID}-problem`}>
            <Text role="help" color="var(--agents-fg-light)">
              The choice could not be sent. Try again.
            </Text>
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
