import { staticQueryFailure } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it } from "vitest";
import { createStaticAgentInspectContextApi } from "./agent-inspect-context-api";
import { compactionThresholdFillPercentOf } from "./CompactionThresholdBanner";
import { sampleContextCompositionResponse } from "../../context-composition/context-composition.spec-helper";
import { ContextCompositionPanel } from "./ContextCompositionPanel";
import { formatSentPayloadText, readSentPayloadValue, SentPayloadPanel } from "./SentPayloadPanel";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;
const renderMarkdown = (source: string) => <div data-testid="markdown">{source}</div>;

const compositionApi = (response = sampleContextCompositionResponse()) => createStaticAgentInspectContextApi({ contextComposition: () => response });

describe("ContextCompositionPanel", () => {
  it("draws one bar part per structural segment and per role of the message tail, with a legend", () => {
    const { container } = render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} />));
    expect(container.querySelectorAll("[data-proportion-key]")).toHaveLength(13);
    const legend = container.querySelector('[data-slot="proportion-bar-legend"]');
    expect(legend?.textContent).toContain("Tool calls×2≈230");
    expect(legend?.textContent).toContain("System prompt≈11,361");
    // a group of an exact and an estimated count is an estimate; a single exact count would carry no mark
    expect(legend?.textContent).toContain("Tool results×2≈1,600");
  });

  it("says how many segments and raw messages there are, the tokens, and that it is a reconstruction", () => {
    const { container } = render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} />));
    expect(container.querySelector('[data-slot="context-composition-summary"]')?.textContent).toBe("15 segments (8 raw messages) · ≈28,975 tokens");
    expect(container.querySelector('[data-slot="context-composition-origin"]')?.textContent).toBe("Reconstructed");
  });

  it("marks a composition that is what was sent", () => {
    const response = sampleContextCompositionResponse();
    if (response.contextComposition) response.contextComposition.isReconstructed = false;
    const { container } = render(withProviders(<ContextCompositionPanel api={compositionApi(response)} conversationId={1} messageId={15} />));
    expect(container.querySelector('[data-slot="context-composition-origin"]')?.textContent).toBe("As sent");
  });

  it("shows the compaction threshold only when asked", () => {
    const { container, rerender } = render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} />));
    expect(container.querySelector('[data-slot="compaction-threshold"]')).toBeNull();
    rerender(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} showCompactionThreshold />));
    const banner = container.querySelector('[data-slot="compaction-threshold"]');
    expect(banner?.textContent).toContain("Compaction threshold: 100,000 tokens");
    expect(banner?.textContent).toContain("Under the threshold");
    expect(banner?.textContent).toContain("Context now: ≈57,302 tokens (57% of the threshold)");
    expect(banner?.textContent).toContain("Compaction nodes: 1");
  });

  it("opens a segment in the modal on a click on its bar part: JSON as a tree, raw on request", () => {
    render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} renderMarkdown={renderMarkdown} />));
    fireEvent.click(screen.getByRole("button", { name: /^Meta tool schemas \(9 tools\): / }));
    const dialog = screen.getByRole("dialog");
    expect(within(dialog).getByText("Meta tool schemas (9 tools)", { selector: "[data-slot='dialog-title']" })).toBeTruthy();
    expect(within(dialog).getByRole("tree")).toBeTruthy();
    expect(dialog.textContent).toContain('"name": "load_skills"');
    fireEvent.click(within(dialog).getByRole("radio", { name: "Raw" }));
    expect(dialog.querySelector('[data-slot="context-segment-raw"]')?.textContent).toBe('[{"type":"function","function":{"name":"load_skills"}}]');
  });

  it("opens the messages of a role from its legend entry, prose through the markdown renderer", () => {
    const { container } = render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} renderMarkdown={renderMarkdown} />));
    fireEvent.click(container.querySelector('[data-proportion-legend-key="tail-TOOL_CALL"]') as Element);
    const dialog = screen.getByRole("dialog");
    expect(dialog.querySelectorAll("section[data-segment-type='TOOL_CALL']")).toHaveLength(2);
    expect(dialog.textContent).toContain("Tool calls ×2");
    fireEvent.click(within(dialog).getByRole("button", { name: "Close" }));
    expect(screen.queryByRole("dialog")).toBeNull();

    fireEvent.click(container.querySelector('[data-proportion-legend-key="segment-0"]') as Element);
    expect(screen.getByTestId("markdown").textContent).toBe("# Agent\n\nYou are the assistant.");
  });

  it("opens every segment in reading order with 'View whole context'", () => {
    const { container } = render(withProviders(<ContextCompositionPanel api={compositionApi()} conversationId={1} messageId={15} renderMarkdown={renderMarkdown} />));
    fireEvent.click(container.querySelector('[data-slot="context-composition-whole"]') as Element);
    const dialog = screen.getByRole("dialog");
    const sections = [...dialog.querySelectorAll("section[data-segment-type]")];
    expect(sections).toHaveLength(15);
    expect(sections.slice(0, 3).map((section) => section.getAttribute("data-segment-type"))).toEqual(["BASE_PROMPT", "TIME_RULE", "SKILL_CATALOG"]);
    expect(sections[3]?.textContent).toContain("plan=pro(account)");
    expect(sections[7]?.textContent).toContain("message 12");
  });

  it("says so when the message made no model call, and shows a failed request", () => {
    const unavailable = createStaticAgentInspectContextApi({ contextComposition: () => ({ contextComposition: { isUnavailable: true, isReconstructed: null } }) });
    const { container, rerender } = render(withProviders(<ContextCompositionPanel api={unavailable} conversationId={1} messageId={3} />));
    expect(container.querySelector('[data-slot="context-composition-unavailable"]')).toBeTruthy();
    expect(container.querySelector("[data-proportion-key]")).toBeNull();
    const failing = createStaticAgentInspectContextApi({ contextComposition: () => staticQueryFailure({ status: 403, data: { error: "Not allowed" } }) });
    rerender(withProviders(<ContextCompositionPanel api={failing} conversationId={1} messageId={3} />));
    expect(container.textContent).toContain("The context composition could not be loaded.");
  });

  it("computes the fill of the threshold", () => {
    expect(compactionThresholdFillPercentOf({ thresholdTokens: 100_000, latestContextInputTokens: 21_020 })).toBe(21);
    expect(compactionThresholdFillPercentOf({ thresholdTokens: 100_000, latestContextInputTokens: null })).toBeNull();
    expect(compactionThresholdFillPercentOf({ thresholdTokens: 0, latestContextInputTokens: 5 })).toBeNull();
  });
});

const PAYLOAD = { model: "model-a", reasoning: { effort: "medium" }, tools: [{ name: "load_skills" }], input: [{ role: "user", content: "Hello" }] };
const OTHER_PAYLOAD = { ...PAYLOAD, reasoning: { effort: "high" }, input: [...PAYLOAD.input, { role: "assistant", content: "Hi" }] };

const payloadApi = (isStoredPayload = true) =>
  createStaticAgentInspectContextApi({
    sentPayload: ({ messageId }) => (String(messageId) === "15" ? { payload: PAYLOAD, isStoredPayload } : { payload: JSON.stringify(OTHER_PAYLOAD), isStoredPayload: false }),
  });

describe("SentPayloadPanel", () => {
  it("reads a payload that arrives as an object or as JSON text", () => {
    expect(readSentPayloadValue(PAYLOAD)).toBe(PAYLOAD);
    expect(readSentPayloadValue(JSON.stringify(PAYLOAD))).toEqual(PAYLOAD);
    expect(readSentPayloadValue("not json")).toBe("not json");
    expect(formatSentPayloadText(JSON.stringify({ a: 1 }))).toBe('{\n  "a": 1\n}');
    expect(formatSentPayloadText("not json")).toBe("not json");
  });

  it("shows the payload as a tree, marks it as stored, and offers no diff without other calls", () => {
    const { container } = render(withProviders(<SentPayloadPanel api={payloadApi()} conversationId={1} messageId={15} />));
    expect(screen.getByRole("tree", { name: "Sent payload" })).toBeTruthy();
    expect(container.querySelector('[data-slot="sent-payload-origin"]')?.textContent).toBe("Stored payload");
    expect(screen.queryByRole("radio", { name: "Diff" })).toBeNull();
    fireEvent.click(screen.getByRole("radio", { name: "Raw" }));
    expect(container.querySelector('[data-slot="sent-payload-raw"]')?.textContent).toBe(JSON.stringify(PAYLOAD, null, 2));
  });

  it("marks a rebuilt payload", () => {
    const { container } = render(withProviders(<SentPayloadPanel api={payloadApi(false)} conversationId={1} messageId={15} />));
    expect(container.querySelector('[data-slot="sent-payload-origin"]')?.textContent).toBe("Rebuilt payload");
  });

  it("diffs the payload against another model call line by line", () => {
    const { container } = render(
      withProviders(
        <SentPayloadPanel
          api={payloadApi()}
          conversationId={1}
          messageId={15}
          comparableMessages={[{ messageId: 21, label: "Turn 2, call 1" }]}
          defaultMode="diff"
          defaultComparedMessageId={21}
        />,
      ),
    );
    const diff = container.querySelector('[data-slot="sent-payload-diff"]');
    expect(diff?.textContent).toContain("− only in this call, + only in Turn 2, call 1");
    expect(diff?.textContent).toContain("the other payload is rebuilt");
    const rowTextsOf = (kind: string) => [...(diff?.querySelectorAll(`tr[data-diff-kind="${kind}"] td:last-child`) ?? [])].map((cell) => cell.textContent);
    expect(rowTextsOf("removed").some((text) => text?.includes('"effort": "medium"'))).toBe(true);
    expect(rowTextsOf("added").some((text) => text?.includes('"effort": "high"'))).toBe(true);
    expect(rowTextsOf("added").some((text) => text?.includes('"role": "assistant"'))).toBe(true);
    // the model line is in both payloads
    expect([...rowTextsOf("removed"), ...rowTextsOf("added")].some((text) => text?.includes('"model"'))).toBe(false);
  });

  it("asks for the call to compare with before it diffs, and says when there is no payload", () => {
    const { container, rerender } = render(
      withProviders(<SentPayloadPanel api={payloadApi()} conversationId={1} messageId={15} comparableMessages={[{ messageId: 21, label: "Turn 2, call 1" }]} defaultMode="diff" />),
    );
    expect(container.querySelector('[data-slot="sent-payload-diff"]')?.textContent).toBe("Choose the model call to compare this payload with.");
    const empty = createStaticAgentInspectContextApi({ sentPayload: () => ({ payload: null, isStoredPayload: false }) });
    rerender(withProviders(<SentPayloadPanel api={empty} conversationId={1} messageId={3} />));
    expect(container.querySelector('[data-slot="sent-payload-unavailable"]')).toBeTruthy();
  });
});
