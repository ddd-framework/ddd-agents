import { readFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import * as adminEntry from "./admin";
import * as connectionsApiEntry from "./admin-connections-api";
import * as connectionsPureEntry from "./connections-pure";

const entriesDirectory = dirname(fileURLToPath(import.meta.url));
const packageDirectory = resolve(entriesDirectory, "..", "..");

/** Specifiers of every import and re-export of a source file, type-only ones included. */
const IMPORT_PATTERN = /(?:^|[\s;])(?:import|export)\s*(?:type\s+)?(?:[^'"()]*?\sfrom\s*)?['"]([^'"\n]+)['"]/g;
/** Dynamic imports and `import("…")` type queries. */
const DYNAMIC_IMPORT_PATTERN = /\bimport\(\s*['"]([^'"\n]+)['"]\s*\)/g;

/** The source file a relative specifier names: as written, or with `.ts` / `.tsx` / `/index.ts`. */
const resolveSourceFile = (fromFile: string, specifier: string): string => {
  const base = resolve(dirname(fromFile), specifier);
  const candidates = [base, `${base}.ts`, `${base}.tsx`, join(base, "index.ts")];
  const found = candidates.find((candidate) => {
    try {
      readFileSync(candidate);
      return true;
    } catch {
      return false;
    }
  });
  if (found === undefined) throw new Error(`${fromFile} imports ${specifier}, which names no source file`);
  return found;
};

/** Every source file an entry reaches through its relative imports, and every other specifier on the way. */
const walkImportGraph = (entryFile: string): { files: Set<string>; packageImports: string[] } => {
  const files = new Set<string>();
  const packageImports: string[] = [];
  const pendingFiles = [entryFile];
  while (pendingFiles.length > 0) {
    const file = pendingFiles.pop()!;
    if (files.has(file)) continue;
    files.add(file);
    const text = readFileSync(file, "utf-8");
    const specifiers = [...text.matchAll(IMPORT_PATTERN), ...text.matchAll(DYNAMIC_IMPORT_PATTERN)].map((match) => match[1]!);
    for (const specifier of specifiers) {
      if (specifier.startsWith("./") || specifier.startsWith("../")) pendingFiles.push(resolveSourceFile(file, specifier));
      else packageImports.push(`${file.slice(packageDirectory.length + 1)} → ${specifier}`);
    }
  }
  return { files, packageImports };
};

/** The connections without any package: builders, wire types, values and OAuth helpers, for a host without admin-ui. */
describe("./connections/pure", () => {
  it("imports no package at all, type-only imports included", () => {
    const { files, packageImports } = walkImportGraph(join(entriesDirectory, "connections-pure.ts"));
    expect(packageImports).toEqual([]);
    // the walk did follow the entry's modules
    const fileNames = [...files].map((file) => file.slice(packageDirectory.length + 1));
    expect(fileNames).toEqual(
      expect.arrayContaining([
        "src/admin/connections/agent-connections-requests.ts",
        "src/admin/connections/agent-connections-types.ts",
        "src/admin/connections/agent-connection-values.ts",
        "src/admin/connections/agent-connection-oauth.ts",
      ]),
    );
    expect(fileNames.every((fileName) => !fileName.endsWith(".tsx"))).toBe(true);
  });

  it("finds a package import when there is one (the walk is no empty pass)", () => {
    const { packageImports } = walkImportGraph(join(entriesDirectory, "admin-connections-api.ts"));
    expect(packageImports.some((packageImport) => packageImport.endsWith("→ @mgamadeus/ddd-admin-ui/logic/pure"))).toBe(true);
  });

  it("hands out the same builders, values and OAuth helpers as ./admin/connections-api and ./admin", () => {
    expect(connectionsPureEntry.buildAgentConnectionsRequests).toBe(connectionsApiEntry.buildAgentConnectionsRequests);
    expect(connectionsPureEntry.buildAgentConnectionsRequests).toBe(adminEntry.buildAgentConnectionsRequests);
    expect(connectionsPureEntry.AGENT_CONNECTION_LEVELS).toBe(connectionsApiEntry.AGENT_CONNECTION_LEVELS);
    expect(connectionsPureEntry.parseAgentConnectionLevels).toBe(connectionsApiEntry.parseAgentConnectionLevels);
    expect(connectionsPureEntry.canManageAgentConnection).toBe(connectionsApiEntry.canManageAgentConnection);
    expect(connectionsPureEntry.filterAgentConnections).toBe(connectionsApiEntry.filterAgentConnections);
    expect(connectionsPureEntry.resolveAgentConnectReturn).toBe(connectionsApiEntry.resolveAgentConnectReturn);
    expect(connectionsPureEntry.parsePendingAgentConnect).toBe(adminEntry.parsePendingAgentConnect);
    expect(connectionsPureEntry.isAgentConnectionDriveTeamShareAsConnection).toBe(adminEntry.isAgentConnectionDriveTeamShareAsConnection);
    expect(connectionsPureEntry.agentConnectionDriveTeamShareFilesLevelChoicesUnder).toBe(adminEntry.agentConnectionDriveTeamShareFilesLevelChoicesUnder);
    expect(connectionsPureEntry.AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION).toBe(connectionsApiEntry.AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION);
    expect(connectionsPureEntry.AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS).toBe(adminEntry.AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS);
  });

  it("builds the requests without admin-ui's helpers, the same way", () => {
    const requests = connectionsPureEntry.buildAgentConnectionsRequests("/api/admin/agent-connections//");
    expect(requests.list()).toEqual({ url: "/api/admin/agent-connections/connections" });
    expect(requests.approvals({ includeAnswered: true })).toEqual({ url: "/api/admin/agent-connections/approvals?includeAnswered=1" });
    expect(requests.searchDriveItems({ connectionId: 12, query: "a b", types: [], modifiedFrom: "" })).toEqual({
      url: "/api/admin/agent-connections/connections/12/driveItems/search?query=a%20b",
    });
    expect(requests.disconnect({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/disconnect", method: "POST" });
  });

  it("carries no api injection, hook, component, label or status map", () => {
    const names = Object.keys(connectionsPureEntry);
    for (const name of [
      "createAgentConnectionsApi",
      "createStaticAgentConnectionsApi",
      "agentConnectionsEndpointDefinitions",
      "AGENT_CONNECTIONS_TAG",
      "AgentConnectionsPanel",
      "AGENT_CONNECTION_LEVEL_LABEL",
      "AGENT_CONNECTION_STATUS",
    ]) {
      expect(names).not.toContain(name);
    }
  });

  it("is built, typed and exported as a subpath of the package", () => {
    const manifest = JSON.parse(readFileSync(join(packageDirectory, "package.json"), "utf-8")) as { exports: Record<string, unknown> };
    expect(manifest.exports["./connections/pure"]).toEqual({ types: "./dist/types/entries/connections-pure.d.ts", import: "./dist/connections-pure.js" });
    expect(readFileSync(join(packageDirectory, "vite.config.mjs"), "utf-8")).toMatch(/"connections-pure": "entries\/connections-pure\.ts"/);
    expect(readFileSync(join(packageDirectory, "tsconfig.build.json"), "utf-8")).toContain('"src/entries/connections-pure.ts"');
    const boundary = JSON.parse(readFileSync(join(packageDirectory, "boundary.json"), "utf-8")) as {
      optionalPeerImports: Record<string, string[]>;
      serverLoadableSubpaths: string[];
    };
    expect(boundary.optionalPeerImports["./connections/pure"]).toEqual([]);
    expect(boundary.serverLoadableSubpaths).toContain("./connections/pure");
  });
});
