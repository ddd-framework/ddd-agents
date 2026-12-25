import type { ConversationStepConfirmation, ConversationStepPreview } from "../../../contract/conversation";
import type { AgentsIconName } from "../../../provider/components";

/** The props of a body that draws one kind of step preview (`AgentStepPreview`). */
export interface StepPreviewBodyProps {
  /** The preview as stored on the step: its kind and its fields (data, never markup). */
  preview: ConversationStepPreview;
  /** The step as read, for the lines and the state a body may want beside its picture. */
  stepConfirmation: ConversationStepConfirmation;
  /** The QA test id of the body's root (`owner-step-confirmation-widget-preview`). */
  testId: string;
}

/** The Run button of a step whose preview names its kind: "Rename", "Move", "Move to the trash" (destructive) … */
export interface StepPreviewRunAction {
  /** A text key, the step's verb. */
  label: string;
  icon: AgentsIconName;
  /** The step removes something: the button takes the danger tone. */
  isDestructive: boolean;
}

/** Names the Run button of one preview kind from its data; null keeps "Run". */
export type StepPreviewRunActionReader = (preview: ConversationStepPreview) => StepPreviewRunAction | null;

/**
 * The head a preview gives its step in place of the two consent lines: a mark, the account the step runs through
 * (`kicker`, data) and what the step does (`title`, a text key with its replacements and plural context).
 */
export interface StepPreviewHeader {
  icon: AgentsIconName;
  /** A text key ("Rename the file", "Copy %count% files"). */
  title: string;
  titleReplacements: Record<string, string | number>;
  /** `other` for a counted title of more than one; else `one`. */
  titleContext: "one" | "other";
  /** The account and the product it acts in ("Anna (Google) · Drive"), plain data; null = none. */
  kicker: string | null;
  /** The provider of the account (its mark beside the kicker), or null. */
  provider: string | null;
  /** The capability the step acts in (FILES for a drive change): with the provider, the product mark beside the kicker. */
  capability: string;
  /** The step removes something: the mark takes the danger tone. */
  isDestructive: boolean;
  /** The title already says whom the step reaches: the consequence line is left out. */
  includesConsequence?: boolean;
}

/** Reads the head of one preview kind from its data; null keeps the two consent lines. */
export type StepPreviewHeaderReader = (preview: ConversationStepPreview) => StepPreviewHeader | null;
