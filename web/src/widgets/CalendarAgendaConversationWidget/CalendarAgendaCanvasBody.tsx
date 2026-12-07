import { useMemo } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Text } from "../../provider/components";
import type { CanvasBodyProps } from "../../renderer/canvas/canvas-body-props";
import { useAnchorWidgetPayload } from "../../renderer/canvas/use-anchor-widget-payload";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { CalendarAgendaWeeks } from "./CalendarAgendaWeeks/CalendarAgendaWeeks";
import { CALENDAR_AGENDA_WIDGET_TYPE, parseCalendarAgendaPayload } from "./shared/calendar-agenda-payload";
import { CalendarAgendaTitle } from "./CalendarAgendaTitle/CalendarAgendaTitle";
import styles from "./CalendarAgendaCanvasBody.module.scss";

const TEST_ID = "calendar-agenda-widget-canvas";

/**
 * The `calendarAgenda` canvas body: re-reads the `CalendarAgenda` fence of the anchor message and shows the agenda in
 * week columns with the room of the pane — the head (calendar mark, the range, the connection), the weeks and the
 * "as of" line of the read.
 */
export const CalendarAgendaCanvasBody = ({ canvas, anchorMessageMarkdown }: CanvasBodyProps) => {
  const payload = useAnchorWidgetPayload(canvas, anchorMessageMarkdown, CALENDAR_AGENDA_WIDGET_TYPE);
  const agenda = useMemo(() => (payload === undefined ? null : parseCalendarAgendaPayload(payload)), [payload]);
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  if (agenda === null) return null;
  const format = { locale: dateLocale || locale || undefined, timeZone: timeZone || agenda.timeZone || undefined };
  return (
    <div className={styles.root} data-testid={TEST_ID}>
      <div className={styles.head}>
        <CapabilityMark provider={agenda.provider} capability="CALENDAR" testId={`${TEST_ID}-capability`} />
        <CalendarAgendaTitle agenda={agenda} format={format} weight="bold" testId={`${TEST_ID}-title`} />
        {agenda.connection !== null ? (
          <ConnectionChip name={agenda.connection} provider={agenda.provider} address={agenda.connectionAddress} testId={`${TEST_ID}-connection`} />
        ) : null}
      </div>
      <CalendarAgendaWeeks agenda={agenda} format={format} testId={TEST_ID} />
      {agenda.hasMore ? (
        <Text role="help" color="var(--agents-fg-light)" replacements={{ count: agenda.events.length }} testId={`${TEST_ID}-has-more`}>
          {"Only the first %count% events of this range are shown."}
        </Text>
      ) : null}
      <div className={styles.footer}>
        <SnapshotAsOf readAt={agenda.readAt} testId={`${TEST_ID}-as-of`} />
      </div>
    </div>
  );
};
