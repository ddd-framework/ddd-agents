import { Icon, Text } from "../../../provider/components";
import React, { memo } from "react";
import styles from "./ConversationSpaceMoveMarker.module.scss";
import { textKey } from "../../../provider/text-key";
import { useMessageTimeFormat } from "../../ConversationMessageList/message-times";
import { parseSpaceMoveLine } from "./space-move-line";

export interface ConversationSpaceMoveMarkerProps {
  /** The stored text of the move's timeline line (`Conversation moved from "<from>" to "<to>".`). */
  lineText: string;
  /** When the line was written (ms); given, the marker names its clock time. */
  moment?: number | null;
}

/**
 * Centered marker in the chat timeline where the conversation was moved into another space: "Moved from <space> to
 * <space>", in the person's language, kept on reload (a stored row the model never reads). A line whose text gives no
 * names degrades to "Moved to another space". It takes the look of the call marker (its design roles).
 */
export const ConversationSpaceMoveMarker = memo(({ lineText, moment = null }: ConversationSpaceMoveMarkerProps) => {
  const timeFormat = useMessageTimeFormat();
  const { fromSpaceName, toSpaceName } = parseSpaceMoveLine(lineText);
  const markerLabel =
    fromSpaceName !== null && toSpaceName !== null ? textKey("Moved from %fromSpace% to %toSpace%") : textKey("Moved to another space");

  return (
    <div className={styles.markerRow} data-testid="conversation-space-move-marker">
      <span className={styles.markerChip}>
        <span className={styles.markerIcon}>
          <Icon name="arrowRight" />
        </span>
        <Text role="caption" replacements={{ fromSpace: fromSpaceName ?? "", toSpace: toSpaceName ?? "" }}>
          {markerLabel}
        </Text>
        {moment !== null && (
          <time className={styles.markerTime} dateTime={new Date(moment).toISOString()} title={timeFormat.exact(moment)}>
            <Text role="caption" translate={false}>
              {timeFormat.time(moment)}
            </Text>
          </time>
        )}
      </span>
    </div>
  );
});
