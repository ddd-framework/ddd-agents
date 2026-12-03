import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentInspectApi } from "./agent-inspect-api";
import { mapAgentInspectWorkedSubjects, shortAgentInspectSubjectClass } from "./agent-inspect-mappers";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";
import { type AgentInspectSubjectFilter } from "./inspect-scope";
import { readSubjectFilter, WorkedRecordsPanel, writeSubjectFilter } from "./WorkedRecordsPanel";

const wireEntries = {
  workedSubjects: {
    elements: [
      {
        aiConversationId: 40,
        rootConversationId: 40,
        subjectEntityClass: "Shop\\Domain\\Orders\\Order",
        subjectEntityId: 12,
        writeCallCount: 2,
        heldCallCount: 0,
        firstWorkedAt: "2026-12-03 09:00:00",
        lastWorkedAt: "2026-12-03 09:05:00",
        name: "Order 12 of Ada",
        link: "/orders/12",
      },
      { aiConversationId: 41, rootConversationId: 40, subjectEntityClass: "Shop\\Domain\\Customers\\Customer", subjectEntityId: 7, writeCallCount: 0, heldCallCount: 1 },
      { aiConversationId: 40, subjectEntityClass: "", subjectEntityId: 3 },
      { aiConversationId: 40, subjectEntityClass: "Shop\\Domain\\Customers\\Customer", subjectEntityId: 0 },
    ],
  },
};

const Link = ({ href, children, className }: { href: string; children?: ReactNode; className?: string }) => (
  <a href={href} className={className}>
    {children}
  </a>
);

const scopeOf = (workedSubjects: unknown, fields: Partial<AgentInspectScope> = {}): AgentInspectScope =>
  ({
    api: createStaticAgentInspectApi({ workedSubjects: () => workedSubjects as never }),
    conversationId: 40,
    locale: "en",
    linkComponent: Link,
    buildConversationHref: (conversationId: number) => `/conversations/${conversationId}`,
    onlySubject: null,
    showStepsOfSubject: () => undefined,
    ...fields,
  }) as unknown as AgentInspectScope;

const renderPanel = (workedSubjects: unknown, fields: Partial<AgentInspectScope> = {}) =>
  render(
    <TooltipProvider>
      <AgentInspectScopeProvider value={scopeOf(workedSubjects, fields)}>
        <WorkedRecordsPanel />
      </AgentInspectScopeProvider>
    </TooltipProvider>,
  );

describe("worked records", () => {
  it("maps the entries and drops those without a class or a positive id", () => {
    const mapped = mapAgentInspectWorkedSubjects(wireEntries);
    expect(mapped.map((entry) => `${shortAgentInspectSubjectClass(entry.subjectEntityClass)}#${entry.subjectEntityId}`)).toEqual(["Order#12", "Customer#7"]);
    expect(mapped[1]).toMatchObject({ conversationId: 41, writeCallCount: 0, heldCallCount: 1, name: null, link: null });
    expect(mapAgentInspectWorkedSubjects(undefined)).toEqual([]);
  });

  it("shows each record with its link, counts and a sub-agent's mark", () => {
    renderPanel(wireEntries);
    expect(screen.getAllByTestId("agent-worked-record")).toHaveLength(2);
    expect(screen.getByRole("link", { name: "Order 12 of Ada" }).getAttribute("href")).toBe("/orders/12");
    expect(screen.getByText("Customer #7")).toBeTruthy();
    expect(screen.getByText("changed 2×")).toBeTruthy();
    expect(screen.getByText("held 1×")).toBeTruthy();
    expect(screen.getByRole("link", { name: "by a sub-agent" }).getAttribute("href")).toBe("/conversations/41");
  });

  it("labels a kind through the host and filters the trace to a record's steps", () => {
    const showStepsOfSubject = vi.fn<(subject: AgentInspectSubjectFilter | null) => void>();
    renderPanel(wireEntries, { describeSubjectKind: (subjectEntityClass: string) => (subjectEntityClass.endsWith("\\Order") ? "Bestellung" : null), showStepsOfSubject });
    expect(screen.getByText("Bestellung")).toBeTruthy();
    fireEvent.click(screen.getByTestId("agent-worked-record-steps"));
    expect(showStepsOfSubject).toHaveBeenCalledWith({ subjectEntityClass: "Shop\\Domain\\Orders\\Order", subjectEntityId: 12 });
    // a sub-agent's record opens the filter in the sub-agent's conversation
    expect(screen.getByRole("link", { name: "Show steps" }).getAttribute("href")).toBe(`/conversations/41?subject=${encodeURIComponent("Shop\\Domain\\Customers\\Customer#7")}`);
  });

  it("reads and writes the record filter of the URL", () => {
    const subject = { subjectEntityClass: "Shop\\Domain\\Orders\\Order", subjectEntityId: 12 };
    expect(readSubjectFilter(writeSubjectFilter(subject))).toEqual(subject);
    expect(readSubjectFilter("")).toBeNull();
    expect(readSubjectFilter("Order#0")).toBeNull();
    expect(readSubjectFilter("<script>#1")).toBeNull();
  });

  it("says so when no writing call changed a record", () => {
    renderPanel({ workedSubjects: { elements: [] } });
    expect(screen.getByText("No worked records")).toBeTruthy();
  });
});
