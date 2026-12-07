import { getAgentsEnvironment, setAgentsEnvironment } from "../provider/environment";

/** What a widget handed to the app during a preview: the action and its target as one line. */
export type WidgetPreviewAppActionLogger = (text: string) => void;

let previewAppActionLogger: WidgetPreviewAppActionLogger | null = null;

/**
 * Stand-ins for the app hooks a widget needs to render at all (`startConversationInPersonalSpace`,
 * `openConnectionPermissions`, `reconnectConnection`, `openConnectionSettings`): outside the chat no app opens a space or its settings, so the preview logs the action
 * instead. A hook the app set stays the app's. Idempotent; the preview page keeps them while it lives.
 */
export const installWidgetPreviewAppHooks = (onAppAction: WidgetPreviewAppActionLogger): void => {
  previewAppActionLogger = onAppAction;
  const environment = getAgentsEnvironment();
  if (
    environment.startConversationInPersonalSpace &&
    environment.openConnectionPermissions &&
    environment.reconnectConnection &&
    environment.openConnectionSettings
  ) {
    return;
  }
  setAgentsEnvironment({
    ...environment,
    startConversationInPersonalSpace:
      environment.startConversationInPersonalSpace ??
      ((ownerText: string) => previewAppActionLogger?.(`start in personal space: ${ownerText}`)),
    openConnectionPermissions:
      environment.openConnectionPermissions ??
      ((target) => previewAppActionLogger?.(`open connection permissions: ${JSON.stringify(target)}`)),
    // The preview's reconnect reports no outcome: the widget waits for the focus to read the state again.
    reconnectConnection:
      environment.reconnectConnection ?? ((target) => previewAppActionLogger?.(`reconnect connection: ${JSON.stringify(target)}`)),
    openConnectionSettings:
      environment.openConnectionSettings ?? ((connectionId) => previewAppActionLogger?.(`open connection settings: ${connectionId}`)),
  });
};
