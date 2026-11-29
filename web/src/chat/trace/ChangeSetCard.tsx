import { type ReactNode, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon, type AgentsIconName } from "../../provider/components";
import { translateText } from "../../provider/environment";
import stepStyles from "./trace-steps.module.scss";
import styles from "./trace-agents.module.scss";

export interface ChangeSetChange {
  /** A stable key; default: the row's position. */
  key?: string;
  /** The field's name, in the reader's language. */
  label: string;
  /** The value before; null or absent for a field that had none. */
  before?: string | null;
  /** The value after; null or absent for a field that was cleared. */
  after?: string | null;
}

export interface ChangeSetCardProps {
  /** What was changed ("Ride changed"), in the reader's language. */
  title: string;
  icon?: AgentsIconName;
  /** The chip of the changed record (`EntityChip`). */
  entity?: ReactNode;
  changes: ChangeSetChange[];
  /** A quiet line under the rows (who changed it, when). */
  note?: ReactNode;
  /** Takes the change back; without it no Undo button. A promise keeps the button disabled until it settles. */
  onUndo?: () => void | Promise<void>;
  /** The change was taken back: the card says so and offers no Undo. */
  isUndone?: boolean;
  /** Further controls beside Undo (a link to the record's history). */
  actions?: ReactNode;
  className?: string;
}

/**
 * What a turn changed on one record: a row per field with the old value struck through and the new one highlighted,
 * and an Undo button when the host can take the change back.
 */
export const ChangeSetCard = (props: ChangeSetCardProps) => {
  const { title, icon = "toolWrite", entity, changes, note, onUndo, isUndone = false, actions, className } = props;
  const [isUndoPending, setIsUndoPending] = useState(false);
  const handleUndo = async () => {
    if (!onUndo) return;
    setIsUndoPending(true);
    try {
      await onUndo();
    } finally {
      setIsUndoPending(false);
    }
  };
  return (
    <div className={classNames(styles.changeSet, isUndone && styles.changeSetPending, className)} data-testid="trace-change-set" data-undone={isUndone || undefined}>
      <div className={styles.changeSetHead}>
        <Icon name={icon} pixelSize={15} className={stepStyles.rowIcon} />
        <span className={styles.changeSetTitle}>{title}</span>
        {entity}
        <span className={styles.changeSetGrow} />
        {isUndone ? <span className={stepStyles.badge}>{translateText("Undone")}</span> : null}
      </div>
      <dl className={styles.changes}>
        {changes.map((change, index) => {
          const hasBefore = change.before != null && change.before !== "";
          const hasAfter = change.after != null && change.after !== "";
          return (
            <div key={change.key ?? index} style={{ display: "contents" }} data-testid="trace-change">
              <dt className={styles.changeName}>{change.label}</dt>
              <dd className={classNames(styles.changeValue, hasBefore ? styles.changeOld : styles.changeUnchanged)}>
                {hasBefore ? (
                  <>
                    <span className={stepStyles.visuallyHidden}>{translateText("Before:")} </span>
                    {change.before}
                  </>
                ) : (
                  "—"
                )}
              </dd>
              <dd className={classNames(styles.changeValue, styles.changeArrow)} aria-hidden>
                →
              </dd>
              <dd className={classNames(styles.changeValue, hasAfter ? styles.changeNew : styles.changeUnchanged)}>
                {hasAfter ? (
                  <>
                    <span className={stepStyles.visuallyHidden}>{translateText("After:")} </span>
                    {change.after}
                  </>
                ) : (
                  "—"
                )}
              </dd>
            </div>
          );
        })}
      </dl>
      {note || onUndo || actions ? (
        <div className={styles.changeSetFoot}>
          {note ? <span className={styles.changeSetNote}>{note}</span> : null}
          <span className={styles.changeSetGrow} />
          {actions}
          {onUndo && !isUndone ? (
            <button type="button" className={stepStyles.stopButton} disabled={isUndoPending} onClick={() => void handleUndo()}>
              <Icon name="undo" pixelSize={13} />
              {translateText("Undo")}
            </button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
};
