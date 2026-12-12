// @vitest-environment jsdom
import * as fs from "node:fs";
import * as path from "node:path";
import { afterEach, describe, expect, test } from "vitest";
import {
  AGENT_MODAL_OPEN_CLASS_NAME,
  DDD_BOTTOM_BAR_ATTRIBUTE,
  DDD_BOTTOM_BAR_CONTRACT_PROPERTIES,
  DDD_BOTTOM_BAR_LIFT_PROPERTY,
  DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY,
  DDD_BOTTOM_BAR_STATE_COMPOSER,
  DDD_BOTTOM_BAR_STATE_OTHER,
  DDD_BOTTOM_BAR_STATE_REST,
  DDD_CONTENT_INSET_LEFT_PROPERTY,
  DDD_KEYBOARD_INSET_PROPERTY,
  markDddBottomBarComposerFocus,
  readDddBottomBarState,
} from "./ddd-bottom-bar-contract";

/**
 * The bottom-bar contract with a host shell: the names are written by another package that never imports this one, so
 * the literal strings are pinned here. Changing one is a breaking change of the contract on both sides.
 */

afterEach(() => {
  document.body.removeAttribute(DDD_BOTTOM_BAR_ATTRIBUTE);
});

describe("the bottom-bar contract", () => {
  test("keeps its literal names", () => {
    expect(DDD_BOTTOM_BAR_ATTRIBUTE).toBe("data-ddd-bottom-bar");
    expect(DDD_BOTTOM_BAR_STATE_REST).toBe("rest");
    expect(DDD_BOTTOM_BAR_STATE_COMPOSER).toBe("composer");
    expect(DDD_BOTTOM_BAR_STATE_OTHER).toBe("other");
    expect(DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY).toBe("--ddd-bottom-bar-menu-width");
    expect(DDD_CONTENT_INSET_LEFT_PROPERTY).toBe("--ddd-content-inset-left");
    expect(DDD_KEYBOARD_INSET_PROPERTY).toBe("--ddd-keyboard-inset");
    expect(DDD_BOTTOM_BAR_LIFT_PROPERTY).toBe("--ddd-bottom-bar-lift");
    expect(AGENT_MODAL_OPEN_CLASS_NAME).toBe("agent-modal-open");
  });

  test("its properties are the ones the package check lets the stylesheet read", () => {
    const checkScript = fs.readFileSync(path.resolve(__dirname, "../../../scripts/check-package.mjs"), "utf-8");
    const allowlist = /const HOST_SHELL_CONTRACT_PROPERTIES = \[([^\]]*)\]/.exec(checkScript)?.[1] ?? "";
    expect([...allowlist.matchAll(/"([^"]+)"/g)].map((match) => match[1])).toEqual([...DDD_BOTTOM_BAR_CONTRACT_PROPERTIES]);
  });

  test("the stylesheet reads exactly these names", () => {
    const stylesheet = fs.readFileSync(path.resolve(__dirname, "AgentComposerBar.module.scss"), "utf-8");
    const contractReads = new Set([...stylesheet.matchAll(/var\((--ddd-[a-z-]+)/g)].map((match) => match[1]));
    expect([...contractReads].sort()).toEqual([...DDD_BOTTOM_BAR_CONTRACT_PROPERTIES].sort());
    expect(stylesheet).toContain('body[data-ddd-bottom-bar="other"]');
    expect(stylesheet).toContain("body.agent-modal-open");
  });

  test("the composer writes `composer` on focus and `rest` on blur, only while the attribute is present", () => {
    expect(markDddBottomBarComposerFocus(true)).toBe(false);
    expect(document.body.hasAttribute(DDD_BOTTOM_BAR_ATTRIBUTE)).toBe(false);
    expect(readDddBottomBarState()).toBeNull();

    document.body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, "rest");
    expect(markDddBottomBarComposerFocus(true)).toBe(true);
    expect(readDddBottomBarState()).toBe("composer");
    expect(markDddBottomBarComposerFocus(false)).toBe(true);
    expect(readDddBottomBarState()).toBe("rest");
  });

  test("never overwrites `other`, neither on focus nor on blur", () => {
    document.body.setAttribute(DDD_BOTTOM_BAR_ATTRIBUTE, "other");
    expect(markDddBottomBarComposerFocus(true)).toBe(false);
    expect(markDddBottomBarComposerFocus(false)).toBe(false);
    expect(readDddBottomBarState()).toBe("other");
  });
});
