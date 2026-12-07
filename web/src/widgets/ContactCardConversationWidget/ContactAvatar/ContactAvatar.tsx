import { classNames } from "../../../provider/class-names";
import { readPersonTone } from "../../_shared/person-tone";
import { buildContactInitials } from "../shared/contact-values";
import styles from "./ContactAvatar.module.scss";

export interface ContactAvatarProps {
  /** The person's name (its initials are shown; a photo never is: it stays at the provider). */
  name: string;
  /** `small` for a row of a list, `regular` for the head of a widget. */
  size?: "small" | "regular";
  /** A person that goes away (a delete, the donor of a merge): drawn muted. */
  isMuted?: boolean;
  testId?: string;
}

/**
 * A person's initials in a round mark, in the person's tone (`readPersonTone`). Decorative: the name beside it says who it is. No provider photo is loaded —
 * a contact's photo URL never leaves the backend.
 */
export const ContactAvatar = (props: ContactAvatarProps) => {
  const { name, size = "regular", isMuted = false, testId } = props;
  return (
    <span
      className={classNames(styles.avatar, size === "small" && styles.small, isMuted && styles.muted)}
      data-tone={isMuted ? undefined : readPersonTone(name)}
      data-testid={testId}
      aria-hidden
    >
      {buildContactInitials(name)}
    </span>
  );
};
