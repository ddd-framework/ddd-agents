import type { AgentInspectConversationHeader, AgentInspectTurn } from "./agent-inspect-types";
import { readAgentInspectModelLabel, readAgentInspectPlanProgress } from "./header-facts";

const turnOf = (fields: Partial<AgentInspectTurn>): AgentInspectTurn => ({ steps: [], answerMessages: [], ...fields }) as unknown as AgentInspectTurn;

describe("the progress of the task plan", () => {
  it("reads a closed plan from the header alone: no turns loaded (opened directly on another tab)", () => {
    const header = {
      taskPlanTitle: "W11 test",
      taskPlanItemCount: 3,
      taskPlanOpenItemCount: 1,
      taskPlanDoneItemCount: 1,
      taskPlanBlockedItemCount: 1,
      isTaskPlanClosed: true,
      taskPlanItems: {
        elements: [
          { key: "1", title: "write the note", status: "done", depth: 0 },
          { key: "2", title: "save the copy", status: "blocked", depth: 0 },
          { key: "3", title: "report", status: "open", depth: 0 },
        ],
      },
    } as AgentInspectConversationHeader;
    expect(readAgentInspectPlanProgress(header, [])).toEqual({ title: "W11 test", itemCount: 3, doneCount: 1, blockedCount: 1, nextItemTitle: "report" });
  });

  it("is null without a plan", () => {
    expect(readAgentInspectPlanProgress({} as AgentInspectConversationHeader, [])).toBeNull();
  });

  it("counts from the header and names the first open item of the newest plan", () => {
    const plan = (title: string, statuses: string[]) => ({
      kind: "TASK_PLAN",
      taskPlanTitle: title,
      taskPlanItemCount: statuses.length,
      taskPlanOpenItemCount: null,
      taskPlanItems: statuses.map((status, position) => ({ title: `step ${position + 1}`, status })),
    });
    const turns = [turnOf({ steps: [plan("old", ["pending"])] as never }), turnOf({ steps: [plan("new", ["done", "completed", "in_progress", "pending"])] as never })];
    const header = { taskPlanItemCount: 4, taskPlanOpenItemCount: 2 } as AgentInspectConversationHeader;
    expect(readAgentInspectPlanProgress(header, turns)).toEqual({ title: "new", itemCount: 4, doneCount: 2, blockedCount: 0, nextItemTitle: "step 3" });
  });

  it("never counts a blocked item done, and never names it the next step", () => {
    const planStep = {
      kind: "TASK_PLAN",
      taskPlanTitle: "Report",
      taskPlanItemCount: 5,
      // an older server: the blocked item is neither open nor done, so "total minus open" read it as done
      taskPlanOpenItemCount: 0,
      taskPlanItems: ["done", "done", "done", "not_applicable", "blocked"].map((status, position) => ({ title: `step ${position + 1}`, status, depth: 0 })),
    };
    const turns = [turnOf({ steps: [planStep] as never })];
    const olderHeader = { taskPlanItemCount: 5, taskPlanOpenItemCount: 0 } as AgentInspectConversationHeader;
    expect(readAgentInspectPlanProgress(olderHeader, turns)).toEqual({ title: "Report", itemCount: 5, doneCount: 4, blockedCount: 1, nextItemTitle: null });
    const header = { taskPlanItemCount: 5, taskPlanOpenItemCount: 0, taskPlanDoneItemCount: 4, taskPlanBlockedItemCount: 1 } as AgentInspectConversationHeader;
    expect(readAgentInspectPlanProgress(header, [])).toMatchObject({ itemCount: 5, doneCount: 4, blockedCount: 1 });
  });
});

describe("the label of a model", () => {
  it("takes the catalog name an answer carries for the model, else the name in words", () => {
    const turns = [turnOf({ answerMessages: [{ modelLabel: "GPT-6 Luna", modelName: null }] as never })];
    expect(readAgentInspectModelLabel("OPENAI.GPT6_LUNA", turns)).toBe("GPT-6 Luna");
    expect(readAgentInspectModelLabel("ANTHROPIC.CLAUDE_OPUS", turns)).toBe("CLAUDE OPUS");
    expect(readAgentInspectModelLabel(null, turns)).toBeNull();
  });

  it("takes the catalog name of a model call while the turn has no answer yet", () => {
    const step = { kind: "MODEL_CALL", modelLabel: "GPT-6 Luna", modelCall: { modelName: "OPENAI.GPT6_LUNA" } };
    const turns = [turnOf({ steps: [step] as never })];
    expect(readAgentInspectModelLabel("OPENAI.GPT6_LUNA", turns)).toBe("GPT-6 Luna");
  });
});
