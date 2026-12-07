import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Text } from "../../../provider/components";
import { readServerMoment } from "../step-proposal/step-confirmation-state";

export interface SnapshotAsOfProps {
  /** When the data was read (ISO 8601 with offset, the block's `readAt`); nothing is shown without it. */
  readAt: string | null | undefined;
  testId: string;
}

/** The moment as the owner reads it: date and time in the space's time zone and locale. */
export const formatSnapshotMoment = (moment: number, locale: string | undefined, timeZone: string | undefined): string => {
  try {
    return new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone }).format(moment);
  } catch {
    return new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(moment);
  }
};

/**
 * The "as of" line of a snapshot widget: what it shows was read at this moment (a mailbox, a calendar changes after
 * it). Every connection snapshot shows it in its footer.
 */
export const SnapshotAsOf = (props: SnapshotAsOfProps) => {
  const { readAt, testId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const moment = readServerMoment(readAt);
  if (moment === null) return null;
  const readMoment = formatSnapshotMoment(moment, dateLocale || locale || undefined, timeZone || undefined);
  return (
    <Text role="caption" color="var(--agents-fg-light)" replacements={{ readMoment }} testId={testId}>
      {"As of %readMoment%"}
    </Text>
  );
};
