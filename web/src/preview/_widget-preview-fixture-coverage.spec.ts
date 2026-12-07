// @vitest-environment jsdom
import { describe, expect, it } from "vitest";
import { packageConversationWidgets } from "../renderer/conversationWidgetRegistry";
import { findWidgetPreviewFixtures, widgetPreviewFixtureFiles } from "./widget-preview-fixtures";

/**
 * Every widget the package registers has preview fixtures, or is named here with the reason it has none. A host's
 * widget catalog (a preview gallery, an image tester) starts from the package's fixtures; a widget added without them
 * shows up there as a gap. A new widget adds its `*.preview-fixtures.json` next to it, or a line here.
 */
const PACKAGE_WIDGETS_WITHOUT_PREVIEW_FIXTURES: Readonly<Record<string, string>> = {
  AttachedFiles: "the owner's own uploads echoed above the message; the host's composer sends it, no agent output",
  ImageGallery: "pictures read through the host's FilePreviewSource; the preview has no file store to read them from",
};

const packageWireNames = (): string[] => packageConversationWidgets.map((entry) => entry.name).sort();

describe("the preview fixtures cover the package's widgets", () => {
  it.each(packageWireNames())("%s has preview fixtures or an exclusion with its reason", (wireName) => {
    const hasFixtures = findWidgetPreviewFixtures(wireName).length > 0;
    const exclusionReason = PACKAGE_WIDGETS_WITHOUT_PREVIEW_FIXTURES[wireName];
    expect(hasFixtures || (exclusionReason ?? "").length > 0, wireName).toBe(true);
    // An exclusion is dropped once the widget has fixtures.
    expect(hasFixtures && exclusionReason !== undefined, wireName).toBe(false);
  });

  it("excludes only registered widgets", () => {
    const registered = packageWireNames();
    for (const excludedWireName of Object.keys(PACKAGE_WIDGETS_WITHOUT_PREVIEW_FIXTURES)) {
      expect(registered, excludedWireName).toContain(excludedWireName);
    }
  });

  it("names only registered widgets in the fixture files", () => {
    const registered = packageWireNames();
    for (const fixtureFile of widgetPreviewFixtureFiles) expect(registered, fixtureFile.wireName).toContain(fixtureFile.wireName);
  });

  it("gives every fixture a name and a payload", () => {
    for (const fixtureFile of widgetPreviewFixtureFiles) {
      for (const fixture of fixtureFile.fixtures) {
        expect(fixture.name.length, fixtureFile.wireName).toBeGreaterThan(0);
        expect(typeof fixture.payload, `${fixtureFile.wireName}/${fixture.name}`).toBe("object");
      }
    }
  });
});
