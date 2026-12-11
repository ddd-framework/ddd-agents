import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { CalendarDays, CircleHelp, Contact, FolderOpen, type LucideIcon, Mail, MessageCircle, MessageSquare, Plug } from "lucide-react";
import type { ComponentType } from "react";
import {
  GmailMark,
  GoogleCalendarMark,
  GoogleContactsMark,
  GoogleDriveMark,
  GoogleMark,
  SlackMark,
} from "../../widgets/_shared/connections/connection-marks";
import type { AgentConnectionCapability } from "./agent-connections-types";
import { useAgentConnectionsContext } from "./agent-connections-context";

/*
 * The marks of the connection providers the package ships (Google, Slack) and of Google's products: the inline SVGs of
 * `widgets/_shared/connections/connection-marks.tsx` (one source for the widgets and these screens) at this area's
 * sizes. A host adds or replaces marks with `logos` of `AgentConnectionsHostProps`.
 */

/** A mark takes a class for its size. */
export interface AgentConnectionLogoProps {
  className?: string;
}

/** The Google "G" (multicolour). */
export const GoogleLogo = ({ className }: AgentConnectionLogoProps) => <GoogleMark className={cn("size-5", className)} />;

/** The Slack mark (four colours). */
export const SlackLogo = ({ className }: AgentConnectionLogoProps) => <SlackMark className={cn("size-5", className)} />;

/** Gmail (the 2020 "M"). */
export const GmailLogo = ({ className }: AgentConnectionLogoProps) => <GmailMark className={cn("size-4", className)} />;

/** Google Calendar (the 2020 tile with "31"). */
export const GoogleCalendarLogo = ({ className }: AgentConnectionLogoProps) => <GoogleCalendarMark className={cn("size-4", className)} />;

/** Google Contacts (the blue person). */
export const GoogleContactsLogo = ({ className }: AgentConnectionLogoProps) => <GoogleContactsMark className={cn("size-4", className)} />;

/** Google Drive (the triangle). */
export const GoogleDriveLogo = ({ className }: AgentConnectionLogoProps) => <GoogleDriveMark className={cn("size-4", className)} />;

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
