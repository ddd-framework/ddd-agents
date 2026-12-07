import { useMemo } from "react";
import type { CanvasBodyProps } from "../../renderer/canvas/canvas-body-props";
import { useAnchorWidgetPayload } from "../../renderer/canvas/use-anchor-widget-payload";
import { MailThreadView } from "./MailThreadView/MailThreadView";
import { MAIL_THREAD_WIDGET_TYPE, parseMailThreadPayload } from "./shared/mail-thread-payload";
import styles from "./MailThreadCanvasBody.module.scss";

/**
 * The `mailThread` canvas body: re-reads the `MailThread` fence of the anchor message (nothing was stored for it but
 * the pointer) and shows the same thread with room to read, scrollable. Renders nothing when the anchor message no
 * longer carries the fence.
 */
export const MailThreadCanvasBody = ({ canvas, anchorMessageMarkdown }: CanvasBodyProps) => {
  const payload = useAnchorWidgetPayload(canvas, anchorMessageMarkdown, MAIL_THREAD_WIDGET_TYPE);
  const thread = useMemo(() => (payload === undefined ? null : parseMailThreadPayload(payload)), [payload]);
  if (thread === null) return null;
  return (
    <div className={styles.canvas} data-testid="mail-thread-widget-canvas">
      <div className={styles.scroll}>
        <div className={styles.content}>
          <MailThreadView thread={thread} testId="mail-thread-widget-canvas" />
        </div>
      </div>
    </div>
  );
};
