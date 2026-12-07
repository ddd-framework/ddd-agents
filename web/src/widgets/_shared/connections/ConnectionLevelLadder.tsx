import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { CONNECTION_LADDER_LABEL, CONNECTION_LADDER_LEVELS, connectionLevelRank } from "./connection-values";
import styles from "./connections.module.scss";

export interface ConnectionLevelLadderProps {
  /** The level the connection allows here now. */
  currentLevel: string;
  /** The level the step needs; null = no step (an overview row). */
  neededLevel?: string | null;
  /** The highest level the application offers; rungs above it are shown as unavailable. */
  highestAllowedLevel?: string | null;
  /** The root's QA test id; each rung is `<testId>-<LEVEL>`. */
  testId: string;
}

/**
 * The levels of a capability as a ladder of ticks (Read, Drafts, Change, Delete, Send, Rule): filled up to the level now,
 * the level a step needs outlined, the rungs between them hatched (what the step lacks, board CWG-12), rungs above the application's ceiling dimmed. The words carry the meaning; the
 * marks only repeat it, and each rung says its state to a screen reader.
 */
export const ConnectionLevelLadder = (props: ConnectionLevelLadderProps) => {
  const { currentLevel, neededLevel = null, highestAllowedLevel = null, testId } = props;
  const texts = useAgentsTexts();
  const currentRank = connectionLevelRank(currentLevel);
  const neededRank = connectionLevelRank(neededLevel);
  const ceilingRank = highestAllowedLevel === null ? CONNECTION_LADDER_LEVELS.length : connectionLevelRank(highestAllowedLevel);
  return (
    <ol className={styles.ladder} data-testid={testId}>
      {CONNECTION_LADDER_LEVELS.map((level) => {
        const rank = connectionLevelRank(level);
        const state = rank <= currentRank ? "granted" : rank === neededRank ? "needed" : rank > ceilingRank ? "unavailable" : "open";
        const stateText =
          state === "granted"
            ? texts.translate("allowed")
            : state === "needed"
              ? texts.translate("needed for this step")
              : state === "unavailable"
                ? texts.translate("not offered")
                : texts.translate("not allowed");
        return (
          <li
            key={level}
            className={styles.rung}
            data-state={state}
            data-gap={(state === "open" || state === "needed") && rank > currentRank && neededRank > currentRank && rank <= neededRank ? true : undefined}
            data-testid={`${testId}-${level}`}
          >
            <span className={styles.tick} aria-hidden />
            <Text role="caption" translate={false} textAlign="center">
              {escapePlainTextForText(texts.translate(CONNECTION_LADDER_LABEL[level]))}
            </Text>
            <span className={styles.visuallyHidden}>{stateText}</span>
          </li>
        );
      })}
    </ol>
  );
};
