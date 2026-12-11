import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi, type StaticAgentConnectionsData } from "./agent-connections-api";
import type { AgentConnectionAddressArg, AgentConnectionSlackChannelsResponse, AgentConnectionSlackUsersResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionAccountScreen } from "./account/AgentConnectionAccountScreen";
import { AgentConnectionsScreen } from "./account/AgentConnectionsListScreen";
import { type AgentConnectionAccountTab, buildAgentConnectionsHrefs } from "./account/agent-connection-account-values";

const confirm = vi.fn(async (_options: ConfirmOptions) => true);

const withProviders = (node: ReactNode) => (
  <TooltipProvider>
    <ConfirmContext.Provider value={confirm}>{node}</ConfirmContext.Provider>
  </TooltipProvider>
);

const VIEWER_ACCOUNT_ID = 7;

const slackBot: AgentConnectionSummary = {
  connectionId: 9,
  name: "helper",
  provider: "SLACK",
  externalAddress: "Team (bot UBOT)",
  ownership: "AGENT_OWNED",
  ownerAccountId: null,
  visibility: "AGENT_SPACE",
  status: "CONNECTED",
  levels: "CHAT=READ (read)",
  connectedAt: "2026-11-27 09:00:00",
  lastUsedAt: null,
};

const channelsRead = (further: Partial<AgentConnectionSlackChannelsResponse> = {}): AgentConnectionSlackChannelsResponse => ({
  channels: {
    elements: [
      { channelId: "C1", name: "support", isPrivate: false, memberCount: 12, botIsMember: true, addressId: 301, lastActiveAt: "2026-12-06 10:00:00" },
      { channelId: "C2", name: "announcements", memberCount: 40, botIsMember: false },
      { channelId: "G3", name: "finance", isPrivate: true, memberCount: 3, botIsMember: true, botJoinedAt: "2026-12-07 08:40:00" },
    ],
  },
  workspaceRead: { status: "READ", readAt: "2026-12-07 09:00:00" },
  botName: "helper",
  ...further,
});

const usersRead: AgentConnectionSlackUsersResponse = {
  users: {
    elements: [
      { userId: "U1", name: "Ana", email: "ana@example.com", accountLinkId: 501, accountId: VIEWER_ACCOUNT_ID, verificationMethod: "EMAIL_MATCH", lastWithBotAt: "2026-12-06 09:00:00" },
      { userId: "U2", name: "Ben", email: "ben@example.com" },
    ],
  },
  workspaceRead: { status: "READ" },
};

const detailOf = () => ({
  connection: slackBot,
  addresses: { elements: [{ id: 301, externalAddress: "C1", displayName: "#support", behaviour: "MAY_POST", postingUse: "REPORTS", audience: "INTERNAL", requiredAccountRight: null, purposeName: null }] },
  accountLinks: { elements: [{ id: 501, externalUserId: "U1", accountId: VIEWER_ACCOUNT_ID, verificationMethod: "EMAIL_MATCH" }] },
  actions: { elements: [{ id: 1, operation: "SETTINGS", outcome: "DONE", outcomeText: "released channel C1", changeHistory: { createdTime: "2026-12-06 10:00:00" } }] },
});

const apiOf = (further: StaticAgentConnectionsData = {}) =>
  createStaticAgentConnectionsApi({
    list: () => ({
      connections: [slackBot],
      connectableProviders: ["SLACK"],
      mayManageSystemConnections: true,
      shareableAgentSpaceIds: [5],
      channelsOverviews: { elements: [{ agentConnectionId: 9, releasedChannelCount: 1, postingChannels: { elements: [{ externalAddress: "C1", displayName: "#support", postingUse: "REPORTS" }] } }] },
    }),
    detail: () => detailOf(),
    slackChannels: () => channelsRead(),
    slackUsers: () => usersRead,
    addressChoices: () => ({ rightChoices: { elements: [{ value: "manageInvoices", label: "Invoices" }] }, purposeChoices: { elements: [] }, accountChoices: { elements: [{ value: String(VIEWER_ACCOUNT_ID), label: "me@example.com" }] } }),
    ...further,
  });

const hrefs = buildAgentConnectionsHrefs("/agent/connections");

const renderPanel = (api = apiOf(), tab: AgentConnectionAccountTab = "channels") =>
  render(
    withProviders(
      <AgentConnectionAccountScreen accountId={VIEWER_ACCOUNT_ID} texts={{ agentName: "Ada" }} api={api} connectionId={9} tab={tab} search={new URLSearchParams()} hrefs={hrefs} onNavigate={() => undefined} />,
    ),
  );

/** A channel row of the drawer's picker (the "not released yet" list has rows of the same channels). */
const pickerRowOf = (channelId: string): HTMLElement => document.querySelector<HTMLElement>(`ul[role="radiogroup"] li[data-channel-id="${channelId}"]`)!;

const openChannels = () => screen.getByTestId("agent-connection-account");

describe("the Slack connection's channels", () => {
  it("names the released channels and where the bot posts in the list, with a way to manage them", () => {
    render(withProviders(<AgentConnectionsScreen accountId={VIEWER_ACCOUNT_ID} texts={{ agentName: "Ada" }} api={apiOf()} hrefs={hrefs} onNavigate={() => undefined} />));
    const tile = document.querySelector<HTMLElement>('[data-testid="agent-connection-tile"][data-connection-id="9"]')!;
    expect(within(tile).getByTestId("agent-connection-channels-summary").textContent).toBe("1 channel · #support gets reports");
    expect(tile.getAttribute("href")).toBe("/agent/connections/9");
  });

  it("opens in place of the list with status, pause and the released channels, then the ones the bot is in", () => {
    renderPanel();
    const detail = within(openChannels());
    expect(detail.getAllByText("helper").length).toBeGreaterThan(0);

    const releasedRow = within(document.querySelector<HTMLElement>('tr[data-channel-id="C1"]')!);
    expect(releasedRow.getByText("#support")).toBeTruthy();
    expect(releasedRow.getByText("12 members")).toBeTruthy();
    // a release of an older version (MAY_POST) acts as WATCH with the default cooldown
    expect(releasedRow.getByText("Reads along once addressed")).toBeTruthy();
    expect(releasedRow.getByText("· 1 h")).toBeTruthy();
    expect(releasedRow.getByText("Reports")).toBeTruthy();
    expect(releasedRow.getByText("Internal")).toBeTruthy();

    const joined = within(screen.getByTestId("agent-connection-slack-joined"));
    expect(joined.getByText("#finance")).toBeTruthy();
    expect(within(document.querySelector<HTMLElement>('[data-testid="agent-connection-slack-joined"] li[data-channel-id]')!).getByText("Invited", { exact: false })).toBeTruthy();
    expect(joined.queryByText("#announcements")).toBeNull();
    expect(screen.getAllByText("/invite @helper").length).toBeGreaterThan(0);

  });

  it("releases a channel the bot is in, never one without it, with the whole release: behaviour, cooldown, mention, posting, space", async () => {
    const upsertAddress = vi.fn((_arg: AgentConnectionAddressArg) => detailOf() as never);
    renderPanel(apiOf({ upsertAddress }));
    openChannels();
    fireEvent.click(screen.getByRole("button", { name: "Add channel" }));

    const announcements = within(pickerRowOf("C2"));
    expect((announcements.getByRole("radio") as HTMLButtonElement).disabled).toBe(true);
    expect(announcements.getByText("helper is missing", { exact: false })).toBeTruthy();
    expect((within(pickerRowOf("C1")).getByRole("radio") as HTMLButtonElement).disabled).toBe(true);

    fireEvent.click(within(pickerRowOf("G3")).getByRole("radio"));
    // WATCH is the default: the cooldown shows; posting is independent of the behaviour
    expect(screen.getByRole("radiogroup", { name: "Cooldown" })).toBeTruthy();
    expect((screen.getByRole("radio", { name: /^Reports/ }) as HTMLButtonElement).disabled).toBe(false);
    fireEvent.click(screen.getByRole("radio", { name: "4 h" }));
    fireEvent.click(screen.getByRole("radio", { name: /^Reports/ }));
    fireEvent.click(screen.getByRole("switch"));
    fireEvent.click(screen.getByTestId("agent-connection-slack-channel-save"));

    await waitFor(() => expect(upsertAddress).toHaveBeenCalledTimes(1));
    expect(upsertAddress.mock.calls[0]?.[0]).toEqual({
      connectionId: 9,
      externalAddress: "G3",
      displayName: "#finance",
      behaviour: "WATCH",
      postingUse: "REPORTS",
      audience: "INTERNAL",
      requiredAccountRight: null,
      purposeName: null,
      watchCooldownMinutes: 240,
      answersWithoutMention: false,
      agentSpaceId: null,
    });
  });

  it("reads always only with the team alone, without a cooldown, and warns when the channel works in the space", async () => {
    const upsertAddress = vi.fn((_arg: AgentConnectionAddressArg) => detailOf() as never);
    renderPanel(apiOf({ upsertAddress }));
    openChannels();
    fireEvent.click(screen.getByRole("button", { name: "Edit #support" }));
    fireEvent.click(screen.getByRole("radio", { name: /^Always reads along/ }));
    expect(screen.queryByRole("radiogroup", { name: "Cooldown" })).toBeNull();
    expect(screen.queryByText("Everyone in the channel sees what helper takes from the space")).toBeNull();

    // external people: no ALWAYS (it falls back to WATCH), no space
    fireEvent.click(screen.getByRole("radio", { name: "Also external people" }));
    expect((screen.getByRole("radio", { name: /^Always reads along/ }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByRole("radio", { name: /^Reads along once addressed/ }).getAttribute("aria-checked")).toBe("true");
    fireEvent.click(screen.getByRole("radio", { name: "Only our team" }));
    fireEvent.click(screen.getByRole("radio", { name: /^Always reads along/ }));
    fireEvent.click(screen.getByTestId("agent-connection-slack-channel-save"));
    await waitFor(() => expect(upsertAddress).toHaveBeenCalledTimes(1));
    expect(upsertAddress.mock.calls[0]?.[0]).toMatchObject({ externalAddress: "C1", behaviour: "ALWAYS", postingUse: "REPORTS", audience: "INTERNAL", watchCooldownMinutes: 60, answersWithoutMention: true, agentSpaceId: null });
  });

  it("edits a release with a report preview and takes it back", async () => {
    const removeAddress = vi.fn(() => detailOf() as never);
    renderPanel(apiOf({ removeAddress }));
    openChannels();
    fireEvent.click(screen.getByRole("button", { name: "Edit #support" }));
    expect(screen.getByTestId("agent-connection-slack-report-preview")).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Remove release" }));
    await waitFor(() => expect(removeAddress).toHaveBeenCalledWith({ connectionId: 9, externalAddress: "C1" }));
    expect(confirm.mock.calls.at(-1)?.[0].title).toBe("Remove the release of #support?");
  });

  it("says what the Slack app is missing instead of failing", () => {
    renderPanel(apiOf({ slackChannels: () => channelsRead({ channels: { elements: [{ channelId: "C1", name: "support", addressId: 301, botIsMember: null }] }, workspaceRead: { status: "MISSING_SCOPE", missingScopes: ["channels:read", "groups:read"] } }) }));
    openChannels();
    expect(screen.getByText("The Slack app needs more permissions")).toBeTruthy();
    expect(screen.getByText("Add channels:read, groups:read to the Slack app and install it again. Until then you only see what is released or linked here.")).toBeTruthy();
    expect(document.querySelector('tr[data-channel-id="C1"]')).toBeTruthy();
  });
});

describe("the Slack connection's linked accounts", () => {
  it("lists the people with how they are linked and links or unlinks them", async () => {
    const linkAccount = vi.fn(() => detailOf() as never);
    const unlinkAccount = vi.fn(() => detailOf() as never);
    renderPanel(apiOf({ linkAccount, unlinkAccount }), "people");

    const ana = within(document.querySelector<HTMLElement>('tr[data-user-id="U1"]')!);
    expect(ana.getByText("ana@example.com")).toBeTruthy();
    expect(ana.getByText("me@example.com")).toBeTruthy();
    expect(ana.getByText("Via e-mail")).toBeTruthy();
    const ben = within(document.querySelector<HTMLElement>('tr[data-user-id="U2"]')!);
    expect(ben.getByText("Not linked")).toBeTruthy();

    fireEvent.click(ana.getByRole("button", { name: "Unlink" }));
    await waitFor(() => expect(unlinkAccount).toHaveBeenCalledWith({ connectionId: 9, externalUserId: "U1" }));
    expect(String(confirm.mock.calls.at(-1)?.[0].description)).toBe("helper no longer answers Ana until the account is linked again.");
  });

  it("shows the log with translated operations and outcomes, the server's words only as a tooltip", () => {
    const detail = { ...detailOf(), actions: { elements: [
      { id: 1, operation: "SETTINGS", outcome: "DONE", outcomeText: "released channel C1", changeHistory: { createdTime: "2026-12-06 10:00:00" } },
      { id: 2, operation: "SEND", outcome: "AWAITING_APPROVAL", outcomeText: "waiting for the owner's yes", changeHistory: { createdTime: "2026-12-06 10:01:00" } },
      { id: 3, operation: "TELEPORT", outcome: "SOMETHING_NEW", outcomeText: "connected Slack bot to the moon", changeHistory: { createdTime: "2026-12-06 10:02:00" } },
    ] } };
    renderPanel(apiOf({ detail: () => detail, actions: () => ({ actions: detail.actions, totalCount: 3 }) }), "history");
    fireEvent.click(screen.getByRole("radio", { name: "Ada's steps" }));
    const log = within(screen.getByTestId("agent-connection-steps"));
    for (const label of ["Settings changed", "Done", "Sent", "Waiting for approval", "Other action", "Other outcome"]) expect(log.getByText(label)).toBeTruthy();
    for (const raw of ["SETTINGS", "SEND", "TELEPORT", "DONE", "AWAITING_APPROVAL", "SOMETHING_NEW", "released channel C1", "waiting for the owner's yes", "connected Slack bot to the moon"]) {
      expect(log.queryByText(raw)).toBeNull();
    }
    expect(log.getByText("Waiting for approval").getAttribute("title")).toBe("waiting for the owner's yes");
  });

  it("names the last error by its kind and keeps the provider's text as a detail", () => {
    const failing: AgentConnectionSummary = { ...slackBot, lastErrorText: "permalink: Slack chat.getPermalink answered message_not_found.", lastErrorKind: "ITEM_NOT_FOUND" };
    renderPanel(apiOf({ list: () => ({ connections: [failing], connectableProviders: ["SLACK"], mayManageSystemConnections: true, shareableAgentSpaceIds: [5] }), detail: () => ({ ...detailOf(), connection: failing }) }));
    openChannels();
    const lastError = screen.getByTestId("agent-connection-last-error");
    expect(within(lastError).getByText("The provider did not find an item it was asked for.")).toBeTruthy();
    // the raw text only inside the closed details
    expect(lastError.querySelector("details")?.hasAttribute("open")).toBe(false);
    expect(lastError.querySelector("details p")?.textContent).toBe("permalink: Slack chat.getPermalink answered message_not_found.");
  });
});
