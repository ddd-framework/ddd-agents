import type { ComponentType } from "react";
import { ChatPostPreviewBody } from "./ChatPostPreviewBody/ChatPostPreviewBody";
import { CHAT_POST_PREVIEW_KIND, readChatPostHeader, readChatPostRunAction } from "./ChatPostPreviewBody/chat-post-preview";
import { DriveItemChangePreviewBody } from "./DriveItemChangePreviewBody/DriveItemChangePreviewBody";
import {
  DRIVE_ITEM_CHANGE_PREVIEW_KIND,
  readDriveItemChangeHeader,
  readDriveItemChangeRunAction,
} from "./DriveItemChangePreviewBody/drive-item-change-preview";
import type { StepPreviewBodyProps, StepPreviewHeaderReader, StepPreviewRunActionReader } from "./step-preview-body-props";

/**
 * The preview bodies the package ships, per preview kind (`AgentStepPreview::KINDS`): the drive change
 * (`DRIVE_ITEM_CHANGE`, `AgentConnectionDriveStepsService::buildStepPreview()`) and the chat post (`CHAT_POST`,
 * `AgentConnectionChatPost::buildStepPreviewData()`). A kind without a body falls back to
 * the step's two lines. A host adds its own kinds with `registerStepPreviewBody`.
 */
export const PACKAGE_STEP_PREVIEW_BODIES: Readonly<Record<string, ComponentType<StepPreviewBodyProps>>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: DriveItemChangePreviewBody,
  [CHAT_POST_PREVIEW_KIND]: ChatPostPreviewBody,
};

/** How the package names the Run button per preview kind: the drive change by its verb. */
export const PACKAGE_STEP_PREVIEW_RUN_ACTIONS: Readonly<Record<string, StepPreviewRunActionReader>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: readDriveItemChangeRunAction,
  [CHAT_POST_PREVIEW_KIND]: readChatPostRunAction,
};

/** The head the package gives a step per preview kind: the drive change by what it does. */
export const PACKAGE_STEP_PREVIEW_HEADERS: Readonly<Record<string, StepPreviewHeaderReader>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: readDriveItemChangeHeader,
  [CHAT_POST_PREVIEW_KIND]: readChatPostHeader,
};
