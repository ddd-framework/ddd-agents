import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { CapabilityMark } from "../../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { type CalendarTimeFormat, formatCalendarDayTile, readCalendarDayKey } from "../../_shared/calendar/calendar-times";
import { CALENDAR_EVENT_CHANGE_LABEL, formatCalendarEventMoment } from "../shared/calendar-event-moment";
import type { CalendarEventProposalPayload } from "../shared/calendar-event-proposal-payload";
import styles from "./CalendarEventProposalHead.module.scss";

export interface CalendarEventProposalHeadProps {
  proposal: CalendarEventProposalPayload;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/** The fields of a move: the time line is marked as changed when one of them changed. */
const TIME_FIELDS = ["startsAt", "endsAt", "isAllDay"];

/**
 * The proposal's first lines, beside the step's state chip: the date tile of the event's day, the kind of change with
 * the calendar mark and the account, the title (struck through for a cancel) and the day and time.
 */
export const CalendarEventProposalHead = (props: CalendarEventProposalHeadProps) => {
  const { proposal, testId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const format: CalendarTimeFormat = { locale: dateLocale || locale || undefined, timeZone: timeZone || proposal.timeZone || undefined };
  const dayKey = readCalendarDayKey(proposal.startsAt, format);
  const dayTile = dayKey !== null ? formatCalendarDayTile(dayKey, format) : null;
  const eventMoment = formatCalendarEventMoment(proposal.startsAt, proposal.endsAt, proposal.isAllDay, format);
  const isTimeChanged = TIME_FIELDS.some((fieldName) => proposal.changedFields.includes(fieldName));
  return (
    <div className={styles.root} data-change-kind={proposal.changeKind}>
      {dayTile !== null ? (
        <span className={styles.dayTile} data-testid={`${testId}-day-tile`} aria-hidden>
          <span className={styles.month}>{dayTile.month}</span>
          <span className={styles.day}>{dayTile.day}</span>
        </span>
      ) : null}
      <div className={styles.lines}>
        <div className={styles.kicker}>
          <CapabilityMark provider={proposal.provider} capability="CALENDAR" testId={`${testId}-capability`} />
          <Text role="caption" weight="medium" color="var(--agents-fg-light)" testId={`${testId}-kind`}>
            {CALENDAR_EVENT_CHANGE_LABEL[proposal.changeKind]}
          </Text>
          {proposal.connection !== null ? <ConnectionChip name={proposal.connection} provider={proposal.provider} testId={`${testId}-connection`} /> : null}
        </div>
        <span className={styles.title} data-cancelled={proposal.changeKind === "DELETE"}>
          <Text role="body" weight="bold" translate={false} testId={`${testId}-title`}>
            {escapePlainTextForText(proposal.title.trim() !== "" ? proposal.title : "—")}
          </Text>
        </span>
        {eventMoment !== "" ? (
          <span className={styles.moment} data-changed={isTimeChanged} data-testid={`${testId}-time`}>
            <Icon name="clock" size="small" />
            <Text role="help" color="var(--agents-fg-light)" translate={false}>
              {eventMoment}
            </Text>
            {proposal.isAllDay ? (
              <Text role="caption" color="var(--agents-fg-light)">
                All day
              </Text>
            ) : null}
          </span>
        ) : null}
      </div>
    </div>
  );
};
