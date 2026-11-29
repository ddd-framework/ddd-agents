import type { AgentContextCompositionResponse, AgentContextSegment } from "./agent-inspect-context-types";

const segment = (type: string, tokenCount: number, text: string, further: Partial<AgentContextSegment> = {}): AgentContextSegment => ({
  type,
  text,
  tokenCount,
  tokenCountIsEstimate: true,
  ...further,
});

/** A composition as the route answers it: five system parts, two schema blocks, a tail of eight wire messages. */
export const sampleContextCompositionResponse = (): AgentContextCompositionResponse => ({
  contextComposition: {
    systemSegments: [
      segment("BASE_PROMPT", 11_361, "# Agent\n\nYou are the assistant.", { label: "System prompt" }),
      segment("TIME_RULE", 15, "Times are in the zone of the space.", { label: "Time rule (space zone)" }),
      segment("SKILL_CATALOG", 300, "- Reports.Overview — figures", { label: "Skill catalog (2 offered)", skillNames: ["Reports.Overview", "Tasks.Plan"] }),
      segment("LOADED_SKILLS", 1_032, "## Reports.Overview\n\nUse the tools.", {
        label: "Loaded skills: Reports.Overview",
        skillNames: ["Reports.Overview"],
        variants: { plan: "pro(account)" },
      }),
      segment("COMPACTION_SUMMARY", 640, "Earlier: the owner asked for a report.", {
        label: "Compaction summary · L1 [0–11]",
        compactionNodes: { elements: [{ level: 1, coveredFromMessageIndex: 0, coveredToMessageIndex: 11 }] },
      }),
    ],
    toolSchemaSegments: [
      segment("META_TOOL_SCHEMAS", 6_557, JSON.stringify([{ type: "function", function: { name: "load_skills" } }]), { label: "Meta tool schemas (9)", skillNames: ["load_skills", "load_tool", "delegate", "update_task_plan", "set_task_status", "ask_owner", "recall", "remember", "finish"] }),
      segment("TOOL_SCHEMAS", 6_934, JSON.stringify([{ type: "function", function: { name: "readReport" } }]), { label: "Skill tool schemas (8)", skillNames: ["readReport", "listReports", "readTask", "listTasks", "updateTask", "readAccount", "listAccounts", "readCampaign"] }),
    ],
    messageSegments: [
      segment("USER_MESSAGE", 34, "Show me the report.", { sourceMessageIndex: 12 }),
      segment("TOOL_CALL", 120, JSON.stringify({ name: "readReport", arguments: { id: 4 } }), { sourceMessageIndex: 13 }),
      segment("TOOL_RESULT", 900, JSON.stringify({ rows: [1, 2, 3] }), { sourceMessageIndex: 14, tokenCountIsEstimate: false }),
      segment("ASSISTANT_MESSAGE", 80, "Here is the report.", { sourceMessageIndex: 15 }),
      segment("SIGNAL", 60, "[SIGNAL:ui] screen opened", { sourceMessageIndex: 16 }),
      segment("TOOL_CALL", 110, JSON.stringify({ name: "readReport", arguments: { id: 5 } }), { sourceMessageIndex: 17 }),
      segment("TOOL_RESULT", 700, JSON.stringify({ rows: [4] }), { sourceMessageIndex: 18 }),
      segment("REPLY_LANGUAGE_CUE", 132, "Answer in English.", { label: "Reply-language cue" }),
    ],
    isUnavailable: false,
    isReconstructed: true,
  },
  compactionThreshold: {
    thresholdTokens: 100_000,
    source: "defaultFallback",
    latestContextInputTokens: 57_302,
    isDue: false,
    defaultFallbackTokens: 100_000,
    compactionNodeCount: 1,
  },
});
