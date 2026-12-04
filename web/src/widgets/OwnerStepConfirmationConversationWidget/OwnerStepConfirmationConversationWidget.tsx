import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import {
  AgentsClientError,
  type ConversationStepConfirmation,
  type ConversationStepConfirmationLine,
  type ConversationStepConfirmationStatus,
} from "../../contract/conversation";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { Button, Text } from "../../provider/components";
import type { AgentsStatusChipTone } from "../../provider/components";
import { escapePlainTextForText, type AgentsTexts } from "../../provider/environment";
import { ModelText } from "../../kit/ModelText/ModelText";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetStatusChip, WidgetSurface, WidgetSurfaceSkeleton } from "../_shared/modern";
import { hashToConfirm, parseOwnerStepConfirmationPayload, readShownStepStatus } from "./owner-step-confirmation-payload";
import styles from "./OwnerStepConfirmationConversationWidget.module.scss";

const TEST_ID = "owner-step-confirmation-widget";

/** How often a RUNNING step is read again until it ran. */
const RUNNING_STEP_READ_INTERVAL_MS = 3000;

/** The tone of each state's chip; the chip's word carries the state, the colour only repeats it. */
const STATUS_CHIP_TONES: Record<ConversationStepConfirmationStatus, AgentsStatusChipTone> = {
  OPEN: "warning",
  RUNNING: "info",
  EXECUTED: "success",
  FAILED: "danger",
  DISCARDED: "neutral",
  EXPIRED: "neutral",
  SUPERSEDED: "neutral",
};

/** The word of each state, translated (plain keys: the words are asked without a context here). */
const translateStatusLabel = (status: ConversationStepConfirmationStatus, texts: AgentsTexts): string => {
  switch (status) {
    case "OPEN":
      return texts.translate("Waiting for you");
    case "RUNNING":
      return texts.translate("Running");
    case "EXECUTED":
      return texts.translate("Done");
    case "FAILED":
      return texts.translate("Failed");
    case "DISCARDED":
      return texts.translate("Discarded");
    case "EXPIRED":
      return texts.translate("Expired");
    case "SUPERSEDED":
      return texts.translate("Replaced");
  }
};

/** What went wrong last; each has its own line. */
type StepConfirmationProblem = "loadFailed" | "runFailed" | "discardFailed";

/** The three port functions the widget acts through, when the binding has them. */
interface StepConfirmationPort {
  getStepConfirmation: NonNullable<AgentsConversationClient["getStepConfirmation"]>;
  executeStepConfirmation: AgentsConversationClient["executeStepConfirmation"];
  discardStepConfirmation: AgentsConversationClient["discardStepConfirmation"];
}

const readStepConfirmationPort = (client: AgentsConversationClient | null): StepConfirmationPort | null => {
  const getStepConfirmation = client?.getStepConfirmation;
  if (!client || !getStepConfirmation) return null;
  return {
    getStepConfirmation: getStepConfirmation.bind(client),
    executeStepConfirmation: client.executeStepConfirmation?.bind(client),
    discardStepConfirmation: client.discardStepConfirmation?.bind(client),
  };
};

/** A refusal that means the stored step is not the one shown any more (HTTP 400: its hash changed). */
const isChangedStepRefusal = (caught: unknown): boolean => caught instanceof AgentsClientError && caught.httpStatus === 400;

/**
 * `OwnerStepConfirmation` (written by the consent step of a tool, never by the model): ONE stored step that waits for
 * the owner's click. It reads the step through the conversation client (`getStepConfirmation`) and shows what it does,
 * what follows and its state. "Run" runs exactly the step shown, with the hash of what was read (`executeStepConfirmation`);
 * "Discard" says no (`discardStepConfirmation`). No chat message is sent: the server signals the conversation and the
 * agent continues. After an action the state is read again from the server. A step that changed since it was shown
 * (the stored hash differs from the block's, or the server refuses the run as changed) is read again and shown with a
 * notice, to be confirmed anew. Without the client functions the widget is one line: the step cannot be confirmed here.
 */
export const OwnerStepConfirmationConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const { conversationId } = useConversationWidgetContext();
  const client = useOptionalAgentsConversationClient();
  const parsedPayload = useMemo(() => parseOwnerStepConfirmationPayload(payload), [payload]);
  const port = useMemo(() => readStepConfirmationPort(client), [client]);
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
  const [stepConfirmation, setStepConfirmation] = useState<ConversationStepConfirmation | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [problem, setProblem] = useState<StepConfirmationProblem | null>(null);
  const [wasRefusedAsChanged, setWasRefusedAsChanged] = useState(false);
  const [busyAction, setBusyAction] = useState<"run" | "discard" | null>(null);
  /** Counts finished reads, failed ones too: a RUNNING step is read again after a failed read as well. */
  const [finishedReadCount, setFinishedReadCount] = useState(0);
  const busyActionRef = useRef<"run" | "discard" | null>(null);
  const isMountedRef = useRef(true);

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  /** Reads the step as stored; `true` when it was read. */
  const readStep = useCallback(async (): Promise<boolean> => {
    try {
      const readStepConfirmation = await port.getStepConfirmation(conversationId, stepConfirmationId);
      if (!isMountedRef.current) return false;
      setStepConfirmation(readStepConfirmation);
      // A read that works again clears its own failure; a step that came to an end clears every earlier one (another
      // tab may have run it first).
      const readStatus = readShownStepStatus(readStepConfirmation, Date.now());
      const hasEnded = readStatus !== "OPEN" && readStatus !== "RUNNING";
      setProblem((earlierProblem) => (hasEnded || earlierProblem === "loadFailed" ? null : earlierProblem));
      return true;
    } catch {
      if (isMountedRef.current) setProblem("loadFailed");
      return false;
    } finally {
      if (isMountedRef.current) {
        setIsLoading(false);
        setFinishedReadCount((count) => count + 1);
      }
    }
  }, [port, conversationId, stepConfirmationId]);

  useEffect(() => {
    setIsLoading(true);
    setProblem(null);
    void readStep();
  }, [readStep]);

  const shownStatus = stepConfirmation === null ? null : readShownStepStatus(stepConfirmation, Date.now());

  // A RUNNING step is read again until it ran, after a failed read too: its outcome is the server's to tell. It stops
  // at an end state and on unmount.
  useEffect(() => {
    if (shownStatus !== "RUNNING" || busyAction !== null) return undefined;
    const timer = setTimeout(() => void readStep(), RUNNING_STEP_READ_INTERVAL_MS);
    return () => clearTimeout(timer);
  }, [shownStatus, busyAction, finishedReadCount, readStep]);

  const runAction = async (action: "run" | "discard") => {
    if (busyActionRef.current !== null || stepConfirmation === null) return;
    const contentHash = hashToConfirm(stepConfirmation);
    const execute = port.executeStepConfirmation;
    const discard = port.discardStepConfirmation;
    if (!execute || !discard || (action === "run" && contentHash === null)) return;
    busyActionRef.current = action;
    setBusyAction(action);
    setProblem(null);
    setWasRefusedAsChanged(false);
    try {
      const answeredStep =
        action === "run" && contentHash !== null
          ? await execute(conversationId, stepConfirmationId, contentHash)
          : await discard(conversationId, stepConfirmationId);
      if (isMountedRef.current) setStepConfirmation(answeredStep);
    } catch (caught) {
      if (isMountedRef.current) {
        if (isChangedStepRefusal(caught)) setWasRefusedAsChanged(true);
        else setProblem(action === "run" ? "runFailed" : "discardFailed");
      }
    } finally {
      // the state after the action is the server's: read it again (a refusal for a closed step shows why)
      await readStep();
      busyActionRef.current = null;
      if (isMountedRef.current) setBusyAction(null);
    }
  };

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
            <Button
              size="small"
              variant="default"
              icon="refresh"
              onClick={() => {
                setIsLoading(true);
                setProblem(null);
                void readStep();
              }}
              testId={`${TEST_ID}-retry`}
            >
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
  const isChanged = wasRefusedAsChanged || (stepConfirmation.contentHash !== null && stepConfirmation.contentHash !== widgetContentHash);
  const canAct = port.executeStepConfirmation !== undefined && port.discardStepConfirmation !== undefined;
  const isOpen = shownStatus === "OPEN" && hashToConfirm(stepConfirmation) !== null;
  const showsActions = isOpen && interactive && canAct && !isEmailRender;
  const statusChip = shownStatus === null ? null : { tone: STATUS_CHIP_TONES[shownStatus], label: translateStatusLabel(shownStatus, texts) };
  const showsResult =
    (shownStatus === "EXECUTED" || shownStatus === "FAILED") &&
    stepConfirmation.resultExcerpt !== null &&
    stepConfirmation.resultExcerpt.trim() !== "";

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root} data-status={shownStatus ?? "UNKNOWN"} aria-busy={busyAction !== null}>
        <div className={styles.header}>
          <div className={styles.lines}>
            <ModelText role="body" weight="medium">
              {targetLine}
            </ModelText>
            {consequenceLine.trim() !== "" ? (
              <ModelText role="help" color="var(--agents-fg-light)">
                {consequenceLine}
              </ModelText>
            ) : null}
          </div>
          {statusChip !== null ? (
            <span className={styles.statusChip} data-testid={`${TEST_ID}-status`}>
              <WidgetStatusChip tone={statusChip.tone} translate={false}>
                {escapePlainTextForText(statusChip.label)}
              </WidgetStatusChip>
            </span>
          ) : null}
        </div>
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
        {problem === "runFailed" || problem === "discardFailed" || problem === "loadFailed" ? (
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
              onClick={() => void runAction("discard")}
              disabled={busyAction !== null}
              isLoading={busyAction === "discard"}
              testId={`${TEST_ID}-discard`}
            >
              Discard
            </Button>
            <Button
              size="small"
              variant="primary"
              icon="play"
              onClick={() => void runAction("run")}
              disabled={busyAction !== null}
              isLoading={busyAction === "run"}
              testId={`${TEST_ID}-run`}
            >
              {busyAction === "run" ? "Running…" : "Run"}
            </Button>
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
