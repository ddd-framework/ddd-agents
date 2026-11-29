import type { AgentInspectTouchedFile, AgentInspectTouchedMount } from "./agent-inspect-types";

// The touched files of a sandbox as a tree: one group per mount, folders before files, each file with its history.
// Pure, so the tree is covered by tests.

export interface TouchedFilesDirectoryNode {
  type: "directory";
  /** The folder's name; a chain of folders with nothing else in them is one node (`src/reports`). */
  name: string;
  /** The folder's path in its mount. */
  path: string;
  children: TouchedFilesNode[];
}

export interface TouchedFilesFileNode {
  type: "file";
  name: string;
  path: string;
  file: AgentInspectTouchedFile;
}

export type TouchedFilesNode = TouchedFilesDirectoryNode | TouchedFilesFileNode;

export interface TouchedFilesMountGroup {
  key: string;
  mountKind: string | null;
  mountName: string | null;
  driveSpaceId: number | null;
  fileCount: number;
  linesAdded: number;
  linesRemoved: number;
  nodes: TouchedFilesNode[];
}

/** The key of a file in the whole tree: its mount and its path. */
export const touchedFileKeyOf = (mountKey: string, path: string): string => `${mountKey}::${path}`;

/** The key of a mount: its kind, its name and its drive space. */
export const touchedMountKeyOf = (mount: Pick<AgentInspectTouchedMount, "mountKind" | "mountName" | "driveSpaceId">): string =>
  `${mount.mountKind ?? ""}|${mount.mountName ?? ""}|${mount.driveSpaceId ?? ""}`;

const segmentsOf = (path: string): string[] => path.split("/").filter((segment) => segment !== "");

const compareNodes = (first: TouchedFilesNode, second: TouchedFilesNode): number => {
  if (first.type !== second.type) return first.type === "directory" ? -1 : 1;
  return first.name.localeCompare(second.name, undefined, { numeric: true, sensitivity: "base" });
};

/** Folders before files, each by name; a folder whose only child is a folder is joined with it. */
const finishNodes = (nodes: TouchedFilesNode[]): TouchedFilesNode[] =>
  nodes
    .map((node): TouchedFilesNode => {
      if (node.type === "file") return node;
      let directory: TouchedFilesDirectoryNode = { ...node, children: finishNodes(node.children) };
      while (directory.children.length === 1 && directory.children[0].type === "directory") {
        const onlyChild = directory.children[0];
        directory = { type: "directory", name: `${directory.name}/${onlyChild.name}`, path: onlyChild.path, children: onlyChild.children };
      }
      return directory;
    })
    .sort(compareNodes);

/** The files of one mount as a tree of folders. */
export const buildTouchedFilesNodes = (files: readonly AgentInspectTouchedFile[]): TouchedFilesNode[] => {
  const rootNodes: TouchedFilesNode[] = [];
  const directoryByPath = new Map<string, TouchedFilesDirectoryNode>();
  for (const file of files) {
    const segments = segmentsOf(file.path);
    if (segments.length === 0) continue;
    let siblings = rootNodes;
    let directoryPath = "";
    for (const segment of segments.slice(0, -1)) {
      directoryPath = directoryPath === "" ? segment : `${directoryPath}/${segment}`;
      let directory = directoryByPath.get(directoryPath);
      if (directory === undefined) {
        directory = { type: "directory", name: segment, path: directoryPath, children: [] };
        directoryByPath.set(directoryPath, directory);
        siblings.push(directory);
      }
      siblings = directory.children;
    }
    siblings.push({ type: "file", name: segments[segments.length - 1], path: file.path, file });
  }
  return finishNodes(rootNodes);
};

/** The touched files by mount, as trees; a mount without files is left out. */
export const buildTouchedFilesTree = (mounts: readonly AgentInspectTouchedMount[]): TouchedFilesMountGroup[] =>
  mounts
    .filter((mount) => mount.files.length > 0)
    .map((mount) => ({
      key: touchedMountKeyOf(mount),
      mountKind: mount.mountKind,
      mountName: mount.mountName,
      driveSpaceId: mount.driveSpaceId,
      fileCount: mount.files.length,
      linesAdded: mount.files.reduce((sum, file) => sum + file.linesAdded, 0),
      linesRemoved: mount.files.reduce((sum, file) => sum + file.linesRemoved, 0),
      nodes: buildTouchedFilesNodes(mount.files),
    }));

export interface TouchedFilesRow {
  key: string;
  /** 0 for a node directly below its mount. */
  depth: number;
  node: TouchedFilesNode;
}

/** The nodes of a mount as rows in display order, each with its depth; the folders named in `closedPaths` stay shut. */
export const flattenTouchedFilesNodes = (nodes: readonly TouchedFilesNode[], closedPaths: ReadonlySet<string> = new Set(), depth = 0): TouchedFilesRow[] =>
  nodes.flatMap((node): TouchedFilesRow[] => {
    const row: TouchedFilesRow = { key: `${node.type}:${node.path}`, depth, node };
    if (node.type === "file" || closedPaths.has(node.path)) return [row];
    return [row, ...flattenTouchedFilesNodes(node.children, closedPaths, depth + 1)];
  });

/** The file of a key (`touchedFileKeyOf`) with its mount; null when the tree holds none. */
export const findTouchedFile = (
  mounts: readonly AgentInspectTouchedMount[],
  fileKey: string | null,
): { mount: AgentInspectTouchedMount; file: AgentInspectTouchedFile } | null => {
  if (fileKey === null) return null;
  for (const mount of mounts) {
    const mountKey = touchedMountKeyOf(mount);
    const file = mount.files.find((candidate) => touchedFileKeyOf(mountKey, candidate.path) === fileKey);
    if (file) return { mount, file };
  }
  return null;
};
