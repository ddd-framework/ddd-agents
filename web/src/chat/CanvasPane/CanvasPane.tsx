import { Button, Icon, LoadingSpinner } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import React, { Fragment, type KeyboardEvent as ReactKeyboardEvent, useEffect, useId, useMemo, useRef, useState } from "react";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetContext";
import { ConversationWidgetErrorBoundary } from "../../renderer/ConversationWidgetErrorBoundary";
import { canvasBehaviourOf } from "../../renderer/canvas/canvas-behaviours";
import {
  canvasBodies,
  canvasFeatureFlagOf,
} from "../../renderer/canvas/canvasBodies";
import { CanvasTitleSlotContext } from "../../renderer/canvas/canvas-title-slot-context";
import { ConversationWidgetFeatureGate } from "../../renderer/_access/ConversationWidgetFeatureGate";
import { normalizeServerMessageToMarkdown } from "../normalize-server-message-to-markdown";
import type { ChatMessage } from "../chat-message";
import { useAgentsEnvironment } from "../../provider/AgentsProvider";
import { useCanvasLayout } from "../canvas-layout";
import { translateText } from "../../provider/environment";
import {
  type CanvasAction,
  CanvasHeadContext,
  type CanvasHeadReport,
  type CanvasPrimaryIconAction,
  splitCanvasPhoneActions,
} from "../../renderer/canvas/canvas-head-context";
import { AgentSheet, AgentSheetRow } from "../phone/AgentSheet";
import { MiddleEllipsisText } from "../phone/middle-ellipsis";
import { closeAgentPhoneLayers } from "../phone/phone-layers";
import { useAgentsPhoneLayout } from "../phone/phone-layout";
import classes from "./CanvasPane.module.scss";

interface CanvasPaneProps {
  /** The host's loaded messages — a message-anchored canvas body parses its fence out of its anchor message. */
  messages: ChatMessage[] | null;
  /** Render as a rounded surface card (agent side-split — the pane is inset below the floating top bar). */
  boxed?: boolean;
  /** The short name the open body reports (`useCanvasLabel`): the title of the phone layout's top row. */
  label?: string | null;
}

const CANVAS_FOCUSABLE_SELECTOR =
  'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

// The canvas slides in via a main-thread react-spring animation. Mounting a heavy body (e.g. an app's full list
// page) DURING that slide blocks the animation frames and makes opening stagger. So we hold the content for a beat — a
// light loader fills the pane while it slides in, then the body mounts.
const CANVAS_OPEN_SETTLE_MS = 350;

const OpeningLoader = () => (
  // Cheap, content-agnostic placeholder shown while the canvas slides in, so the open animation isn't blocked by the
  // body's mount. A centered spinner (not a content-shaped skeleton) because the canvas hosts many different bodies.
  <div className={classes.openingLoader} aria-hidden>
    <LoadingSpinner />
  </div>
);

/**
 * The CANVAS PANE — renders the canvas the chat's slice points at (`canvas`, a pointer to its anchor): the body from
 * `canvasBodies`, keyed on `mountGeneration`, geometry from its behaviour (`canvasBehaviourOf`), the canvas's own feature gate and the
 * shared error boundary. A message-anchored body receives its anchor message's markdown and re-reads its widget's
 * payload from it — nothing but the pointer is stored anywhere.
 */
export const CanvasPane = ({ messages, boxed = false, label = null }: CanvasPaneProps) => {
  const CanvasBodyContainer = useAgentsEnvironment().CanvasBodyContainer ?? Fragment;
  const { canvas, closeCanvas, chatAgentSpaceKey } = useConversationWidgetContext();
  // A host that frames the canvas itself (`AgentsEnvironment.canvasLayout`) may close it from its own chrome and paint
  // its own card.
  const { showsCloseButton, paneSurface } = useCanvasLayout();

  // Re-deferred on every open (the mountGeneration changes each time a canvas mounts).
  const mountGeneration = canvas?.mountGeneration;
  const [contentReady, setContentReady] = useState(false);
  const [titleSlot, setTitleSlot] = useState<HTMLDivElement | null>(null);
  // The phone layout (`AgentsEnvironment.phoneLayout`): the canvas is the whole screen with a top row of its own (back,
  // the title cut in the middle with the caption under it, the body's icon button, "…"), the body in a 16 px gutter and
  // up to two actions at the thumb; the chat's composer is not on it.
  const isPhoneLayout = useAgentsPhoneLayout();
  const [caption, setCaption] = useState<string | null>(null);
  const [actions, setActions] = useState<readonly CanvasAction[]>([]);
  const [primaryIconAction, setPrimaryIconAction] = useState<CanvasPrimaryIconAction | null>(null);
  const [isMoreOpen, setMoreOpen] = useState(false);
  const headReport = useMemo<CanvasHeadReport>(() => ({ setCaption, setActions, setPrimaryIconAction }), []);
  const phoneRootRef = useRef<HTMLDivElement>(null);
  const phoneTitleRef = useRef<HTMLHeadingElement>(null);
  const openerRef = useRef<HTMLElement | null>(null);
  const phoneTitleId = useId();
  const isCanvasShown = canvas !== null;
  // One layer at a time: the canvas closes an open sheet; the focus goes to its title and back to the opener after.
  useEffect(() => {
    if (!isPhoneLayout || !isCanvasShown) return undefined;
    openerRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    closeAgentPhoneLayers();
    phoneTitleRef.current?.focus({ preventScroll: true });
    return () => {
      const opener = openerRef.current;
      openerRef.current = null;
      if (opener?.isConnected) opener.focus({ preventScroll: true });
    };
  }, [isPhoneLayout, isCanvasShown]);
  useEffect(() => {
    setContentReady(false);
    const timer = window.setTimeout(() => setContentReady(true), CANVAS_OPEN_SETTLE_MS);
    return () => window.clearTimeout(timer);
  }, [mountGeneration]);

  if (!canvas) {
    return null;
  }
  const Body = canvasBodies[canvas.canvasId];

  const behaviour = canvasBehaviourOf(canvas.canvasId);
  const featureFlag = canvasFeatureFlagOf(canvas.canvasId);
  const anchor = canvas.anchor;
  const anchorMessage =
    anchor.kind === "message" ? (messages ?? []).find((message) => message.id === anchor.messageId) : undefined;
  const anchorMessageMarkdown =
    anchorMessage !== undefined ? normalizeServerMessageToMarkdown(anchorMessage.message) : null;
  const hasTitleSlot = !!behaviour?.titleBesideCloseButton;
  const surfaceByHost = paneSurface === "none";
  const body = <Body canvas={canvas} agentSpaceKey={chatAgentSpaceKey} anchorMessageMarkdown={anchorMessageMarkdown} />;
  const bodyContent = contentReady ? (
    // The app's wrapper of a canvas body (host application: canvas-hosted list pages must not rewrite the page URL).
    <CanvasBodyContainer>
      <CanvasTitleSlotContext.Provider value={hasTitleSlot ? titleSlot : null}>
        <CanvasHeadContext.Provider value={headReport}>
          <ConversationWidgetErrorBoundary widgetName={`canvas:${canvas.canvasId}`}>
            {featureFlag ? (
              // The canvas owns its gate (not inherited from an opener): a restored or page-opened canvas has no
              // widget mount to inherit it from. A page anchor's agent space is the gate's agent space.
              <ConversationWidgetFeatureGate
                featureFlag={featureFlag}
                agentSpaceKeyAttribute={anchor.kind === "page" ? anchor.agentSpaceKey : undefined}
              >
                {body}
              </ConversationWidgetFeatureGate>
            ) : (
              body
            )}
          </ConversationWidgetErrorBoundary>
        </CanvasHeadContext.Provider>
      </CanvasTitleSlotContext.Provider>
    </CanvasBodyContainer>
  ) : (
    <OpeningLoader />
  );

  if (isPhoneLayout) {
    const { shown: shownActions, more: moreActions } = splitCanvasPhoneActions(actions);
    // Escape (and the system's back mapped to it) closes the canvas; Tab stays inside it.
    const handlePhoneKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
      const root = phoneRootRef.current;
      if (!root || event.defaultPrevented) return;
      if (event.key === "Escape") {
        event.preventDefault();
        event.stopPropagation();
        closeCanvas(true);
        return;
      }
      if (event.key !== "Tab") return;
      const focusables = Array.from(root.querySelectorAll<HTMLElement>(CANVAS_FOCUSABLE_SELECTOR)).filter(
        (element) => !element.closest("[data-agents-sheet-layer]"),
      );
      if (focusables.length === 0) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && (active === first || active === phoneTitleRef.current || !root.contains(active))) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (active === last || !root.contains(active))) {
        event.preventDefault();
        first.focus();
      }
    };
    const title = label ?? "";
    return (
      <div
        ref={phoneRootRef}
        className={classes.phoneRoot}
        role="dialog"
        aria-modal="true"
        aria-labelledby={phoneTitleId}
        data-testid="chat-canvas-pane"
        data-canvas-id={canvas.canvasId}
        data-agents-phone-canvas=""
        onKeyDown={handlePhoneKeyDown}
      >
        <div className={classes.phoneTopRow}>
          <button
            type="button"
            className={classes.phoneRoundControl}
            aria-label={translateText("Back to the chat")}
            title={translateText("Back to the chat")}
            onClick={() => closeCanvas(true)}
            data-testid="agent-canvas-back"
          >
            <Icon name="arrowLeft" pixelSize={18} />
          </button>
          <div className={classes.phoneHead}>
            <h2 ref={phoneTitleRef} id={phoneTitleId} tabIndex={-1} className={classes.phoneTitle}>
              {hasTitleSlot && title === "" ? <div ref={setTitleSlot} className={classes.titleSlot} /> : <MiddleEllipsisText text={title} />}
            </h2>
            {caption !== null ? <span className={classes.phoneCaption}>{caption}</span> : null}
          </div>
          {primaryIconAction !== null ? (
            <button
              type="button"
              className={classes.phoneRoundControl}
              aria-label={primaryIconAction.label}
              title={primaryIconAction.label}
              disabled={primaryIconAction.isDisabled}
              onClick={primaryIconAction.onClick}
              data-testid={primaryIconAction.testId}
              data-canvas-primary-icon-action=""
            >
              <span aria-hidden className={classes.phoneRoundControlIcon}>
                {primaryIconAction.icon}
              </span>
            </button>
          ) : null}
          {moreActions.length > 0 ? (
            <button
              type="button"
              className={classes.phoneRoundControl}
              aria-label={translateText("More")}
              title={translateText("More")}
              aria-haspopup="dialog"
              aria-expanded={isMoreOpen}
              onClick={() => setMoreOpen(true)}
              data-testid="agent-canvas-more"
            >
              <span aria-hidden className={classes.phoneMoreGlyph}>
                …
              </span>
            </button>
          ) : null}
        </div>
        <div key={canvas.mountGeneration} className={classes.phoneBody}>
          {bodyContent}
        </div>
        {shownActions.length > 0 ? (
          <div className={classes.phoneActions} data-testid="agent-canvas-actions">
            {shownActions.map((action) => (
              <button
                key={action.id}
                type="button"
                className={classes.phoneAction}
                disabled={action.disabled}
                data-canvas-action={action.id}
                onClick={action.onSelect}
              >
                {action.icon ?? null}
                <span className={classes.phoneActionLabel}>{action.label}</span>
              </button>
            ))}
          </div>
        ) : null}
        {moreActions.length > 0 ? (
          <AgentSheet isOpen={isMoreOpen} onClose={() => setMoreOpen(false)} title={title === "" ? translateText("More") : title} kind="canvas-more" initialFocus="first">
            {moreActions.map((action) => (
              <AgentSheetRow
                key={action.id}
                label={action.label}
                icon={action.icon}
                disabled={action.disabled}
                testId={`agent-canvas-more-${action.id}`}
                onSelect={() => {
                  setMoreOpen(false);
                  action.onSelect();
                }}
              />
            ))}
          </AgentSheet>
        ) : null}
      </div>
    );
  }

  return (
    <div
      className={classNames(
        classes.root,
        surfaceByHost ? classes.rootSurfaceByHost : "",
        boxed && !surfaceByHost ? classes.rootBoxed : "",
        behaviour?.fullBleed ? classes.rootFullBleedContent : "",
        behaviour?.overlayCloseButton ? classes.rootOverlayCloseButton : "",
      )}
      data-testid="chat-canvas-pane"
      data-canvas-id={canvas.canvasId}
    >
      {showsCloseButton || hasTitleSlot ? (
      <div className={classes.closeButtonRow}>
        {hasTitleSlot && <div ref={setTitleSlot} className={classes.titleSlot} />}
        {showsCloseButton ? (
        <Button
          variant="muted"
          // Floating over the body's dark hero image: the light trigger for dark surfaces.
          inverted={behaviour?.overlayCloseButton}
          onDark={behaviour?.overlayCloseButton}
          icon="closeCanvas"
          iconPosition={"right"}
          rounded
          blurred
          // The customer's OWN close: a live re-delivery of this canvas is vetoed until the next send / click.
          onClick={() => closeCanvas(true)}
        >
          Close canvas
        </Button>
        ) : null}
      </div>
      ) : null}
      <div key={canvas.mountGeneration} className={classes.content}>
        {bodyContent}
      </div>
    </div>
  );
};
