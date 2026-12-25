import type { ConversationStepPreview } from "../../../../contract/conversation";
import { escapePlainTextForText } from "../../../../provider/environment";
import { textKey } from "../../../../provider/text-key";
import type { StepPreviewHeader, StepPreviewRunAction } from "../step-preview-body-props";

/** The preview kind this body draws (`AgentStepPreview::KIND_CHAT_POST`). */
export const CHAT_POST_PREVIEW_KIND = "CHAT_POST";

/** The fields of a `CHAT_POST` preview (`AgentConnectionChatPost::buildStepPreviewData()`). Every field is data. */
export interface ChatPostPreview {
  /** The channel as a person reads it ("#support") */
  channelLabel: string;
  /** The post answers in a thread of the channel */
  isInThread: boolean;
  /** The account the step runs through and its provider; null in a preview stored before */
  connectionName: string | null;
  provider: string | null;
  /** The post's text; null in a preview stored before, or for a post of files alone */
  text: string | null;
  /** The text was too long to store: only its start is here */
  isTextCut: boolean;
  fileNames: string[];
}

const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value : null);

const readFileNames = (value: unknown): string[] =>
  Array.isArray(value)
    ? value.flatMap((file: unknown) => {
        const name = typeof file === "object" && file !== null ? readText((file as { name?: unknown }).name) : null;
        return name === null ? [] : [name];
      })
    : [];

/** The preview's fields, or null when it names no channel (the step's two lines then stand alone). */
export const parseChatPostPreview = (data: Record<string, unknown> | null | undefined): ChatPostPreview | null => {
  const channelLabel = readText(data?.channelLabel);
  if (!data || channelLabel === null) return null;
  return {
    channelLabel,
    isInThread: readText(data.threadId) !== null,
    connectionName: readText(data.connectionName),
    provider: readText(data.provider),
    text: readText(data.text),
    isTextCut: data.isTextCut === true,
    fileNames: readFileNames(data.files),
  };
};

/** The Run button of a chat post: "Post". */
export const readChatPostRunAction = (preview: ConversationStepPreview): StepPreviewRunAction | null =>
  parseChatPostPreview(preview.data) === null ? null : { label: textKey("Post"), icon: "message", isDestructive: false };

/** The head of a chat post: where it goes, with the account it goes out through. */
export const readChatPostHeader = (preview: ConversationStepPreview): StepPreviewHeader | null => {
  const chatPost = parseChatPostPreview(preview.data);
  if (chatPost === null) return null;
  return {
    icon: "message",
    title: chatPost.isInThread ? textKey("Reply in a thread of %channel%") : textKey("Post into %channel%"),
    titleReplacements: { channel: escapePlainTextForText(chatPost.channelLabel) },
    titleContext: "one",
    kicker: chatPost.connectionName,
    provider: chatPost.provider,
    capability: "CHAT",
    isDestructive: false,
    includesConsequence: true,
  };
};
