import { describe, expect, test } from "vitest";
import { mapWireTraceStep } from "./agents-http-trace-mappers";

/**
 * The record changes of a writing call (`ToolCallRecordChanges`): every record with its fields before and after, a
 * record of an unknown operation or without a table left out, and a step without them reads as an empty list.
 */
describe("trace mappers: record changes of a writing call", () => {
  test("maps the records with their fields and the counts left out", () => {
    const step = mapWireTraceStep(
      {
        kind: "TOOL_CALL",
        stepId: "m7.call",
        effect: "WRITE",
        recordChanges: {
          elements: [
            {
              operation: "CHANGED",
              tableName: "SupportDirectives",
              recordId: 41,
              fieldChanges: { elements: [
                { fieldName: "status", before: "ACTIVE", after: "RETIRED", isCut: false },
                { fieldName: "", before: "x", after: "y" },
                { fieldName: "text", before: null, after: "Long…", isCut: true },
              ] },
              omittedFieldCount: 4,
            },
            { operation: "MOVED", tableName: "Notes", recordId: 1 },
            { operation: "CREATED", tableName: "", recordId: 2 },
            { operation: "CREATED", tableName: "Notes", recordId: null, fieldChanges: { elements: [{ fieldName: "text", after: "Hi" }] } },
          ],
          omittedRecordCount: 2,
        },
      },
      0,
    );
    expect(step?.recordChanges).toEqual([
      {
        operation: "CHANGED",
        tableName: "SupportDirectives",
        recordId: 41,
        fieldChanges: [
          { fieldName: "status", before: "ACTIVE", after: "RETIRED", isCut: false },
          { fieldName: "text", before: null, after: "Long…", isCut: true },
        ],
        omittedFieldCount: 4,
      },
      { operation: "CREATED", tableName: "Notes", recordId: null, fieldChanges: [{ fieldName: "text", before: null, after: "Hi", isCut: false }], omittedFieldCount: 0 },
    ]);
    expect(step?.omittedRecordChangeCount).toBe(2);
  });

  test("a model call carries its readable thinking, marked when the server cut it", () => {
    expect(mapWireTraceStep({ kind: "THINKING", stepId: "m3.model", thinkingSummary: "Checking the sum." }, 0)?.thinkingSummary).toBe("Checking the sum.");
    expect(mapWireTraceStep({ kind: "MODEL_CALL", stepId: "m4.model", thinkingSummary: "Long", isThinkingSummaryCut: true }, 0)?.thinkingSummary).toBe("Long…");
    expect(mapWireTraceStep({ kind: "THINKING", stepId: "m5.model", thinkingSummary: "  " }, 0)?.thinkingSummary).toBeNull();
  });

  test("a step without record changes reads as none", () => {
    const step = mapWireTraceStep({ kind: "TOOL_CALL", stepId: "m8.call", effect: "READ" }, 0);
    expect(step?.recordChanges).toEqual([]);
    expect(step?.omittedRecordChangeCount).toBe(0);
  });
});
