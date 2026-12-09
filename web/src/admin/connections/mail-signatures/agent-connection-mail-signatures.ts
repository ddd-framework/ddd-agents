// The mail signatures of a connection (`AdminAgentConnectionMailSignaturesTrait`, since 0.43.0): wire types, the plain
// requests and the endpoint definitions `createAgentConnectionsApi` injects. No React, no admin-ui.
import type { ApiMutationHook, ApiQueryHook } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { type AdminWireSet, wireElementsOf } from "../../wire/admin-wire";

/** The cache tag id of the signatures (type `AGENT_CONNECTIONS_TAG`). */
export const AGENT_CONNECTION_MAIL_SIGNATURES_TAG_ID = "MAIL_SIGNATURES";

/** How a version came to be. */
export type AgentConnectionMailSignatureOrigin = "READ_FROM_PROVIDER" | "DERIVED_FROM_SENT_MAILS" | "DESIGNED" | "EDITED_BY_HAND" | "CHANGED_AT_PROVIDER" | "REVERTED";

/** Where a signature is kept: GMAIL (in Gmail and here, the agent follows Gmail) or MANAGED (only here). */
export type AgentConnectionMailSignatureSource = "GMAIL" | "MANAGED";

/** What a derived version was built from. */
export interface AgentConnectionMailSignatureEvidenceWire {
  mailsRead?: number | null;
  mailsCarryingIt?: number | null;
}

/** One stored version of a signature. */
export interface AgentConnectionMailSignatureVersionWire {
  id?: number | null;
  versionNumber?: number | null;
  html?: string | null;
  text?: string | null;
  origin?: AgentConnectionMailSignatureOrigin | string | null;
  revertedToVersionId?: number | null;
  evidence?: AgentConnectionMailSignatureEvidenceWire | null;
  layout?: string | null;
  logoFileReference?: string | null;
  setByAccountId?: number | null;
  aIConversationId?: number | null;
  created?: string | null;
  changeHistory?: { createdTime?: string | null } | null;
}

/** The signature of one send-as address (`AgentConnectionMailSignatureOverview`). */
export interface AgentConnectionMailSignatureOverviewWire {
  address?: string | null;
  displayName?: string | null;
  isPrimary?: boolean | null;
  source?: AgentConnectionMailSignatureSource | null;
  isAutoAppendEnabled?: boolean | null;
  currentVersionId?: number | null;
  versions?: AdminWireSet<AgentConnectionMailSignatureVersionWire> | null;
  providerSignatureHtml?: string | null;
  canSetAtProvider?: boolean | null;
  needsProviderSignaturePermission?: boolean | null;
  hasProviderSignatures?: boolean | null;
}

/** `GET /connections/{connectionId}/mailSignatures` and every write's answer. */
export interface AgentConnectionMailSignaturesResponse {
  connectionId?: number | null;
  provider?: string | null;
  mailSignatures?: AdminWireSet<AgentConnectionMailSignatureOverviewWire> | null;
  note?: string | null;
}

export interface AgentConnectionMailSignaturesArg {
  connectionId: number;
  /** Compare with the provider first (Gmail): a change made there becomes a version. Default true on the server. */
  syncWithProvider?: boolean;
}

/** `POST …/mailSignatures/set`: html or text, or a layout with lines. */
export interface AgentConnectionMailSignatureSetArg {
  connectionId: number;
  address: string;
  source?: AgentConnectionMailSignatureSource;
  html?: string;
  text?: string;
  layout?: string;
  lines?: string[];
  accentColor?: string;
}

/** `POST …/mailSignatures/revert`. */
export interface AgentConnectionMailSignatureRevertArg {
  connectionId: number;
  address: string;
  versionNumber: number;
}

/** `POST …/mailSignatures/settings`. */
export interface AgentConnectionMailSignatureSettingsArg {
  connectionId: number;
  address: string;
  isAutoAppendEnabled: boolean;
}

/** `POST …/mailSignatures/loadFromProvider` and `…/testMail`. */
export interface AgentConnectionMailSignatureAddressArg {
  connectionId: number;
  address: string;
}

/** The hooks of the signature routes; optional on `AgentConnectionsApi` (a host without the trait shows no section). */
export interface AgentConnectionMailSignaturesHooks {
  useAgentConnectionMailSignaturesQuery?: ApiQueryHook<AgentConnectionMailSignaturesArg, AgentConnectionMailSignaturesResponse>;
  useSetAgentConnectionMailSignatureMutation?: ApiMutationHook<AgentConnectionMailSignatureSetArg, AgentConnectionMailSignaturesResponse>;
  useRevertAgentConnectionMailSignatureMutation?: ApiMutationHook<AgentConnectionMailSignatureRevertArg, AgentConnectionMailSignaturesResponse>;
  useUpdateAgentConnectionMailSignatureSettingsMutation?: ApiMutationHook<AgentConnectionMailSignatureSettingsArg, AgentConnectionMailSignaturesResponse>;
  useLoadAgentConnectionMailSignatureFromProviderMutation?: ApiMutationHook<AgentConnectionMailSignatureAddressArg, AgentConnectionMailSignaturesResponse>;
  useSendAgentConnectionMailSignatureTestMailMutation?: ApiMutationHook<AgentConnectionMailSignatureAddressArg, AgentConnectionMailSignaturesResponse>;
}

export interface MailSignatureRequest {
  url: string;
  method?: "GET" | "POST";
  body?: unknown;
}

const withoutConnectionId = <TArg extends { connectionId: number }>(arg: TArg): Omit<TArg, "connectionId"> => {
  const { connectionId: _connectionId, ...body } = arg;
  return body;
};

/** The requests, as plain data. */
export const buildAgentConnectionMailSignaturesRequests = (apiPrefix: string) => {
  const base = (connectionId: number) => `${apiPrefix.replace(/\/+$/, "")}/connections/${connectionId}/mailSignatures`;
  return {
    mailSignatures: ({ connectionId, syncWithProvider }: AgentConnectionMailSignaturesArg): MailSignatureRequest => ({
      url: `${base(connectionId)}${syncWithProvider === false ? "?syncWithProvider=false" : ""}`,
    }),
    setMailSignature: (arg: AgentConnectionMailSignatureSetArg): MailSignatureRequest => ({ url: `${base(arg.connectionId)}/set`, method: "POST", body: withoutConnectionId(arg) }),
    revertMailSignature: (arg: AgentConnectionMailSignatureRevertArg): MailSignatureRequest => ({ url: `${base(arg.connectionId)}/revert`, method: "POST", body: withoutConnectionId(arg) }),
    updateMailSignatureSettings: (arg: AgentConnectionMailSignatureSettingsArg): MailSignatureRequest => ({ url: `${base(arg.connectionId)}/settings`, method: "POST", body: withoutConnectionId(arg) }),
    loadMailSignatureFromProvider: (arg: AgentConnectionMailSignatureAddressArg): MailSignatureRequest => ({
      url: `${base(arg.connectionId)}/loadFromProvider`,
      method: "POST",
      body: withoutConnectionId(arg),
    }),
    sendMailSignatureTestMail: (arg: AgentConnectionMailSignatureAddressArg): MailSignatureRequest => ({ url: `${base(arg.connectionId)}/testMail`, method: "POST", body: withoutConnectionId(arg) }),
  };
};

/** The endpoint definitions, injected beside the connection operations (the tag type is theirs). */
export const agentConnectionMailSignaturesEndpointDefinitions = (apiPrefix: string, tagType: string) => {
  const requests = buildAgentConnectionMailSignaturesRequests(apiPrefix);
  const tag = { type: tagType, id: AGENT_CONNECTION_MAIL_SIGNATURES_TAG_ID } as const;
  return {
    adminUiAgentConnectionMailSignatures: { kind: "query", request: requests.mailSignatures, providesTags: [tag] },
    adminUiAgentConnectionSetMailSignature: { kind: "mutation", request: requests.setMailSignature, invalidatesTags: [tag] },
    adminUiAgentConnectionRevertMailSignature: { kind: "mutation", request: requests.revertMailSignature, invalidatesTags: [tag] },
    adminUiAgentConnectionUpdateMailSignatureSettings: { kind: "mutation", request: requests.updateMailSignatureSettings, invalidatesTags: [tag] },
    adminUiAgentConnectionLoadMailSignatureFromProvider: { kind: "mutation", request: requests.loadMailSignatureFromProvider, invalidatesTags: [tag] },
    adminUiAgentConnectionSendMailSignatureTestMail: { kind: "mutation", request: requests.sendMailSignatureTestMail },
  } as const;
};

/** The hooks of the injected definitions. */
export const agentConnectionMailSignaturesHooksOf = (hookOf: (endpointName: string) => unknown): Required<AgentConnectionMailSignaturesHooks> => ({
  useAgentConnectionMailSignaturesQuery: hookOf("adminUiAgentConnectionMailSignatures") as Required<AgentConnectionMailSignaturesHooks>["useAgentConnectionMailSignaturesQuery"],
  useSetAgentConnectionMailSignatureMutation: hookOf("adminUiAgentConnectionSetMailSignature") as Required<AgentConnectionMailSignaturesHooks>["useSetAgentConnectionMailSignatureMutation"],
  useRevertAgentConnectionMailSignatureMutation: hookOf("adminUiAgentConnectionRevertMailSignature") as Required<AgentConnectionMailSignaturesHooks>["useRevertAgentConnectionMailSignatureMutation"],
  useUpdateAgentConnectionMailSignatureSettingsMutation: hookOf("adminUiAgentConnectionUpdateMailSignatureSettings") as Required<AgentConnectionMailSignaturesHooks>["useUpdateAgentConnectionMailSignatureSettingsMutation"],
  useLoadAgentConnectionMailSignatureFromProviderMutation: hookOf("adminUiAgentConnectionLoadMailSignatureFromProvider") as Required<AgentConnectionMailSignaturesHooks>["useLoadAgentConnectionMailSignatureFromProviderMutation"],
  useSendAgentConnectionMailSignatureTestMailMutation: hookOf("adminUiAgentConnectionSendMailSignatureTestMail") as Required<AgentConnectionMailSignaturesHooks>["useSendAgentConnectionMailSignatureTestMailMutation"],
});

/** One address as the section shows it. */
export interface AgentConnectionMailSignatureAddress {
  address: string;
  displayName: string | null;
  isPrimary: boolean;
  source: AgentConnectionMailSignatureSource | null;
  isAutoAppendEnabled: boolean;
  current: AgentConnectionMailSignatureVersionWire | null;
  /** Newest first. */
  versions: AgentConnectionMailSignatureVersionWire[];
  providerSignatureHtml: string | null;
  canSetAtProvider: boolean;
  needsProviderSignaturePermission: boolean;
  hasProviderSignatures: boolean;
}

/** The addresses of an answer, the primary first. */
export const agentConnectionMailSignatureAddressesOf = (response: AgentConnectionMailSignaturesResponse | null | undefined): AgentConnectionMailSignatureAddress[] =>
  wireElementsOf(response?.mailSignatures)
    .filter((overview) => typeof overview.address === "string" && overview.address.trim() !== "")
    .map((overview) => {
      const versions = wireElementsOf(overview.versions).slice().sort((first, second) => (second.versionNumber ?? 0) - (first.versionNumber ?? 0));
      const current = versions.find((version) => version.id != null && version.id === overview.currentVersionId) ?? null;
      return {
        address: (overview.address ?? "").trim(),
        displayName: overview.displayName ?? null,
        isPrimary: overview.isPrimary === true,
        source: overview.source === "GMAIL" || overview.source === "MANAGED" ? overview.source : null,
        isAutoAppendEnabled: overview.isAutoAppendEnabled === true,
        current,
        versions,
        providerSignatureHtml: overview.providerSignatureHtml ?? null,
        canSetAtProvider: overview.canSetAtProvider === true,
        needsProviderSignaturePermission: overview.needsProviderSignaturePermission === true,
        hasProviderSignatures: overview.hasProviderSignatures === true,
      };
    })
    .sort((first, second) => Number(second.isPrimary) - Number(first.isPrimary));
