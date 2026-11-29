import type { AgentInspectTouchedFile, AgentInspectTouchedMount } from "./agent-inspect-types";
import { buildTouchedFilesNodes, buildTouchedFilesTree, findTouchedFile, flattenTouchedFilesNodes, touchedFileKeyOf, touchedMountKeyOf } from "./touched-files-tree";

const fileOf = (path: string, facts: Partial<AgentInspectTouchedFile> = {}): AgentInspectTouchedFile => ({
  path,
  changeCount: 1,
  lastChangeType: "MODIFIED",
  linesAdded: 0,
  linesRemoved: 0,
  history: [],
  ...facts,
});

const mountOf = (mountName: string, files: AgentInspectTouchedFile[], facts: Partial<AgentInspectTouchedMount> = {}): AgentInspectTouchedMount => ({
  mountKind: "OWN_DRIVE",
  mountName,
  driveSpaceId: null,
  files,
  ...facts,
});

describe("the touched files of a mount as a tree", () => {
  it("puts folders before files and sorts each by name, numbers by value", () => {
    const nodes = buildTouchedFilesNodes([fileOf("notes.md"), fileOf("src/b.ts"), fileOf("src/a.ts"), fileOf("data/part-10.csv"), fileOf("data/part-2.csv"), fileOf("README.md")]);
    expect(nodes.map((node) => `${node.type}:${node.name}`)).toEqual(["directory:data", "directory:src", "file:notes.md", "file:README.md"]);
    const dataNode = nodes[0];
    expect(dataNode.type === "directory" ? dataNode.children.map((child) => child.name) : []).toEqual(["part-2.csv", "part-10.csv"]);
  });

  it("joins a chain of folders with nothing else in them into one node", () => {
    const nodes = buildTouchedFilesNodes([fileOf("reports/2026/march/summary.md"), fileOf("reports/2026/march/figures.csv")]);
    expect(nodes).toHaveLength(1);
    expect(nodes[0]).toMatchObject({ type: "directory", name: "reports/2026/march", path: "reports/2026/march" });
    expect(nodes[0].type === "directory" ? nodes[0].children.map((child) => child.name) : []).toEqual(["figures.csv", "summary.md"]);
  });

  it("stops joining where a folder holds a file or a second folder", () => {
    const nodes = buildTouchedFilesNodes([fileOf("src/app/main.ts"), fileOf("src/index.ts")]);
    expect(nodes[0]).toMatchObject({ type: "directory", name: "src" });
    expect(nodes[0].type === "directory" ? nodes[0].children.map((child) => `${child.type}:${child.name}`) : []).toEqual(["directory:app", "file:index.ts"]);
  });

  it("reads a path with a leading or a doubled slash and skips an empty one", () => {
    const nodes = buildTouchedFilesNodes([fileOf("/work//out.txt"), fileOf("")]);
    expect(nodes).toHaveLength(1);
    expect(nodes[0]).toMatchObject({ type: "directory", name: "work" });
    expect(nodes[0].type === "directory" ? nodes[0].children[0] : null).toMatchObject({ type: "file", name: "out.txt", path: "/work//out.txt" });
  });

  it("keeps the file with its history on its node", () => {
    const file = fileOf("a.txt", { changeCount: 3, lastChangeType: "DELETED" });
    expect(buildTouchedFilesNodes([file])[0]).toMatchObject({ type: "file", file });
  });
});

describe("the touched files by mount", () => {
  const mounts = [
    mountOf("workspace", [fileOf("src/a.ts", { linesAdded: 12, linesRemoved: 3 }), fileOf("src/b.ts", { linesAdded: 1 })]),
    mountOf("empty", []),
    mountOf("shared", [fileOf("src/a.ts", { linesRemoved: 4 })], { mountKind: "SHARED_DRIVE", driveSpaceId: 7 }),
  ];

  it("groups by mount with its totals and leaves a mount without files out", () => {
    const tree = buildTouchedFilesTree(mounts);
    expect(tree.map((group) => group.mountName)).toEqual(["workspace", "shared"]);
    expect(tree[0]).toMatchObject({ key: "OWN_DRIVE|workspace|", fileCount: 2, linesAdded: 13, linesRemoved: 3 });
    expect(tree[1]).toMatchObject({ key: "SHARED_DRIVE|shared|7", fileCount: 1, linesAdded: 0, linesRemoved: 4 });
  });

  it("tells the same path in two mounts apart", () => {
    const workspaceKey = touchedFileKeyOf(touchedMountKeyOf(mounts[0]), "src/a.ts");
    const sharedKey = touchedFileKeyOf(touchedMountKeyOf(mounts[2]), "src/a.ts");
    expect(workspaceKey).not.toBe(sharedKey);
    expect(findTouchedFile(mounts, workspaceKey)?.mount.mountName).toBe("workspace");
    expect(findTouchedFile(mounts, sharedKey)?.file.linesRemoved).toBe(4);
    expect(findTouchedFile(mounts, "OWN_DRIVE|workspace|::missing.ts")).toBeNull();
    expect(findTouchedFile(mounts, null)).toBeNull();
  });
});

describe("the tree as rows", () => {
  const nodes = buildTouchedFilesNodes([fileOf("src/app/main.ts"), fileOf("src/index.ts"), fileOf("top.md")]);

  it("lists every node in display order with its depth", () => {
    expect(flattenTouchedFilesNodes(nodes).map((row) => `${row.depth} ${row.node.name}`)).toEqual(["0 src", "1 app", "2 main.ts", "1 index.ts", "0 top.md"]);
  });

  it("keeps a closed folder as a row and hides what is in it", () => {
    expect(flattenTouchedFilesNodes(nodes, new Set(["src/app"])).map((row) => row.node.name)).toEqual(["src", "app", "index.ts", "top.md"]);
    expect(flattenTouchedFilesNodes(nodes, new Set(["src"])).map((row) => row.node.name)).toEqual(["src", "top.md"]);
  });

  it("gives a folder and a file of one path different keys", () => {
    const rows = flattenTouchedFilesNodes(buildTouchedFilesNodes([fileOf("build/out"), fileOf("build")]));
    expect(new Set(rows.map((row) => row.key)).size).toBe(rows.length);
  });
});
