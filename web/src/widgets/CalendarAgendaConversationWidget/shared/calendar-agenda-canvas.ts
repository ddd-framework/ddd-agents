import type { PackageCanvasId } from "../../../renderer/canvas/canvas-behaviours";

/** The canvas of the `CalendarAgenda` widget: the agenda in week columns beside the chat, re-read from its anchor message. */
export const CALENDAR_AGENDA_CANVAS_ID: PackageCanvasId = "calendarAgenda";

/** More events than this open the agenda in the canvas (`CanvasWidgetSwitch`); the narrow preview folds after them. */
export const CALENDAR_AGENDA_INLINE_LIMIT = 12;
