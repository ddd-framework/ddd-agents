import { describe, expect, it } from "vitest";
import { describeRequestOutline } from "./ModelContextDialog";

describe("describeRequestOutline", () => {
  it("names the model, the effort and the counts of tools and input", () => {
    const payload = { model: "gpt-6-luna", reasoning: { effort: "medium" }, tools: [1, 2, 3], input: [{}, {}] };
    expect(describeRequestOutline(payload)).toBe('{ "model": "gpt-6-luna", "reasoning": { "effort": "medium" }, "tools": [ … 3 ], "input": [ … 2 ] }');
  });

  it("reads a JSON text and leaves out what the body does not carry", () => {
    expect(describeRequestOutline('{"model":"m","messages":[1]}')).toBe('{ "model": "m", "messages": [ … 1 ] }');
  });

  it("reads the body of a rebuilt request", () => {
    const payload = { reconstructed: true, body: { model: "OPENAI.GPT6_LUNA", reasoning_effort: "medium", messages: [1, 2], tools: [1] } };
    expect(describeRequestOutline(payload)).toBe('{ "model": "OPENAI.GPT6_LUNA", "reasoning_effort": "medium", "tools": [ … 1 ], "messages": [ … 2 ] }');
  });

  it("is null for a body that is no JSON object", () => {
    expect(describeRequestOutline("plain text")).toBeNull();
    expect(describeRequestOutline([1, 2])).toBeNull();
    expect(describeRequestOutline(null)).toBeNull();
    expect(describeRequestOutline({ other: 1 })).toBeNull();
  });
});
