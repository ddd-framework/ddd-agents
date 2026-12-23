import { useMemo, useRef, useState } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Button, Icon, Text } from "../../provider/components";
import { escapePlainTextForText, translateText } from "../../provider/environment";
import { AgentsLink } from "../../provider/link-navigation";
import { textKey } from "../../provider/text-key";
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
import { type CalendarTimeFormat, formatCalendarDay, formatCalendarTimeRange, readCalendarDayKey, readSafeWebLink } from "../_shared/calendar/calendar-times";
import {
  buildCalendarInvitationAnswerSentence,
  CALENDAR_INVITATION_ANSWERS,
  type CalendarInvitation,
  type CalendarInvitationAnswer,
  type CalendarInvitationsPayload,
  parseCalendarInvitationsPayload,
} from "./shared/calendar-invitations-payload";
import styles from "./CalendarInvitationsConversationWidget.module.scss";

const TEST_ID = "calendar-invitations-widget";

/** The button of each answer: its label, icon and variant. */
const ANSWER_BUTTONS: Readonly<Record<CalendarInvitationAnswer, { label: string; icon: "check" | "help" | "close"; variant: "primary" | "default" }>> = {
  accepted: { label: textKey("Accept", "calendar-invitation"), icon: "check", variant: "primary" },
  tentative: { label: textKey("Maybe", "calendar-invitation"), icon: "help", variant: "default" },
  declined: { label: textKey("Decline", "calendar-invitation"), icon: "close", variant: "default" },
};

/** The line once an answer was sent. */
const ANSWERED_LABEL: Readonly<Record<CalendarInvitationAnswer, string>> = {
  accepted: textKey("You accepted"),
  tentative: textKey("You answered maybe"),
  declined: textKey("You declined"),
};

/** When an invitation is: its day and time ("Tue 8 Dec · 10:00 – 11:30"), a day for an all-day event. */
export const formatCalendarInvitationTime = (invitation: CalendarInvitation, format: CalendarTimeFormat): string => {
  const dayKey = readCalendarDayKey(invitation.startsAt, format);
  const timeRange = formatCalendarTimeRange(invitation.startsAt, invitation.endsAt, invitation.isAllDay, format);
  if (dayKey === null) return timeRange;
  const day = formatCalendarDay(dayKey, format);
  return invitation.isAllDay || timeRange === "" ? day : `${day} · ${timeRange}`;
};

/**
 * `CalendarInvitations` (written by `listCalendarInvitations`, never by the model): the owner's open invitations of a
 * range — per invitation the title, the time in the owner's time zone, the place, who invites, a series once with its
 * open dates, and three answers (Accept, Maybe, Decline). The texts are written by others: shown as plain text. A click
 * posts the stored sentence as the owner's widget click (`injectSignal`); the agent then proposes the answer, which the
 * owner confirms — the click itself answers nothing. Once sent, the row shows the answer and the other rows stay
 * answerable. A connection found expired at the live read dims the stored rows, takes away the answers and offers
 * "Connect again".
 */
export const CalendarInvitationsConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const parsedPayload = useMemo(() => parseCalendarInvitationsPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block does not decode to invitations" : undefined,
  );
  if (parsedPayload === null) return null;
  return <CalendarInvitationsBody invitations={parsedPayload} interactive={interactive} />;
};

interface CalendarInvitationsBodyProps {
  invitations: CalendarInvitationsPayload;
  interactive: boolean;
}

const CalendarInvitationsBody = ({ invitations, interactive }: CalendarInvitationsBodyProps) => {
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const isEmailRender = useIsEmailWidgetRender();
  const { injectSignal } = useConversationWidgetContext();
  const snapshotConnection = useSnapshotConnection(invitations.connectionId);
  const [answersByEventId, setAnswersByEventId] = useState<Readonly<Record<string, CalendarInvitationAnswer>>>({});
  const [pendingEventId, setPendingEventId] = useState<string | null>(null);
  const [sendFailed, setSendFailed] = useState(false);
  const pendingRef = useRef(false);
  const format: CalendarTimeFormat = {
    locale: dateLocale || locale || undefined,
    timeZone: timeZone || invitations.timeZone || undefined,
  };
  const canAnswer = interactive && !isEmailRender && !snapshotConnection.needsReconnect;

  const answer = async (invitation: CalendarInvitation, responseStatus: CalendarInvitationAnswer) => {
    if (!canAnswer || pendingRef.current || answersByEventId[invitation.eventId] !== undefined) return;
    pendingRef.current = true;
    setPendingEventId(invitation.eventId);
    setSendFailed(false);
    try {
      const accepted = await injectSignal(buildCalendarInvitationAnswerSentence(invitation.eventId, responseStatus));
      if (accepted !== false) setAnswersByEventId((answers) => ({ ...answers, [invitation.eventId]: responseStatus }));
      else setSendFailed(true);
    } catch {
      setSendFailed(true);
    } finally {
      pendingRef.current = false;
      setPendingEventId(null);
    }
  };

  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <CapabilityMark provider={invitations.provider} capability="CALENDAR" testId={`${TEST_ID}-capability`} />
          <div className={styles.headText}>
            {invitations.title !== null ? (
              <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
                {escapePlainTextForText(invitations.title)}
              </Text>
            ) : (
              <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
                Open invitations
              </Text>
            )}
          </div>
          {invitations.connection !== null ? (
            <ConnectionChip name={invitations.connection} provider={invitations.provider} address={invitations.connectionAddress} testId={`${TEST_ID}-connection`} />
          ) : null}
        </div>
        {invitations.invitations.length === 0 ? (
          <ConnectionWidgetMessage kind="empty" testId={`${TEST_ID}-empty`}>
            <Text role="help">No open invitation in this range.</Text>
          </ConnectionWidgetMessage>
        ) : (
          <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${TEST_ID}-body`}>
            <ul className={styles.list} data-testid={`${TEST_ID}-invitations`}>
              {invitations.invitations.map((invitation, invitationIndex) => (
                <CalendarInvitationRow
                  key={invitation.eventId}
                  invitation={invitation}
                  format={format}
                  answered={answersByEventId[invitation.eventId] ?? null}
                  isPending={pendingEventId === invitation.eventId}
                  isDisabled={!canAnswer || pendingEventId !== null}
                  onAnswer={(responseStatus) => void answer(invitation, responseStatus)}
                  testId={`${TEST_ID}-invitation-${invitationIndex}`}
                />
              ))}
            </ul>
          </SnapshotBody>
        )}
        {invitations.hasMore ? (
          <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-more`}>
            The range holds more open invitations than shown here.
          </Text>
        ) : null}
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={TEST_ID} />
        {sendFailed ? (
          <div className={styles.problem} role="alert" data-testid={`${TEST_ID}-problem`}>
            <Text role="help" color="var(--agents-fg-light)">
              The choice could not be sent. Try again.
            </Text>
          </div>
        ) : null}
        <div className={styles.footer}>
          <SnapshotAsOf readAt={invitations.readAt} testId={`${TEST_ID}-as-of`} />
        </div>
      </div>
    </WidgetSurface>
  );
};

interface CalendarInvitationRowProps {
  invitation: CalendarInvitation;
  format: CalendarTimeFormat;
  /** The answer sent for this invitation, or null. */
  answered: CalendarInvitationAnswer | null;
  isPending: boolean;
  isDisabled: boolean;
  onAnswer: (responseStatus: CalendarInvitationAnswer) => void;
  testId: string;
}

/** One invitation: title, time, place, who invites, a series' open dates, the link to the event and the three answers. */
const CalendarInvitationRow = (props: CalendarInvitationRowProps) => {
  const { invitation, format, answered, isPending, isDisabled, onAnswer, testId } = props;
  const webLink = readSafeWebLink(invitation.webLink);
  const organizerLabel = invitation.organizerName ?? invitation.organizer;
  return (
    <li className={styles.row} data-answered={answered ?? undefined} data-testid={testId}>
      <Text role="help" weight="medium" translate={false} testId={`${testId}-title`}>
        {escapePlainTextForText(invitation.title.trim() !== "" ? invitation.title : "—")}
      </Text>
      <div className={styles.facts}>
        <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-time`}>
          {formatCalendarInvitationTime(invitation, format)}
        </Text>
        {invitation.location !== null ? (
          <span className={styles.fact} data-testid={`${testId}-location`}>
            <Icon name="location" size="small" />
            <Text role="caption" color="var(--agents-fg-light)" translate={false}>
              {escapePlainTextForText(invitation.location)}
            </Text>
          </span>
        ) : null}
        {organizerLabel !== null ? (
          <Text role="caption" color="var(--agents-fg-light)" replacements={{ organizer: escapePlainTextForText(organizerLabel) }} testId={`${testId}-organizer`}>
            {"Invited by %organizer%"}
          </Text>
        ) : null}
        {invitation.isRecurring ? (
          <Text
            role="caption"
            color="var(--agents-fg-light)"
            replacements={{ count: invitation.occurrenceCount }}
            context={invitation.occurrenceCount === 1 ? "one" : "other"}
            testId={`${testId}-series`}
          >
            {"Series · %count% open date"}
          </Text>
        ) : null}
        {invitation.attendeeCount > 1 ? (
          <Text role="caption" color="var(--agents-fg-light)" replacements={{ count: invitation.attendeeCount }} context="other" testId={`${testId}-attendees`}>
            {"%count% attendee"}
          </Text>
        ) : null}
        {webLink !== null ? (
          <AgentsLink className={styles.link} href={webLink} data-testid={`${testId}-open`}>
            <Icon name="external" size="small" />
            <Text role="caption">Open in the calendar</Text>
          </AgentsLink>
        ) : null}
      </div>
      {answered !== null ? (
        <div className={styles.answered} role="status" data-testid={`${testId}-answered`}>
          <Text role="help" color="var(--agents-fg-light)">
            {ANSWERED_LABEL[answered]}
          </Text>
        </div>
      ) : (
        <div className={styles.answers}>
          {CALENDAR_INVITATION_ANSWERS.map((responseStatus) => (
            <Button
              key={responseStatus}
              size="small"
              variant={ANSWER_BUTTONS[responseStatus].variant}
              icon={ANSWER_BUTTONS[responseStatus].icon}
              disabled={isDisabled}
              isLoading={isPending}
              onClick={() => onAnswer(responseStatus)}
              testId={`${testId}-${responseStatus}`}
              translate={false}
            >
              {/* the answer to the invitation (attend or not), never the answer to a call */}
              {translateText(ANSWER_BUTTONS[responseStatus].label, undefined, "calendar-invitation")}
            </Button>
          ))}
        </div>
      )}
    </li>
  );
};
