import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { textKey } from "../../../provider/text-key";
import styles from "./MailSignaturePreview.module.scss";

/** How a signature is shown: as a light or a dark mail program draws it, or as plain text. */
export type MailSignaturePreviewMode = "light" | "dark" | "text";

/** The backgrounds of the two mail programs the preview imitates (as the backend's contrast check uses them). */
const MAIL_PROGRAM_BACKGROUNDS: Readonly<Record<"light" | "dark", { background: string; color: string }>> = {
  light: { background: "#ffffff", color: "#202124" },
  dark: { background: "#1f1f1f", color: "#e8eaed" },
};

/**
 * The document a sandboxed frame shows: the signature's HTML on the mail program's background. No script runs (the
 * frame's sandbox allows nothing); the content policy lets only https and inline pictures load — a picture referenced
 * by `cid:` (the logo the agent's own mails embed) shows its alt text.
 */
export const buildMailSignatureDocument = (html: string, mode: "light" | "dark"): string => {
  const colors = MAIL_PROGRAM_BACKGROUNDS[mode];
  return [
    "<!doctype html><html><head><meta charset=\"utf-8\">",
    "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; img-src https: data:; style-src 'unsafe-inline'\">",
    `<style>html,body{margin:0;padding:12px;background:${colors.background};color:${colors.color};font-family:Arial,Helvetica,sans-serif;font-size:13px}a{color:inherit}</style>`,
    "</head><body>",
    html,
    "</body></html>",
  ].join("");
};

export interface MailSignaturePreviewProps {
  /** The signature's HTML (the package's own layout or a sanitised one); null shows the text form in every mode. */
  html: string | null;
  /** The signature's text form (what a mail program without HTML shows). */
  text: string;
  mode: MailSignaturePreviewMode;
  /** The frame's height in px (a signature is a few lines). */
  height?: number;
  testId: string;
}

/** The label above a preview: the mode's icon and name ("Light", "Dark", "Text only"). */
export const MailSignaturePreviewLabel = (props: { mode: MailSignaturePreviewMode }) => {
  const { mode } = props;
  const label = mode === "light" ? textKey("Light") : mode === "dark" ? textKey("Dark") : textKey("Text only");
  return (
    <span className={styles.label}>
      <Icon name={mode === "text" ? "text" : "preview"} size="small" color="var(--agents-fg-light)" />
      <Text role="caption" weight="medium" color="var(--agents-fg-light)">
        {label}
      </Text>
    </span>
  );
};

/**
 * One signature as a recipient sees it (RB AV-29 / AV-31): in a sandboxed frame on a light or a dark mail program's
 * background, or as plain text under `-- `. The HTML never reaches the page itself.
 */
export const MailSignaturePreview = (props: MailSignaturePreviewProps) => {
  const { html, text, mode, height = 120, testId } = props;
  const texts = useAgentsTexts();
  if (mode === "text" || html === null) {
    return (
      <div className={styles.text} data-testid={testId} data-signature-mode={mode}>
        {`-- \n${text}`}
      </div>
    );
  }
  return (
    <iframe
      className={styles.frame}
      title={texts.translate("Signature preview")}
      sandbox=""
      referrerPolicy="no-referrer"
      srcDoc={buildMailSignatureDocument(html, mode)}
      style={{ height }}
      data-testid={testId}
      data-signature-mode={mode}
    />
  );
};
