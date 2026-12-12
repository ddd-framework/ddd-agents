import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { SearchField } from "@mgamadeus/ddd-admin-ui/list";
import { notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Checkbox, cn, Input, Label, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, Download, Hand, Undo2 } from "lucide-react";
import { useAgentConnectionTeamNameOf } from "../account/use-team-names";
import { useId, useMemo, useState } from "react";
import { useIsNarrowScreen } from "../../conversations/use-narrow-screen";
import { wireElementsOf } from "../../wire/admin-wire";
import { AGENT_CONNECTION_CAPABILITIES } from "../agent-connection-format";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionChange, AgentConnectionPermissionName } from "../agent-connections-types";
import { AgentConnectionDayTime, AgentConnectionStatusBadge } from "../connection-parts";
import {
  AGENT_CONNECTION_CHANGE_KIND_LABEL,
  AGENT_CONNECTION_CHANGE_TRIGGER_LABEL,
  AGENT_CONNECTION_PERMISSION_CHANGE_KINDS,
  AGENT_CONNECTION_REQUEST_OPERATION_LABEL,
  type AgentConnectionPermissionChangeKind,
  agentConnectionHistoryDayBefore,
  agentConnectionHistoryDayOf,
  agentConnectionHistoryExportFileName,
  agentConnectionPlaceKeyOfAgentSpace,
  isAgentConnectionPermissionChangeRevertible,
} from "./agent-connection-permissions-format";
import { PageHeader } from "@mgamadeus/ddd-admin-ui/page";
import { ChangeValues, PermissionLevelChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/**
 * The reason a refusal names in its sentence ("Mail im Admin-Team: nicht geteilt."), by the limit that stopped it; a
 * limit without one (the step itself is too low, a ceiling) shows the step held against the step needed.
 */
export const AGENT_CONNECTION_REFUSAL_REASON: Readonly<Record<string, string>> = {
  NOT_RELEASED: m("not shared", { context: "agent-connection-refusal-reason" }),
  OWNER_ONLY: m("only in its owner's own conversations", { context: "agent-connection-refusal-reason" }),
  PROVIDER_CONSENT: m("the consent at the provider is missing", { context: "agent-connection-refusal-reason" }),
  PERSONAL_IN_SPACE: m("never on its own in a team", { context: "agent-connection-refusal-reason" }),
  RESTING: m("paused", { context: "agent-connection-refusal-reason" }),
  STAYS_WITH_OWNER: m("stays with its owner", { context: "agent-connection-refusal-reason" }),
};

/** Entries per page of the history; "Show more" asks for the next ones. */
export const AGENT_CONNECTION_HISTORY_PAGE_SIZE = 50;

const ALL = "ALL";

/** The time ranges of the history: the last days, everything, or two days of the person's choice. */
const HISTORY_RANGES = ["7", "30", "90", "365", ALL, "CUSTOM"] as const;
type HistoryRange = (typeof HISTORY_RANGES)[number];

/** The board's default: the last 30 days. */
export const AGENT_CONNECTION_HISTORY_DEFAULT_RANGE: HistoryRange = "30";

/** Hands a text to the browser as a file to save. */
const downloadCsvFile = (fileName: string, text: string) => {
  const url = URL.createObjectURL(new Blob([text], { type: "text/csv;charset=utf-8" }));
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = fileName;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
};

const nameOf = (names: readonly AgentConnectionPermissionName[], kind: string, referenceId: number | null | undefined): string =>
  referenceId == null ? "" : (names.find((name) => name.kind === kind && name.referenceId === referenceId)?.label ?? "");

/**
 * The history of the permissions: every change of purpose, levels, releases, main connections, approver,
 * the switch, the read boundaries and the application's ceilings, from → to, who, where and through what; the steps the permissions refused
 * ("Why?" opens the explainer of that cell); every use of a personal account on its owner's request; changes that had
 * no effect where they were meant. A revertible entry of a connection the viewer may change offers "Revert" (a new entry,
 * the old value back). Filters: connection, kind, capability, place, person, time range (the last 30 days first), with
 * or without the stopped steps, a search over the loaded entries. "Export" saves every entry of the filters as CSV.
 */
export const AgentConnectionPermissionHistory = ({ connectionId, today = () => new Date(), embedded = false }: { connectionId: number | null; today?: () => Date; /** In a tab of a page: no way back, no heading. */ embedded?: boolean }) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, levelLabel, limitLabel } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const confirm = useConfirm();
  const refusalsId = useId();
  const [kind, setKind] = useState<string>(ALL);
  const [capability, setCapability] = useState<string>(ALL);
  const [agentSpaceId, setAgentSpaceId] = useState<string>(ALL);
  const [isShowingRefusals, setShowingRefusals] = useState(true);
  const [accountId, setAccountId] = useState<string>(ALL);
  const [range, setRange] = useState<HistoryRange>(AGENT_CONNECTION_HISTORY_DEFAULT_RANGE);
  const [customSince, setCustomSince] = useState("");
  const [customUntil, setCustomUntil] = useState("");
  const since = range === ALL ? null : range === "CUSTOM" ? agentConnectionHistoryDayOf(customSince) : agentConnectionHistoryDayBefore(today(), Number(range));
  const until = range === "CUSTOM" ? agentConnectionHistoryDayOf(customUntil) : null;
  const sinceId = useId();
  const untilId = useId();
  const [searchTerm, setSearchTerm] = useState("");
  const [pages, setPages] = useState(1);
  const profiles = permissionsApi.usePermissionsQuery();
  const filters = {
    connectionId,
    kinds: kind === ALL ? null : [kind],
    capability: capability === ALL ? null : capability,
    agentSpaceId: agentSpaceId === ALL ? null : Number(agentSpaceId),
    withoutRefusals: !isShowingRefusals,
    since,
    until,
    accountId: accountId === ALL ? null : Number(accountId),
  };
  const query = permissionsApi.useChangesQuery({ ...filters, limit: pages * AGENT_CONNECTION_HISTORY_PAGE_SIZE });
  const [revert, revertState] = permissionsApi.useRevertMutation();
  const teamNameOf = useAgentConnectionTeamNameOf();
  const [exportChanges, exportState] = permissionsApi.useExportChangesMutation();
  const names = wireElementsOf(query.data?.names);
  const changes = wireElementsOf(query.data?.changes);
  const profileList = wireElementsOf(profiles.data?.profiles);
  const mayChangeConnection = (id: number | null | undefined) => profileList.some((profile) => profile.agentConnectionId === id && profile.mayChange === true);
  const spaces = useMemo(() => names.filter((name) => name.kind === "AGENT_SPACE"), [names]);
  // the people of the loaded entries, and the one filtered by (kept while its entries are not loaded)
  const [knownPeople, setKnownPeople] = useState<AgentConnectionPermissionName[]>([]);
  const people = useMemo(() => {
    const byId = new Map<number, AgentConnectionPermissionName>();
    for (const name of [...knownPeople, ...names]) {
      if (name.kind === "ACCOUNT" && name.referenceId != null) byId.set(name.referenceId, name);
    }
    return [...byId.values()].sort((first, second) => (first.label ?? "").localeCompare(second.label ?? ""));
  }, [knownPeople, names]);

  const handleExport = async () => {
    try {
      const text = await exportChanges(filters).unwrap();
      downloadCsvFile(agentConnectionHistoryExportFileName(since, until), text);
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The history could not be exported", { context: "agent-connection-permissions" })));
    }
  };

  // "today, 14:02", "9 Dec, 16:20": the day as the reader says it
  const timeOf = (change: AgentConnectionPermissionChange) => <AgentConnectionDayTime value={change.changeHistory?.createdTime ?? change.created ?? null} fallback="" now={today} />;
  const whoOf = (change: AgentConnectionPermissionChange): string => {
    // a stopped step: the agent; who asked is in its sentence ("Jana asked.")
    if (change.kind === "REFUSED") return agentName;
    if (change.kind === "ON_REQUEST") {
      const acting = nameOf(names, "ACCOUNT", change.actingAccountId);
      return acting !== "" ? t("%agentName% for %name%", { context: "agent-connection-permissions", replacements: { agentName, name: acting } }) : agentName;
    }
    const changedBy = nameOf(names, "ACCOUNT", change.changedByAccountId);
    if (changedBy !== "") return changedBy;
    const trigger = AGENT_CONNECTION_CHANGE_TRIGGER_LABEL[change.trigger ?? ""];
    return trigger !== undefined ? t(trigger, { context: "agent-connection-change-trigger", replacements: { agentName } }) : t("System", { context: "agent-connection-permissions" });
  };
  const connectionNameOf = (change: AgentConnectionPermissionChange): string =>
    change.agentConnectionId == null ? t("Every connection", { context: "agent-connection-permissions" }) : nameOf(names, "CONNECTION", change.agentConnectionId);
  // a team by its name, read on the client (never the server's English description of a space)
  // (the stored `placeLabel` is the server's English description of the conversation's place: never shown)
  const placeOf = (change: AgentConnectionPermissionChange): string =>
    (change.agentSpaceId != null ? teamNameOf(change.agentSpaceId) : null) ?? (change.agentSpaceId != null ? nameOf(names, "AGENT_SPACE", change.agentSpaceId) : change.agentConnectionId == null ? t("everywhere", { context: "agent-connection-permissions" }) : t("Connection", { context: "agent-connection-permissions" }));
  const kindLabelOf = (change: AgentConnectionPermissionChange): string => {
    const label = AGENT_CONNECTION_CHANGE_KIND_LABEL[(change.kind ?? "") as AgentConnectionPermissionChangeKind];
    return label !== undefined ? t(label, { context: "agent-connection-change-kind" }) : (change.kind ?? "");
  };
  const triggerOf = (change: AgentConnectionPermissionChange): string => {
    const label = AGENT_CONNECTION_CHANGE_TRIGGER_LABEL[change.trigger ?? ""];
    return label !== undefined ? t(label, { context: "agent-connection-change-trigger", replacements: { agentName } }) : (change.trigger ?? "");
  };

  const normalizedSearch = searchTerm.trim().toLowerCase();
  const shown = normalizedSearch === "" ? changes : changes.filter((change) => [connectionNameOf(change), whoOf(change), placeOf(change), change.note ?? ""].some((text) => text.toLowerCase().includes(normalizedSearch)));

  const handleRevert = async (change: AgentConnectionPermissionChange) => {
    const changeId = Number(change.id);
    if (!Number.isFinite(changeId) || !writesAllowed) return;
    const confirmed = await confirm({
      title: t("Revert this change?", { context: "agent-connection-permissions" }),
      description: t("The old value comes back at once. The history keeps both entries.", { context: "agent-connection-permissions" }),
      confirmLabel: t("Revert", { context: "agent-connection-permissions" }),
    });
    if (!confirmed) return;
    try {
      await revert({ permissionChangeId: changeId }).unwrap();
      notify.success(t("Reverted", { context: "agent-connection-permissions" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The change could not be reverted", { context: "agent-connection-permissions" })));
    }
  };

  const changeCell = (change: AgentConnectionPermissionChange) => {
    switch (change.kind) {
      case "REFUSED":
        return <span className="flex flex-wrap items-center gap-1.5">{refusalOf(change)}</span>;
      case "ON_REQUEST":
        return (
          <span className="inline-flex h-[18px] items-center rounded-full bg-muted px-2 text-[10.5px] font-bold">
            {t("1× %operation%", {
              context: "agent-connection-permissions",
              replacements: { operation: AGENT_CONNECTION_REQUEST_OPERATION_LABEL[change.operation ?? ""] !== undefined ? t(AGENT_CONNECTION_REQUEST_OPERATION_LABEL[change.operation ?? ""] as string, { context: "agent-connection-request-operation" }) : (change.operation ?? "") },
            })}
          </span>
        );
      case "ACCESS":
        return <AgentConnectionStatusBadge status={change.toValue} />;
      default:
        return <ChangeValues kindOrField={change.kind} fromValue={change.fromValue} toValue={change.toValue} capability={change.capability} />;
    }
  };
  const noteOf = (change: AgentConnectionPermissionChange): string[] =>
    [
      change.note ?? null,
      change.revertedAt != null ? t("reverted", { context: "agent-connection-permissions" }) : null,
    ].filter((text): text is string => text !== null && text !== "");

  const isNarrowScreen = useIsNarrowScreen();
  /** "Revert" of a change and "Why?" of a stopped step (table row and phone card). */
  const actionsOf = (change: AgentConnectionPermissionChange, isRevertible: boolean) => (
    <>
      {isRevertible && (
        <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => void handleRevert(change)} disabled={!writesAllowed || revertState.isLoading} data-testid="permission-change-revert">
          <Undo2 aria-hidden />
          {t("Revert", { context: "agent-connection-permissions" })}
        </Button>
      )}
      {change.kind === "REFUSED" && change.agentConnectionId != null && (
        <Button
          type="button"
          variant="link"
          size="sm"
          className="h-auto p-0"
          onClick={() =>
            navigation.navigate({
              view: "profile",
              connectionId: change.agentConnectionId as number,
              cell: { capability: change.capability ?? "MAIL", placeKey: change.agentSpaceId != null ? agentConnectionPlaceKeyOfAgentSpace(change.agentSpaceId) : "owner", neededLevel: change.neededValue ?? null },
            })
          }
        >
          {t("Why?", { context: "agent-connection-permissions" })}
        </Button>
      )}
    </>
  );
  /** The change itself: its kind, from → to, and the notes (table cell and phone card). */
  const changeOf = (change: AgentConnectionPermissionChange, notes: string[]) => (
    <span className="flex flex-wrap items-start gap-x-2.5 gap-y-1">
      <b className="w-28 shrink-0 text-foreground">{kindLabelOf(change)}</b>
      <span className="grid gap-0.5">
        {changeCell(change)}
        {change.hasEffect === false && <span className="text-xs font-semibold text-warning">{t("without effect where it was meant", { context: "agent-connection-permissions" })}</span>}
        {notes.length > 0 && <span className="text-xs text-muted-foreground">{notes.join(" · ")}</span>}
      </span>
    </span>
  );

  /** Why a step was stopped, in the words of a sentence: the limit a person can lift ("not shared"), else the step held against the step needed. */
  const refusalOf = (change: AgentConnectionPermissionChange) => {
    const asker = nameOf(names, "ACCOUNT", change.actingAccountId);
    const askerSentence = asker !== "" ? <span className="text-muted-foreground">{t("%name% asked.", { context: "agent-connection-permissions", replacements: { name: asker } })}</span> : null;
    const reason = AGENT_CONNECTION_REFUSAL_REASON[change.limitKind ?? ""];
    if (reason !== undefined) {
      return (
        <>
          <span className="text-foreground">{t(reason, { context: "agent-connection-refusal-reason" })}.</span>
          {askerSentence}
        </>
      );
    }
    return (
      <>
        <PermissionLevelChip level={change.toValue} capability={change.capability} size="sm" />
        <span className="text-xs text-muted-foreground">{t("needed: %level%", { context: "agent-connection-permissions", replacements: { level: levelLabel(change.neededValue, change.capability) } })}</span>
        {change.limitKind != null && change.limitKind !== "SAME" && <span className="text-xs text-muted-foreground">{t("Reason: %limit%", { context: "agent-connection-permissions", replacements: { limit: limitLabel(change.limitKind) } })}</span>}
        {askerSentence}
      </>
    );
  };

  /** One change as a sentence: "Mail im Admin-Team: nicht geteilt.", "Dateien: Lesen › Löschen mit Rückfrage". */
  const sentenceOf = (change: AgentConnectionPermissionChange) => {
    const subject = [
      connectionId === null ? connectionNameOf(change) : null,
      change.capability != null ? capabilityLabel(change.capability) : kindLabelOf(change),
      change.agentSpaceId != null ? t("in %place%", { context: "agent-connection-permissions", replacements: { place: placeOf(change) } }) : null,
    ]
      .filter((part): part is string => part !== null && part !== "")
      .join(" ");
    const notes = noteOf(change);
    return (
      <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
        {change.kind === "REFUSED" && (
          <span className="inline-flex items-center gap-1 rounded-full bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning">
            <Hand aria-hidden className="size-3" />
            {t("stopped", { context: "agent-connection-permissions" })}
          </span>
        )}
        <span className="text-foreground">{subject}:</span>
        {change.kind === "REFUSED" ? refusalOf(change) : changeCell(change)}
        {change.hasEffect === false && <span className="text-xs font-semibold text-warning">{t("without effect where it was meant", { context: "agent-connection-permissions" })}</span>}
        {notes.length > 0 && <span className="text-xs text-muted-foreground">{notes.join(" · ")}</span>}
      </span>
    );
  };

  const filterSelect = (label: string, value: string, onChange: (value: string) => void, options: { value: string; label: string }[]) => (
    <Select
      value={value}
      onValueChange={(next) => {
        onChange(next);
        setPages(1);
      }}
    >
      <SelectTrigger className="h-8 w-auto min-w-36" aria-label={label}>
        <SelectValue />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value={ALL}>{t("%filter%: all", { context: "agent-connection-permissions", replacements: { filter: label } })}</SelectItem>
        {options.map((option) => (
          <SelectItem key={option.value} value={option.value}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );

  return (
    <div className="grid gap-4" data-testid="agent-connection-permission-history">
      {!embedded && (
        <>
          <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(connectionId !== null ? { view: "profile", connectionId, cell: null } : null)} className="-ml-2 w-fit">
            <ArrowLeft aria-hidden />
            {connectionId !== null ? t("Profile", { context: "agent-connection-permissions" }) : t("Connections")}
          </Button>
          <PageHeader
            title={t("History of the permissions", { context: "agent-connection-permissions" })}
            description={t("Every change of purpose, levels, releases and ceilings: who, when, from, to. And where %agentName% was stopped and where it used your account on your request.", { context: "agent-connection-permissions", replacements: { agentName } })}
          />
        </>
      )}
      <div className="flex flex-wrap items-center gap-2">
        {!embedded && <SearchField value={searchTerm} onChange={setSearchTerm} placeholder={t("Connection, person, place", { context: "agent-connection-permissions" })} aria-label={t("Search the history", { context: "agent-connection-permissions" })} className="w-full sm:w-60" />}
        {connectionId === null &&
          filterSelect(
            t("Connection", { context: "agent-connection-permissions" }),
            ALL,
            (value) => navigation.navigate({ view: "history", connectionId: value === ALL ? null : Number(value) }),
            profileList.map((profile) => ({ value: String(profile.agentConnectionId), label: profile.label ?? "" })),
          )}
        {!embedded &&
          filterSelect(
          t("Kind", { context: "agent-connection-permissions" }),
          kind,
          setKind,
          AGENT_CONNECTION_PERMISSION_CHANGE_KINDS.map((value) => ({ value, label: t(AGENT_CONNECTION_CHANGE_KIND_LABEL[value], { context: "agent-connection-change-kind" }) })),
        )}
        {filterSelect(
          t("Capability", { context: "agent-connection-permissions" }),
          capability,
          setCapability,
          AGENT_CONNECTION_CAPABILITIES.map((value) => ({ value, label: capabilityLabel(value) })),
        )}
        {spaces.length > 0 &&
          filterSelect(
            t("Place", { context: "agent-connection-permissions" }),
            agentSpaceId,
            setAgentSpaceId,
            spaces.map((space) => ({ value: String(space.referenceId), label: space.label ?? "" })),
          )}
        {people.length > 0 &&
          filterSelect(
            t("Who", { context: "agent-connection-permissions" }),
            accountId,
            (value) => {
              setKnownPeople(people);
              setAccountId(value);
            },
            people.map((person) => ({ value: String(person.referenceId), label: person.label ?? "" })),
          )}
        <Select
          value={range}
          onValueChange={(next) => {
            setRange(next as HistoryRange);
            setPages(1);
          }}
        >
          <SelectTrigger className="h-8 w-auto min-w-36" aria-label={t("Time range", { context: "agent-connection-permissions" })} data-testid="permission-history-range">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {HISTORY_RANGES.map((value) => (
              <SelectItem key={value} value={value}>
                {value === ALL
                  ? t("Time range: all", { context: "agent-connection-permissions" })
                  : value === "CUSTOM"
                    ? t("Time range: from … to", { context: "agent-connection-permissions" })
                    : t("Last %count% days", { context: "agent-connection-permissions", replacements: { count: Number(value) } })}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {range === "CUSTOM" && (
          <span className="flex items-center gap-1.5">
            <Label htmlFor={sinceId} className="text-xs font-normal text-muted-foreground">
              {t("From", { context: "agent-connection-permissions" })}
            </Label>
            <Input id={sinceId} type="date" className="h-8 w-36" value={customSince} max={customUntil || undefined} onChange={(event) => {
                setCustomSince(event.target.value);
                setPages(1);
              }} />
            <Label htmlFor={untilId} className="text-xs font-normal text-muted-foreground">
              {t("To", { context: "agent-connection-permissions" })}
            </Label>
            <Input id={untilId} type="date" className="h-8 w-36" value={customUntil} min={customSince || undefined} onChange={(event) => {
                setCustomUntil(event.target.value);
                setPages(1);
              }} />
          </span>
        )}
        <span className="flex items-center gap-2">
          <Checkbox
            id={refusalsId}
            checked={isShowingRefusals}
            onCheckedChange={(checked) => {
              setShowingRefusals(checked === true);
              setPages(1);
            }}
          />
          <Label htmlFor={refusalsId} className="text-sm font-normal">
            {t("Show stopped steps", { context: "agent-connection-permissions" })}
          </Label>
        </span>
        <span className="grow" />
        {!embedded && <span className="text-xs text-muted-foreground">{t("%count% entries", { context: "agent-connection-permissions", replacements: { count: shown.length } })}</span>}
        <Button type="button" variant="outline" size="sm" onClick={() => void handleExport()} disabled={exportState.isLoading} data-testid="permission-history-export">
          <Download aria-hidden />
          {t("Export", { context: "agent-connection-permissions" })}
        </Button>
      </div>
      {query.isError && <StatusCallout tone="destructive" title={toFormSubmitError(query.error, t("The history could not be loaded", { context: "agent-connection-permissions" })).message} />}
      {query.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
      {query.isSuccess && shown.length === 0 && <p className="text-sm text-muted-foreground">{t("No entry yet.", { context: "agent-connection-permissions" })}</p>}
      {shown.length > 0 && embedded && !isNarrowScreen && (
        // when, who, and what changed as one sentence; the actions at the end of the row
        <div className="overflow-x-auto rounded-2xl border bg-card" data-testid="permission-history-sentences">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b text-left text-xs font-semibold text-muted-foreground">
                <th className="w-40 px-4 py-2.5">{t("When", { context: "agent-connection-permissions" })}</th>
                <th className="w-44 px-4 py-2.5">{t("Who", { context: "agent-connection-permissions" })}</th>
                <th className="px-4 py-2.5">{t("What changed", { context: "agent-connection-permissions" })}</th>
                <th className="px-4 py-2.5">
                  <span className="sr-only">{t("Actions")}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {shown.map((change) => {
                const isRevertible = isAgentConnectionPermissionChangeRevertible(change) && mayChangeConnection(change.agentConnectionId);
                return (
                  <tr key={String(change.id)} className="border-b align-middle last:border-b-0" data-change-kind={change.kind} data-change-id={String(change.id)}>
                    <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">{timeOf(change)}</td>
                    <td className="px-4 py-3 font-semibold">{whoOf(change)}</td>
                    <td className="px-4 py-3">{sentenceOf(change)}</td>
                    <td className="px-4 py-3 text-right whitespace-nowrap">
                      <span className="inline-flex items-center gap-3">{actionsOf(change, isRevertible)}</span>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      {shown.length > 0 && !embedded && !isNarrowScreen && (
        <div className="overflow-x-auto rounded-2xl border bg-card">
          <table className="w-full min-w-[56rem] text-sm">
            <thead>
              <tr className="border-b text-left text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                <th className="px-3 py-2">{t("Time", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Who", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Connection · capability", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Place", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Change: from → to", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Trigger", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">
                  <span className="sr-only">{t("Actions")}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {shown.map((change) => {
                const notes = noteOf(change);
                const isRevertible = isAgentConnectionPermissionChangeRevertible(change) && mayChangeConnection(change.agentConnectionId);
                return (
                  <tr key={String(change.id)} className={cn("border-b last:border-b-0 align-top", change.kind === "REFUSED" && "bg-muted/40 text-muted-foreground")} data-change-kind={change.kind} data-change-id={String(change.id)}>
                    <td className="px-3 py-2.5 whitespace-nowrap text-muted-foreground">{timeOf(change)}</td>
                    <td className="px-3 py-2.5">{whoOf(change)}</td>
                    <td className="px-3 py-2.5">
                      <b className="text-foreground">{connectionNameOf(change)}</b>
                      <span className="block text-xs text-muted-foreground">{change.capability != null ? capabilityLabel(change.capability) : t("whole connection", { context: "agent-connection-permissions" })}</span>
                    </td>
                    <td className="px-3 py-2.5">{placeOf(change)}</td>
                    <td className="px-3 py-2.5">{changeOf(change, notes)}</td>
                    <td className="px-3 py-2.5 text-muted-foreground">{triggerOf(change)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{actionsOf(change, isRevertible)}                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      {shown.length > 0 && isNarrowScreen && (
        <ul className="grid gap-2" data-testid="permission-history-cards">
          {shown.map((change) => {
            const notes = noteOf(change);
            const isRevertible = isAgentConnectionPermissionChangeRevertible(change) && mayChangeConnection(change.agentConnectionId);
            // the place only where it says more than "the connection" (a space, or everywhere)
            const place = change.agentSpaceId == null && change.agentConnectionId != null ? "" : placeOf(change);
            return (
              <li key={String(change.id)} className={cn("grid gap-1.5 rounded-2xl border bg-card px-3.5 py-3 text-sm", change.kind === "REFUSED" && "bg-muted/40 text-muted-foreground")} data-change-kind={change.kind}>
                <span className="flex flex-wrap items-baseline justify-between gap-x-2 text-xs text-muted-foreground">
                  <span>{timeOf(change)}</span>
                  <span>{whoOf(change)}</span>
                </span>
                <span>
                  <b className="text-foreground">{connectionNameOf(change)}</b>
                  <span className="text-xs text-muted-foreground">
                    {" · "}
                    {change.capability != null ? capabilityLabel(change.capability) : t("whole connection", { context: "agent-connection-permissions" })}
                    {place !== "" ? <> · {place}</> : null}
                  </span>
                </span>
                {changeOf(change, notes)}
                <span className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                  <span>{triggerOf(change)}</span>
                  <span className="flex items-center gap-3">{actionsOf(change, isRevertible)}</span>
                </span>
              </li>
            );
          })}
        </ul>
      )}
      {changes.length >= pages * AGENT_CONNECTION_HISTORY_PAGE_SIZE && (
        <div>
          <Button type="button" variant="outline" size="sm" onClick={() => setPages((current) => current + 1)} disabled={query.isFetching}>
            {t("Show more", { context: "agent-connection-permissions" })}
          </Button>
        </div>
      )}
    </div>
  );
};
