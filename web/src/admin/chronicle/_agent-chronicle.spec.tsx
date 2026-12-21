import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it } from "vitest";
import { type AgentChronicleApi, buildAgentChronicleRequests, chronicleNodesQueryOptionsOf, createStaticAgentChronicleApi } from "./agent-chronicle-api";
import { chronicleAreaLabelOf, chronicleFactGroups, chronicleIntervalOf, isoWeekOf } from "./agent-chronicle-format";
import type { ChronicleNodesArg } from "./agent-chronicle-types";
import { AgentChronicleEntryScreen } from "./AgentChronicleEntryScreen";
import { AgentChronicleScreen } from "./AgentChronicleScreen";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;

const identity = (text: string) => text;

const chronicleApi = (listArgs: ChronicleNodesArg[] = []) =>
  createStaticAgentChronicleApi({
    areas: () => ({ chronicleAreas: { elements: [{ name: "OVERALL" }, { name: "SALES_LEADS", description: "Leads." }] }, timezone: "Europe/Berlin" }),
    list: (arg) => {
      listArgs.push(arg);
      return { chronicleNodes: { elements: [{ id: 41, area: "OVERALL", periodType: "DAY", periodFrom: "2026-11-25", periodTo: "2026-11-25", headline: "A quiet day", importance: 2, attention: { items: ["look at #812"] } }] } };
    },
    entry: ({ chronicleNodeId }) => ({
      chronicleNode: {
        id: chronicleNodeId,
        area: "OVERALL",
        periodType: "WEEK",
        periodFrom: "2026-11-23",
        periodTo: "2026-11-29",
        headline: "A busy week",
        summaryText: "## Course\nOrders went up.",
        importance: 3,
        facts: { elements: [{ key: "SALES_LEADS.leads", label: "SALES_LEADS: leads created", value: 14 }] },
        references: { elements: [{ kind: "ORDER", recordId: 812, label: "Order 812" }, { kind: "CHRONICLE_NODE", recordId: 40, label: "SALES_LEADS WEEK" }] },
      },
    }),
  });

describe("chronicle reads", () => {
  it("asks for one area and interval, newest first, with one row more than the page", () => {
    expect(chronicleNodesQueryOptionsOf({ area: "SALES", interval: "WEEK", top: 51, skip: 50 })).toEqual({
      filters: "area eq 'SALES' and periodType eq 'WEEK'",
      orderBy: "periodFrom desc,id desc",
      top: 51,
      skip: 50,
    });
    expect(chronicleNodesQueryOptionsOf({ area: null, interval: "DAY", top: 1, skip: 0 }).filters).toBe("periodType eq 'DAY'");
    expect(buildAgentChronicleRequests("/api/admin/ai/chronicleNodes/").entry({ chronicleNodeId: 7 }).url).toBe("/api/admin/ai/chronicleNodes/7");
  });

  it("words areas, intervals, weeks and the facts of an overall entry", () => {
    expect(chronicleAreaLabelOf("SALES_LEADS", identity)).toBe("Sales leads");
    expect(chronicleAreaLabelOf("SALES_LEADS", identity, () => "Leads")).toBe("Leads");
    expect(chronicleIntervalOf("YEAR")).toBe("YEAR");
    expect(chronicleIntervalOf("FORTNIGHT")).toBe("DAY");
    expect(isoWeekOf(new Date(Date.UTC(2026, 10, 25)))).toBe(48);
    const groups = chronicleFactGroups([{ key: "SALES.orders" }, { key: "orders" }, { key: "SALES.refunds" }], ["SALES"]);
    expect(groups.map((group) => [group.area, group.facts.length])).toEqual([["SALES", 2], [null, 1]]);
  });
});

describe("chronicle screens", () => {
  it("lists the entries of the first readable area with its tabs", () => {
    const listArgs: ChronicleNodesArg[] = [];
    render(withProviders(<AgentChronicleScreen api={chronicleApi(listArgs)} buildEntryHref={(id) => `/chronicle/${id}`} />));
    expect(screen.getByText("A quiet day").closest("a")?.getAttribute("href")).toBe("/chronicle/41");
    expect(screen.getAllByText("Sales leads").length).toBeGreaterThan(0);
    expect(listArgs[0]).toEqual({ area: "OVERALL", interval: "DAY", top: 51, skip: 0 });
  });

  it("shows one entry with its numbers per area and its records", () => {
    render(withProviders(<AgentChronicleEntryScreen api={chronicleApi()} chronicleNodeId={42} listHref="/chronicle" buildReferenceHref={(kind, id) => (kind === "ORDER" ? `/orders/${id}` : null)} buildEntryHref={(id) => `/chronicle/${id}`} />));
    expect(screen.getByText("A busy week")).toBeTruthy();
    expect(screen.getByText("leads created")).toBeTruthy();
    expect(screen.getByText("Order 812").closest("a")?.getAttribute("href")).toBe("/orders/812");
    expect(screen.getByText("SALES_LEADS WEEK").closest("a")?.getAttribute("href")).toBe("/chronicle/40");
  });

  it("shows not found for an id that is no number", () => {
    render(withProviders(<AgentChronicleEntryScreen api={chronicleApi()} chronicleNodeId={null} listHref="/chronicle" />));
    expect(screen.getAllByText("Chronicle entry not found.").length).toBeGreaterThan(0);
  });

  it("says not found in its own words when the API answers 404, never the API's English text", () => {
    const apiText = "Chronicle entry #1 not found or not readable for this account (listChronicleNodes lists the readable ones)";
    const notFoundApi: AgentChronicleApi = {
      ...chronicleApi(),
      useChronicleNodeQuery: (() => ({ currentData: undefined, isError: true, error: { status: 404, data: { error: apiText } } })) as unknown as AgentChronicleApi["useChronicleNodeQuery"],
    };
    render(withProviders(<AgentChronicleEntryScreen api={notFoundApi} chronicleNodeId={1} listHref="/chronicle" />));
    expect(screen.getAllByText("Chronicle entry not found.").length).toBeGreaterThan(0);
    expect(screen.queryByText(apiText)).toBeNull();
  });
});
