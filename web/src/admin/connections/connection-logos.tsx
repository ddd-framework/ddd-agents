import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { CalendarDays, CircleHelp, Contact, FolderOpen, type LucideIcon, Mail, MessageCircle, MessageSquare, Plug } from "lucide-react";
import type { ComponentType } from "react";
import type { AgentConnectionCapability } from "./agent-connections-types";
import { useAgentConnectionsContext } from "./agent-connections-context";

/*
 * The marks of the connection providers the package ships (Google, Slack) and of Google's products, inline (no request
 * to a third party). The colours are the brands' own and stay as they are in both themes (brand guidelines: a mark is
 * never recoloured), which is why these are the only literal colours of the area; every other colour is a token. A
 * host adds or replaces marks with `AgentConnectionsPanelProps.logos`.
 */

/** A mark takes a class for its size. */
export interface AgentConnectionLogoProps {
  className?: string;
}

/** The Google "G" (multicolour). */
export const GoogleLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="0 0 48 48" aria-hidden className={cn("size-5", className)}>
    <path
      fill="#EA4335"
      d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
    />
    <path
      fill="#4285F4"
      d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
    />
    <path
      fill="#FBBC05"
      d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
    />
    <path
      fill="#34A853"
      d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
    />
  </svg>
);

/** The Slack mark (four colours). */
export const SlackLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="0 0 122.8 122.8" aria-hidden className={cn("size-5", className)}>
    <path
      fill="#E01E5A"
      d="M25.8 77.6c0 7.1-5.8 12.9-12.9 12.9S0 84.7 0 77.6s5.8-12.9 12.9-12.9h12.9v12.9zm6.5 0c0-7.1 5.8-12.9 12.9-12.9s12.9 5.8 12.9 12.9v32.3c0 7.1-5.8 12.9-12.9 12.9s-12.9-5.8-12.9-12.9V77.6z"
    />
    <path
      fill="#36C5F0"
      d="M45.2 25.8c-7.1 0-12.9-5.8-12.9-12.9S38.1 0 45.2 0s12.9 5.8 12.9 12.9v12.9H45.2zm0 6.5c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9H12.9C5.8 58.1 0 52.3 0 45.2s5.8-12.9 12.9-12.9h32.3z"
    />
    <path
      fill="#2EB67D"
      d="M97 45.2c0-7.1 5.8-12.9 12.9-12.9s12.9 5.8 12.9 12.9-5.8 12.9-12.9 12.9H97V45.2zm-6.5 0c0 7.1-5.8 12.9-12.9 12.9s-12.9-5.8-12.9-12.9V12.9C64.7 5.8 70.5 0 77.6 0s12.9 5.8 12.9 12.9v32.3z"
    />
    <path
      fill="#ECB22E"
      d="M77.6 97c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9-12.9-5.8-12.9-12.9V97h12.9zm0-6.5c-7.1 0-12.9-5.8-12.9-12.9s5.8-12.9 12.9-12.9h32.3c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9H77.6z"
    />
  </svg>
);

/** Gmail (the 2020 "M"). */
export const GmailLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="52 42 88 66" aria-hidden className={cn("size-4", className)}>
    <path fill="#4285F4" d="M58 108h14V74L52 59v43c0 3.32 2.69 6 6 6" />
    <path fill="#34A853" d="M120 108h14c3.32 0 6-2.69 6-6V59l-20 15" />
    <path fill="#FBBC04" d="M120 48v26l20-15v-8c0-7.42-8.47-11.65-14.4-7.2" />
    <path fill="#EA4335" d="M72 74V48l24 18 24-18v26L96 92" />
    <path fill="#C5221F" d="M52 51v8l20 15V48l-5.6-4.2c-5.94-4.45-14.4-.22-14.4 7.2" />
  </svg>
);

/** Google Calendar (the 2020 tile with "31"). */
export const GoogleCalendarLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="0 0 200 200" aria-hidden className={cn("size-4", className)}>
    <g transform="translate(3.75 3.75)">
      <path fill="#FFFFFF" d="M148.882 43.618l-47.368-5.263-57.895 5.263-5.264 52.632 5.263 52.632 52.632 6.579 52.632-6.579 5.263-53.947z" />
      <path
        fill="#1A73E8"
        d="M65.211 125.276c-3.934-2.658-6.658-6.539-8.145-11.671l9.132-3.763c.829 3.158 2.276 5.605 4.342 7.342 2.053 1.737 4.553 2.592 7.474 2.592 2.987 0 5.553-.908 7.697-2.724s3.224-4.132 3.224-6.934c0-2.868-1.132-5.211-3.395-7.026s-5.105-2.724-8.5-2.724h-5.276v-9.039H76.5c2.921 0 5.382-.789 7.382-2.368 2-1.579 3-3.737 3-6.487 0-2.447-.895-4.395-2.684-5.855s-4.053-2.197-6.803-2.197c-2.684 0-4.816.711-6.395 2.145s-2.724 3.197-3.447 5.276l-9.039-3.763c1.197-3.395 3.395-6.395 6.618-8.987 3.224-2.592 7.342-3.895 12.342-3.895 3.697 0 7.026.711 9.974 2.145 2.947 1.434 5.263 3.421 6.934 5.947 1.671 2.539 2.5 5.382 2.5 8.539 0 3.224-.776 5.947-2.329 8.184-1.553 2.237-3.461 3.947-5.724 5.145v.539c2.987 1.25 5.421 3.158 7.342 5.724 1.908 2.566 2.868 5.632 2.868 9.211s-.908 6.776-2.724 9.579c-1.816 2.803-4.329 5.013-7.513 6.618-3.197 1.605-6.789 2.421-10.776 2.421-4.618.013-8.881-1.316-12.815-3.974z"
      />
      <path fill="#1A73E8" d="M121.25 79.961l-9.974 7.25-5.013-7.605 17.987-12.974h6.895v61.197h-9.895z" />
      <path fill="#EA4335" d="M148.882 196.25l47.368-47.368-23.684-10.526-23.684 10.526-10.526 23.684z" />
      <path fill="#34A853" d="M33.092 172.566l10.526 23.684h105.263v-47.368H43.618z" />
      <path
        fill="#4285F4"
        d="M12.039-3.75C3.316-3.75-3.75 3.316-3.75 12.039v136.842l23.684 10.526 23.684-10.526V43.618h105.263l10.526-23.684L148.882-3.75z"
      />
      <path fill="#188038" d="M-3.75 148.882v31.579c0 8.724 7.066 15.789 15.789 15.789h31.579v-47.368z" />
      <path fill="#FBBC04" d="M148.882 43.618v105.263h47.368V43.618l-23.684-10.526z" />
      <path fill="#1967D2" d="M196.25 43.618V12.039c0-8.724-7.066-15.789-15.789-15.789h-31.579v47.368z" />
    </g>
  </svg>
);

/** Google Contacts (the blue person). */
export const GoogleContactsLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="0 0 48 48" aria-hidden className={cn("size-4", className)}>
    <circle cx="24" cy="15" r="9" fill="#1A73E8" />
    <path fill="#4285F4" d="M24 28c-8.3 0-17 4.1-17 10v4a2 2 0 0 0 2 2h30a2 2 0 0 0 2-2v-4c0-5.9-8.7-10-17-10z" />
    <path fill="#185ABC" d="M24 28c-8.3 0-17 4.1-17 10v4a2 2 0 0 0 2 2h15z" opacity="0.35" />
  </svg>
);

/** Google Drive (the triangle). */
export const GoogleDriveLogo = ({ className }: AgentConnectionLogoProps) => (
  <svg viewBox="0 0 87.3 78" aria-hidden className={cn("size-4", className)}>
    <path fill="#0066DA" d="M6.6 66.85l3.85 6.65c.8 1.4 1.95 2.5 3.3 3.3l13.75-23.8H0c0 1.55.4 3.1 1.2 4.5z" />
    <path fill="#00AC47" d="M43.65 25L29.9 1.2c-1.35.8-2.5 1.9-3.3 3.3l-25.4 44A9.06 9.06 0 0 0 0 53h27.5z" />
    <path
      fill="#EA4335"
      d="M73.55 76.8c1.35-.8 2.5-1.9 3.3-3.3l1.6-2.75 7.65-13.25c.8-1.4 1.2-2.95 1.2-4.5H59.798l5.852 11.5z"
    />
    <path fill="#00832D" d="M43.65 25L57.4 1.2C56.05.4 54.5 0 52.9 0H34.4c-1.6 0-3.15.45-4.5 1.2z" />
    <path fill="#2684FC" d="M59.8 53H27.5L13.75 76.8c1.35.8 2.9 1.2 4.5 1.2h50.8c1.6 0 3.15-.45 4.5-1.2z" />
    <path fill="#FFBA00" d="M73.4 26.5l-12.7-22c-.8-1.4-1.95-2.5-3.3-3.3L43.65 25 59.8 53h27.45c0-1.55-.4-3.1-1.2-4.5z" />
  </svg>
);

/** The neutral icon of a capability (a provider without product marks: IMAP, Slack, a test adapter). */
const CAPABILITY_ICON: Readonly<Record<AgentConnectionCapability, LucideIcon>> = {
  MAIL: Mail,
  CALENDAR: CalendarDays,
  CONTACTS: Contact,
  FILES: FolderOpen,
  CHAT: MessageSquare,
  MESSAGING: MessageCircle,
};

/** A mark component: a provider's or a product's. */
export type AgentConnectionLogo = ComponentType<AgentConnectionLogoProps>;

/**
 * The marks by provider name (`GOOGLE`, `SLACK`, …): `providers` the provider's own mark, `capabilities` the product
 * mark of a capability on that provider (Gmail for MAIL on Google). A provider without a mark gets a neutral icon.
 */
export interface AgentConnectionLogos {
  providers?: Readonly<Record<string, AgentConnectionLogo | undefined>>;
  capabilities?: Readonly<Record<string, Partial<Record<AgentConnectionCapability, AgentConnectionLogo>> | undefined>>;
}

/** The marks the package ships: Google and Slack, and Google's products per capability. */
export const DEFAULT_AGENT_CONNECTION_LOGOS: Required<AgentConnectionLogos> = {
  providers: { GOOGLE: GoogleLogo, SLACK: SlackLogo },
  capabilities: { GOOGLE: { MAIL: GmailLogo, CALENDAR: GoogleCalendarLogo, CONTACTS: GoogleContactsLogo, FILES: GoogleDriveLogo } },
};

/** The package's marks with a host's on top (a host entry replaces the package's of the same provider or capability). */
export const mergeAgentConnectionLogos = (logos: AgentConnectionLogos | undefined): Required<AgentConnectionLogos> => {
  const capabilities: Record<string, Partial<Record<AgentConnectionCapability, AgentConnectionLogo>> | undefined> = { ...DEFAULT_AGENT_CONNECTION_LOGOS.capabilities };
  for (const [provider, marks] of Object.entries(logos?.capabilities ?? {})) capabilities[provider] = { ...capabilities[provider], ...marks };
  return { providers: { ...DEFAULT_AGENT_CONNECTION_LOGOS.providers, ...logos?.providers }, capabilities };
};

interface CapabilityIconProps {
  provider: string | null | undefined;
  capability: AgentConnectionCapability;
  className?: string;
}

/** A capability's icon: the product mark of the provider (Gmail, Calendar, Contacts, Drive on Google), else neutral. */
export const CapabilityIcon = ({ provider, capability, className }: CapabilityIconProps) => {
  const { logos } = useAgentConnectionsContext();
  const ProductLogo = logos.capabilities[provider ?? ""]?.[capability];
  if (ProductLogo) return <ProductLogo className={cn("size-4 shrink-0", className)} />;
  const Icon = CAPABILITY_ICON[capability] ?? CircleHelp;
  return <Icon aria-hidden className={cn("size-4 shrink-0 text-muted-foreground", className)} />;
};

/** The provider's bare mark (a dialog title); nothing for a provider without one. */
export const ProviderLogo = ({ provider, className }: { provider: string; className?: string }) => {
  const { logos } = useAgentConnectionsContext();
  const Logo = logos.providers[provider];
  return Logo ? <Logo className={className} /> : null;
};

interface ProviderMarkProps {
  provider: string | null | undefined;
  /** `md` 40 px (tiles, the connect menu), `sm` 32 px (table rows). */
  size?: "sm" | "md";
  className?: string;
}

/** The provider's mark in a rounded tile; a mail icon for IMAP/SMTP and a plug for a provider without a mark. */
export const ProviderMark = ({ provider, size = "md", className }: ProviderMarkProps) => {
  const { logos } = useAgentConnectionsContext();
  const ProviderLogo = logos.providers[provider ?? ""];
  const NeutralIcon = provider === "IMAP" ? Mail : Plug;
  return (
    <span aria-hidden className={cn("flex shrink-0 items-center justify-center rounded-xl border bg-card shadow-xs", size === "md" ? "size-10" : "size-8", className)}>
      {ProviderLogo ? <ProviderLogo className={size === "md" ? "size-5" : "size-4"} /> : <NeutralIcon className={cn("text-muted-foreground", size === "md" ? "size-5" : "size-4")} />}
    </span>
  );
};
