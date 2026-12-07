import type { ComponentType } from "react";
import { DriveItemChangePreviewBody } from "./DriveItemChangePreviewBody/DriveItemChangePreviewBody";
import {
  DRIVE_ITEM_CHANGE_PREVIEW_KIND,
  readDriveItemChangeHeader,
  readDriveItemChangeRunAction,
} from "./DriveItemChangePreviewBody/drive-item-change-preview";
import type { StepPreviewBodyProps, StepPreviewHeaderReader, StepPreviewRunActionReader } from "./step-preview-body-props";

/**
 * The preview bodies the package ships, per preview kind (`AgentStepPreview::KINDS`): the drive change
 * (`DRIVE_ITEM_CHANGE`, `AgentConnectionDriveStepsService::buildStepPreview()`). A kind without a body falls back to
 * the step's two lines. A host adds its own kinds with `registerStepPreviewBody`.
 */
export const PACKAGE_STEP_PREVIEW_BODIES: Readonly<Record<string, ComponentType<StepPreviewBodyProps>>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: DriveItemChangePreviewBody,
};

/** How the package names the Run button per preview kind: the drive change by its verb (board CWG-13). */
export const PACKAGE_STEP_PREVIEW_RUN_ACTIONS: Readonly<Record<string, StepPreviewRunActionReader>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: readDriveItemChangeRunAction,
};

/** The head the package gives a step per preview kind: the drive change by what it does (board CWG-13). */
export const PACKAGE_STEP_PREVIEW_HEADERS: Readonly<Record<string, StepPreviewHeaderReader>> = {
  [DRIVE_ITEM_CHANGE_PREVIEW_KIND]: readDriveItemChangeHeader,
};
