import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it } from "vitest";
import { createStaticAgentInspectContextApi } from "../context/agent-inspect-context-api";
import { sampleContextCompositionResponse } from "../../context-composition/context-composition.spec-helper";
import type { AgentInspectFileChange } from "./agent-inspect-types";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";
import { RequestCompositionRows } from "./RequestCompositionRows";
import { FileChangeViewer } from "./SandboxPanel";

const renderMarkdown = (source: string) => <div data-testid="markdown">{source}</div>;

/** The scope of a host whose preview cannot show the stored file: it hands back the rebuilt content. */
const scopeOf = (fields: Partial<AgentInspectScope> = {}): AgentInspectScope =>
  ({
    renderMarkdown,
    renderFilePreview: (_fileChange: AgentInspectFileChange, { fallback }: { fallback: ReactNode }) => fallback,
    loadFullDiff: async () => "",
    ...fields,
  }) as unknown as AgentInspectScope;

const addedFile = (path: string, lines: string[]): AgentInspectFileChange =>
  ({
    id: 7,
    path,
    changeType: "ADDED",
    isBinary: false,
    contentType: null,
    sizeAfter: lines.join("\n").length + 1,
    diffState: "INLINE",
    diffPreview: [`--- /dev/null`, `+++ b/${path}`, `@@ -0,0 +1,${lines.length} @@`, ...lines.map((line) => `+${line}`)].join("\n"),
    hasStoredDiff: false,
  }) as unknown as AgentInspectFileChange;

const withScope = (node: ReactNode, scope = scopeOf()) => (
  <TooltipProvider>
    <AgentInspectScopeProvider value={scope}>{node}</AgentInspectScopeProvider>
  </TooltipProvider>
);

describe("FileChangeViewer preview fallback", () => {
  it("draws a Markdown file the host cannot show from the recorded change, as markup", () => {
    const { container } = render(withScope(<FileChangeViewer fileChange={addedFile("work/notes.md", ["# Notes", "- first"])}>diff</FileChangeViewer>));
    expect(container.querySelector('[data-testid="agent-file-change-recorded-content"]')?.getAttribute("data-content-kind")).toBe("markdown");
    expect(screen.getByTestId("markdown").textContent).toContain("# Notes");
    expect(screen.getByText("From the recorded change")).toBeTruthy();
  });

  it("draws a source file the host cannot show from the recorded change, as code", () => {
    const { container } = render(withScope(<FileChangeViewer fileChange={addedFile("work/count.py", ["print(1)"])}>diff</FileChangeViewer>));
    const content = container.querySelector('[data-testid="agent-file-change-recorded-content"]');
    expect(content?.getAttribute("data-content-kind")).toBe("code");
    expect(content?.textContent).toContain("print(1)");
  });
});

describe("RequestCompositionRows", () => {
  it("lists one row per segment of the request with its tokens and share, then the sum", () => {
    const api = createStaticAgentInspectContextApi({ contextComposition: () => sampleContextCompositionResponse() });
    const { container } = render(withScope(<RequestCompositionRows api={api} conversationId={1} messageId={15} />));
    const rows = container.querySelectorAll('[data-testid="agent-request-composition-rows"] li');
    expect(rows).toHaveLength(13);
    expect(rows[0]?.textContent).toContain("System prompt");
    expect(rows[0]?.textContent).toMatch(/%$/);
    expect(container.textContent).toContain("15 segments");
    expect(container.textContent).toContain("Reconstructed");
  });
});
