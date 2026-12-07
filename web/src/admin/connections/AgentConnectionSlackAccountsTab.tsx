import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger, Input, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { Link2, RefreshCw, Search, Unlink } from "lucide-react";
import { useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import { AGENT_CONNECTION_LINK_KIND_LABEL, filterAgentConnectionSlackUsers } from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionAddressChoicesResponse, AgentConnectionIdArg, AgentConnectionSlackUser, AgentConnectionSlackUsersResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionSlackWorkspaceNotice, NO_SLACK_WORKSPACE_QUERY } from "./AgentConnectionSlackChannelsTab";
import { AgentConnectionRelativeTime } from "./connection-parts";

const NO_CHOICES_QUERY = (_arg: AgentConnectionIdArg, _options?: { skip?: boolean }): { currentData: AgentConnectionAddressChoicesResponse | undefined } => ({ currentData: undefined });

const NO_UNLINK_MUTATION = () => [undefined, { isLoading: false }] as const;

/** How a person is linked: via e-mail, by hand, not at all. */
const LinkKindBadge = ({ user }: { user: AgentConnectionSlackUser }) => {
  const { t } = useTranslate();
  const kind = (user.accountLinkId ?? null) === null ? "NONE" : user.verificationMethod === "EMAIL_MATCH" ? "EMAIL_MATCH" : "ADMIN";
  return <StatusBadge tone={kind === "NONE" ? "neutral" : "success"} label={t(AGENT_CONNECTION_LINK_KIND_LABEL[kind], { context: "agent-connection-slack" })} />;
};

export interface AgentConnectionSlackAccountsTabProps {
  connection: AgentConnectionSummary;
}

/**
 * The people of the bot's Slack workspace and their admin accounts: the linked ones first (linked via the same e-mail
 * or by hand), then the others; when each last wrote to the bot. "Link to admin" offers the accounts the host lets the
 * signed-in account link to (`POST connections/{id}/accountLinks`); "Unlink" takes a link back
 * (`POST connections/{id}/accountLinks/remove`). Only a linked person gets answers from the bot.
 */
export const AgentConnectionSlackAccountsTab = ({ connection }: AgentConnectionSlackAccountsTabProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const connectionId = connection.connectionId;
  const [refresh, setRefresh] = useState(false);
  const [searchTerm, setSearchTerm] = useState("");
  const useUsers = api.useAgentConnectionSlackUsersQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackUsersResponse>;
  const usersQuery = useUsers({ connectionId, refresh: refresh || undefined });
  const useChoices = api.useAgentConnectionAddressChoicesQuery ?? NO_CHOICES_QUERY;
  const { currentData: choices } = useChoices({ connectionId });
  const accountChoices = useMemo(() => wireElementsOf(choices?.accountChoices), [choices]);
  const [linkAccount, linkState] = api.useLinkAgentConnectionAccountMutation();
  const [unlinkAccount, unlinkState] = (api.useUnlinkAgentConnectionAccountMutation ?? NO_UNLINK_MUTATION)();
  const users = useMemo(() => filterAgentConnectionSlackUsers(wireElementsOf(usersQuery.currentData?.users), searchTerm), [usersQuery.currentData, searchTerm]);
  const isPending = linkState.isLoading || unlinkState.isLoading;
  const botName = connection.name ?? "";

  const accountLabelOf = (accountId: number | null | undefined): string => {
    if (accountId == null) return "—";
    return accountChoices.find((choice) => choice.value === String(accountId))?.label ?? `#${accountId}`;
  };

  const handleLink = async (user: AgentConnectionSlackUser, accountId: number) => {
    if (!writesAllowed) return;
    try {
      await linkAccount({ connectionId, externalUserId: user.userId, accountId }).unwrap();
      notify.success(t("%name% is linked", { replacements: { name: user.name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The account could not be linked")));
    }
  };

  const handleUnlink = async (user: AgentConnectionSlackUser) => {
    if (!writesAllowed || unlinkAccount === undefined) return;
    const confirmed = await confirm({
      title: t("Unlink %name%?", { replacements: { name: user.name } }),
      description: t("%botName% no longer answers %name% until the account is linked again.", { replacements: { botName, name: user.name } }),
      confirmLabel: t("Unlink", { context: "agent-connection-slack" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await unlinkAccount({ connectionId, externalUserId: user.userId }).unwrap();
      notify.success(t("Link removed", { context: "agent-connection-slack" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The link could not be removed")));
    }
  };

  const askSlackAgain = () => {
    if (!refresh) setRefresh(true);
    else void usersQuery.refetch();
  };

  return (
    <div className="space-y-4" data-testid="agent-connection-slack-accounts">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="relative min-w-56 flex-1 sm:max-w-80">
          <Search aria-hidden className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input className="pl-8" value={searchTerm} onChange={(event) => setSearchTerm(event.target.value)} placeholder={t("Search by name or e-mail…")} aria-label={t("Search people")} />
        </div>
        <Button type="button" variant="outline" size="sm" onClick={askSlackAgain} disabled={usersQuery.isFetching}>
          <RefreshCw aria-hidden className={usersQuery.isFetching ? "animate-spin" : undefined} />
          {t("Refresh")}
        </Button>
      </div>

      <AgentConnectionSlackWorkspaceNotice workspaceRead={usersQuery.currentData?.workspaceRead} onRefresh={askSlackAgain} refreshing={usersQuery.isFetching} />

      {usersQuery.currentData === undefined ? (
        <p className="text-sm text-muted-foreground">{t("Loading people")}</p>
      ) : users.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("Nobody to show.", { context: "agent-connection-slack" })}</p>
      ) : (
        <div className="overflow-x-auto rounded-xl border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("Slack account", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Admin", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Linked", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Last with %botName%", { replacements: { botName } })}</TableHead>
                <TableHead>
                  <span className="sr-only">{t("Actions")}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {users.map((user) => {
                const isLinked = (user.accountLinkId ?? null) !== null;
                return (
                  <TableRow key={user.userId} data-user-id={user.userId}>
                    <TableCell>
                      <span className="block text-sm font-medium">
                        {user.name}
                        {user.isGuest === true && <span className="ml-1.5 text-xs font-normal text-muted-foreground">{t("Guest", { context: "agent-connection-slack" })}</span>}
                      </span>
                      {user.email && <span className="block text-xs text-muted-foreground">{user.email}</span>}
                    </TableCell>
                    <TableCell className="text-sm">{accountLabelOf(user.accountId)}</TableCell>
                    <TableCell>
                      <LinkKindBadge user={user} />
                    </TableCell>
                    <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                      <AgentConnectionRelativeTime value={user.lastWithBotAt} fallback="—" />
                    </TableCell>
                    <TableCell className="text-right">
                      {isLinked ? (
                        unlinkAccount !== undefined && (
                          <Button type="button" variant="ghost" size="sm" onClick={() => void handleUnlink(user)} disabled={!writesAllowed || isPending}>
                            <Unlink aria-hidden />
                            {t("Unlink", { context: "agent-connection-slack" })}
                          </Button>
                        )
                      ) : (
                        <DropdownMenu>
                          <DropdownMenuTrigger asChild>
                            <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || isPending || accountChoices.length === 0}>
                              <Link2 aria-hidden />
                              {t("Link to admin", { context: "agent-connection-slack" })}
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end" className="min-w-56">
                            <DropdownMenuLabel className="text-xs text-muted-foreground">{t("Link %name% to", { replacements: { name: user.name } })}</DropdownMenuLabel>
                            {accountChoices.map((choice) => (
                              <DropdownMenuItem key={choice.value} onSelect={() => void handleLink(user, Number(choice.value))}>
                                {choice.label}
                              </DropdownMenuItem>
                            ))}
                          </DropdownMenuContent>
                        </DropdownMenu>
                      )}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  );
};
