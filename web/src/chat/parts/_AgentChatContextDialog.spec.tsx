// @vitest-environment jsdom
import { readFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createStaticAgentInspectContextApi } from "../../admin/context/agent-inspect-context-api";
import { mapWireContextComposition } from "../../client/http/agents-http-trace-mappers";
import type { AgentContextReads } from "../../context-composition/agent-context-reads";
import { sampleContextCompositionResponse } from "../../context-composition/context-composition.spec-helper";
import { formatAgentContextPluralText } from "../../context-composition/context-segment-label-texts";
import type { ConversationContextComposition } from "../../contract/conversation-trace";
import { getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { AgentChatContextDialog, AgentChatContextPanel } from "./AgentChatContextDialog";
import { agentContextCompositionResponseOfClient } from "./agent-chat-context-reads";
import { installMarkingTexts } from "./chat-parts.spec-helper";

const DEBUG_POLICY = { maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true } as const;
const STEPS_POLICY = { maxDetailLevel: "STEPS", defaultDetailLevel: "STEPS", isSwitchShown: true } as const;

/** A client composition as the HTTP binding reads it: the flat figures and the whole breakdown. */
const clientComposition = (): ConversationContextComposition =>
  mapWireContextComposition({ messageId: 40, ...sampleContextCompositionResponse() } as never);

const clientOf = (read: () => Promise<ConversationContextComposition>) => ({ getMessageContextComposition: vi.fn(read) });

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

describe("the ICU plural of a counted context name", () => {
  it("takes the exact branch, then one, then other, and fills #", () => {
    const message = "{count, plural, =0 {No tool} one {# tool} other {# tools}}";
    expect(formatAgentContextPluralText(message, 0)).toBe("No tool");
    expect(formatAgentContextPluralText(message, 1)).toBe("1 tool");
    expect(formatAgentContextPluralText(message, 9)).toBe("9 tools");
    expect(formatAgentContextPluralText("Tool call", 3)).toBe("Tool call");
  });
});

describe("the breakdown the conversation client carries", () => {
  it("is read by the HTTP binding with its lists as plain lists, the reconstruction mark and the threshold", () => {
    const composition = clientComposition();
    expect(composition.fillPercent).toBe(57);
    expect(composition.breakdown?.composition?.systemSegments?.[0]?.text).toBe("# Agent\n\nYou are the assistant.");
    expect(composition.breakdown?.composition?.messageSegments).toHaveLength(8);
    expect(composition.breakdown?.composition?.isReconstructed).toBe(true);
    expect(composition.breakdown?.compactionThreshold?.thresholdTokens).toBe(100_000);
    const setForm = mapWireContextComposition({ composition: { systemSegments: { elements: [{ type: "BASE_PROMPT", tokenCount: 3 }] } }, isReconstructed: false });
    expect(setForm.breakdown?.composition).toMatchObject({ systemSegments: [{ type: "BASE_PROMPT", tokenCount: 3 }], isReconstructed: false });
  });

  it("is built from the flat segments when a binding carries none (no texts)", () => {
    const response = agentContextCompositionResponseOfClient({
      messageId: 40,
      totalTokens: 300,
      contextWindowTokens: 1000,
      fillPercent: 30,
      segments: [
        { key: "BASE_PROMPT:0", label: "Base prompt", tokens: 100, percent: null },
        { key: "TOOL_SCHEMAS:1", label: "TOOL_SCHEMAS", tokens: 150, percent: null },
        { key: "USER_MESSAGE:2", label: "USER_MESSAGE", tokens: 50, percent: null },
      ],
    });
    expect(response.composition).toMatchObject({
      systemSegments: [{ type: "BASE_PROMPT", tokenCount: 100 }],
      toolSchemaSegments: [{ type: "TOOL_SCHEMAS", tokenCount: 150 }],
      messageSegments: [{ type: "USER_MESSAGE", tokenCount: 50 }],
      isUnavailable: false,
    });
  });
});

describe("AgentChatContextPanel", () => {
  it("draws the bar, the legend and the summary from the conversation client, through the host's texts", async () => {
    const client = clientOf(async () => clientComposition());
    render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} traceViewPolicy={DEBUG_POLICY} showCompactionThreshold />);
    await act(async () => undefined);
    expect(client.getMessageContextComposition).toHaveBeenCalledWith(7, 40);
    const chips = [...screen.getByTestId("agent-chat-context-legend").querySelectorAll("button")];
    // seven structural parts, then the tail grouped by role
    expect(chips).toHaveLength(7 + 6);
    expect(chips[0]!.textContent).toContain("[t] System prompt");
    // the counted name: the host's text with the ICU plural filled
    expect(chips.map((chip) => chip.textContent).join("|")).toContain("[t] Skill catalog (2 skills offered)");
    expect(chips.map((chip) => chip.textContent).join("|")).toContain("[t] Tool calls×2");
    expect(chips[0]!.querySelector("[data-family]")?.getAttribute("data-family")).toBe("system");
    expect(screen.getByTestId("agent-chat-context-summary").textContent).toContain("[t] 15 segments");
    expect(screen.getByTestId("agent-chat-context-summary").textContent).toContain("[t] Reconstructed");
    expect(screen.getByTestId("agent-chat-context-threshold").textContent).toContain("[t] Compaction at 100K tokens");
  });

  it("shows the threshold card with its state, a fill bar of the context against it, the nodes and the source", async () => {
    const client = clientOf(async () => clientComposition());
    render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} canSeeAgentDebugParts showCompactionThreshold />);
    await act(async () => undefined);
    const card = screen.getByTestId("agent-chat-context-threshold");
    expect(card.getAttribute("data-due")).toBe("false");
    expect(screen.getByTestId("agent-chat-context-threshold-state").textContent).toBe("[t] Under the threshold");
    const meter = screen.getByRole("meter");
    expect(meter.getAttribute("aria-label")).toBe("[t] Context fill of the compaction threshold");
    expect(meter.getAttribute("aria-valuenow")).toBe("57");
    expect(meter.getAttribute("aria-valuetext")).toBe("57%");
    expect((meter.firstElementChild as HTMLElement).style.width).toBe("57%");
    expect(card.textContent).toContain("[t] Context now: [t] 57,302 tokens ([t] 57% of the threshold)");
    expect(card.textContent).toContain("[t] Compaction nodes: 1");
    expect(card.textContent).toContain("[t] Source: default (no model override on this conversation).");
  });

  it("marks compaction as due and caps the fill bar at the threshold", async () => {
    const api = createStaticAgentInspectContextApi({
      contextComposition: () => ({
        ...sampleContextCompositionResponse(),
        compactionThreshold: { thresholdTokens: 100_000, latestContextInputTokens: 120_000, isDue: true, source: "modelEffective", modelName: "M1", defaultFallbackTokens: 100_000 },
      }),
    });
    render(<AgentChatContextPanel api={api} conversationId={7} messageId={40} canSeeAgentDebugParts showCompactionThreshold />);
    expect(screen.getByTestId("agent-chat-context-threshold").getAttribute("data-due")).toBe("true");
    expect(screen.getByTestId("agent-chat-context-threshold-state").textContent).toBe("[t] Compaction due");
    const meter = screen.getByRole("meter");
    expect(meter.getAttribute("aria-valuenow")).toBe("100");
    expect((meter.firstElementChild as HTMLElement).style.width).toBe("100%");
    expect(screen.getByTestId("agent-chat-context-threshold").textContent).toContain("([t] 120% of the threshold)");
    expect(screen.getByTestId("agent-chat-context-threshold").textContent).toContain("[t] Source: effective context of the model M1");
  });

  it("draws no fill bar when the context's size is unknown", () => {
    const api = createStaticAgentInspectContextApi({
      contextComposition: () => ({ ...sampleContextCompositionResponse(), compactionThreshold: { thresholdTokens: 100_000, latestContextInputTokens: null } }),
    });
    render(<AgentChatContextPanel api={api} conversationId={7} messageId={40} canSeeAgentDebugParts showCompactionThreshold />);
    expect(screen.queryByRole("meter")).toBeNull();
    expect(screen.getByTestId("agent-chat-context-threshold-state").textContent).toBe("[t] Under the threshold");
  });

  it("writes each part's share of the whole context beside its tokens, in the owner's locale", async () => {
    const client = clientOf(async () => clientComposition());
    const { unmount } = render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} canSeeAgentDebugParts />);
    await act(async () => undefined);
    const chipOf = (name: string) =>
      [...screen.getByTestId("agent-chat-context-legend").querySelectorAll("button")].find((chip) => chip.textContent?.includes(name))!;
    // 11,361 of 28,975 tokens
    expect(chipOf("System prompt").textContent).toContain("≈ 11.4K · 39%");
    expect(chipOf("System prompt").querySelector("[data-context-share]")?.getAttribute("data-context-share")).toBe("39%");
    // 15 tokens: a share that rounds to zero is not written as zero
    expect(chipOf("Time rule").textContent).toContain("· <0.1%");
    // the bar's parts carry the share in their name
    expect(screen.getByRole("button", { name: /System prompt: ≈ 11.4K · 39%$/ })).toBeTruthy();
    unmount();

    const environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ ...environmentBefore, useOwnerSettings: () => ({ locale: "de-DE" }) });
    try {
      render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} canSeeAgentDebugParts />);
      await act(async () => undefined);
      // German writes the share with a comma and a (no-break) space before the sign
      const germanShareOf = (name: string) => chipOf(name).querySelector("[data-context-share]")?.getAttribute("data-context-share")?.replace(/\s/g, " ");
      expect(germanShareOf("System prompt")).toBe("39 %");
      expect(germanShareOf("Tool results")).toBe("5,5 %");
    } finally {
      setAgentsEnvironment(environmentBefore);
    }
  });

  it("opens the texts of a part on a click and the whole context in reading order", async () => {
    const client = clientOf(async () => clientComposition());
    render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} canSeeAgentDebugParts />);
    await act(async () => undefined);
    const toolCalls = [...screen.getByTestId("agent-chat-context-legend").querySelectorAll("button")].find((chip) => chip.textContent?.includes("Tool calls"))!;
    fireEvent.click(toolCalls);
    const texts = screen.getByTestId("agent-chat-context-texts");
    expect(texts.querySelectorAll("article")).toHaveLength(2);
    expect(texts.textContent).toContain('"readReport"');
    expect(texts.textContent).toContain("[t] message 13");
    fireEvent.click(screen.getByTestId("agent-chat-context-whole"));
    const whole = screen.getByTestId("agent-chat-context-texts");
    expect(whole.querySelectorAll("article")).toHaveLength(15);
    expect(whole.querySelector("article")?.getAttribute("data-segment-type")).toBe("BASE_PROMPT");
  });

  it("is a debug part: nothing without the gate, and no read; the host's answer wins over the policy", async () => {
    const client = clientOf(async () => clientComposition());
    const { container, rerender } = render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} traceViewPolicy={STEPS_POLICY} />);
    await act(async () => undefined);
    expect(container.innerHTML).toBe("");
    expect(client.getMessageContextComposition).not.toHaveBeenCalled();
    rerender(<AgentChatContextPanel client={client} conversationId={7} messageId={40} traceViewPolicy={STEPS_POLICY} canSeeAgentDebugParts />);
    await act(async () => undefined);
    expect(screen.getByTestId("agent-chat-context-legend")).toBeTruthy();
  });

  it("says when the read fails", async () => {
    const client = clientOf(async () => {
      throw new Error("403");
    });
    render(<AgentChatContextPanel client={client} conversationId={7} messageId={40} canSeeAgentDebugParts />);
    await act(async () => undefined);
    expect(screen.getByTestId("agent-chat-context").textContent).toContain("[t] The context composition could not be loaded.");
  });

  it("renders from the admin entry's context api as well, with the sent payload", async () => {
    const api: AgentContextReads = createStaticAgentInspectContextApi({
      contextComposition: () => sampleContextCompositionResponse(),
      sentPayload: () => ({ payload: '{"model":"m","messages":[]}', isStoredPayload: true }),
    });
    const { rerender } = render(<AgentChatContextPanel api={api} conversationId={7} messageId={40} canSeeAgentDebugParts />);
    expect(screen.getByTestId("agent-chat-context-legend")).toBeTruthy();
    rerender(<AgentChatContextPanel api={api} conversationId={7} messageId={40} canSeeAgentDebugParts view="payload" />);
    const payload = screen.getByTestId("agent-chat-context-payload");
    expect(payload.textContent).toContain('"model": "m"');
    expect(payload.textContent).toContain("[t] As sent");
  });
});

describe("AgentChatContextDialog", () => {
  it("opens for a message, offers the payload only when the reads have it, and closes on Escape and the close button", async () => {
    const client = clientOf(async () => clientComposition());
    const onClose = vi.fn();
    const { container, rerender } = render(<AgentChatContextDialog client={client} conversationId={7} messageId={null} onClose={onClose} canSeeAgentDebugParts />);
    expect(container.innerHTML).toBe("");
    rerender(<AgentChatContextDialog client={client} conversationId={7} messageId={40} onClose={onClose} canSeeAgentDebugParts />);
    await act(async () => undefined);
    const dialog = screen.getByRole("dialog");
    expect(dialog.textContent).toContain("[t] What the model saw");
    expect(dialog.textContent).toContain("[t] The request of the model call behind message #40.");
    expect(screen.queryByRole("tablist")).toBeNull();
    expect(screen.getByTestId("agent-chat-context-threshold")).toBeTruthy();
    fireEvent.keyDown(document, { key: "Escape" });
    expect(onClose).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getAllByRole("button", { name: "[t] Close" }).find((button) => dialog.contains(button))!);
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it("switches to the sent payload when the reads offer it", () => {
    const api = createStaticAgentInspectContextApi({
      contextComposition: () => sampleContextCompositionResponse(),
      sentPayload: () => ({ payload: { model: "m" }, isStoredPayload: false }),
    });
    render(<AgentChatContextDialog api={api} conversationId={7} messageId={40} onClose={() => undefined} traceViewPolicy={DEBUG_POLICY} />);
    const tabs = screen.getAllByRole("tab");
    expect(tabs.map((tab) => tab.textContent)).toEqual(["[t] Composition", "[t] Sent payload"]);
    fireEvent.click(tabs[1]!);
    expect(screen.getByTestId("agent-chat-context-payload").textContent).toContain("[t] Reconstructed");
  });

  it("does not open without the gate", () => {
    const client = clientOf(async () => clientComposition());
    const { container } = render(<AgentChatContextDialog client={client} conversationId={7} messageId={40} onClose={() => undefined} traceViewPolicy={STEPS_POLICY} />);
    expect(container.innerHTML).toBe("");
  });
});

describe("the ./chat entry", () => {
  const entriesDirectory = resolve(dirname(fileURLToPath(import.meta.url)), "..", "..", "entries");
  const IMPORT_PATTERN = /(?:^|[\s;])(?:import|export)\s*(?:type\s+)?(?:[^'"()]*?\sfrom\s*)?['"]([^'"\n]+)['"]/g;
  const resolveSourceFile = (fromFile: string, specifier: string): string => {
    const base = resolve(dirname(fromFile), specifier);
    for (const candidate of [base, `${base}.ts`, `${base}.tsx`, join(base, "index.ts")]) {
      try {
        if (!candidate.endsWith(".scss") && !candidate.endsWith(".css") && !/\.(ts|tsx)$/.test(candidate)) continue;
        readFileSync(candidate);
        return candidate;
      } catch {
        // the next candidate
      }
    }
    return base;
  };

  it("loads no file that imports the admin UI package, type-only imports included", () => {
    const files = new Set<string>();
    const pending = [join(entriesDirectory, "chat.ts")];
    const adminUiImports: string[] = [];
    while (pending.length > 0) {
      const file = pending.pop()!;
      if (files.has(file) || !/\.(ts|tsx)$/.test(file)) continue;
      files.add(file);
      for (const match of readFileSync(file, "utf-8").matchAll(IMPORT_PATTERN)) {
        const specifier = match[1]!;
        if (specifier.startsWith(".")) pending.push(resolveSourceFile(file, specifier));
        else if (specifier.startsWith("@mgamadeus/ddd-admin-ui")) adminUiImports.push(`${file} → ${specifier}`);
      }
    }
    expect([...files].some((file) => file.endsWith("AgentChatContextDialog.tsx"))).toBe(true);
    expect(adminUiImports).toEqual([]);
  });
});
