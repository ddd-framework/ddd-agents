import { cn, type PageLinkComponent, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import type { ReactNode } from "react";

export interface AdminHrefLinkProps {
  /** Where the link goes in the host; `null` / absent: the content is drawn as plain text. */
  href?: string | null;
  /** The host's router link; default the provider's, else a plain `<a>`. */
  linkComponent?: PageLinkComponent;
  children: ReactNode;
  className?: string;
  "aria-label"?: string;
}

/** A link into a host screen (a conversation, an account, a space), or its content as text when the host names no route. */
export const AdminHrefLink = ({ href, linkComponent, children, className, "aria-label": ariaLabel }: AdminHrefLinkProps) => {
  const Link = useLinkComponent(linkComponent);
  if (href === null || href === undefined || href === "") return <span className={className}>{children}</span>;
  return (
    <Link href={href} aria-label={ariaLabel} className={cn("rounded-sm text-primary-emphasis underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring", className)}>
      {children}
    </Link>
  );
};
