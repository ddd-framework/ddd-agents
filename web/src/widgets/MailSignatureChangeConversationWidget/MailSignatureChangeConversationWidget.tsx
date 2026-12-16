import { useMemo } from "react";
import { Icon, Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { MailSignaturePreview } from "../_shared/mail-signature/MailSignaturePreview";
import { StepProposalShell } from "../_shared/step-proposal/StepProposalShell";
import { type MailSignatureChangePayload, parseMailSignatureChangePayload } from "./mail-signature-change-payload";
import styles from "./MailSignatureChangeConversationWidget.module.scss";

const TEST_ID = "mail-signature-change-widget";

/** The first lines beside the step's state chip: the kind, the connection's chip and the send-as address. */
const MailSignatureChangeHead = (props: { change: MailSignatureChangePayload }) => {
  const { change } = props;
  return (
    <div className={styles.head}>
      <span className={styles.kind} data-testid={`${TEST_ID}-kind`}>
        <Icon name={change.changeKind === "REVERT" ? "undo" : "edit"} size="small" />
        <Text role="caption" weight="medium" color="var(--agents-fg-light)">
          {change.changeKind === "REVERT" ? textKey("Restore a signature") : textKey("Set the signature")}
        </Text>
      </span>
      {change.connection !== null ? (
        <ConnectionChip name={change.connection} provider={change.provider} address={change.connectionAddress} testId={`${TEST_ID}-connection`} />
      ) : null}
      {change.address !== "" ? (
        <Text role="caption" color="var(--agents-fg-light)" replacements={{ address: change.address }} translate testId={`${TEST_ID}-address`}>
          {"Send as %address%"}
        </Text>
      ) : null}
    </div>
  );
};

/** One row of the facts under the sides: the label (a text key) and its value (a text key as well). */
const FactRow = (props: { label: string; value: string; testId: string }) => (
  <div className={styles.fact} data-testid={props.testId}>
    <dt>
      <Text role="caption" color="var(--agents-fg-light)">
        {props.label}
      </Text>
    </dt>
    <dd>
      <Text role="caption" weight="medium">
        {props.value}
      </Text>
    </dd>
  </div>
);

/**
 * `MailSignatureChange` (written by `setMailSignature` for the owner's yes, never by the model): the signature
 * step exactly as it will run — before (text, or "none yet") and after (as a light mail program draws it, its text form
 * below), where it is stored (in Gmail and here, or only here), that it is appended once to the agent's mails above a
 * quote, and the way back (the earlier version, in the connection's "Signature" section). Inside the proposal frame
 * (`StepProposalShell`: the state, Run "Set the signature" / "Restore the signature", Discard). A block bound to
 * nothing renders nothing.
 */
export const MailSignatureChangeConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  // a stored step: the server's state decides the buttons, not the age of the message
  const interactive = mayUseServerGuardedControls(props);
  const change = useMemo(() => parseMailSignatureChangePayload(payload), [payload]);
  useReportWidgetRenderStatus(
    change === null ? "failed" : "mounted",
    change === null ? "INVALID_PROP" : undefined,
    change === null ? "the block is bound to no step or carries no signature" : undefined,
  );
  if (change === null) return null;
  return (
    <StepProposalShell
      binding={change.binding}
      runLabel={change.changeKind === "REVERT" ? textKey("Restore the signature") : textKey("Set the signature")}
      runIcon="check"
      interactive={interactive}
      testId={TEST_ID}
      header={<MailSignatureChangeHead change={change} />}
    >
      <div className={styles.body}>
        <div className={styles.sides}>
          <div className={styles.before} data-testid={`${TEST_ID}-before`}>
            <Text role="caption" weight="medium" color="var(--agents-fg-light)">
              {"Before"}
            </Text>
            {change.beforeText !== null ? (
              <div className={styles.beforeText}>{change.beforeText}</div>
            ) : (
              <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-before-none`}>
                {"No signature yet"}
              </Text>
            )}
          </div>
          <span className={styles.arrow} aria-hidden>
            <Icon name="chevronRight" size="small" color="var(--agents-fg-light)" />
          </span>
          <div className={styles.after} data-testid={`${TEST_ID}-after`}>
            <Text role="caption" weight="medium" color="var(--agents-fg-light)">
              {"After"}
            </Text>
            <MailSignaturePreview html={change.afterHtml} text={change.afterText} mode="light" testId={`${TEST_ID}-after-preview`} />
            {change.afterHtml !== null ? <MailSignaturePreview html={null} text={change.afterText} mode="text" testId={`${TEST_ID}-after-text`} /> : null}
          </div>
        </div>
        <dl className={styles.facts}>
          <FactRow
            label={textKey("Where")}
            value={change.source === "GMAIL" ? textKey("In Gmail under “Send as” and here") : textKey("Only here; the mailbox stays unchanged")}
            testId={`${TEST_ID}-where`}
          />
          <FactRow label={textKey("Appended")} value={textKey("Once to every mail the agent writes, above a quote")} testId={`${TEST_ID}-appended`} />
          <FactRow label={textKey("Way back")} value={textKey("The earlier version, in the connection under “Signature”")} testId={`${TEST_ID}-way-back`} />
        </dl>
        {change.logoFileReference !== null ? (
          <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${TEST_ID}-logo`}>
            {escapePlainTextForText(change.logoFileReference)}
          </Text>
        ) : null}
      </div>
    </StepProposalShell>
  );
};
