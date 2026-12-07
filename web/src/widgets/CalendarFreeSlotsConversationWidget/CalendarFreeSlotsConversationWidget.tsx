import { useMemo, useRef, useState } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { ConnectionWidgetMessage } from "../_shared/connections/ConnectionWidgetMessage";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { SnapshotBody, SnapshotReconnectNotice } from "../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../_shared/connections/use-snapshot-connection";
import { type CalendarTimeFormat, formatCalendarDay, formatCalendarTimeRange, readCalendarDayKey } from "../_shared/calendar/calendar-times";
import { CalendarFreeSlotButton } from "./CalendarFreeSlotButton/CalendarFreeSlotButton";
import { CalendarFreeSlotsTimeline } from "./CalendarFreeSlotsTimeline/CalendarFreeSlotsTimeline";
import { buildCalendarFreeSlotsTimeline } from "./shared/calendar-free-slots-timeline";
import { buildCalendarSlotPickSentence, type CalendarFreeSlot, type CalendarFreeSlotsPayload, parseCalendarFreeSlotsPayload } from "./shared/calendar-free-slots-payload";
import styles from "./CalendarFreeSlotsConversationWidget.module.scss";

const TEST_ID = "calendar-free-slots-widget";

/** A slot as its pill reads it: the day and the time ("Tue, 8 Dec · 13:00 – 14:00"). */
export const formatCalendarSlotLabel = (slot: CalendarFreeSlot, format: CalendarTimeFormat): string =>
  `${formatCalendarDay(readCalendarDayKey(slot.startsAt, format) ?? slot.startsAt, format)} · ${formatCalendarTimeRange(slot.startsAt, slot.endsAt, false, format)}`;

/**
 * `CalendarFreeSlots` (written by `findFreeSlots`, never by the model): free times of one length across the owner's
 * and colleagues' calendars in the owner's time zone — a day timeline (the owner's busy times, the colleagues', the
 * free slots) above the slots as pills with their day (board CWG-05: the tool's recommended slot outlined), and a note
 * naming a calendar whose free/busy could not be read. The owner picks one; the pick is posted as the owner's widget
 * click (`injectSignal`) with the stored sentence the backend reads, and the agent then proposes the event for that
 * time — the pick itself books nothing. Once sent, the picked pill is filled, the others fade and a line names the
 * pick. A connection found expired at the live read dims the stored slots, takes away the pick and offers "Connect
 * again".
 */
export const CalendarFreeSlotsConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const parsedPayload = useMemo(() => parseCalendarFreeSlotsPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block does not decode to free slots" : undefined,
  );
  if (parsedPayload === null) return null;
  return <CalendarFreeSlotsBody freeSlots={parsedPayload} interactive={interactive} />;
};

interface CalendarFreeSlotsBodyProps {
  freeSlots: CalendarFreeSlotsPayload;
  interactive: boolean;
}

const CalendarFreeSlotsBody = ({ freeSlots, interactive }: CalendarFreeSlotsBodyProps) => {
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const isEmailRender = useIsEmailWidgetRender();
  const { injectSignal } = useConversationWidgetContext();
  const snapshotConnection = useSnapshotConnection(freeSlots.connectionId);
  const [pickedSlot, setPickedSlot] = useState<CalendarFreeSlot | null>(null);
  const [pendingSlotIndex, setPendingSlotIndex] = useState<number | null>(null);
  const [sendFailed, setSendFailed] = useState(false);
  const pendingRef = useRef(false);
  const format: CalendarTimeFormat = {
    locale: dateLocale || locale || undefined,
    timeZone: timeZone || freeSlots.timeZone || undefined,
  };
  const canPick = interactive && !isEmailRender && !snapshotConnection.needsReconnect && pickedSlot === null;
  const timeline = buildCalendarFreeSlotsTimeline(freeSlots, format);
  const pickedSlotIndex = pickedSlot === null ? null : freeSlots.slots.findIndex((slot) => slot.startsAt === pickedSlot.startsAt);

  const pick = async (slot: CalendarFreeSlot, slotIndex: number) => {
    if (!canPick || pendingRef.current) return;
    pendingRef.current = true;
    setPendingSlotIndex(slotIndex);
    setSendFailed(false);
    try {
      const accepted = await injectSignal(buildCalendarSlotPickSentence(slot.startsAt));
      if (accepted !== false) setPickedSlot(slot);
      else setSendFailed(true);
    } catch {
      setSendFailed(true);
    } finally {
      pendingRef.current = false;
      setPendingSlotIndex(null);
    }
  };

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <CapabilityMark provider={freeSlots.provider} capability="CALENDAR" testId={`${TEST_ID}-capability`} />
          <div className={styles.headText}>
            {freeSlots.durationMinutes !== null ? (
              <Text
                role="body"
                weight="medium"
                replacements={{ minutes: freeSlots.durationMinutes }}
                context={freeSlots.durationMinutes === 1 ? "one" : "other"}
                testId={`${TEST_ID}-title`}
              >
                {"Free times of %minutes% minute"}
              </Text>
            ) : (
              <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
                Free times
              </Text>
            )}
            {freeSlots.dayStartTime !== null && freeSlots.dayEndTime !== null ? (
              <Text role="caption" color="var(--agents-fg-light)" replacements={{ dayStart: freeSlots.dayStartTime, dayEnd: freeSlots.dayEndTime }} testId={`${TEST_ID}-window`}>
                {"Between %dayStart% and %dayEnd%"}
              </Text>
            ) : null}
            {freeSlots.calendarsConsidered.length > 0 ? (
              <Text
                role="caption"
                color="var(--agents-fg-light)"
                replacements={{ calendars: escapePlainTextForText(freeSlots.calendarsConsidered.join(", ")) }}
                testId={`${TEST_ID}-calendars`}
              >
                {"Calendars checked: %calendars%"}
              </Text>
            ) : null}
          </div>
          {freeSlots.connection !== null ? (
            <ConnectionChip name={freeSlots.connection} provider={freeSlots.provider} address={freeSlots.connectionAddress} testId={`${TEST_ID}-connection`} />
          ) : null}
        </div>
        {freeSlots.unreadableCalendars.length > 0 ? (
          <ConnectionWidgetMessage kind="info" testId={`${TEST_ID}-unreadable`}>
            <Text role="help" replacements={{ calendars: escapePlainTextForText(freeSlots.unreadableCalendars.join(", ")) }}>
              {"Not readable here: %calendars%. The free times consider only the other calendars."}
            </Text>
          </ConnectionWidgetMessage>
        ) : null}
        <CalendarFreeSlotsTimeline
          timeline={timeline}
          format={format}
          otherCalendars={freeSlots.otherCalendars}
          pickedSlotIndex={pickedSlotIndex}
          testId={`${TEST_ID}-timeline`}
        />
        {freeSlots.slots.length === 0 ? (
          <ConnectionWidgetMessage kind="empty" testId={`${TEST_ID}-empty`}>
            <Text role="help">No free time of this length in this range.</Text>
          </ConnectionWidgetMessage>
        ) : (
          <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${TEST_ID}-body`}>
            <ul className={styles.slots} data-testid={`${TEST_ID}-slots`}>
              {freeSlots.slots.map((slot, slotIndex) => (
                <CalendarFreeSlotButton
                  key={slot.startsAt}
                  label={formatCalendarSlotLabel(slot, format)}
                  isRecommended={slot.isRecommended}
                  isPicked={pickedSlot?.startsAt === slot.startsAt}
                  isFaded={pickedSlot !== null && pickedSlot.startsAt !== slot.startsAt}
                  isPending={pendingSlotIndex === slotIndex}
                  isDisabled={!canPick || pendingSlotIndex !== null}
                  onPick={() => void pick(slot, slotIndex)}
                  testId={`${TEST_ID}-slot-${slotIndex}`}
                />
              ))}
            </ul>
          </SnapshotBody>
        )}
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={TEST_ID} />
        {pickedSlot !== null ? (
          <div className={styles.picked} role="status" data-testid={`${TEST_ID}-picked`}>
            <Text role="help" color="var(--agents-fg-light)" replacements={{ slot: escapePlainTextForText(formatCalendarSlotLabel(pickedSlot, format)) }}>
              {"You picked %slot%."}
            </Text>
          </div>
        ) : null}
        {sendFailed ? (
          <div className={styles.problem} role="alert" data-testid={`${TEST_ID}-problem`}>
            <Text role="help" color="var(--agents-fg-light)">
              The choice could not be sent. Try again.
            </Text>
          </div>
        ) : null}
        <div className={styles.footer}>
          <SnapshotAsOf readAt={freeSlots.readAt} testId={`${TEST_ID}-as-of`} />
        </div>
      </div>
    </WidgetSurface>
  );
};
