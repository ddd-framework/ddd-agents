import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import styles from "./trace-steps.module.scss";

export interface QueuedMessageChipProps {
  /** The queued message, quoted in the chip (above a composer). Without it the chip only says that the message waits. */
  text?: string | null;
  /** The chip stands in a narrow thread (a floating panel). */
  isCompact?: boolean;
  /**
   * The turn is over and took the message up: a quiet label above the message's bubble ("Sent during the run · taken
   * up in this turn") instead of the wait; `text` is only its tooltip.
   */
  wasTakenUp?: boolean;
  className?: string;
}

/**
 * The mark of an owner message sent while a turn runs: the agent reads it at its next step. Under the message in the
 * thread it is one quiet line; with `text` it quotes the message (above a composer).
 */
export const QueuedMessageChip = (props: QueuedMessageChipProps) => {
  const { text, isCompact = false, wasTakenUp = false, className } = props;
  if (wasTakenUp) {
    return (
      <div className={classNames(styles.queued, styles.queuedTakenUp, className)} data-testid="trace-queued-message-taken-up" data-compact={isCompact || undefined} title={text ?? undefined}>
        <Icon name="stepDone" pixelSize={12} />
        <span className={styles.queuedText}>
          {translateText("Sent during the run")}
          {isCompact ? null : <> · {translateText("taken up in this turn")}</>}
        </span>
      </div>
    );
  }
  return (
    <div
      className={classNames(styles.queued, !text && styles.queuedInThread, className)}
      role="status"
      data-testid="trace-queued-message"
      data-compact={isCompact || undefined}
    >
      <Icon name="stepWaiting" pixelSize={13} />
      <span className={styles.queuedText}>
        {text ? (
          <>
            {translateText("Queued:")} <span className={styles.queuedQuote}>{text}</span>
            {isCompact ? null : <> · {translateText("read at the next step")}</>}
          </>
        ) : (
          translateText("Queued · read at the next step")
        )}
      </span>
    </div>
  );
};
