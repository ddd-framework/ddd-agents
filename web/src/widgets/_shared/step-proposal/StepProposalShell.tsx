import type { ReactNode } from "react";
import { useAgentsTexts } from "../../../provider/AgentsProvider";
import type { AgentsIconName } from "../../../provider/components";
import { Button, Text } from "../../../provider/components";
import { escapePlainTextForText, isViewerTheAccount } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { useConversationWidgetContext } from "../../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";
import { WidgetStatusChip, WidgetSurface, WidgetSurfaceSkeleton } from "../modern";
import { SnapshotAsOf } from "../connections/SnapshotAsOf";
import { STEP_STATUS_CHIP_TONES, translateStepStatusLabel } from "./step-confirmation-state";
import type { StepProposalBinding } from "./step-proposal-payload";
import { StepRunButton } from "./StepRunButton/StepRunButton";
import { type StepConfirmationPort, useStepConfirmation, useStepConfirmationPort } from "./use-step-confirmation";
import styles from "./StepProposalShell.module.scss";
import { StepConfirmedInChatLine } from "./StepConfirmedInChatLine";

/** The states of a step that will not run (any more): the proposal stays readable, dimmed. */
const DIMMED_STATUSES: ReadonlySet<string> = new Set(["DISCARDED", "EXPIRED", "SUPERSEDED", "FAILED"]);

export interface StepProposalShellProps {
  /** The block's binding (`parseStepProposalBinding`). */
  binding: StepProposalBinding;
  /**
   * The proposal's first lines (its kind, the connection, the title): drawn beside the state chip. Without a header the
   * chip sits on its own line above the body.
   */
  header?: ReactNode;
  /** The proposal itself, exactly as it will run (the event, the contact change): the widget's own body, full width. */
  children: ReactNode;
  /** The run button's label, a text key per kind of change ("Create the event", "Cancel the event"). */
  runLabel: string;
  /** The run button's icon. */
  runIcon?: AgentsIconName;
  /** The step removes or cancels something: the run button is drawn in the danger tone with the warning icon. */
  isDestructive?: boolean;
  /**
   * Whether the owner may act here: `mayUseServerGuardedControls(props)` of the widget (the message is interactive,
   * or it sits in an open chat — the stored step's state decides, whatever the message's age).
   */
  interactive: boolean;
  /** The widget's root QA test id (`<kebab wire name>-widget`); the shell's parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * The frame of every proposal widget: the widget's own preview inside, and around it the life of the stored step
 * it is bound to — its state chip, "changed meanwhile" (confirm anew), the outcome, and Run / Discard through the
 * step-confirmation port (no chat message: the server signals the conversation). A proposal bound to an approval
 * request (an unattended run) shows that it waits for a person's approval, without buttons. The "as of" line follows
 * the block's `readAt`. The widget's `header` shares the first line with the state chip; the body below takes the full
 * width.
 */
export const StepProposalShell = (props: StepProposalShellProps) => {
  const { binding, header, children, interactive, testId } = props;
  const { conversationId } = useConversationWidgetContext();
  const port = useStepConfirmationPort();
  if (binding.stepConfirmationId === null || binding.contentHash === null) {
    return (
      <WidgetSurface testId={testId}>
        <div className={styles.root}>
          {header}
          {children}
          <div className={styles.footer}>
            <Text role="help" color="var(--agents-fg-light)" testId={`${testId}-awaiting-approval`}>
              This step waits for a person's approval.
            </Text>
            <SnapshotAsOf readAt={binding.readAt} testId={`${testId}-as-of`} />
          </div>
        </div>
      </WidgetSurface>
    );
  }
  if (port === null || conversationId === undefined) {
    return (
      <WidgetSurface testId={testId}>
        <div className={styles.root}>
          {header}
          {children}
          <Text role="help" color="var(--agents-fg-light)" testId={`${testId}-unavailable`}>
            This step cannot be confirmed here.
          </Text>
        </div>
      </WidgetSurface>
    );
  }
  return (
    <BoundStepProposal
      {...props}
      port={port}
      conversationId={conversationId}
      stepConfirmationId={binding.stepConfirmationId}
      contentHash={binding.contentHash}
      interactive={interactive}
    />
  );
};

interface BoundStepProposalProps extends StepProposalShellProps {
  port: StepConfirmationPort;
  conversationId: number;
  stepConfirmationId: number;
  contentHash: string;
}

const BoundStepProposal = (props: BoundStepProposalProps) => {
  const { binding, header, children, runLabel, runIcon = "check", isDestructive = false, interactive, testId, port, conversationId, stepConfirmationId, contentHash } = props;
  const texts = useAgentsTexts();
  const isEmailRender = useIsEmailWidgetRender();
  const { stepConfirmation, isLoading, shownStatus, problem, isChanged, isOpen, canAct, busyAction, reload, act } = useStepConfirmation(
    port,
    conversationId,
    stepConfirmationId,
    contentHash,
  );
  if (isLoading && stepConfirmation === null) {
    return <WidgetSurfaceSkeleton rowCount={2} testId={`${testId}-loading`} />;
  }
  // a step on the connection owner's own request: only that owner confirms it; everybody else reads a waiting line
  const ownerRequest = binding.onOwnerRequest;
  const isOwnerRequestOfAnother = ownerRequest !== null && !isViewerTheAccount(ownerRequest.ownerAccountId);
  const showsActions = isOpen && interactive && canAct && !isEmailRender && !isOwnerRequestOfAnother;
  const showsResult =
    stepConfirmation !== null &&
    (shownStatus === "EXECUTED" || shownStatus === "FAILED") &&
    stepConfirmation.resultExcerpt !== null &&
    stepConfirmation.resultExcerpt.trim() !== "";
  return (
    <WidgetSurface testId={testId}>
      <div
        className={styles.root}
        data-status={shownStatus ?? "UNKNOWN"}
        data-dimmed={shownStatus !== null && DIMMED_STATUSES.has(shownStatus)}
        aria-busy={busyAction !== null}
      >
        <div className={styles.header}>
          <div className={styles.headerContent}>{header}</div>
          {shownStatus !== null ? (
            <span className={styles.statusChip} data-testid={`${testId}-status`}>
              <WidgetStatusChip tone={STEP_STATUS_CHIP_TONES[shownStatus]} translate={false}>
                {escapePlainTextForText(translateStepStatusLabel(shownStatus, texts))}
              </WidgetStatusChip>
            </span>
          ) : null}
        </div>
        {ownerRequest !== null && !isOwnerRequestOfAnother ? (
          <div className={styles.ownerRequest} data-testid={`${testId}-owner-request`}>
            <Text role="help" weight="medium">
              Once through your own account
            </Text>
            <Text role="caption" color="var(--agents-fg-light)">
              Only you see this.
            </Text>
          </div>
        ) : null}
        <div className={styles.body}>{children}</div>
        {ownerRequest !== null && !isOwnerRequestOfAnother && isOpen ? (
          <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-owner-request-consent`}>
            Only this one step. Nothing is released for the others here, and nothing else of your account is read.
          </Text>
        ) : null}
        {isOwnerRequestOfAnother && isOpen ? (
          <Text
            role="help"
            color="var(--agents-fg-light)"
            replacements={{ owner: ownerRequest?.ownerLabel ?? texts.translate("the owner") }}
            testId={`${testId}-owner-request-waiting`}
          >
            {"Waits for %owner% to confirm it through their own account."}
          </Text>
        ) : null}
        {isChanged && isOpen ? (
          <div className={styles.notice} role="status" data-testid={`${testId}-changed`}>
            <Text role="help">This step changed meanwhile. Check it again before you run it.</Text>
          </div>
        ) : null}
        {shownStatus === "SUPERSEDED" ? (
          <Text role="help" color="var(--agents-fg-light)">
            A newer request replaced this step.
          </Text>
        ) : null}
        <StepConfirmedInChatLine stepConfirmation={stepConfirmation} shownStatus={shownStatus} testId={testId} />
        {showsResult && stepConfirmation?.resultExcerpt ? (
          <div className={styles.result} data-testid={`${testId}-result`}>
            <ModelText role="caption" color="var(--agents-fg-light)" allowNewLines>
              {stepConfirmation.resultExcerpt}
            </ModelText>
          </div>
        ) : null}
        {problem !== null ? (
          <div className={styles.problem} role="alert" data-testid={`${testId}-problem`}>
            <Text role="help" color="var(--agents-fg-light)">
              {problem === "runFailed"
                ? "The step could not be run."
                : problem === "discardFailed"
                  ? "The step could not be discarded."
                  : problem === "bundleChanged"
                    ? "The list changed meanwhile. Review it again before you run it."
                    : "The step could not be loaded."}
            </Text>
            {stepConfirmation === null ? (
              <Button size="small" variant="default" icon="refresh" onClick={reload} testId={`${testId}-retry`}>
                Try again
              </Button>
            ) : null}
          </div>
        ) : null}
        {isOpen && interactive && !canAct && !isEmailRender ? (
          <Text role="help" color="var(--agents-fg-light)">
            This step cannot be confirmed here.
          </Text>
        ) : null}
        <div className={styles.footer}>
          <SnapshotAsOf readAt={binding.readAt} testId={`${testId}-as-of`} />
          {showsActions ? (
            <div className={styles.actions}>
              <Button
                size="small"
                variant="default"
                icon="close"
                onClick={() => void act("discard")}
                disabled={busyAction !== null}
                isLoading={busyAction === "discard"}
                testId={`${testId}-discard`}
              >
                Discard
              </Button>
              <StepRunButton
                label={runLabel}
                icon={runIcon}
                isDestructive={isDestructive}
                isRunning={busyAction === "run"}
                disabled={busyAction !== null}
                onRun={() => void act("run")}
                testId={`${testId}-run`}
              />
            </div>
          ) : null}
        </div>
      </div>
    </WidgetSurface>
  );
};
