import { readFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

const readStartConversationDocComment = (): string => {
  const source = readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), "AgentsConversationClient.ts"), "utf8");
  const declarationIndex = source.indexOf("  startConversation: (request:");
  const commentStartIndex = source.lastIndexOf("/**", declarationIndex);
  return source.slice(commentStartIndex, declarationIndex);
};

describe("AgentsConversationClient.startConversation", () => {
  it("documents that a start never fails because of goals: the server ignores them without the right and answers the goals that apply", () => {
    const docComment = readStartConversationDocComment();
    expect(docComment).not.toContain("403");
    expect(docComment).toContain("never fails because of them");
    expect(docComment).toContain("StartedConversation");
  });
});
