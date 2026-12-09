import { type ComponentProps, createContext, lazy, Suspense, useContext } from "react";
import type { ConversationTranscriptMessage as TranscriptMessageComponent, ConversationTranscriptScope as TranscriptScopeComponent } from "../../chat/transcript/ConversationTranscript";

// The chat's renderer (the widget registry with its charts) loads with the first transcript shown, never with the admin
// entry: the entry stays loadable without a window (server rendering, the package check) and its first load small.
const loadTranscript = () => import("../../chat/transcript/ConversationTranscript");
const LazyScope = lazy(() => loadTranscript().then((module) => ({ default: module.ConversationTranscriptScope })));
const LazyMessage = lazy(() => loadTranscript().then((module) => ({ default: module.ConversationTranscriptMessage })));

/** True below a loaded scope: only there a message renders through the chat (its widgets need the scope's providers). */
const TranscriptScopeReadyContext = createContext(false);

/** The plain text of a message while the renderer loads (or outside a scope). */
const PlainMessage = ({ text }: { text: string }) => <p className="text-sm break-words whitespace-pre-wrap">{text}</p>;

/**
 * `ConversationTranscriptScope`, loaded on first use. Until it is there the children render already, their messages as
 * plain text; the scope's providers then come around them.
 */
export const AdminConversationTranscriptScope = ({ children, ...props }: ComponentProps<typeof TranscriptScopeComponent>) => (
  <Suspense fallback={children}>
    <LazyScope {...props}>
      <TranscriptScopeReadyContext.Provider value>{children}</TranscriptScopeReadyContext.Provider>
    </LazyScope>
  </Suspense>
);

/** `ConversationTranscriptMessage` inside a loaded scope; the plain text before and outside one. */
export const AdminConversationTranscriptMessage = (props: ComponentProps<typeof TranscriptMessageComponent>) => {
  const isScopeReady = useContext(TranscriptScopeReadyContext);
  if (!isScopeReady) return <PlainMessage text={props.text} />;
  return (
    <Suspense fallback={<PlainMessage text={props.text} />}>
      <LazyMessage {...props} />
    </Suspense>
  );
};
