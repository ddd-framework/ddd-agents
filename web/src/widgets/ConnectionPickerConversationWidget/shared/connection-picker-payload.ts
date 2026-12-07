import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`ConnectionPickerConversationWidget::WIDGET_TYPE`). */
export const CONNECTION_PICKER_WIDGET_TYPE = "ConnectionPicker";

/** The most options one picker shows (`ConnectionPickerConversationWidget::MAX_OPTIONS`). */
export const CONNECTION_PICKER_MAX_OPTIONS = 12;

/** One connection a step could run through. */
export interface ConnectionPickerOption {
  connectionId: number;
  name: string;
  provider: string;
  externalAddress: string | null;
  /** CONNECTED, EXPIRED, GRANT_REVOKED, PAUSED, ERROR. */
  status: string;
  /** The level the connection allows here for the capability. */
  level: string;
  isDefault: boolean;
  /** The connection can do the step (connected, level high enough); the others are shown greyed and cannot be picked. */
  isUsableForStep: boolean;
}

/** The step in the owner's words as a text key (`OwnerConsentLine`). */
export interface ConnectionPickerRequestSummary {
  template: string;
  replacements: Record<string, string>;
}

/** The fields of a `ConnectionPicker` block. */
export interface ConnectionPickerPayload {
  capability: string;
  neededLevel: string | null;
  requestSummary: ConnectionPickerRequestSummary | null;
  options: ConnectionPickerOption[];
}

const readOption = (value: unknown): ConnectionPickerOption | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const connectionId = typeof fields.connectionId === "number" ? fields.connectionId : Number(fields.connectionId);
  if (!Number.isInteger(connectionId) || connectionId <= 0) return null;
  return {
    connectionId,
    name: typeof fields.name === "string" && fields.name.trim() !== "" ? fields.name : `#${connectionId}`,
    provider: typeof fields.provider === "string" ? fields.provider : "",
    externalAddress: typeof fields.externalAddress === "string" && fields.externalAddress.trim() !== "" ? fields.externalAddress : null,
    status: typeof fields.status === "string" ? fields.status : "",
    level: typeof fields.level === "string" ? fields.level : "OFF",
    isDefault: fields.isDefault === true,
    isUsableForStep: fields.isUsableForStep === true,
  };
};

const readRequestSummary = (value: unknown): ConnectionPickerRequestSummary | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  if (typeof fields.template !== "string" || fields.template.trim() === "") return null;
  const replacements: Record<string, string> = {};
  if (typeof fields.replacements === "object" && fields.replacements !== null && !Array.isArray(fields.replacements)) {
    for (const [name, replacement] of Object.entries(fields.replacements as Record<string, unknown>)) {
      if (typeof replacement === "string" || typeof replacement === "number") replacements[name] = String(replacement);
    }
  }
  return { template: fields.template, replacements };
};

/** The payload of a block, or null when it names no capability or no option (each option needs an id above 0). */
export const parseConnectionPickerPayload = (payload: string | undefined): ConnectionPickerPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const capability = typeof fields.capability === "string" ? fields.capability.trim() : "";
  const options = (Array.isArray(fields.options) ? fields.options : [])
    .map(readOption)
    .filter((option): option is ConnectionPickerOption => option !== null)
    .slice(0, CONNECTION_PICKER_MAX_OPTIONS);
  if (capability === "" || options.length === 0) return null;
  return {
    capability,
    neededLevel: typeof fields.neededLevel === "string" && fields.neededLevel.trim() !== "" ? fields.neededLevel.trim() : null,
    requestSummary: readRequestSummary(fields.requestSummary),
    options,
  };
};

/**
 * The sentence the widget posts for a pick (`ConnectionPickerConversationWidget::PICKED_SENTENCE` /
 * `PICKED_AND_REMEMBERED_SENTENCE`): a stored contract (`connection-picker-widget-contract.json`), never reworded.
 */
export const buildConnectionPickSentence = (connectionId: number, rememberAsDefault: boolean, capability: string): string =>
  rememberAsDefault
    ? `User picked the connection ${connectionId} on the ConnectionPicker widget and made it the default for ${capability}.`
    : `User picked the connection ${connectionId} on the ConnectionPicker widget.`;
