import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { CapabilityMark } from "../../_shared/connections/CapabilityMark";
import type { StepPreviewHeader } from "../step-previews/step-preview-body-props";
import styles from "./StepPreviewHead.module.scss";

export interface StepPreviewHeadProps {
  header: StepPreviewHeader;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * The head a typed preview gives its step, in place of the two consent lines (board CWG-13): the change's mark (the
 * danger tone for a step that removes something), the account with its product mark ("Anna (Google) · Drive"), then
 * what the step does ("Rename a file", "Copy 4 files").
 */
export const StepPreviewHead = (props: StepPreviewHeadProps) => {
  const { header, testId } = props;
  return (
    <div className={styles.root} data-testid={`${testId}-head`}>
      <span className={styles.mark} data-destructive={header.isDestructive || undefined} aria-hidden>
        <Icon name={header.icon} size="small" />
      </span>
      <div className={styles.lines}>
        {header.kicker !== null ? (
          <span className={styles.kicker} data-testid={`${testId}-head-account`}>
            <CapabilityMark provider={header.provider} capability={header.capability} />
            <Text role="caption" color="var(--agents-fg-light)" translate={false}>
              {escapePlainTextForText(header.kicker)}
            </Text>
          </span>
        ) : null}
        <Text role="body" weight="bold" replacements={header.titleReplacements} context={header.titleContext} testId={`${testId}-head-title`}>
          {header.title}
        </Text>
      </div>
    </div>
  );
};
