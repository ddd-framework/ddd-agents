import { notify, WriteAccessProvider } from "@mgamadeus/ddd-admin-ui/logic";
import { staticQueryFailure } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { AdminUiProvider } from "@mgamadeus/ddd-admin-ui/provider";
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { type AgentSchedulesApi, buildAgentSchedulesRequests, createStaticAgentSchedulesApi, type StaticAgentSchedulesData } from "./agent-schedules-api";
import { formatScheduleMoment, isShownScheduleDraftStale, readAgentScheduleApprovalOutcome } from "./agent-schedules-format";
import type { AgentScheduleListItem, AgentScheduleOrderDraft } from "./agent-schedules-types";
import { AgentScheduleOrderDraftPanel } from "./AgentScheduleOrderDraftPanel";
import { AgentSchedulesPanel } from "./AgentSchedulesPanel";
import {
  createScheduleOrderApprovalConversationWidget,
  parseScheduleOrderApprovalPayload,
  type ScheduleOrderApprovalWidgetOptions,
} from "../../admin-chat-widgets/ScheduleOrderApprovalConversationWidget";

/**
 * The approval of a scheduled task's order: the requests of `draft` and `approve`; the draft panel approves exactly the
 * draft it shows (a changed draft is announced, the new one shown only on request); the chat widget prefills the
 * composer and discards after a confirmation; the schedules panel opens the approval for a waiting schedule.
 */

const waitingDraft: AgentScheduleOrderDraft = {
  scheduleId: 12,
  scheduleStatus: "PENDING_APPROVAL",
  title: "Monday tickets",
  task: "Summarise the open tickets.",
  doneCriteria: null,
  cron: "0 8 * * 1",
  oneTimeAt: null,
  startsOnApproval: false,
  timezone: "Europe/Berlin",
  runPurpose: null,
  reportChannel: "CHAT",
  ownerAccountId: 5,
  draftOrderMandateId: 90,
  draftHash: "draft-1",
  permissions: [{ mandateId: 91, actionClass: "CONNECTION_MAIL_SEND", description: "send mail to team@example.org (connection #4)", agentConnectionId: 4, containsExternalRecipients: true }],
  activeOrderMandateId: null,
  activeOrderApprovedAt: null,
  isApprovable: true,
};

const withProviders = (node: ReactNode, confirm: () => Promise<boolean> = async () => true) => (
  <AdminUiProvider confirm={confirm}>{node}</AdminUiProvider>
);

afterEach(() => cleanup());

describe("the requests of the approval", () => {
  it("reads the draft and approves with the hash", () => {
    const requests = buildAgentSchedulesRequests("/api/admin/ai/agentSchedules/");
    expect(requests.draft({ scheduleId: 12 })).toEqual({ url: "/api/admin/ai/agentSchedules/12/draft" });
    expect(requests.approve({ scheduleId: 12, draftHash: "draft-1" })).toEqual({ url: "/api/admin/ai/agentSchedules/12/approve", method: "POST", body: { draftHash: "draft-1" } });
  });

  it("reads the outcome and the staleness", () => {
    expect(readAgentScheduleApprovalOutcome({ approved: true })).toEqual({ kind: "approved" });
    expect(readAgentScheduleApprovalOutcome({ approved: false, refusalReason: "DRAFT_CHANGED" })).toEqual({ kind: "draftChanged" });
    expect(readAgentScheduleApprovalOutcome({ approved: false, refusalReason: "STATUS", refusalText: "Paused." })).toEqual({ kind: "refused", refusalReason: "STATUS", refusalText: "Paused." });
    expect(isShownScheduleDraftStale("draft-1", "draft-2")).toBe(true);
    expect(isShownScheduleDraftStale("draft-1", null)).toBe(false);
    expect(formatScheduleMoment("2026-12-07 07:00:00", "Europe/Berlin", "en-GB")).toContain("08:00");
    expect(formatScheduleMoment("not a date", "UTC", "en-GB")).toBe("");
  });
});

describe("AgentScheduleOrderDraftPanel", () => {
  const apiOf = (data: StaticAgentSchedulesData) => createStaticAgentSchedulesApi(data);

  it("shows the order with the host's words and approves the hash of the draft shown", async () => {
    const approve = vi.fn(async () => ({ approved: true }));
    const onApproved = vi.fn();
    render(
      withProviders(
        <AgentScheduleOrderDraftPanel
          api={apiOf({ draft: () => ({ draft: waitingDraft }), approve })}
          scheduleId={12}
          describeCronSchedule={() => "Every Monday at 08:00"}
          describePermission={(permission) => (permission.actionClass === "CONNECTION_MAIL_SEND" ? { label: "Mail to the team", detail: "Only to the team mailbox" } : null)}
          agentName="Ada"
          onApproved={onApproved}
        />,
      ),
    );
    const panel = document.querySelector("[data-slot='agent-schedule-order-draft']") as HTMLElement;
    expect(panel.textContent).toContain("Summarise the open tickets.");
    expect(panel.textContent).toContain("Every Monday at 08:00");
    expect(panel.textContent).toContain("Standard run");
    expect(panel.textContent).toContain("Mail to the team");
    expect(panel.textContent).toContain("Only to the team mailbox");
    expect(panel.textContent).toContain("Connection #4");
    expect(panel.textContent).not.toContain("send mail to team@example.org");
    expect(panel.textContent).toContain("Ada runs the task exactly as shown.");
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='agent-schedule-order-approve']") as HTMLElement);
    });
    expect(approve).toHaveBeenCalledWith({ scheduleId: 12, draftHash: "draft-1" });
    expect(onApproved).toHaveBeenCalledTimes(1);
  });

  it("names a package permission by its own key and shows the server's limits below it", () => {
    const draft: AgentScheduleOrderDraft = {
      ...waitingDraft,
      permissions: [
        ...(waitingDraft.permissions ?? []),
        { mandateId: 92, actionClass: "TICKET_REPLY", description: "reply to tickets of queue 3", agentConnectionId: null, containsExternalRecipients: false },
      ],
    };
    const describePermission = vi.fn(() => null);
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft }) })} scheduleId={12} describePermission={describePermission} />));
    const items = [...document.querySelectorAll("[data-slot='agent-schedule-order-permissions'] [role='listitem']")].map((item) => item.textContent ?? "");
    expect(items[0]).toContain("Send mail");
    expect(items[0]).toContain("Connection #4");
    expect(items[0]).toContain("External recipients");
    expect(items[0]).toContain("send mail to team@example.org (connection #4)");
    expect(items[1]).toContain("Permission");
    expect(items[1]).toContain("reply to tickets of queue 3");
    expect(describePermission).toHaveBeenCalledWith(expect.objectContaining({ mandateId: 91, actionClass: "CONNECTION_MAIL_SEND", agentConnectionId: 4, containsExternalRecipients: true }));
  });

  it("announces a newer draft than the widget's and shows it only on request, never approving it silently", async () => {
    const approve = vi.fn(async () => ({ approved: true }));
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft: { ...waitingDraft, draftHash: "draft-2" } }), approve })} scheduleId={12} shownDraftHash="draft-1" />));
    expect(document.querySelector("[data-slot='agent-schedule-order-approve']")).toBeNull();
    fireEvent.click(document.querySelector("[data-slot='agent-schedule-order-show-new-draft']") as HTMLElement);
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='agent-schedule-order-approve']") as HTMLElement);
    });
    expect(approve).toHaveBeenCalledWith({ scheduleId: 12, draftHash: "draft-2" });
  });

  it("says so when the server refuses the approval as DRAFT_CHANGED", async () => {
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft: waitingDraft }), approve: async () => ({ approved: false, refusalReason: "DRAFT_CHANGED" }) })} scheduleId={12} />));
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='agent-schedule-order-approve']") as HTMLElement);
    });
    expect(screen.getByText("The draft was changed, please look at it again.")).toBeInTheDocument();
  });

  it("names a refusal by its reason in the package's words, never with the server's English", async () => {
    const notifyError = vi.spyOn(notify, "error").mockImplementation(() => "");
    try {
      const cases: [string | null, string][] = [
        ["NO_DRAFT", "No draft of this task waits for an approval."],
        ["STATUS", "The task cannot be approved in its current state."],
        ["SOMETHING_NEW", "The task could not be approved."],
      ];
      for (const [refusalReason, shownText] of cases) {
        render(
          withProviders(
            <AgentScheduleOrderDraftPanel
              api={apiOf({ draft: () => ({ draft: waitingDraft }), approve: async () => ({ approved: false, refusalReason, refusalText: "Task 12 cannot be approved in status ACTIVE." }) })}
              scheduleId={12}
            />,
          ),
        );
        await act(async () => {
          fireEvent.click(document.querySelector("[data-slot='agent-schedule-order-approve']") as HTMLElement);
        });
        expect(notifyError).toHaveBeenLastCalledWith(shownText);
        cleanup();
      }
    } finally {
      notifyError.mockRestore();
    }
  });

  it("reads a task deleted meanwhile (404) calmly, not as an error", () => {
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => staticQueryFailure({ status: 404, data: { error: "Not found" } }) })} scheduleId={12} />));
    expect(document.querySelector("[data-slot='agent-schedule-order-gone']")).toHaveTextContent("This task no longer exists.");
    expect(screen.queryByText("The order of this task could not be loaded.")).toBeNull();
  });

  it("lists the permissions without list markup the chat's markdown rules would restyle", () => {
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft: waitingDraft }) })} scheduleId={12} />));
    const panel = document.querySelector("[data-slot='agent-schedule-order-draft']") as HTMLElement;
    expect(panel.querySelectorAll("ul, ol, li, p, h1, h2, h3, h4, h5, h6, a")).toHaveLength(0);
    expect(screen.getByRole("list")).toBe(document.querySelector("[data-slot='agent-schedule-order-permissions']"));
    expect(screen.getAllByRole("listitem")).toHaveLength(1);
    expect(screen.getByRole("heading", { level: 4 })).toHaveTextContent("Order of the task");
  });

  it("puts the host's connection line in place of the package's, and keeps the package's without it", () => {
    render(
      withProviders(
        <AgentScheduleOrderDraftPanel
          api={apiOf({ draft: () => ({ draft: waitingDraft }) })}
          scheduleId={12}
          describePermission={() => ({ label: "", connection: "Via the team mailbox" })}
        />,
      ),
    );
    const item = screen.getByRole("listitem");
    expect(item).toHaveTextContent("Send mail");
    expect(item).toHaveTextContent("Via the team mailbox");
    expect(item).not.toHaveTextContent("Connection #4");
    expect(item).toHaveTextContent("send mail to team@example.org (connection #4)");
  });

  it("keeps the button off under a denying write access, and names the owner to anyone else", () => {
    render(
      withProviders(
        <WriteAccessProvider value={{ allowed: false, reason: "Read-only" }}>
          <AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft: waitingDraft }) })} scheduleId={12} />
        </WriteAccessProvider>,
      ),
    );
    expect(document.querySelector("[data-slot='agent-schedule-order-approve']")).toBeDisabled();
    cleanup();
    render(withProviders(<AgentScheduleOrderDraftPanel api={apiOf({ draft: () => ({ draft: waitingDraft }) })} scheduleId={12} viewerAccountId={6} />));
    expect(document.querySelector("[data-slot='agent-schedule-order-approve']")).toBeNull();
    expect(screen.getByText("Only the owner of the task can approve it.")).toBeInTheDocument();
  });
});

describe("the ScheduleOrderApproval chat widget", () => {
  const renderWidget = (
    data: StaticAgentSchedulesData,
    confirm: () => Promise<boolean> = async () => true,
    extraOptions: Partial<ScheduleOrderApprovalWidgetOptions> = {},
    api: AgentSchedulesApi = createStaticAgentSchedulesApi(data),
    messageFlags: { interactive?: boolean; inOpenChat?: boolean } = { interactive: true },
  ) => {
    const prefillComposer = vi.fn();
    const options: ScheduleOrderApprovalWidgetOptions = { api, useViewerAccountId: () => 5, ...extraOptions };
    const Widget = createScheduleOrderApprovalConversationWidget(() => options);
    render(
      withProviders(
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, prefillComposer }}>
          <Widget payload={JSON.stringify({ scheduleId: 12, draftHash: "draft-1" })} {...messageFlags} />
        </ConversationWidgetContext.Provider>,
        confirm,
      ),
    );
    return { prefillComposer };
  };

  it("prefills the composer for a change, without sending", () => {
    const { prefillComposer } = renderWidget({ draft: () => ({ draft: waitingDraft }) });
    fireEvent.click(document.querySelector("[data-slot='schedule-order-approval-change']") as HTMLElement);
    expect(prefillComposer).toHaveBeenCalledWith("Please change the task: ");
  });

  it("discards the task only after the confirmation", async () => {
    const remove = vi.fn(async () => ({ actionTaken: "HARD_DELETE" }));
    renderWidget({ draft: () => ({ draft: waitingDraft }), remove }, async () => false);
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='schedule-order-approval-discard']") as HTMLElement);
    });
    expect(remove).not.toHaveBeenCalled();
    cleanup();
    renderWidget({ draft: () => ({ draft: waitingDraft }), remove });
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='schedule-order-approval-discard']") as HTMLElement);
    });
    expect(remove).toHaveBeenCalledWith({ scheduleId: 12 });
    await waitFor(() => expect(document.querySelector("[data-slot='schedule-order-approval-discarded']")).not.toBeNull());
  });

  it("does not discard a task that was approved meanwhile, deciding on the stored state", async () => {
    const remove = vi.fn(async () => ({ actionTaken: "HARD_DELETE" }));
    const confirm = vi.fn(async () => true);
    const baseApi = createStaticAgentSchedulesApi({ draft: () => ({ draft: waitingDraft }), remove });
    const api: AgentSchedulesApi = {
      ...baseApi,
      useAgentScheduleOrderDraftQuery: (arg, queryOptions) => ({
        ...baseApi.useAgentScheduleOrderDraftQuery(arg, queryOptions),
        refetch: () => ({ unwrap: async () => ({ draft: { ...waitingDraft, scheduleStatus: "ACTIVE" } }) }),
      }),
    };
    renderWidget({}, confirm, {}, api);
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='schedule-order-approval-discard']") as HTMLElement);
    });
    expect(confirm).not.toHaveBeenCalled();
    expect(remove).not.toHaveBeenCalled();
  });

  it("asks before a discard in words that fit a task that ran before", async () => {
    const confirm = vi.fn(async () => false);
    renderWidget({ draft: () => ({ draft: waitingDraft }) }, confirm);
    await act(async () => {
      fireEvent.click(document.querySelector("[data-slot='schedule-order-approval-discard']") as HTMLElement);
    });
    expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ description: "The task is deleted and does not run any more." }));
  });

  it("keeps its buttons in an older reply of an open chat while the task waits, and drops them once it no longer waits", () => {
    const data: StaticAgentSchedulesData = { draft: () => ({ draft: waitingDraft }) };
    const api = createStaticAgentSchedulesApi(data);
    renderWidget(data, undefined, {}, api, { interactive: false, inOpenChat: true });
    expect(document.querySelector("[data-slot='schedule-order-approval-discard']")).not.toBeNull();
    expect(document.querySelector("[data-slot='agent-schedule-order-approve']")).not.toBeDisabled();
    cleanup();
    renderWidget({ draft: () => ({ draft: { ...waitingDraft, scheduleStatus: "ACTIVE" } }) }, undefined, {}, undefined, { interactive: false, inOpenChat: true });
    expect(document.querySelector("[data-slot='schedule-order-approval-discard']")).toBeNull();
    cleanup();
    renderWidget(data, undefined, {}, api, { interactive: false, inOpenChat: false });
    expect(document.querySelector("[data-slot='schedule-order-approval-discard']")).toBeNull();
  });

  it("shows Change and Discard to the owner only", () => {
    renderWidget({ draft: () => ({ draft: waitingDraft }) }, undefined, { useViewerAccountId: () => 6 });
    expect(document.querySelector("[data-slot='schedule-order-approval-change']")).toBeNull();
    expect(document.querySelector("[data-slot='schedule-order-approval-discard']")).toBeNull();
    cleanup();
    renderWidget({ draft: () => ({ draft: waitingDraft }) }, undefined, { useViewerAccountId: () => null });
    expect(document.querySelector("[data-slot='schedule-order-approval-discard']")).not.toBeNull();
  });

  it("calls the host's permission hook with the block's task and prefers its words", () => {
    const useDescribePermission = vi.fn((scheduleId: number) => () => ({ label: `Hook words for ${scheduleId}`, connection: "Team mailbox" }));
    renderWidget({ draft: () => ({ draft: waitingDraft }) }, undefined, {
      useDescribePermission,
      describePermission: () => ({ label: "Static words" }),
    });
    expect(useDescribePermission).toHaveBeenCalledWith(12);
    const item = screen.getByRole("listitem");
    expect(item).toHaveTextContent("Hook words for 12");
    expect(item).toHaveTextContent("Team mailbox");
    expect(item).not.toHaveTextContent("Static words");
    cleanup();
    renderWidget({ draft: () => ({ draft: waitingDraft }) }, undefined, { describePermission: () => ({ label: "Static words" }) });
    expect(screen.getByRole("listitem")).toHaveTextContent("Static words");
  });

  it("parses the block", () => {
    expect(parseScheduleOrderApprovalPayload(JSON.stringify({ scheduleId: "12", draftHash: "h" }))).toEqual({ scheduleId: 12, draftHash: "h" });
    expect(parseScheduleOrderApprovalPayload(JSON.stringify({ scheduleId: 12 }))).toBeNull();
    expect(parseScheduleOrderApprovalPayload("[]")).toBeNull();
  });
});

describe("AgentSchedulesPanel and a schedule waiting for approval", () => {
  it("titles the approval dialog with the task's id when it has no label", async () => {
    const item: AgentScheduleListItem = { schedule: { id: 12, title: null, task: "", schedule: "0 8 * * 1", status: "PENDING_APPROVAL" }, label: "", timezone: "Europe/Berlin" };
    const api = createStaticAgentSchedulesApi({ list: () => ({ items: [item] }), draft: () => ({ draft: waitingDraft }) });
    render(withProviders(<AgentSchedulesPanel api={api} />));
    fireEvent.click(document.querySelector("[data-slot='agent-schedule-review']") as HTMLElement);
    await waitFor(() => expect(screen.getByRole("dialog")).toHaveTextContent("#12"));
  });

  it("opens the approval in a dialog", async () => {
    const item: AgentScheduleListItem = { schedule: { id: 12, title: "Monday tickets", task: "Summarise the open tickets.", schedule: "0 8 * * 1", status: "PENDING_APPROVAL" }, label: "Monday tickets", timezone: "Europe/Berlin" };
    const api = createStaticAgentSchedulesApi({ list: () => ({ items: [item] }), draft: () => ({ draft: waitingDraft }) });
    render(withProviders(<AgentSchedulesPanel api={api} />));
    expect(screen.getByText("Waiting for approval")).toBeInTheDocument();
    fireEvent.click(document.querySelector("[data-slot='agent-schedule-review']") as HTMLElement);
    await waitFor(() => expect(document.querySelector("[data-slot='agent-schedule-approval-dialog'] [data-slot='agent-schedule-order-draft']")).not.toBeNull());
  });
});
