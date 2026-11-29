import type { ReactNode } from "react";
import type { ConversationTraceRecordChangeOperation } from "../../contract/conversation-trace";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { ChangeSetCard } from "./ChangeSetCard";
import { EntityChip } from "./EntityChip";
import type { TraceChangedRecord } from "./trace-collect";
import { readTraceMoment, useTraceFormat } from "./trace-format";
import { readTraceStateLabel, TraceLink } from "./trace-parts";
import type { TraceEntityDescription, TraceEntityReference, TraceLinkComponent } from "./trace-types";
import styles from "./trace-pane.module.scss";

export interface ChangedRecordsListProps {
  /** The tool calls that changed or deleted records, in the order they are listed (`collectTraceChangedRecords`). */
  records: TraceChangedRecord[];
  /** The list's title. Default: "Records changed". */
  title?: string | null;
  /** The chip of a record a call names; null leaves the reference out. Default: no chips. */
  describeEntity?: (reference: TraceEntityReference) => TraceEntityDescription | null;
  /** The route of a record, for a host that only links (`describeEntity` wins when it names an `href`). */
  buildEntityHref?: (argumentName: string, id: number) => string | null;
  /** The route of the call's step in the host's analysis view; null for none. With it a row offers "Open in analysis". */
  buildStepHref?: (record: TraceChangedRecord) => string | null;
  /** The host's link (an in-app route); a plain anchor otherwise. */
  linkComponent?: TraceLinkComponent;
  /** A quiet line under the list. */
  note?: ReactNode;
  /** A changed record in words (`Support directive 41`) for the before → after card; null keeps table and id. */
  describeRecord?: (tableName: string, recordId: number | null) => string | null;
  className?: string;
}

/** `validUntil` reads "valid until", `isActive` "is active": a stored column name in words. */
export const describeChangedFieldName = (fieldName: string): string =>
  fieldName
    .replace(/_/g, " ")
    .replace(/([a-z0-9])([A-Z])/g, "$1 $2")
    .replace(/([A-Z]+)([A-Z][a-z])/g, "$1 $2")
    .toLowerCase()
    .trim();

/** `SupportDirectives` and 41 read "Support directives 41": a changed record without the host's words. */
export const describeChangedRecord = (tableName: string, recordId: number | null): string => {
  const words = describeChangedFieldName(tableName);
  const label = words.charAt(0).toUpperCase() + words.slice(1);
  return recordId === null ? label : `${label} ${recordId}`;
};

const readRecordOperationLabel = (operation: ConversationTraceRecordChangeOperation): string => {
  if (operation === "CREATED") return translateText("created", undefined, "record-change");
  if (operation === "DELETED") return translateText("deleted", undefined, "record-change");
  return translateText("changed", undefined, "record-change");
};

/**
 * The records a conversation changed, as far as its trace knows them: one row per tool call that changes or deletes
 * data, with the tool in words, when it ran, the chips of the records its arguments name and a link to its step. A
 * call that failed or still waits for the owner's approval is marked, since it changed nothing (yet). Under a call
 * the server captured writes for, its change set lists every record with each field before → after
 * ({@link ChangeSetCard}); a call stored before the capture shows the row only. No undo is offered.
 */
export const ChangedRecordsList = (props: ChangedRecordsListProps) => {
  const { records, title, describeEntity, buildEntityHref, buildStepHref, linkComponent, note, describeRecord, className } = props;
  const format = useTraceFormat();
  if (records.length === 0) return null;
  return (
    <div className={classNames(styles.records, className)} data-testid="trace-changed-records">
      <div className={styles.head}>
        <span className={styles.title}>{title || translateText("Records changed")}</span>
        <span className={styles.grow} />
        <span className={styles.quiet}>{format.number(records.length)}</span>
      </div>
      <ul className={styles.recordsList}>
        {records.map((record) => {
          const startedAt = readTraceMoment(record.startedAt);
          const words = record.toolNameInWords || record.toolName || translateText("Used a tool");
          const stepHref = buildStepHref?.(record) ?? null;
          const chips = record.entityReferences
            .map((reference) => {
              const description = describeEntity?.(reference) ?? null;
              if (description === null) return null;
              return (
                <EntityChip
                  key={`${reference.argumentName}:${reference.id}`}
                  label={description.label}
                  icon={description.icon}
                  href={description.href}
                  argumentName={reference.argumentName}
                  id={reference.id}
                  buildEntityHref={buildEntityHref}
                  linkComponent={linkComponent}
                />
              );
            })
            .filter((chip) => chip !== null);
          const isQuiet = record.state === "failed" || record.state === "waiting" || record.state === "cancelled";
          return (
            <li
              key={record.key}
              className={classNames(styles.record, isQuiet && styles.recordQuiet)}
              data-record-effect={record.effect}
              data-record-state={record.state}
            >
              <div className={styles.recordHead}>
                <Icon name={record.effect === "DELETE" ? "trash" : "toolWrite"} pixelSize={14} className={styles.recordIcon} />
                <span className={styles.recordTitle} title={record.toolName ?? undefined}>
                  {words}
                </span>
                {record.effect === "DELETE" ? (
                  <span className={classNames(styles.mark, styles.markDelete)}>{translateText("deletes data", undefined, "tool-effect")}</span>
                ) : null}
                {record.state === "waiting" ? (
                  <span className={classNames(styles.mark, styles.markWarning)}>{translateText("waits for approval")}</span>
                ) : null}
                {record.state === "failed" ? <span className={classNames(styles.mark, styles.markDanger)}>{readTraceStateLabel("failed")}</span> : null}
                {record.state === "running" || record.state === "cancelled" ? <span className={styles.mark}>{readTraceStateLabel(record.state)}</span> : null}
                <span className={styles.grow} />
                {startedAt !== null ? <span className={styles.recordTime}>{format.time(startedAt)}</span> : null}
              </div>
              {record.line && record.line !== words ? <div className={styles.recordLine}>{record.line}</div> : null}
              {record.recordChanges.length > 0 || record.omittedRecordChangeCount > 0 ? (
                <div className={styles.recordChangeSets}>
                  {record.recordChanges.map((recordChange, recordIndex) => (
                    <ChangeSetCard
                      key={`${recordChange.tableName}:${recordChange.recordId ?? `new-${recordIndex}`}`}
                      title={describeRecord?.(recordChange.tableName, recordChange.recordId) ?? describeChangedRecord(recordChange.tableName, recordChange.recordId)}
                      icon={recordChange.operation === "DELETED" ? "trash" : "toolWrite"}
                      entity={
                        <span
                          className={classNames(
                            styles.mark,
                            recordChange.operation === "CREATED" && styles.markCreated,
                            recordChange.operation === "DELETED" && styles.markDelete,
                          )}
                        >
                          {readRecordOperationLabel(recordChange.operation)}
                        </span>
                      }
                      changes={recordChange.fieldChanges.map((fieldChange) => ({
                        key: fieldChange.fieldName,
                        label: describeChangedFieldName(fieldChange.fieldName),
                        before: fieldChange.before,
                        after: fieldChange.after,
                      }))}
                      note={
                        recordChange.omittedFieldCount > 0
                          ? translateText("%count% more fields", { count: format.number(recordChange.omittedFieldCount) })
                          : undefined
                      }
                    />
                  ))}
                  {record.omittedRecordChangeCount > 0 ? (
                    <span className={styles.recordLine}>
                      {translateText("%count% more records", { count: format.number(record.omittedRecordChangeCount) })}
                    </span>
                  ) : null}
                </div>
              ) : null}
              {chips.length > 0 || stepHref !== null ? (
                <div className={styles.recordFoot}>
                  {chips}
                  {stepHref !== null ? (
                    <TraceLink href={stepHref} linkComponent={linkComponent} className={styles.recordLink} title={translateText("Open this step in the analysis")}>
                      <Icon name="external" pixelSize={12} />
                      {translateText("Open in analysis")}
                    </TraceLink>
                  ) : null}
                </div>
              ) : null}
            </li>
          );
        })}
      </ul>
      {note ? <p className={styles.note}>{note}</p> : null}
    </div>
  );
};
