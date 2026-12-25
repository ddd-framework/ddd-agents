import { useMemo } from "react";
import { ModelText } from "../../../../kit/ModelText/ModelText";
import { Icon, Text } from "../../../../provider/components";
import type { StepPreviewBodyProps } from "../step-preview-body-props";
import styles from "./ChatPostPreviewBody.module.scss";
import { parseChatPostPreview } from "./chat-post-preview";

/**
 * The body of a `CHAT_POST` preview (`AgentConnectionChatPost::buildStepPreviewData()`) inside the
 * `OwnerStepConfirmation` widget: the whole text the step posts, as written (plain text, never markup), and the names
 * of its files. A text the server had to cut says so. A preview stored before the text was part of it draws no text.
 */
export const ChatPostPreviewBody = (props: StepPreviewBodyProps) => {
  const { preview, testId } = props;
  const chatPost = useMemo(() => parseChatPostPreview(preview.data), [preview.data]);
  if (chatPost === null || (chatPost.text === null && chatPost.fileNames.length === 0)) return null;
  return (
    <div className={styles.body} data-testid={testId}>
      {chatPost.text !== null ? (
        <div className={styles.text} data-testid={`${testId}-text`}>
          <ModelText role="body" allowNewLines>
            {chatPost.text}
          </ModelText>
        </div>
      ) : null}
      {chatPost.isTextCut ? (
        <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-text-cut`}>
          The text is longer. Only its start is shown here.
        </Text>
      ) : null}
      {chatPost.fileNames.length > 0 ? (
        <ul className={styles.files} data-testid={`${testId}-files`}>
          {chatPost.fileNames.map((fileName, index) => (
            <li key={`${index}-${fileName}`} className={styles.file}>
              <Icon name="file" size="small" />
              <ModelText role="help">{fileName}</ModelText>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
};
