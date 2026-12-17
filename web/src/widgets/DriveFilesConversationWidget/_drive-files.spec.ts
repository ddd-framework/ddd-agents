import { describe, expect, it } from "vitest";
import {
  buildDriveFilesHydrationKey,
  DRIVE_FILES_MAX_FILES,
  driveFileCardToOpen,
  driveFileFamilyOf,
  driveFileThumbnailUrlOf,
  driveFileExcerptOf,
  DRIVE_FILE_EXCERPT_MAX_CHARACTERS,
  DRIVE_FILE_EXCERPT_MAX_LINES,
  isDriveFileBrowserPicture,
  driveFileTypeLabelOf,
  formatDriveFileSize,
  isDriveFileCardExpired,
  nodeIdOfReference,
  parseDriveDateTimeMs,
  parseDriveFilesPayload,
  safeDriveFileOpenLink,
  safeProviderOpenLink,
} from "./shared/drive-files";

const KEY_FIELD = "agentSpaceId";

describe("parseDriveFilesPayload", () => {
  it("reads store, references, title and the key attribute", () => {
    const request = parseDriveFilesPayload(
      JSON.stringify({ store: "drive", references: ["drive/812", "drive/9"], title: " Briefings " }),
      KEY_FIELD,
      "31",
    );
    expect(request).toEqual({ store: "drive", references: ["drive/812", "drive/9"], title: "Briefings", widgetSelfHydrationKey: 31 });
  });

  it("falls back to the key field of the payload and to no title", () => {
    const request = parseDriveFilesPayload(JSON.stringify({ store: "drive", references: ["drive/1"], agentSpaceId: 7 }), KEY_FIELD);
    expect(request?.widgetSelfHydrationKey).toBe(7);
    expect(request?.title).toBeNull();
  });

  it("drops blank, duplicate and non-string references and caps them", () => {
    const references = ["drive/1", " drive/1 ", "", 3, ...Array.from({ length: 120 }, (unused, index) => `drive/${index + 2}`)];
    const request = parseDriveFilesPayload(JSON.stringify({ store: "drive", references }), KEY_FIELD);
    expect(request?.references.length).toBe(DRIVE_FILES_MAX_FILES);
    expect(request?.references[0]).toBe("drive/1");
    expect(request?.references[1]).toBe("drive/2");
  });

  it("refuses a block without store or references, and broken JSON", () => {
    expect(parseDriveFilesPayload(JSON.stringify({ store: "", references: ["drive/1"] }), KEY_FIELD)).toBeNull();
    expect(parseDriveFilesPayload(JSON.stringify({ store: "drive", references: [] }), KEY_FIELD)).toBeNull();
    expect(parseDriveFilesPayload("{not json", KEY_FIELD)).toBeNull();
    expect(parseDriveFilesPayload(undefined, KEY_FIELD)).toBeNull();
  });

  it("ignores a key that is no positive integer", () => {
    const payload = JSON.stringify({ store: "drive", references: ["drive/1"] });
    expect(parseDriveFilesPayload(payload, KEY_FIELD, "abc")?.widgetSelfHydrationKey).toBeNull();
    expect(parseDriveFilesPayload(payload, KEY_FIELD, 0)?.widgetSelfHydrationKey).toBeNull();
  });
});

describe("buildDriveFilesHydrationKey", () => {
  it("differs per store, space and reference order, not per headline", () => {
    const base = { store: "drive", references: ["drive/1", "drive/2"], title: null, widgetSelfHydrationKey: 3 };
    const key = buildDriveFilesHydrationKey("DriveFiles", base);
    expect(key).not.toBe(buildDriveFilesHydrationKey("DriveFiles", { ...base, widgetSelfHydrationKey: 4 }));
    expect(key).not.toBe(buildDriveFilesHydrationKey("DriveFiles", { ...base, references: ["drive/2", "drive/1"] }));
    expect(key).toBe(buildDriveFilesHydrationKey("DriveFiles", { ...base, title: "Other headline" }));
  });
});

describe("references and links", () => {
  it("reads the node of a reference", () => {
    expect(nodeIdOfReference("drive/812")).toBe("812");
    expect(nodeIdOfReference("drivespaces/library/Logo.svg")).toBeNull();
    expect(nodeIdOfReference("812")).toBeNull();
  });

  it("keeps an app path and a same-origin URL, refuses everything else", () => {
    const origin = "https://admin.example.org";
    expect(safeDriveFileOpenLink("/admin/drive?space=3&path=%2FA&file=9", origin)).toBe("/admin/drive?space=3&path=%2FA&file=9");
    expect(safeDriveFileOpenLink("https://admin.example.org/drive?space=3", origin)).toBe("https://admin.example.org/drive?space=3");
    expect(safeDriveFileOpenLink("https://example.org/drive", origin)).toBeNull();
    expect(safeDriveFileOpenLink("//example.org/admin/drive", origin)).toBeNull();
    expect(safeDriveFileOpenLink("javascript:alert(1)", origin)).toBeNull();
    expect(safeDriveFileOpenLink("/\\example.org", origin)).toBeNull();
    expect(safeDriveFileOpenLink(null, origin)).toBeNull();
    expect(safeDriveFileOpenLink("https://admin.example.org/drive", null)).toBeNull();
  });

  it("refuses a link with a tab, line feed or carriage return, which the browser drops before it parses", () => {
    const origin = "https://admin.example.org";
    for (const control of ["\t", "\n", "\r"]) {
      expect(safeDriveFileOpenLink(`/${control}/evil.example/login`, origin)).toBeNull();
      expect(safeDriveFileOpenLink(`/${control}/evil.example/login`, null)).toBeNull();
      expect(safeDriveFileOpenLink(`/admin/drive?space=3${control}&file=9`, origin)).toBeNull();
      expect(safeDriveFileOpenLink(`/admin${control}/drive`, origin)).toBeNull();
      expect(safeDriveFileOpenLink(`https://admin.example.org/${control}drive`, origin)).toBeNull();
    }
    expect(safeDriveFileOpenLink("/\u0000/evil.example", origin)).toBeNull();
    expect(safeDriveFileOpenLink("/\u007f/evil.example", origin)).toBeNull();
    // An encoded tab stays part of the path: same origin.
    expect(safeDriveFileOpenLink("/%09/evil.example/login", origin)).toBe("/%09/evil.example/login");
    expect(safeDriveFileOpenLink("/%09/evil.example/login", null)).toBe("/%09/evil.example/login");
  });
});

describe("file family, type label and size", () => {
  it("maps content types and extensions to a family", () => {
    expect(driveFileFamilyOf({ name: "a.png", contentType: "image/png" })).toBe("IMAGE");
    expect(driveFileFamilyOf({ name: "logo.svg", contentType: "image/svg+xml" })).toBe("VECTOR");
    expect(driveFileFamilyOf({ name: "Plan.pdf", contentType: null })).toBe("PDF");
    expect(driveFileFamilyOf({ name: "Codes.xlsx", contentType: "application/octet-stream" })).toBe("SPREADSHEET");
    expect(driveFileFamilyOf({ name: "notes", contentType: null })).toBe("TEXT");
  });

  it("names the extension in capitals", () => {
    expect(driveFileTypeLabelOf({ name: "Codes.xlsx" })).toBe("XLSX");
    expect(driveFileTypeLabelOf({ name: "README" })).toBeNull();
  });

  it("formats sizes in the locale without a trailing zero", () => {
    expect(formatDriveFileSize(512, "en")).toBe("512 B");
    expect(formatDriveFileSize(2048, "en")).toBe("2 KB");
    expect(formatDriveFileSize(1572864, "de")).toBe("1,5 MB");
  });
});

describe("isDriveFileCardExpired", () => {
  const now = Date.UTC(2026, 10, 23, 12, 0, 0);

  it("reads the offsetless UTC expiry with a margin", () => {
    expect(isDriveFileCardExpired({ urlsExpireAt: "2026-11-23 12:10:00" }, now)).toBe(false);
    expect(isDriveFileCardExpired({ urlsExpireAt: "2026-11-23 12:00:20" }, now)).toBe(true);
    expect(isDriveFileCardExpired({ urlsExpireAt: "2026-11-23 11:59:00" }, now)).toBe(true);
  });

  it("counts a card without an expiry as expired", () => {
    expect(isDriveFileCardExpired({ urlsExpireAt: null }, now)).toBe(true);
    expect(isDriveFileCardExpired({}, now)).toBe(true);
  });
});

describe("parseDriveDateTimeMs", () => {
  it("reads an offsetless date-time as UTC, with or without seconds, and an ISO one with its offset", () => {
    expect(parseDriveDateTimeMs("2026-11-23 12:10:05")).toBe(Date.UTC(2026, 10, 23, 12, 10, 5));
    expect(parseDriveDateTimeMs(" 2026-11-23T12:10 ")).toBe(Date.UTC(2026, 10, 23, 12, 10, 0));
    expect(parseDriveDateTimeMs("2026-11-23T12:10:05+02:00")).toBe(Date.UTC(2026, 10, 23, 10, 10, 5));
  });

  it("answers null for nothing and for text that is no date-time", () => {
    expect(parseDriveDateTimeMs(null)).toBeNull();
    expect(parseDriveDateTimeMs(undefined)).toBeNull();
    expect(parseDriveDateTimeMs("  ")).toBeNull();
    expect(parseDriveDateTimeMs("yesterday")).toBeNull();
  });

  it("is exported by ./widgets beside the other DriveFiles helpers", async () => {
    const widgetsEntry = await import("../../entries/widgets");
    expect(widgetsEntry.parseDriveDateTimeMs).toBe(parseDriveDateTimeMs);
  });
});

describe("driveFileCardToOpen", () => {
  const file = (path: string, contentType: string | null = null) => ({
    name: path.split("/").pop() ?? path,
    path,
    contentType,
    isFolder: false,
  });
  const pptx = file("out/kampagnen-2026.pptx");
  const pdf = file("out/kampagnen-2026.pdf", "application/pdf");

  it("opens a file the browser shows as itself", () => {
    expect(driveFileCardToOpen(pdf, [pptx, pdf])).toBe(pdf);
    expect(driveFileCardToOpen(file("work/chart.png", "image/png"), [])?.path).toBe("work/chart.png");
  });

  it("opens the PDF twin of an office file in the same folder", () => {
    expect(driveFileCardToOpen(pptx, [pptx, pdf])).toBe(pdf);
  });

  it("opens nothing for an office file without a twin, a twin elsewhere or a folder", () => {
    expect(driveFileCardToOpen(pptx, [pptx])).toBeNull();
    expect(driveFileCardToOpen(pptx, [pptx, file("archiv/kampagnen-2026.pdf", "application/pdf")])).toBeNull();
    expect(driveFileCardToOpen({ ...pptx, isFolder: true }, [pdf])).toBeNull();
  });
});

describe("the store's pictures of a picture", () => {
  it("takes the thumbnail, else the tile picture; the browser check follows the original's type", () => {
    expect(driveFileThumbnailUrlOf({ thumbnailUrl: "https://s/t", tileUrl: "https://s/tile" })).toBe("https://s/t");
    expect(driveFileThumbnailUrlOf({ thumbnailUrl: null, tileUrl: "https://s/tile" })).toBe("https://s/tile");
    expect(driveFileThumbnailUrlOf({})).toBeNull();
    expect(isDriveFileBrowserPicture({ contentType: "image/jpeg" })).toBe(true);
    expect(isDriveFileBrowserPicture({ contentType: "image/heic" })).toBe(false);
    expect(isDriveFileBrowserPicture({ contentType: "image/svg+xml" })).toBe(false);
  });
});

describe("the first lines of a text file", () => {
  it("gives them as plain text when the card has no picture; a picture wins", () => {
    expect(driveFileExcerptOf({ previewExcerpt: "# Notes\n<script>alert(1)</script>\n\n" })).toBe("# Notes\n<script>alert(1)</script>");
    expect(driveFileExcerptOf({ previewExcerpt: "a\r\nb" })).toBe("a\nb");
    expect(driveFileExcerptOf({ previewExcerpt: "text", tileUrl: "https://s/tile" })).toBeNull();
    expect(driveFileExcerptOf({ previewExcerpt: "text", thumbnailUrl: "https://s/t" })).toBeNull();
    expect(driveFileExcerptOf({ previewExcerpt: "text", isFolder: true })).toBeNull();
    expect(driveFileExcerptOf({ previewExcerpt: " \n\t" })).toBeNull();
    expect(driveFileExcerptOf({ previewExcerpt: null })).toBeNull();
    expect(driveFileExcerptOf({})).toBeNull();
  });
  it("cuts to the lines and characters a tile draws", () => {
    const lines = Array.from({ length: 20 }, (_, index) => `line ${index}`).join("\n");
    expect(driveFileExcerptOf({ previewExcerpt: lines })?.split("\n")).toHaveLength(DRIVE_FILE_EXCERPT_MAX_LINES);
    expect(Array.from(driveFileExcerptOf({ previewExcerpt: "\u00e4".repeat(1000) }) ?? "")).toHaveLength(DRIVE_FILE_EXCERPT_MAX_CHARACTERS);
  });
});

describe("safeProviderOpenLink", () => {
  it("keeps a plain https link of a provider and refuses everything else", () => {
    expect(safeProviderOpenLink(" https://drive.example/file/d/1/view?usp=drivesdk ")).toBe("https://drive.example/file/d/1/view?usp=drivesdk");
    for (const refused of ["http://drive.example/x", "javascript:alert(1)", "https://user:pass@drive.example/x", "https://drive.example/a b", "https://drive.example/\u202e", "//drive.example/x", "/admin/drive", "", null, undefined]) {
      expect(safeProviderOpenLink(refused)).toBeNull();
    }
  });
});
