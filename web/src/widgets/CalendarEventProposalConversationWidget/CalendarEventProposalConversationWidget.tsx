import { useMemo } from "react";
import { textKey } from "../../provider/text-key";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { StepProposalShell } from "../_shared/step-proposal/StepProposalShell";
import { CalendarEventProposalBody } from "./CalendarEventProposalBody/CalendarEventProposalBody";
import { CalendarEventProposalHead } from "./CalendarEventProposalHead/CalendarEventProposalHead";
import { type CalendarEventChangeKind, parseCalendarEventProposalPayload } from "./shared/calendar-event-proposal-payload";

const TEST_ID = "calendar-event-proposal-widget";

/** The run button's label per kind of change. */
const RUN_LABEL: Readonly<Record<CalendarEventChangeKind, string>> = {
  CREATE: textKey("Create the event"),
  UPDATE: textKey("Save the change"),
  DELETE: textKey("Cancel the event"),
};

/**
 * `CalendarEventProposal` (written by the connection gate for `createCalendarEvent`, `updateCalendarEvent` and
 * `cancelCalendarEvent`, never by the model): the event exactly as the step writes it — the calendar, the time, the
 * place, who is told (new invitees marked) and, for a change, what it was — framed by the stored step's Run / Discard
 * (`StepProposalShell`). A cancel is drawn as the destructive step. Bound to an approval request (an unattended run) it
 * only says that it waits for a person's approval.
 */
export const CalendarEventProposalConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  // a stored step: the server's state decides the buttons, not the age of the message
  const interactive = mayUseServerGuardedControls(props);
  const parsedPayload = useMemo(() => parseCalendarEventProposalPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block is bound to no step or names no known change" : undefined,
  );
  if (parsedPayload === null) return null;
  return (
    <StepProposalShell
      binding={parsedPayload.binding}
      runLabel={RUN_LABEL[parsedPayload.changeKind]}
      runIcon={parsedPayload.changeKind === "CREATE" ? "add" : "check"}
      isDestructive={parsedPayload.changeKind === "DELETE"}
      interactive={interactive}
      testId={TEST_ID}
      header={<CalendarEventProposalHead proposal={parsedPayload} testId={TEST_ID} />}
    >
      <CalendarEventProposalBody proposal={parsedPayload} testId={TEST_ID} />
    </StepProposalShell>
  );
};
