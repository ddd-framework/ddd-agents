import { describeTraceModelName, readTraceRunResultText } from "./trace-format";

describe("the name of a model in words", () => {
  it("drops the provider and reads underscores as spaces, as the server's label does", () => {
    expect(describeTraceModelName("OPENAI.GPT6_LUNA")).toBe("GPT6 LUNA");
    expect(describeTraceModelName("OPENAI.GPT_LIVE_1.1")).toBe("GPT LIVE 1.1");
    expect(describeTraceModelName("LOCAL_MODEL")).toBe("LOCAL MODEL");
  });

  it("is none for no name", () => {
    expect(describeTraceModelName(null)).toBeNull();
    expect(describeTraceModelName("")).toBeNull();
  });
});

describe("the result of a sub-agent's run as text", () => {
  it("is the texts of a stored tool answer", () => {
    const stored = JSON.stringify({ content: [{ type: "text", text: "Rows 1–1 of 10." }, { type: "image", data: "…" }, { type: "text", text: "Worlds: #7" }], isError: false });
    expect(readTraceRunResultText(stored)).toBe("Rows 1–1 of 10.\n\nWorlds: #7");
  });

  it("is every other result as it is", () => {
    expect(readTraceRunResultText("10 campaigns run.")).toBe("10 campaigns run.");
    expect(readTraceRunResultText('{"count":10}')).toBe('{"count":10}');
    expect(readTraceRunResultText("{not json}")).toBe("{not json}");
    expect(readTraceRunResultText('{"content":[]}')).toBe('{"content":[]}');
  });

  it("is none for no result", () => {
    expect(readTraceRunResultText(null)).toBeNull();
    expect(readTraceRunResultText("  ")).toBeNull();
  });
});
