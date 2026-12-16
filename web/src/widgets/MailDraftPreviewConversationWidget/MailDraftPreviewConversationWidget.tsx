import { useMemo } from "react";
import { textKey } from "../../provider/text-key";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { StepProposalShell } from "../_shared/step-proposal/StepProposalShell";
import { parseMailDraftPreviewPayload } from "./mail-draft-preview-payload";
import { MailDraftPreviewAwaitingApproval } from "./MailDraftPreviewAwaitingApproval/MailDraftPreviewAwaitingApproval";
import { MailDraftPreviewBody } from "./MailDraftPreviewBody/MailDraftPreviewBody";
import { MailDraftPreviewHead } from "./MailDraftPreviewHead/MailDraftPreviewHead";
import { MailDraftPreviewWithSendButton } from "./MailDraftPreviewWithSendButton/MailDraftPreviewWithSendButton";

/** The widget's root QA test id; every part is `mail-draft-preview-widget-<part>`. */
const MAIL_DRAFT_PREVIEW_TEST_ID = "mail-draft-preview-widget";

/**
 * `MailDraftPreview` (written by the mail tool and the connection gate, never by the model): the exact mail of a send
 * step — the connection's chip, the thread a reply answers, the recipients, the subject and the body as markdown, so a
 * list or a small table reads as one; a long body folds with "Show more".
 *
 * Bound to a stored step (`stepConfirmationId` + `contentHash`, the send step held for the owner's click): drawn in the
 * `StepProposalShell` — the step's state, Run ("Send") and Discard through the step-confirmation port, no chat message.
 * The step's life is the stored step's state (the shell's chip): a discarded, expired, replaced or failed step dims
 * the mail. Its buttons follow the stored step in an open chat, whatever the message's age (`mayUseServerGuardedControls`). Bound to an approval request (a run without the owner): the mail with "Awaiting approval" and the note
 * that it goes out only after a person approved exactly this mail.
 *
 * Unbound `DRAFT` (the gate's preview when the owner confirms in words): ONE send button; its click posts the button's
 * label — translated, as the owner reads it — as the owner's message (`sendMessageToChat`), which is the confirmation.
 * The button stays, disabled and busy, once the host accepted the send, and goes away when a later row carries the
 * `SENT` preview of the same `contentHash`. Without a click it is shown only while the message is interactive and no
 * later owner message answered it (the owner typed past it or confirmed in words).
 *
 * `SENT`: the mail went out; a "Sent" chip and its moment, no button. `SAVED`: `draftMail` saved it as a draft; a
 * "Saved as draft" chip, the line that nothing was sent and the link to the draft, no button. A block without a
 * recipient renders nothing.
 */
export const MailDraftPreviewConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false, messageId } = props;
  const parsedPayload = useMemo(() => parseMailDraftPreviewPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no recipient" : undefined,
  );
  if (parsedPayload === null) return null;
  if (parsedPayload.binding !== null && parsedPayload.status === "DRAFT" && parsedPayload.binding.stepConfirmationId === null) {
    return <MailDraftPreviewAwaitingApproval preview={parsedPayload} testId={MAIL_DRAFT_PREVIEW_TEST_ID} />;
  }
  if (parsedPayload.binding !== null && parsedPayload.status === "DRAFT") {
    return (
      <StepProposalShell
        binding={parsedPayload.binding}
        runLabel={textKey("Send")}
        runIcon="arrowRight"
        interactive={mayUseServerGuardedControls(props)}
        testId={MAIL_DRAFT_PREVIEW_TEST_ID}
        header={<MailDraftPreviewHead preview={parsedPayload} testId={MAIL_DRAFT_PREVIEW_TEST_ID} />}
      >
        <MailDraftPreviewBody preview={parsedPayload} testId={MAIL_DRAFT_PREVIEW_TEST_ID} showsHead={false} />
      </StepProposalShell>
    );
  }
  return <MailDraftPreviewWithSendButton preview={parsedPayload} interactive={interactive} messageId={messageId} testId={MAIL_DRAFT_PREVIEW_TEST_ID} />;
};
