import type { AgentInspectConversationHeader, AgentInspectTurn } from "./agent-inspect-types";
import { readAgentInspectModelLabel, readAgentInspectPlanProgress } from "./header-facts";

const turnOf = (fields: Partial<AgentInspectTurn>): AgentInspectTurn => ({ steps: [], answerMessages: [], ...fields }) as unknown as AgentInspectTurn;

describe("the progress of the task plan", () => {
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
    expect(readAgentInspectPlanProgress(header, turns)).toEqual({ title: "new", itemCount: 4, doneCount: 2, nextItemTitle: "step 3" });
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
