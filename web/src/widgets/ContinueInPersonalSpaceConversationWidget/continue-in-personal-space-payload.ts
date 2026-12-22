/** The wire name the backend writes (`ContinueInPersonalSpaceConversationWidget::WIDGET_TYPE`). */
export const CONTINUE_IN_PERSONAL_SPACE_WIDGET_TYPE = "ContinueInPersonalSpace";

/** The fields of a `ContinueInPersonalSpace` block. */
export interface ContinueInPersonalSpacePayload {
  /** The owner's request: the first message of the new conversation in the personal space. */
  request: string;
  /** The backend's reason in English; for logs and tests only — the widget shows its own translated text. */
  reason: string | null;
  /** The deep link into the connection's permission (since the permissions release): "View the permission"; null without one. */
  permissionLink: string | null;
  /**
   * The application's space the request was asked in: the working context of the new personal conversation (only with
   * the personal space beside the application's own spaces); null without one.
   */
  workingContextAgentSpaceId: number | null;
}

const readPermissionLink = (value: unknown): string | null => {
  if (typeof value !== "string") return null;
  const link = value.trim();
  return link.startsWith("https://") || (link.startsWith("/") && !link.startsWith("//")) ? link : null;
};

const readWorkingContextAgentSpaceId = (value: unknown): number | null =>
  typeof value === "number" && Number.isInteger(value) && value > 0 ? value : null;

/** The payload of a block, or null when it carries no request (nothing to continue with). */
export const parseContinueInPersonalSpacePayload = (payload: string | undefined): ContinueInPersonalSpacePayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null) return null;
  const fields = parsed as Record<string, unknown>;
  const request = typeof fields.request === "string" ? fields.request.trim() : "";
  if (request === "") return null;
  return {
    request,
    reason: typeof fields.reason === "string" ? fields.reason : null,
    permissionLink: readPermissionLink(fields.permissionLink),
    workingContextAgentSpaceId: readWorkingContextAgentSpaceId(fields.workingContextAgentSpaceId),
  };
};
