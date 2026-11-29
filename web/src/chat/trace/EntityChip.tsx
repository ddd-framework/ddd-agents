import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import type { TraceLinkComponent } from "./trace-types";
import styles from "./trace-steps.module.scss";

export interface EntityChipProps {
  /** The chip's text ("Ticket #13082"); data, never translated. */
  label: string;
  /** A small icon before the label (12 px), in the host's own icon set. */
  icon?: ReactNode;
  /** Where the chip links to. Without it and without `buildEntityHref` the chip is plain text. */
  href?: string | null;
  /** The record the chip stands for, for `buildEntityHref`. */
  argumentName?: string;
  id?: number;
  /** The route of a record by the argument that named it; used when `href` is not given. */
  buildEntityHref?: (argumentName: string, id: number) => string | null;
  /** The host's link (an in-app route); a plain anchor otherwise. */
  linkComponent?: TraceLinkComponent;
  className?: string;
}

/**
 * The chip of a record a step names (a ticket, a ride, an account): its label with an optional icon, a link to the
 * record when the host has a route for it, plain otherwise.
 */
export const EntityChip = (props: EntityChipProps) => {
  const { label, icon, href, argumentName, id, buildEntityHref, linkComponent: LinkComponent, className } = props;
  const resolvedHref = href ?? (argumentName !== undefined && id !== undefined ? (buildEntityHref?.(argumentName, id) ?? null) : null);
  const chipClassName = classNames(styles.entityChip, className);
  const content = (
    <>
      {icon ? (
        <span className={styles.entityChipIcon} aria-hidden>
          {icon}
        </span>
      ) : null}
      <span className={styles.entityChipLabel}>{label}</span>
    </>
  );
  if (!resolvedHref) {
    return (
      <span className={chipClassName} title={label} data-testid="trace-entity-chip">
        {content}
      </span>
    );
  }
  if (LinkComponent) {
    return (
      <LinkComponent href={resolvedHref} className={chipClassName} title={label}>
        {content}
      </LinkComponent>
    );
  }
  return (
    <a href={resolvedHref} className={chipClassName} title={label} data-testid="trace-entity-chip">
      {content}
    </a>
  );
};
