import { useMemo, useState } from "react";
import { Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { WidgetSurface } from "../_shared/modern";
import { WidgetStatusChip } from "../_shared/modern";
import { WidgetLabel } from "../_shared/WidgetLabel";
import { type MailSignatureVariant, parseMailSignatureProposalPayload } from "./mail-signature-proposal-payload";
import styles from "./MailSignatureProposalConversationWidget.module.scss";

const TEST_ID = "mail-signature-proposal-widget";

/** One variant: its lines as a block, how many mails carry it, its differences to the proposed one. */
const VariantBlock = (props: { variant: MailSignatureVariant; mailsRead: number; testId: string }) => {
  const { variant, mailsRead, testId } = props;
  return (
    <div className={variant.isProposed ? `${styles.variant} ${styles.variantProposed}` : styles.variant} data-testid={testId}>
      <div className={styles.variantHead}>
        {variant.isProposed ? <WidgetStatusChip tone="success">{textKey("Proposal")}</WidgetStatusChip> : null}
        <Text role="caption" color="var(--agents-fg-light)" replacements={{ count: variant.mailsCarryingIt, total: mailsRead }} testId={`${testId}-evidence`}>
          {"In %count% of %total% mails"}
        </Text>
      </div>
      <div className={styles.lines} data-testid={`${testId}-lines`}>
        {variant.lines.join("\n")}
      </div>
      {variant.differences.length > 0 ? (
        <div className={styles.differences} data-testid={`${testId}-differences`}>
          {variant.differences.map((difference, differenceIndex) => (
            <div key={`${differenceIndex}-${difference}`} className={difference.startsWith("+") ? styles.added : styles.removed}>
              <Text role="caption" translate={false}>
                {escapePlainTextForText(difference)}
              </Text>
            </div>
          ))}
        </div>
      ) : null}
    </div>
  );
};

/**
 * `MailSignatureProposal` (written by `deriveMailSignature`, never by the model; RB AV-28): the closing block found in
 * the owner's sent mails. The proposed variant line by line with how many mails carry it, then "not found" (what no
 * mail carries, never filled in) and the provider's own signature; the other variants fold under "Other variants" with
 * their differences (`+` / `-`). Every line is a line of a sent mail: plain text, never translated. The connection's
 * chip and the "as of" line frame it. A block without a variant renders nothing.
 */
export const MailSignatureProposalConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const proposal = useMemo(() => parseMailSignatureProposalPayload(payload), [payload]);
  const [showsOtherVariants, setShowsOtherVariants] = useState(false);
  useReportWidgetRenderStatus(
    proposal === null ? "failed" : "mounted",
    proposal === null ? "INVALID_PROP" : undefined,
    proposal === null ? "the block carries no variant" : undefined,
  );
  if (proposal === null) return null;
  const [firstVariant, ...otherVariants] = proposal.variants;
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <WidgetLabel replacements={{ count: proposal.mailsRead }}>{textKey("Signature proposal from %count% mails")}</WidgetLabel>
          {proposal.connection !== null || proposal.connectionAddress !== null ? (
            <ConnectionChip
              name={proposal.connection ?? proposal.connectionAddress ?? ""}
              address={proposal.address !== "" ? proposal.address : proposal.connectionAddress}
              provider={proposal.provider}
              testId={`${TEST_ID}-connection`}
            />
          ) : null}
        </div>
        {firstVariant !== undefined ? <VariantBlock variant={firstVariant} mailsRead={proposal.mailsRead} testId={`${TEST_ID}-variant-0`} /> : null}
        {proposal.notFound.length > 0 ? (
          <div className={styles.notFound} data-testid={`${TEST_ID}-not-found`}>
            <WidgetStatusChip tone="neutral">{textKey("Not found")}</WidgetStatusChip>
            <Text role="caption" color="var(--agents-fg-light)" replacements={{ parts: proposal.notFound.join(", ") }}>
              {"%parts% are in none of your mails and are not proposed."}
            </Text>
          </div>
        ) : null}
        {proposal.providerSignatureText !== null ? (
          <div className={styles.provider} data-testid={`${TEST_ID}-provider`}>
            <Text role="caption" weight="medium" color="var(--agents-fg-light)">
              {"Signature stored in the mailbox"}
            </Text>
            <div className={styles.lines}>{proposal.providerSignatureText}</div>
          </div>
        ) : null}
        {otherVariants.length > 0 ? (
          <div className={styles.others}>
            <button
              type="button"
              className={styles.toggle}
              aria-expanded={showsOtherVariants}
              onClick={() => setShowsOtherVariants((wasShown) => !wasShown)}
              data-testid={`${TEST_ID}-others-toggle`}
            >
              <Text role="caption" weight="medium" color="var(--agents-fg-light)" replacements={{ count: otherVariants.length }}>
                {showsOtherVariants ? "Hide other variants" : "Other variants (%count%)"}
              </Text>
            </button>
            {showsOtherVariants
              ? otherVariants.map((variant, variantIndex) => (
                  <VariantBlock key={variantIndex} variant={variant} mailsRead={proposal.mailsRead} testId={`${TEST_ID}-variant-${variantIndex + 1}`} />
                ))
              : null}
          </div>
        ) : null}
        <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-honesty`}>
          {"Nothing made up: every line is written like this in your sent mails."}
        </Text>
        <SnapshotAsOf readAt={proposal.readAt} testId={`${TEST_ID}-as-of`} />
      </div>
    </WidgetSurface>
  );
};
