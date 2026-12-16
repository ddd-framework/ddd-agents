/**
 * Common props injected into every widget component by ConversationMarkdown.
 *
 * Markdown attributes (the `key='value'` pairs inside `::Name{...}`) are spread as props by react-markdown.
 * ConversationMarkdown additionally injects two flags derived from the host message, answering two
 * separate questions:
 *   - `interactive`   → the widget's controls may be used (buttons, forms, hydration refresh). True for a message
 *                       delivered live in this session AND for the newest assistant reply after a reload, so a
 *                       customer who reloads mid-setup still sees the question's buttons.
 *   - `justDelivered` → the message was delivered live in this session, right now. NEVER true after a reload or on
 *                       history replay. The ONLY gate for one-shot side effects: opening a canvas, creating a draft,
 *                       generating a campaign, charging budget.
 *
 * `fresh` is kept as a deprecated alias of `interactive` so existing widgets keep working; a widget that opens a
 * canvas or mutates anything on mount must read `justDelivered`.
 *
 * A third flag, `inOpenChat`, says where the message sits, not how old it is: in the chat of a conversation that is
 * not closed (any reply, also an older one after a reload). A widget whose action the SERVER guards (a stored step:
 * owner, OPEN, expiry, content hash, compare-and-set) lets the server's state decide its controls there — see
 * `mayUseServerGuardedControls()`.
 */
export interface BaseConversationWidgetProps {
  /** @deprecated alias of `interactive` — read `interactive` (controls usable) or `justDelivered` (one-shot side effects). */
  fresh?: boolean;
  /** The widget's controls may be used; see the interface docblock. */
  interactive?: boolean;
  /** The host message was delivered live right now; the only gate for one-shot side effects. */
  justDelivered?: boolean;
  /**
   * The host message sits in the chat of a conversation that is not closed, whatever its age (an older reply after a
   * reload too). False (absent) in a read-only transcript, voice captions, previews, image renders and a closed
   * conversation. Read it through `mayUseServerGuardedControls()`, never for one-shot side effects.
   */
  inOpenChat?: boolean;
  /** Id of the host message (undefined while it streams / for a composer echo). Identifies a canvas opened from it. */
  messageId?: string | number;
  /**
   * The widget was mounted by a PAGE hand-over (`openAgentWithWidget` / `?agentWidget=`), not by a message. A canvas
   * it opens has origin `openedByPage` and a page anchor (the agent space), and never runs creation side effects.
   */
  openedByPage?: boolean;
}

/**
 * Whether a widget whose action the SERVER guards may show its controls: the message is interactive, or it sits in an
 * open chat (`inOpenChat`). Such a widget then shows them only while the state it read from the server still allows
 * the action (a stored step OPEN and not expired, a task still waiting for its approval): a step waits for hours, and
 * a reply the owner wrote past, or a reload, must not take its buttons away (the click is checked by the server — the
 * owner, the content hash, the compare-and-set — so an older card runs nothing the owner did not see). Widgets whose
 * click only posts a sentence into the chat keep `interactive`.
 */
export const mayUseServerGuardedControls = (props: Pick<BaseConversationWidgetProps, "interactive" | "inOpenChat">): boolean =>
  props.interactive === true || props.inOpenChat === true;

/*
 * The key of a block's agent space is NOT a member of this interface: it arrives as a prop under the block field the
 * app declares (`AgentsEnvironment.widgetSelfHydrationKeyFieldName`, default `agentSpaceId`). A widget of the package
 * reads it with `readWidgetAgentSpaceKeyAttribute(props)` and resolves it against the active agent space with
 * `useResolvedConversationWidgetAgentSpaceKey`; an app that wants the field typed on its own widgets adds it to
 * `BaseConversationWidgetProps` by module augmentation. The value is a string from a markdown attribute and a number
 * from a block field, so the reader takes both.
 */

/**
 * Standard widget shape: a JSON-string payload + the framework-injected `fresh`.
 * Use this for any widget whose markdown carries a single `payload='...'` attribute.
 */
export interface PayloadConversationWidgetProps extends BaseConversationWidgetProps {
  payload: string;
}

/**
 * Props injected into a widget's `composerComponent` — the same widget rendered INSIDE the chat input, before send,
 * editable instead of read-only. See `ConversationComposerWidget` and `ConversationWidgetEntry.composerComponent`
 * (`conversationWidgetRegistry.ts`).
 */
export interface ComposerConversationWidgetProps {
  /** Client-only identity of this composer instance; stable across `replaceFields` calls. */
  composerWidgetId: string;
  /** The widget's own fields (never includes `type`). */
  fields: Record<string, unknown>;
  /** Replace the fields (e.g. drop one element out of several). */
  replaceFields: (nextFields: Record<string, unknown>) => void;
  /** Remove the whole widget from the composer. */
  remove: () => void;
  testId?: string;
}
