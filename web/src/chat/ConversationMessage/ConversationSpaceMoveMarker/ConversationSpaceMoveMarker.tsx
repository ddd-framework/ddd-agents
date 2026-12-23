import { Icon, Text } from "../../../provider/components";
import React, { memo, useEffect, useState } from "react";
import { getAgentsEnvironment } from "../../../provider/environment";
import styles from "./ConversationSpaceMoveMarker.module.scss";
import { textKey } from "../../../provider/text-key";
import { useMessageTimeFormat } from "../../ConversationMessageList/message-times";
import { parseSpaceMoveLine, type SpaceMoveLineSpace } from "./space-move-line";

export interface ConversationSpaceMoveMarkerProps {
  /** The stored text of the move's timeline line (`Conversation moved from "<from>" to "<to>".`, on newer lines its data block after it). */
  lineText: string;
  /** When the line was written (ms); given, the marker names its clock time. */
  moment?: number | null;
}

/**
 * The name of one side of the move as the reader sees it today: the application's current display name of the space
 * (`AgentsEnvironment.readAgentSpaceName`, by the key the line's data block stores — the same hook the header of a
 * widget of another space reads), else the stored name. A line without a data block, a space unknown to the reader
 * (the hook answers no name) or a failed read keep the stored name.
 */
export const useSpaceMoveDisplayName = (space: SpaceMoveLineSpace | null | undefined, storedName: string | null): string | null => {
  const agentSpaceKey = space?.agentSpaceKey ?? null;
  const [currentName, setCurrentName] = useState<string | null>(null);

  useEffect(() => {
    setCurrentName(null);
    const readAgentSpaceName = getAgentsEnvironment().readAgentSpaceName;
    if (agentSpaceKey === null || readAgentSpaceName === undefined) return undefined;
    const controller = new AbortController();
    readAgentSpaceName(agentSpaceKey, controller.signal)
      .then((name) => {
        if (!controller.signal.aborted && typeof name === "string" && name.trim() !== "") setCurrentName(name);
      })
      .catch(() => undefined);
    return () => controller.abort();
  }, [agentSpaceKey]);

  return currentName ?? storedName;
};

/**
 * Centered marker in the chat timeline where the conversation was moved into another space: "Moved from <space> to
 * <space>", in the person's language, kept on reload (a stored row the model never reads). The names are the spaces'
 * current names for the reader ({@link useSpaceMoveDisplayName}), else the names stored with the line. A line whose text
 * gives no names degrades to "Moved to another space". It takes the look of the call marker (its design roles).
 */
export const ConversationSpaceMoveMarker = memo(({ lineText, moment = null }: ConversationSpaceMoveMarkerProps) => {
  const timeFormat = useMessageTimeFormat();
  const spaceMoveLine = parseSpaceMoveLine(lineText);
  const fromSpaceName = useSpaceMoveDisplayName(spaceMoveLine.fromSpace, spaceMoveLine.fromSpaceName);
  const toSpaceName = useSpaceMoveDisplayName(spaceMoveLine.toSpace, spaceMoveLine.toSpaceName);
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
