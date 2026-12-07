import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { type CalendarTimeFormat, formatCalendarDayRange } from "../../_shared/calendar/calendar-times";
import type { CalendarAgendaPayload } from "../shared/calendar-agenda-payload";

/** The headline in the owner's words with the dates ("This week · Mon, 7 Dec – Sun, 13 Dec"); null without such words. */
export const formatCalendarAgendaTitle = (agenda: CalendarAgendaPayload, format: CalendarTimeFormat): string | null => {
  if (agenda.title === null) return null;
  const range = formatCalendarDayRange(agenda.fromTime, agenda.toTime, format);
  return range !== "" ? `${agenda.title} · ${range}` : agenda.title;
};

export interface CalendarAgendaTitleProps {
  agenda: CalendarAgendaPayload;
  format: CalendarTimeFormat;
  weight: "medium" | "bold";
  testId: string;
}

/** The agenda's headline: the owner's words with the dates as written, else "Events" with the dates (translated). */
export const CalendarAgendaTitle = (props: CalendarAgendaTitleProps) => {
  const { agenda, format, weight, testId } = props;
  const ownerTitle = formatCalendarAgendaTitle(agenda, format);
  return ownerTitle !== null ? (
    <Text role="body" weight={weight} translate={false} testId={testId}>
      {escapePlainTextForText(ownerTitle)}
    </Text>
  ) : (
    <Text role="body" weight={weight} replacements={{ range: formatCalendarDayRange(agenda.fromTime, agenda.toTime, format) }} testId={testId}>
      {"Events %range%"}
    </Text>
  );
};
