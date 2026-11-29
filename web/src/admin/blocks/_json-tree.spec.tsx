import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { formatJsonScalar, formatJsonText, jsonChildCountOf, jsonChildEntriesOf, jsonValueKindOf, parseJsonContainer, windowJsonEntries } from "./json-tree";
import { JsonTree } from "./JsonTree";

describe("the JSON tree helpers", () => {
  it("tell the kind of a value", () => {
    expect([{}, [], "a", 1, true, null, undefined].map(jsonValueKindOf)).toEqual(["object", "array", "string", "number", "boolean", "null", "null"]);
  });

  it("parse a text only when it is a JSON object or array", () => {
    expect(parseJsonContainer('  {"a": 1}\n')).toEqual({ a: 1 });
    expect(parseJsonContainer("[1, 2]")).toEqual([1, 2]);
    expect(parseJsonContainer('"text"')).toBeUndefined();
    expect(parseJsonContainer("42")).toBeUndefined();
    expect(parseJsonContainer("## A heading\n{not json}")).toBeUndefined();
    expect(parseJsonContainer('{"broken": ')).toBeUndefined();
    expect(parseJsonContainer("[link](https://example.com) and more]")).toBeUndefined();
    expect(parseJsonContainer("")).toBeUndefined();
  });

  it("list the children of an object by key and of an array by index", () => {
    expect(jsonChildEntriesOf({ b: 1, a: [2] })).toEqual([
      { key: "b", value: 1 },
      { key: "a", value: [2] },
    ]);
    expect(jsonChildEntriesOf(["x", "y"])).toEqual([
      { key: 0, value: "x" },
      { key: 1, value: "y" },
    ]);
    expect(jsonChildEntriesOf("scalar")).toEqual([]);
    expect([jsonChildCountOf({ a: 1, b: 2 }), jsonChildCountOf([1, 2, 3]), jsonChildCountOf(5)]).toEqual([2, 3, 0]);
  });

  it("cut a long list to a window and say how many entries wait", () => {
    const entries = Array.from({ length: 250 }, (_, index) => index);
    expect(windowJsonEntries(entries, 100)).toMatchObject({ hiddenCount: 150 });
    expect(windowJsonEntries(entries, 100).visible).toHaveLength(100);
    expect(windowJsonEntries(entries, 400)).toMatchObject({ hiddenCount: 0 });
    expect(windowJsonEntries(entries, 0).visible).toEqual([0]);
  });

  it("write scalars as JSON and a value as indented text", () => {
    expect(['a "quoted" text', 3.5, false, null].map(formatJsonScalar)).toEqual(['"a \\"quoted\\" text"', "3.5", "false", "null"]);
    expect(formatJsonText({ a: [1] })).toBe('{\n  "a": [\n    1\n  ]\n}');
    expect(formatJsonText(undefined)).toBe("null");
  });
});

const VALUE = {
  type: "function",
  function: { name: "load_skills", parameters: { type: "object", required: ["skill_names"] } },
  count: 3,
  strict: true,
  nothing: null,
};

describe("JsonTree", () => {
  it("opens the levels up to the default depth and sums up the closed ones", () => {
    const { container } = render(<JsonTree value={VALUE} defaultExpandDepth={2} aria-label="Schema" />);
    expect(screen.getByRole("tree", { name: "Schema" })).toBeTruthy();
    // depth 0 (root) and depth 1 (`function`) are open; `parameters` (depth 2) is closed and summed up
    expect(container.textContent).toContain('"name": "load_skills"');
    expect(container.textContent).toContain('"parameters": {2 keys}');
    expect(container.textContent).not.toContain("skill_names");
  });

  it("opens and closes a container on its line", () => {
    const { container } = render(<JsonTree value={VALUE} defaultExpandDepth={2} />);
    const parameters = screen.getByRole("button", { name: /"parameters"/ });
    expect(parameters.getAttribute("aria-expanded")).toBe("false");
    fireEvent.click(parameters);
    expect(parameters.getAttribute("aria-expanded")).toBe("true");
    expect(container.textContent).toContain('"required": [1 item]');
    fireEvent.click(parameters);
    expect(container.textContent).not.toContain('"required"');
  });

  it("shows only the root line at depth 0, and colours scalars by kind", () => {
    const closed = render(<JsonTree value={VALUE} defaultExpandDepth={0} />);
    expect(closed.container.textContent).toBe("{5 keys}");
    closed.unmount();
    // the depth is a default: it decides what is open when the tree is first drawn
    const { container } = render(<JsonTree value={{ text: "a", count: 3, strict: true, nothing: null }} defaultExpandDepth={1} />);
    expect(container.querySelector(".text-success")?.textContent).toBe('"a"');
    expect(container.querySelector(".text-warning")?.textContent).toBe("3");
    expect(container.querySelector(".text-primary-emphasis")?.textContent).toBe("true");
  });

  it("windows a large array and adds the next window on request", () => {
    const { container } = render(<JsonTree value={Array.from({ length: 25 }, (_, index) => `item-${index}`)} defaultExpandDepth={1} windowSize={10} />);
    expect(container.querySelectorAll('li[role="treeitem"]')).toHaveLength(1 + 10);
    const more = container.querySelector('[data-slot="json-tree-show-more"]') as HTMLElement;
    expect(more.textContent).toBe("Show 10 more (15 not shown)");
    fireEvent.click(more);
    expect(container.querySelectorAll('li[role="treeitem"]')).toHaveLength(1 + 20);
    fireEvent.click(container.querySelector('[data-slot="json-tree-show-more"]') as HTMLElement);
    expect(container.querySelectorAll('li[role="treeitem"]')).toHaveLength(1 + 25);
    expect(container.querySelector('[data-slot="json-tree-show-more"]')).toBeNull();
  });

  it("draws an empty container without a toggle and never inserts a string as markup", () => {
    const { container } = render(<JsonTree value={{ empty: [], html: "<img src=x onerror=alert(1)>" }} defaultExpandDepth={1} />);
    expect(container.textContent).toContain('"empty": []');
    expect(container.querySelector("img")).toBeNull();
    expect(container.textContent).toContain("<img src=x onerror=alert(1)>");
  });
});
