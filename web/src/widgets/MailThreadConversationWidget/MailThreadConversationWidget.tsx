import { useMemo } from "react";
import { useAgentsTexts } from "../../provider/AgentsProvider";
import { escapePlainTextForText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { canvasForMessageWidget } from "../CanvasLauncherWidget/canvas-for-message-widget";
import { CanvasWidgetSwitch } from "../CanvasLauncherWidget/CanvasWidgetSwitch";
import { MailThreadView } from "./MailThreadView/MailThreadView";
import { exceedsMailThreadInlineLimit, MAIL_THREAD_CANVAS_ID, readMailThreadSenderNames } from "./shared/mail-thread-canvas";
import { parseMailThreadPayload } from "./shared/mail-thread-payload";

const TEST_ID = "mail-thread-widget";

/** The most sender names the canvas card lists. */
const CARD_SENDER_NAMES = 3;

/**
 * `MailThread` (written by the mail tool's thread read, never by the model): one thread to read in the chat, as read at
 * one moment. The subject and the connection head it; the mails follow oldest first, each folded to one line except
 * the newest, which is open with its body and attachments; the owner opens and folds any of them. Bodies are the
 * senders' plain text: links stay text and nothing loads. A link to the thread on the provider's page when the block
 * carries it. No reply button: the agent proposes a reply in its own words.
 *
 * A long thread (more than 3 mails, or a body over about 1 500 characters) opens in the canvas `mailThread` through the
 * `CanvasWidgetSwitch`: on a wide chat a card with the subject, the count and the senders that opens the thread beside
 * the chat; on a narrow one the thread inline with "Open in canvas". The canvas body re-reads the block from its
 * message.
 */
export const MailThreadConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, justDelivered = false, messageId } = props;
  const texts = useAgentsTexts();
  const thread = useMemo(() => parseMailThreadPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    thread === null ? "failed" : "mounted",
    thread === null ? "INVALID_PROP" : undefined,
    thread === null ? "the block carries no mail" : undefined,
  );
  if (thread === null) return null;
  const mailCount = thread.messages.length + thread.omittedMessageCount;
  const cardSubtitle = [
    texts.translate("%count% mail", { count: mailCount }, mailCount === 1 ? "one" : "other"),
    readMailThreadSenderNames(thread, CARD_SENDER_NAMES).join(", "),
  ]
    .filter((part) => part !== "")
    .join(" · ");
  return (
    <CanvasWidgetSwitch
      exceedsInlineLimit={exceedsMailThreadInlineLimit(thread)}
      title={thread.subject !== "" ? escapePlainTextForText(thread.subject) : textKey("Mail thread")}
      translateTitle={thread.subject === ""}
      subtitle={escapePlainTextForText(cardSubtitle)}
      translateSubtitle={false}
      icon="mail"
      justDelivered={justDelivered}
      canvas={canvasForMessageWidget(MAIL_THREAD_CANVAS_ID, messageId, payload)}
      testId={TEST_ID}
      renderInline={() => (
        <WidgetSurface testId={TEST_ID}>
          <MailThreadView thread={thread} testId={TEST_ID} />
        </WidgetSurface>
      )}
    />
  );
};
