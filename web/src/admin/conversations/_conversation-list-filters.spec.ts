import {
  AGENT_CONVERSATION_LIST_KEYS,
  type AgentConversationListValues,
  buildAgentConversationListArg,
  buildAgentConversationListSearch,
  buildAgentConversationListValues,
  buildAgentConversationMetricsArg,
  readAgentConversationListCost,
  readAgentConversationListIds,
  readAgentConversationListPage,
  readAgentConversationListPeriod,
  readAgentConversationListSegment,
  resolveAgentConversationListPeriod,
  shiftAgentInspectDay,
} from "./conversation-list-filters";

const TODAY = "2026-03-02";

const valuesOf = (values: Partial<AgentConversationListValues> = {}): AgentConversationListValues => ({
  ...(Object.fromEntries(AGENT_CONVERSATION_LIST_KEYS.map((key) => [key, ""])) as AgentConversationListValues),
  ...values,
});

describe("the period of the conversations list", () => {
  it("shifts a day across a month and a leap day without a clock", () => {
    expect(shiftAgentInspectDay("2026-03-02", -6)).toBe("2026-02-24");
    expect(shiftAgentInspectDay("2028-03-01", -1)).toBe("2028-02-29");
    expect(shiftAgentInspectDay("no day", 1)).toBe("");
  });

  it("defaults to the last seven days, today included", () => {
    expect(readAgentConversationListPeriod(valuesOf())).toBe("7d");
    expect(resolveAgentConversationListPeriod(valuesOf(), TODAY)).toEqual({ from: "2026-02-24", to: TODAY });
  });

  it("resolves the named periods on the viewer's day", () => {
    expect(resolveAgentConversationListPeriod(valuesOf({ period: "today" }), TODAY)).toEqual({ from: TODAY, to: TODAY });
    expect(resolveAgentConversationListPeriod(valuesOf({ period: "30d" }), TODAY)).toEqual({ from: "2026-02-01", to: TODAY });
    expect(resolveAgentConversationListPeriod(valuesOf({ period: "all" }), TODAY)).toEqual({});
  });

  it("reads days in the URL as a custom period, even without the period key, and drops a day that is none", () => {
    expect(readAgentConversationListPeriod(valuesOf({ from: "2026-01-05" }))).toBe("custom");
    expect(resolveAgentConversationListPeriod(valuesOf({ from: "2026-01-05", to: "2026-13-40" }), TODAY)).toEqual({ from: "2026-01-05" });
    expect(resolveAgentConversationListPeriod(valuesOf({ period: "custom" }), TODAY)).toEqual({});
  });

  it("lets a named period win over stale days", () => {
    expect(resolveAgentConversationListPeriod(valuesOf({ period: "today", from: "2026-01-05", to: "2026-01-09" }), TODAY)).toEqual({ from: TODAY, to: TODAY });
  });
});

describe("the URL values of the conversations list as a request", () => {
  it("leaves out everything the URL does not name", () => {
    expect(buildAgentConversationListArg(valuesOf({ period: "all" }), { today: TODAY, pageSize: 50 })).toEqual({ limit: 50, offset: 0 });
  });

  it("maps every filter onto its request field", () => {
    const arg = buildAgentConversationListArg(
      valuesOf({
        segment: "WITH_PROBLEMS",
        q: "  ticket 13082 ",
        period: "custom",
        from: "2026-02-01",
        to: "2026-02-14",
        accounts: "12, 7,12",
        spaces: "3",
        purpose: "Support.Ticket",
        states: "RUNNING,FAILED",
        origin: "SCHEDULE",
        model: "model-a",
        tool: "findActivities",
        skill: "Support.Ticket",
        minCost: "0,25",
        evalRuns: "1",
        page: "3",
      }),
      { today: TODAY, pageSize: 25 },
    );
    expect(arg).toEqual({
      from: "2026-02-01",
      to: "2026-02-14",
      accountIds: [12, 7],
      agentSpaceIds: [3],
      runStates: ["RUNNING", "FAILED"],
      purposeName: "Support.Ticket",
      origin: "SCHEDULE",
      modelName: "model-a",
      toolName: "findActivities",
      loadedSkillName: "Support.Ticket",
      minimumCostInUSD: 0.25,
      search: "ticket 13082",
      segment: "WITH_PROBLEMS",
      includeEvalRuns: true,
      limit: 25,
      offset: 50,
    });
  });

  it("lists the runs of evaluation suites only when the URL asks for them", () => {
    const options = { today: TODAY, pageSize: 50 };
    expect(buildAgentConversationListArg(valuesOf({ period: "all" }), options)).not.toHaveProperty("includeEvalRuns");
    expect(buildAgentConversationListArg(valuesOf({ period: "all", evalRuns: "1" }), options)).toEqual({ includeEvalRuns: true, limit: 50, offset: 0 });
    expect(buildAgentConversationListArg(valuesOf({ period: "all", evalRuns: "yes" }), options)).toEqual({ limit: 50, offset: 0 });
    expect(buildAgentConversationMetricsArg(valuesOf({ period: "all", evalRuns: "1" }), TODAY)).toEqual({ includeEvalRuns: true });
  });

  it("drops values the route would refuse, so a hand-edited URL still lists", () => {
    const arg = buildAgentConversationListArg(valuesOf({ period: "all", segment: "EVERYTHING", states: "RUNNING,asleep", accounts: "x,-4,0,9", minCost: "cheap", page: "-2" }), {
      today: TODAY,
      pageSize: 50,
    });
    expect(arg).toEqual({ accountIds: [9], runStates: ["RUNNING"], limit: 50, offset: 0 });
  });

  it("reads the single keys", () => {
    expect(readAgentConversationListSegment("SUB_AGENTS")).toBe("SUB_AGENTS");
    expect(readAgentConversationListSegment("")).toBe("ALL");
    expect(readAgentConversationListIds("4,,4, 5,a")).toEqual([4, 5]);
    expect(readAgentConversationListPage("0")).toBe(1);
    expect(readAgentConversationListPage("7")).toBe(7);
    expect(readAgentConversationListCost("0.10")).toBe(0.1);
    expect(readAgentConversationListCost(".5")).toBe(0.5);
    expect(readAgentConversationListCost("0")).toBeUndefined();
    expect(readAgentConversationListCost("1e3")).toBeUndefined();
  });

  it("asks the metrics with the list's filters and without its page", () => {
    const metricsArg = buildAgentConversationMetricsArg(valuesOf({ period: "today", segment: "RUNNING", page: "4" }), TODAY);
    expect(metricsArg).toEqual({ from: TODAY, to: TODAY, segment: "RUNNING" });
  });
});

describe("a request as URL values", () => {
  it("round-trips a request with a custom period", () => {
    const options = { today: TODAY, pageSize: 25 };
    const arg = buildAgentConversationListArg(
      valuesOf({ segment: "SCHEDULED", q: "report", period: "custom", from: "2026-02-01", to: "2026-02-14", accounts: "12,7", states: "FAILED", minCost: "0.5", evalRuns: "1", page: "2" }),
      options,
    );
    const values = buildAgentConversationListValues(arg);
    expect(values).toEqual(
      valuesOf({ segment: "SCHEDULED", q: "report", period: "custom", from: "2026-02-01", to: "2026-02-14", accounts: "12,7", states: "FAILED", minCost: "0.5", evalRuns: "1", page: "2" }),
    );
    expect(buildAgentConversationListArg(values, options)).toEqual(arg);
  });

  it("names a request without bounds as every period", () => {
    expect(buildAgentConversationListValues({}).period).toBe("all");
    expect(buildAgentConversationListValues({ segment: "ALL" }).segment).toBe("");
  });

  it("writes only the set keys into a link, in the order of the keys", () => {
    expect(buildAgentConversationListSearch({})).toBe("");
    expect(buildAgentConversationListSearch({ q: "a b", segment: "RUNNING", page: "" })).toBe("?segment=RUNNING&q=a+b");
    expect(buildAgentConversationListSearch({ evalRuns: "1", q: "x" })).toBe("?q=x&evalRuns=1");
    expect(buildAgentConversationListValues({}).evalRuns).toBe("");
  });
});
