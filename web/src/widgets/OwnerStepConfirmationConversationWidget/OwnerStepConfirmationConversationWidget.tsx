import { useMemo } from "react";
import type { ConversationStepConfirmation, ConversationStepConfirmationLine, ConversationStepConfirmationStatus } from "../../contract/conversation";
import { useAgentsOwnerSettings, useAgentsTexts } from "../../provider/AgentsProvider";
import { useIsReadOnlyTranscript } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { Button, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { ModelText } from "../../kit/ModelText/ModelText";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface, WidgetSurfaceSkeleton } from "../_shared/modern";
import { readServerMoment, readShownStepStatus, STEP_STATUS_CHIP_TONES, translateStepStatusLabel } from "../_shared/step-proposal/step-confirmation-state";
import { type StepConfirmationPort, useStepConfirmation, useStepConfirmationPort } from "../_shared/step-proposal/use-step-confirmation";
import { parseOwnerStepConfirmationPayload } from "./owner-step-confirmation-payload";
import { StepRunButton } from "../_shared/step-proposal/StepRunButton/StepRunButton";
import { StepConfirmedInChatLine } from "../_shared/step-proposal/StepConfirmedInChatLine";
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
 *
 * A BUNDLE (several steps of one turn the server put under this step, `bundleSteps` of more than one): a header with the
 * number of steps and the list of every step with its two lines and, once run, its own state and result. "Run" runs
 * the list as read (it sends the list's `bundleHash`), "Discard" discards all of it. A list that changed since it was
 * read (HTTP 409) is read again and shown with a notice; the owner reviews it and clicks again — nothing runs on its own.
 *
 * The SERVER's state decides the buttons, not the age of the message: in an open chat (`inOpenChat`) "Run" and
 * "Discard" show while the step read from the server is OPEN and not expired — also in an older reply the owner wrote
 * past, and after a reload (a step waits `openHours`). The click is checked by the server (owner, OPEN, expiry, hash,
 * compare-and-set). EXPIRED, EXECUTED, FAILED, DISCARDED and SUPERSEDED steps show no buttons anywhere.
 */
export const OwnerStepConfirmationConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const interactive = mayUseServerGuardedControls(props);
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
  const isReadOnlyTranscript = useIsReadOnlyTranscript();
  const { stepConfirmation, isLoading, shownStatus, problem, isChanged, isBundleChanged, isOpen, canAct, busyAction, reload, act } = useStepConfirmation(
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
  const bundleSteps = stepConfirmation.bundleSteps ?? [];
  const isBundle = bundleSteps.length > 1;
  const targetLine = translateLine(stepConfirmation.targetLine, stepConfirmation.targetText);
  const consequenceLine = translateLine(stepConfirmation.consequenceLine, stepConfirmation.consequenceText);
  const showsActions = isOpen && interactive && canAct && !isEmailRender && !isReadOnlyTranscript;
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
          {isBundle ? (
            <div className={styles.lines} data-testid={`${TEST_ID}-bundle-header`}>
              <Text role="body" weight="medium" replacements={{ count: bundleSteps.length }}>
                %count% steps, run together with one click
              </Text>
            </div>
          ) : previewHeader !== null ? (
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
        {isBundle ? (
          <ol className={styles.bundleList} data-testid={`${TEST_ID}-bundle`}>
            {bundleSteps.map((bundleStep) => (
              <BundleStepItem key={bundleStep.id} bundleStep={bundleStep} translateLine={translateLine} />
            ))}
          </ol>
        ) : null}
        {!isBundle && preview !== null && PreviewBody !== null ? (
          <PreviewBody preview={preview} stepConfirmation={stepConfirmation} testId={`${TEST_ID}-preview`} />
        ) : null}
        {!isBundle && previewHeader !== null && previewHeader.includesConsequence !== true ? consequence : null}
        {isChanged && isOpen ? (
          <div className={styles.notice} role="status" data-testid={`${TEST_ID}-changed`}>
            <Text role="help">This step changed meanwhile. Check it again before you run it.</Text>
          </div>
        ) : null}
        {isBundleChanged && isOpen ? (
          <div className={styles.notice} role="status" data-testid={`${TEST_ID}-bundle-changed`}>
            <Text role="help">The list changed meanwhile. Review it again before you run it.</Text>
          </div>
        ) : null}
        {shownStatus === "SUPERSEDED" ? (
          <Text role="help" color="var(--agents-fg-light)">
            A newer request replaced this step.
          </Text>
        ) : null}
        <StepConfirmedInChatLine stepConfirmation={stepConfirmation} shownStatus={shownStatus} testId={TEST_ID} />
        {!isBundle && showsResult && stepConfirmation.resultExcerpt !== null ? (
          <div className={styles.result} data-testid={`${TEST_ID}-result`}>
            <ModelText role="caption" color="var(--agents-fg-light)" allowNewLines>
              {stepConfirmation.resultExcerpt}
            </ModelText>
          </div>
        ) : null}
        {problem !== null && problem !== "bundleChanged" ? (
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
        {isReadOnlyTranscript ? <StoredAnswerLine stepConfirmation={stepConfirmation} shownStatus={shownStatus} /> : null}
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
              label={isBundle ? textKey("Run all") : (runAction?.label ?? "Run")}
              icon={isBundle ? "play" : (runAction?.icon ?? "play")}
              isDestructive={isBundle ? false : (runAction?.isDestructive ?? false)}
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

/** The words of a stored answer per state; a state without an answer (waiting, running, replaced) has none. */
const STORED_ANSWER_TEXTS: Partial<Record<ConversationStepConfirmationStatus, { withName: string; withoutName: string }>> = {
  EXECUTED: { withName: textKey("Run by %name% · %time%"), withoutName: textKey("Run · %time%") },
  FAILED: { withName: textKey("Run by %name% · %time%"), withoutName: textKey("Run · %time%") },
  DISCARDED: { withName: textKey("Discarded by %name% · %time%"), withoutName: textKey("Discarded · %time%") },
};

/**
 * The stored answer of a step in a read-only transcript: who ran or discarded it, when and where (as the reader's
 * route knows it), and the quiet "view only" mark in place of the buttons. A row without who and when shows the mark
 * and its status chip only.
 */
const StoredAnswerLine = ({ stepConfirmation, shownStatus }: { stepConfirmation: ConversationStepConfirmation; shownStatus: ConversationStepConfirmationStatus | null }) => {
  const { locale, dateLocale, timeZone } = useAgentsOwnerSettings();
  // a server time without a zone is UTC (`Y-m-d H:i:s`)
  const answeredMoment = readServerMoment(stepConfirmation.answeredAt);
  const answeredAt = answeredMoment !== null ? new Date(answeredMoment) : null;
  const answerTexts = shownStatus !== null ? STORED_ANSWER_TEXTS[shownStatus] : undefined;
  const answeredByName = stepConfirmation.answeredByName ?? null;
  const time =
    answeredAt !== null && !Number.isNaN(answeredAt.getTime())
      ? new Intl.DateTimeFormat(dateLocale ?? locale ?? undefined, { dateStyle: "short", timeStyle: "short", ...(timeZone ? { timeZone } : {}) }).format(answeredAt)
      : null;
  return (
    <div className={styles.storedAnswer} data-testid={`${TEST_ID}-stored-answer`}>
      {answerTexts !== undefined && time !== null ? (
        <Text role="caption" color="var(--agents-fg-light)" replacements={{ name: escapePlainTextForText(answeredByName ?? ""), time }}>
          {answeredByName !== null ? answerTexts.withName : answerTexts.withoutName}
        </Text>
      ) : null}
      {answerTexts !== undefined && time !== null && stepConfirmation.answeredVia ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false}>
          {escapePlainTextForText(`· ${stepConfirmation.answeredVia}`)}
        </Text>
      ) : null}
      <span className={styles.viewOnly}>
        <Text role="caption" color="var(--agents-fg-light)">
          View only
        </Text>
      </span>
    </div>
  );
};

interface BundleStepItemProps {
  bundleStep: ConversationStepConfirmation;
  translateLine: (englishLine: string, lineText: ConversationStepConfirmationLine | null) => string;
}

/** One step of a bundle: its two lines and, once it is no longer waiting, its own state and result. */
const BundleStepItem = ({ bundleStep, translateLine }: BundleStepItemProps) => {
  const texts = useAgentsTexts();
  const targetLine = translateLine(bundleStep.targetLine, bundleStep.targetText);
  const consequenceLine = translateLine(bundleStep.consequenceLine, bundleStep.consequenceText);
  const shownStatus = readShownStepStatus(bundleStep, Date.now());
  const showsStatus = shownStatus !== null && shownStatus !== "OPEN";
  const resultExcerpt = bundleStep.resultExcerpt;
  const showsResult = (shownStatus === "EXECUTED" || shownStatus === "FAILED") && resultExcerpt !== null && resultExcerpt.trim() !== "";
  return (
    <li className={styles.bundleStep} data-status={shownStatus ?? "UNKNOWN"} data-testid={`${TEST_ID}-bundle-step`}>
      <div className={styles.header}>
        <div className={styles.lines}>
          <ModelText role="body">{targetLine}</ModelText>
          {consequenceLine.trim() !== "" ? (
            <ModelText role="help" color="var(--agents-fg-light)">
              {consequenceLine}
            </ModelText>
          ) : null}
        </div>
        {showsStatus && shownStatus !== null ? (
          <span className={styles.statusChip} data-testid={`${TEST_ID}-bundle-step-status`}>
            <WidgetStatusChip tone={STEP_STATUS_CHIP_TONES[shownStatus]} translate={false}>
              {escapePlainTextForText(translateStepStatusLabel(shownStatus, texts))}
            </WidgetStatusChip>
          </span>
        ) : null}
      </div>
      {showsResult && resultExcerpt !== null ? (
        <ModelText role="caption" color="var(--agents-fg-light)" allowNewLines>
          {resultExcerpt}
        </ModelText>
      ) : null}
    </li>
  );
};
