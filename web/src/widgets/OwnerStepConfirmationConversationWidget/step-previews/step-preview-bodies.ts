import type { ComponentType } from "react";
import type { ConversationStepPreview } from "../../../contract/conversation";
import { PACKAGE_STEP_PREVIEW_BODIES, PACKAGE_STEP_PREVIEW_HEADERS, PACKAGE_STEP_PREVIEW_RUN_ACTIONS } from "./package-step-preview-bodies";
import type {
  StepPreviewBodyProps,
  StepPreviewHeader,
  StepPreviewHeaderReader,
  StepPreviewRunAction,
  StepPreviewRunActionReader,
} from "./step-preview-body-props";

export type {
  StepPreviewBodyProps,
  StepPreviewHeader,
  StepPreviewHeaderReader,
  StepPreviewRunAction,
  StepPreviewRunActionReader,
} from "./step-preview-body-props";

/** The bodies a host registered, per preview kind; they win over the package's. */
const hostStepPreviewBodies = new Map<string, ComponentType<StepPreviewBodyProps>>();

/** Adds (or replaces) the body of one preview kind for this page. */
export const registerStepPreviewBody = (kind: string, body: ComponentType<StepPreviewBodyProps>): void => {
  hostStepPreviewBodies.set(kind, body);
};

/** The body of a preview kind (the host's, else the package's), or null: the step's two lines alone. */
export const findStepPreviewBody = (kind: string): ComponentType<StepPreviewBodyProps> | null =>
  hostStepPreviewBodies.get(kind) ?? PACKAGE_STEP_PREVIEW_BODIES[kind] ?? null;

/** The Run button readers a host registered, per preview kind; they win over the package's. */
const hostStepPreviewRunActions = new Map<string, StepPreviewRunActionReader>();

/** Adds (or replaces) how the Run button of one preview kind is named for this page. */
export const registerStepPreviewRunAction = (kind: string, reader: StepPreviewRunActionReader): void => {
  hostStepPreviewRunActions.set(kind, reader);
};

/** The Run button a preview names (the host's reader, else the package's), or null: the plain "Run". */
export const findStepPreviewRunAction = (preview: ConversationStepPreview): StepPreviewRunAction | null => {
  const reader = hostStepPreviewRunActions.get(preview.kind) ?? PACKAGE_STEP_PREVIEW_RUN_ACTIONS[preview.kind];
  return reader === undefined ? null : reader(preview);
};

/** The head readers a host registered, per preview kind; they win over the package's. */
const hostStepPreviewHeaders = new Map<string, StepPreviewHeaderReader>();

/** Adds (or replaces) the head of one preview kind for this page (in place of the step's two consent lines). */
export const registerStepPreviewHeader = (kind: string, reader: StepPreviewHeaderReader): void => {
  hostStepPreviewHeaders.set(kind, reader);
};

/** The head a preview gives its step (the host's reader, else the package's), or null: the two consent lines. */
export const findStepPreviewHeader = (preview: ConversationStepPreview): StepPreviewHeader | null => {
  const reader = hostStepPreviewHeaders.get(preview.kind) ?? PACKAGE_STEP_PREVIEW_HEADERS[preview.kind];
  return reader === undefined ? null : reader(preview);
};
