import { useMemo } from "react";
import type { ConversationStepConfirmationLine } from "../../contract/conversation";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Button, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { ModelText } from "../../kit/ModelText/ModelText";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface, WidgetSurfaceSkeleton } from "../_shared/modern";
import { STEP_STATUS_CHIP_TONES, translateStepStatusLabel } from "../_shared/step-proposal/step-confirmation-state";
import { type StepConfirmationPort, useStepConfirmation, useStepConfirmationPort } from "../_shared/step-proposal/use-step-confirmation";
import { parseOwnerStepConfirmationPayload } from "./owner-step-confirmation-payload";
import { StepRunButton } from "../_shared/step-proposal/StepRunButton/StepRunButton";
import { findStepPreviewBody, findStepPreviewHeader, findStepPreviewRunAction } from "./step-previews/step-preview-bodies";
import { StepPreviewHead } from "./StepPreviewHead/StepPreviewHead";
import styles from "./OwnerStepConfirmationConversationWidget.module.scss";

const TEST_ID = "owner-step-confirmation-widget";

/**
 * `OwnerStepConfirmation` (written by the consent step of a tool, never by the model): ONE stored step that waits for
 * the owner's click. It reads the step through the conversation client (`getStepConfirmation`) and shows what it does,
 * what follows and its state. "Run" runs exactly the step shown, with the hash of what was read (`executeStepConfirmation`);
 * "Discard" says no (`discardStepConfirmation`). A preview kind may name the Run button after the step ("Rename", "Move
 * to the trash" in the danger tone; `registerStepPreviewRunAction()`). No chat message is sent: the server signals the conversation and the
 * agent continues. After an action the state is read again from the server. A step that changed since it was shown
 * (the stored hash differs from the block's, or the server refuses the run as changed) is read again and shown with a
 * notice, to be confirmed anew. Without the client functions the widget is one line: the step cannot be confirmed here.
 */
export const OwnerStepConfirmationConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const { conversationId } = useConversationWidgetContext();
  const parsedPayload = useMemo(() => parseOwnerStepConfirmationPayload(payload), [payload]);
  const port = useStepConfirmationPort();
  const isUnavailable = parsedPayload === null || port === null || conversationId === undefined;

  useReportWidgetRenderStatus(
    isUnavailable ? "failed" : "mounted",
    isUnavailable ? "INVALID_PROP" : undefined,
    parsedPayload === null
      ? "the block names no step or no hash"
      : port === null
        ? "the conversation client cannot read step confirmations"
        : conversationId === undefined
          ? "the chat names no conversation"
          : undefined,
  );

  if (parsedPayload === null || port === null || conversationId === undefined) {
    return (
      <WidgetSurface testId={TEST_ID}>
        <Text role="help" color="var(--agents-fg-light)">
          This step cannot be confirmed here.
        </Text>
      </WidgetSurface>
    );
  }
  return (
    <OwnerStepConfirmationBody
      port={port}
      conversationId={conversationId}
      stepConfirmationId={parsedPayload.stepConfirmationId}
      widgetContentHash={parsedPayload.contentHash}
      interactive={interactive}
    />
  );
};

interface OwnerStepConfirmationBodyProps {
  port: StepConfirmationPort;
  conversationId: number;
  stepConfirmationId: number;
  widgetContentHash: string;
  interactive: boolean;
}

const OwnerStepConfirmationBody = ({ port, conversationId, stepConfirmationId, widgetContentHash, interactive }: OwnerStepConfirmationBodyProps) => {
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const { stepConfirmation, isLoading, shownStatus, problem, isChanged, isOpen, canAct, busyAction, reload, act } = useStepConfirmation(
    port,
    conversationId,
    stepConfirmationId,
    widgetContentHash,
  );

  if (isLoading && stepConfirmation === null) {
    return <WidgetSurfaceSkeleton rowCount={1} testId={`${TEST_ID}-loading`} />;
  }
  if (stepConfirmation === null) {
    return (
      <WidgetSurface testId={TEST_ID}>
        <div className={styles.root}>
          <div role="alert">
            <Text role="help" color="var(--agents-fg-light)">
              The step could not be loaded.
            </Text>
          </div>
          <div className={styles.actions}>
            <Button size="small" variant="default" icon="refresh" onClick={reload} testId={`${TEST_ID}-retry`}>
              Try again
            </Button>
          </div>
        </div>
      </WidgetSurface>
    );
  }

  const translateLine = (englishLine: string, lineText: ConversationStepConfirmationLine | null): string =>
    lineText === null ? englishLine : texts.translate(lineText.template, lineText.replacements);
  const targetLine = translateLine(stepConfirmation.targetLine, stepConfirmation.targetText);
  const consequenceLine = translateLine(stepConfirmation.consequenceLine, stepConfirmation.consequenceText);
  const showsActions = isOpen && interactive && canAct && !isEmailRender;
  const statusChip = shownStatus === null ? null : { tone: STEP_STATUS_CHIP_TONES[shownStatus], label: translateStepStatusLabel(shownStatus, texts) };
  const showsResult =
    (shownStatus === "EXECUTED" || shownStatus === "FAILED") &&
    stepConfirmation.resultExcerpt !== null &&
    stepConfirmation.resultExcerpt.trim() !== "";
  const preview = stepConfirmation.preview ?? null;
  const PreviewBody = preview !== null ? findStepPreviewBody(preview.kind) : null;
  const runAction = preview !== null ? findStepPreviewRunAction(preview) : null;
  const previewHeader = preview !== null && PreviewBody !== null ? findStepPreviewHeader(preview) : null;
  const consequence =
    consequenceLine.trim() !== "" ? (
      <ModelText role="help" color="var(--agents-fg-light)">
        {consequenceLine}
      </ModelText>
    ) : null;

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root} data-status={shownStatus ?? "UNKNOWN"} aria-busy={busyAction !== null}>
        <div className={styles.header}>
          {previewHeader !== null ? (
            <StepPreviewHead header={previewHeader} testId={TEST_ID} />
          ) : (
            <div className={styles.lines}>
              <ModelText role="body" weight="medium">
                {targetLine}
              </ModelText>
              {consequence}
            </div>
          )}
          {statusChip !== null ? (
            <span className={styles.statusChip} data-testid={`${TEST_ID}-status`}>
              <WidgetStatusChip tone={statusChip.tone} translate={false}>
                {escapePlainTextForText(statusChip.label)}
              </WidgetStatusChip>
            </span>
          ) : null}
        </div>
        {preview !== null && PreviewBody !== null ? (
          <PreviewBody preview={preview} stepConfirmation={stepConfirmation} testId={`${TEST_ID}-preview`} />
        ) : null}
        {previewHeader !== null ? consequence : null}
        {isChanged && isOpen ? (
          <div className={styles.notice} role="status" data-testid={`${TEST_ID}-changed`}>
            <Text role="help">This step changed meanwhile. Check it again before you run it.</Text>
          </div>
        ) : null}
        {shownStatus === "SUPERSEDED" ? (
          <Text role="help" color="var(--agents-fg-light)">
            A newer request replaced this step.
          </Text>
        ) : null}
        {showsResult && stepConfirmation.resultExcerpt !== null ? (
          <div className={styles.result} data-testid={`${TEST_ID}-result`}>
            <ModelText role="caption" color="var(--agents-fg-light)" allowNewLines>
              {stepConfirmation.resultExcerpt}
            </ModelText>
          </div>
        ) : null}
        {problem !== null ? (
          <div role="alert" data-testid={`${TEST_ID}-problem`}>
            <Text role="help" color="var(--agents-fg-light)">
              {problem === "runFailed"
                ? "The step could not be run."
                : problem === "discardFailed"
                  ? "The step could not be discarded."
                  : "The step could not be loaded."}
            </Text>
          </div>
        ) : null}
        {isOpen && interactive && !canAct && !isEmailRender ? (
          <Text role="help" color="var(--agents-fg-light)">
            This step cannot be confirmed here.
          </Text>
        ) : null}
        {showsActions ? (
          <div className={styles.actions}>
            <Button
              size="small"
              variant="default"
              icon="close"
              onClick={() => void act("discard")}
              disabled={busyAction !== null}
              isLoading={busyAction === "discard"}
              testId={`${TEST_ID}-discard`}
            >
              Discard
            </Button>
            <StepRunButton
              label={runAction?.label ?? "Run"}
              icon={runAction?.icon ?? "play"}
              isDestructive={runAction?.isDestructive ?? false}
              isRunning={busyAction === "run"}
              disabled={busyAction !== null}
              onRun={() => void act("run")}
              testId={`${TEST_ID}-run`}
            />
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
