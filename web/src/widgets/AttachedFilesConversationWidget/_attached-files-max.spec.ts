import { afterEach, describe, expect, test } from "vitest";
import { getAttachedFilesMax, setAgentsEnvironment } from "../../provider/environment";
import { buildAttachedFilesComposerWidget, readAttachedFiles } from "./attached-files";

const files = (count: number) => Array.from({ length: count }, (_, position) => ({ reference: `drive/${800 + position}`, name: `f${position}.png`, isImage: true }));

describe("the most files of an AttachedFiles block", () => {
  afterEach(() => setAgentsEnvironment({}));

  test("is 12 by default and the app's value otherwise, at most 50", () => {
    expect(getAttachedFilesMax()).toBe(12);
    setAgentsEnvironment({ attachedFilesMax: 3 });
    expect(getAttachedFilesMax()).toBe(3);
    expect(readAttachedFiles({ files: files(5) })).toHaveLength(3);
    expect((buildAttachedFilesComposerWidget(files(5)).fields as { files: unknown[] }).files).toHaveLength(3);
    setAgentsEnvironment({ attachedFilesMax: 500 });
    expect(getAttachedFilesMax()).toBe(50);
    setAgentsEnvironment({ attachedFilesMax: 0 });
    expect(getAttachedFilesMax()).toBe(12);
  });
});
