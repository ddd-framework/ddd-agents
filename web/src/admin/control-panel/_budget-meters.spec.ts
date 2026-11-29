import { describe, expect, it } from "vitest";
import { budgetMeterLevelOf, buildBudgetMeterView, buildBudgetMeterViews } from "./budget-meters";

describe("budget meters", () => {
  it("names the level of a spend against its cap", () => {
    expect(budgetMeterLevelOf(10, null)).toBe("none");
    expect(budgetMeterLevelOf(10, 0)).toBe("none");
    expect(budgetMeterLevelOf(null, 100)).toBe("none");
    expect(budgetMeterLevelOf(79.99, 100)).toBe("normal");
    expect(budgetMeterLevelOf(80, 100)).toBe("warning");
    expect(budgetMeterLevelOf(99.99, 100)).toBe("warning");
    expect(budgetMeterLevelOf(100, 100)).toBe("over");
    expect(budgetMeterLevelOf(250, 100)).toBe("over");
  });

  it("fills a capped meter by its share of the cap, at most completely", () => {
    const half = buildBudgetMeterView({ kind: "ACCOUNT", accountId: 7, spentInUSD: 25, capInUSD: 50 }, 400);
    expect(half.shareOfCap).toBe(0.5);
    expect(half.fillFraction).toBe(0.5);
    expect(half.level).toBe("normal");
    const over = buildBudgetMeterView({ kind: "TOTAL", spentInUSD: 150, capInUSD: 100 }, 150);
    expect(over.shareOfCap).toBe(1.5);
    expect(over.fillFraction).toBe(1);
    expect(over.level).toBe("over");
  });

  it("fills a meter without a cap by its share of the total spend", () => {
    const account = buildBudgetMeterView({ kind: "ACCOUNT", accountId: 1, spentInUSD: 18.6311 }, 448.5454);
    expect(account.capInUSD).toBeNull();
    expect(account.shareOfCap).toBeNull();
    expect(account.shareOfTotal).toBeCloseTo(0.0415, 4);
    expect(account.fillFraction).toBeCloseTo(0.0415, 4);
    expect(account.level).toBe("none");
    expect(account.key).toBe("ACCOUNT_1");
  });

  it("draws the total without a cap as full when something was spent, and takes a cap of 0 as no cap", () => {
    expect(buildBudgetMeterView({ kind: "TOTAL", spentInUSD: 448.5454 }, 448.5454).fillFraction).toBe(1);
    expect(buildBudgetMeterView({ kind: "TOTAL", spentInUSD: 0 }, 0).fillFraction).toBe(0);
    expect(buildBudgetMeterView({ kind: "TOTAL", spentInUSD: 5, capInUSD: 0 }, 5).capInUSD).toBeNull();
    expect(buildBudgetMeterView({ kind: "TOTAL", spentInUSD: 448.5454 }, 448.5454).shareOfTotal).toBeNull();
  });

  it("keeps a cap without a spend and a blank label out of the figures", () => {
    const view = buildBudgetMeterView({ kind: "SCHEDULED_RUNS", capInUSD: 20, label: "  " }, 100);
    expect(view.spentInUSD).toBeNull();
    expect(view.capInUSD).toBe(20);
    expect(view.shareOfCap).toBeNull();
    expect(view.level).toBe("none");
    expect(view.label).toBeNull();
  });

  it("lists the total and the scheduled runs first, then the accounts by spend", () => {
    const views = buildBudgetMeterViews({
      hasCaps: false,
      elements: [
        { kind: "ACCOUNT", accountId: 1, spentInUSD: 18.63 },
        { kind: "SCHEDULED_RUNS", spentInUSD: 0.17 },
        { kind: "ACCOUNT", accountId: 7, spentInUSD: 428.4 },
        { kind: "TOTAL", spentInUSD: 448.55 },
      ],
    });
    expect(views.general.map((view) => view.kind)).toEqual(["TOTAL", "SCHEDULED_RUNS"]);
    expect(views.accounts.map((view) => view.accountId)).toEqual([7, 1]);
    expect(views.accounts[0]?.shareOfTotal).toBeCloseTo(428.4 / 448.55, 6);
    expect(views.hasCaps).toBe(false);
  });

  it("knows caps from the answer's mark or from a meter that names one", () => {
    expect(buildBudgetMeterViews({ hasCaps: true, elements: [] }).hasCaps).toBe(true);
    expect(buildBudgetMeterViews({ elements: [{ kind: "TOTAL", spentInUSD: 1, capInUSD: 10 }] }).hasCaps).toBe(true);
    expect(buildBudgetMeterViews(null)).toEqual({ general: [], accounts: [], hasCaps: false });
  });
});
