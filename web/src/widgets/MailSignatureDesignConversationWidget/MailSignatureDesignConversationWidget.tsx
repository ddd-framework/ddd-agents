import { useMemo, useState } from "react";
import { Text } from "../../provider/components";
import { escapePlainTextForText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { ConnectionChip } from "../_shared/connections/ConnectionChip";
import { SnapshotAsOf } from "../_shared/connections/SnapshotAsOf";
import { MailSignaturePreview, MailSignaturePreviewLabel } from "../_shared/mail-signature/MailSignaturePreview";
import { WidgetStatusChip, WidgetSurface } from "../_shared/modern";
import { WidgetLabel } from "../_shared/WidgetLabel";
import { type MailSignatureLayout, parseMailSignatureDesignPayload } from "./mail-signature-design-payload";
import styles from "./MailSignatureDesignConversationWidget.module.scss";

const TEST_ID = "mail-signature-design-widget";

/** The name of each layout (a text key). */
const LAYOUT_NAMES: Readonly<Record<MailSignatureLayout, string>> = {
  PLAIN: textKey("Plain"),
  LOGO_LEFT: textKey("Logo left"),
  COLOR_BAR: textKey("Colour bar"),
};

/** The contrast an accent needs to read as text (the backend's `MINIMUM_ACCENT_CONTRAST`). */
const MINIMUM_ACCENT_CONTRAST = 3;

/**
 * `MailSignatureDesign` (written by `proposeMailSignatureDesign`, never by the model; RB AV-29): the variants the agent
 * built from the owner's lines in the package's fixed layouts. A tab per variant (A, B, C with the layout's name); the
 * chosen one as a recipient sees it in a light and a dark mail program (sandboxed frames: no script, only https and
 * inline pictures) and as plain text, then its checks — contrast in light and dark, readable without pictures (the
 * backend's English notes go to the model, not here). Nothing is stored: the owner names the variant in the chat ("B nehmen und setzen"), and
 * `setMailSignature` asks for the yes. A block without a design renders nothing.
 */
export const MailSignatureDesignConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload } = props;
  const design = useMemo(() => parseMailSignatureDesignPayload(payload), [payload]);
  const [chosenIndex, setChosenIndex] = useState(0);
  useReportWidgetRenderStatus(
    design === null ? "failed" : "mounted",
    design === null ? "INVALID_PROP" : undefined,
    design === null ? "the block carries no design" : undefined,
  );
  if (design === null) return null;
  const chosen = design.designs[Math.min(chosenIndex, design.designs.length - 1)]!;
  const isAccentReadable =
    chosen.contrastOnLight === null ||
    chosen.contrastOnDark === null ||
    (chosen.contrastOnLight >= MINIMUM_ACCENT_CONTRAST && chosen.contrastOnDark >= MINIMUM_ACCENT_CONTRAST);
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <div className={styles.head}>
          <WidgetLabel replacements={{ count: design.designs.length }}>{textKey("Signature design · %count% variants")}</WidgetLabel>
          {design.connection !== null || design.connectionAddress !== null ? (
            <ConnectionChip
              name={design.connection ?? design.connectionAddress ?? ""}
              address={design.address !== "" ? design.address : design.connectionAddress}
              provider={design.provider}
              testId={`${TEST_ID}-connection`}
            />
          ) : null}
        </div>
        <div className={styles.tabs} role="tablist" data-testid={`${TEST_ID}-tabs`}>
          {design.designs.map((variant, variantIndex) => (
            <button
              key={variant.label}
              type="button"
              role="tab"
              aria-selected={variantIndex === chosenIndex}
              className={variantIndex === chosenIndex ? `${styles.tab} ${styles.tabChosen}` : styles.tab}
              onClick={() => setChosenIndex(variantIndex)}
              data-testid={`${TEST_ID}-tab-${variant.label}`}
            >
              <Text role="caption" weight="medium" translate={false}>
                {escapePlainTextForText(variant.label)}
              </Text>
              <Text role="caption" color="var(--agents-fg-light)">
                {LAYOUT_NAMES[variant.layout]}
              </Text>
            </button>
          ))}
        </div>
        <div className={styles.modes} data-testid={`${TEST_ID}-chosen`} data-design-label={chosen.label}>
          <div className={styles.mode}>
            <MailSignaturePreviewLabel mode="light" />
            <MailSignaturePreview html={chosen.html} text={chosen.text} mode="light" testId={`${TEST_ID}-light`} />
          </div>
          <div className={styles.mode}>
            <MailSignaturePreviewLabel mode="dark" />
            <MailSignaturePreview html={chosen.html} text={chosen.text} mode="dark" testId={`${TEST_ID}-dark`} />
          </div>
          <div className={`${styles.mode} ${styles.modeWide}`}>
            <MailSignaturePreviewLabel mode="text" />
            <MailSignaturePreview html={chosen.html} text={chosen.text} mode="text" testId={`${TEST_ID}-text`} />
          </div>
        </div>
        <div className={styles.checks} data-testid={`${TEST_ID}-checks`}>
          {chosen.accentColor !== null && chosen.layout !== "PLAIN" ? (
            <WidgetStatusChip tone={isAccentReadable ? "success" : "warning"}>
              {isAccentReadable ? textKey("Contrast in light and dark") : textKey("Accent colours only the bar")}
            </WidgetStatusChip>
          ) : null}
          {chosen.readsWithoutPictures ? <WidgetStatusChip tone="success">{textKey("Readable without pictures")}</WidgetStatusChip> : null}
        </div>
        <Text role="caption" color="var(--agents-fg-light)">
          {"Nothing is stored yet: name the variant and you are asked before it is set."}
        </Text>
        <SnapshotAsOf readAt={design.readAt} testId={`${TEST_ID}-as-of`} />
      </div>
    </WidgetSurface>
  );
};
