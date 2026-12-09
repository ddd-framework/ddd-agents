import { classNames } from "../../provider/class-names";
import styles from "./middle-ellipsis.module.scss";

/** How many characters of a name's end stay whole when the name is cut in the middle (the extension and a little before it). */
export const MIDDLE_ELLIPSIS_KEPT_END_LENGTH = 8;

/**
 * A name split for a cut in the middle: the start (shortened with an ellipsis where the line is too narrow) and the end
 * that always stays (`winter-camp-kurz…tion.pptx`). A name of up to `keptEndLength` characters has no end part.
 */
export const middleEllipsisPartsOf = (name: string, keptEndLength = MIDDLE_ELLIPSIS_KEPT_END_LENGTH): { start: string; end: string } => {
  const characters = Array.from(name);
  if (characters.length <= keptEndLength) return { start: name, end: "" };
  return { start: characters.slice(0, -keptEndLength).join(""), end: characters.slice(-keptEndLength).join("") };
};

/**
 * The whitespace at the cut as one non-breaking space: a flex item drops its own trailing (and leading) whitespace, so
 * "Events & flyers" split as "Events " + "& flyers" would read "Events& flyers". A non-breaking space is a character of
 * the part, so the part's width and its ellipsis are measured with it.
 */
export const keepWhitespaceAtTheCut = (parts: { start: string; end: string }): { start: string; end: string } => {
  if (parts.end === "") return parts;
  return { start: parts.start.replace(/\s+$/u, "\u00A0"), end: parts.end.replace(/^\s+/u, "\u00A0") };
};

export interface MiddleEllipsisTextProps {
  text: string;
  className?: string;
}

/** One line of a name, cut in the middle where it does not fit so its ending stays (a file's extension). The whole name is its `title`. */
export const MiddleEllipsisText = ({ text, className }: MiddleEllipsisTextProps) => {
  const { start, end } = keepWhitespaceAtTheCut(middleEllipsisPartsOf(text));
  return (
    <span className={classNames(styles.text, className)} title={text}>
      <span className={styles.start}>{start}</span>
      {end !== "" ? <span className={styles.end}>{end}</span> : null}
    </span>
  );
};
