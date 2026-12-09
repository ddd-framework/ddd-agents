import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, ArrowRight, Check, Columns3, History, Lock, Pencil, Plus, RefreshCw, Route, ShieldAlert, User, Users } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionCapability, AgentConnectionPermissionCell, AgentConnectionPermissionPlace, AgentConnectionPermissionProfile, AgentConnectionPermissionRow } from "../agent-connections-types";
import { CapabilityIcon, ProviderMark } from "../connection-logos";
import { AgentConnectionStatusBadge } from "../connection-parts";
import {
  AGENT_CONNECTION_APPROVER_TEXT,
  AGENT_CONNECTION_LIMIT_TEXT,
  AGENT_CONNECTION_OWNER_PLACE_KEY,
  AGENT_CONNECTION_REQUEST_OPERATION_LABEL,
  type AgentConnectionPermissionsCell,
  agentConnectionCapabilityRowsOf,
  agentConnectionCellOf,
  agentConnectionFolderRowsOf,
  agentConnectionMainMarksOf,
  agentConnectionPlacesOf,
  agentConnectionRowOf,
  isAgentConnectionApproverRule,
  isAgentConnectionPurposeUnconfirmed,
} from "./agent-connection-permissions-format";
import { AgentConnectionApproverDialog } from "./AgentConnectionApproverDialog";
import { AgentConnectionOwnerRequestSwitch } from "./AgentConnectionOwnerRequest";
import { type AgentConnectionPermissionCellEdit, AgentConnectionPermissionCellEditor } from "./AgentConnectionPermissionCellEditor";
import { AgentConnectionPermissionExplainer } from "./AgentConnectionPermissionExplainer";
import { AgentConnectionPurposeDialog } from "./AgentConnectionPurposeDialog";
import { CellLimitMark, PermissionLevelChip, PermissionLevelMeter, PlaceModeTag, PurposeChip, profileStateOf, usePermissionWords, useProfileSentence } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { failedStatusOf, usePermissionsApi } from "./use-permissions-api";

export interface AgentConnectionPermissionProfileViewProps {
  connectionId: number;
  /** The cell whose explainer is open (the deep link of a refusal), `null` = none. */
  cell: AgentConnectionPermissionsCell | null;
}

/** The three limits as a strip: the lowest of them holds; from `md` joined by "and" and an arrow as on the board. */
export const AgentConnectionPermissionRuleStrip = () => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const kinds = ["CONNECTION_LEVEL", "RELEASE", "APPLICATION_CEILING"] as const;
  // the sign sits centred in the column gap before its box
  const signClass = "absolute top-1/2 right-full hidden w-8 -translate-y-1/2 justify-center text-xs font-bold text-muted-foreground md:flex";
  return (
    <ol className="grid gap-2 md:grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,0.9fr)] md:gap-x-8" aria-label={t("The three limits", { context: "agent-connection-limit" })} data-testid="permission-rule-strip">
      {kinds.map((kind, index) => {
        const text = AGENT_CONNECTION_LIMIT_TEXT[kind];
        return (
          <li key={kind} className="relative flex items-start gap-2.5 rounded-2xl border bg-card px-3.5 py-2.5">
            {index > 0 && (
              <span aria-hidden className={signClass}>
                {t("and", { context: "agent-connection-limit" })}
              </span>
            )}
            <span className="flex size-[22px] shrink-0 items-center justify-center rounded-full bg-foreground text-xs font-extrabold text-background">{index + 1}</span>
            <span className="grid">
              <b className="text-sm">{text !== undefined ? t(text.title, { context: "agent-connection-limit" }) : kind}</b>
              <span className="text-xs text-muted-foreground">{text !== undefined ? t(text.text, { context: "agent-connection-limit", replacements: { agentName } }) : ""}</span>
            </span>
          </li>
        );
      })}
      <li className="relative grid content-start rounded-2xl bg-brand-light px-3.5 py-2.5 text-brand-ink">
        <span aria-hidden className={signClass}>
          <ArrowRight className="size-4" />
        </span>
        <b className="text-sm">{t("The lowest holds", { context: "agent-connection-limit" })}</b>
        <span className="text-xs">{t("That is what each cell shows.", { context: "agent-connection-limit" })}</span>
      </li>
    </ol>
  );
};

/** What the marks of the matrix mean. */
const PermissionLegend = ({ withOwnerRequest }: { withOwnerRequest: boolean }) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 px-1 text-xs text-muted-foreground" data-testid="permission-legend">
      <span className="inline-flex items-center gap-1.5">
        <PermissionLevelChip level="READ" size="sm" />
        <PermissionLevelChip level="DRAFT" size="sm" />
        {t("%agentName% reads and drafts", { context: "agent-connection-permission-legend", replacements: { agentName } })}
      </span>
      <span className="inline-flex items-center gap-1.5">
        <PermissionLevelChip level="SEND_WITH_APPROVAL" size="sm" label={t("… with approval", { context: "agent-connection-permission-legend" })} />
        {t("every step needs a yes", { context: "agent-connection-permission-legend" })}
      </span>
      <span className="inline-flex items-center gap-1.5">
        <PermissionLevelChip level="SEND_BY_RULE" size="sm" />
        {t("without a click, by rule", { context: "agent-connection-permission-legend" })}
      </span>
      <span className="inline-flex items-center gap-1.5">
        <PermissionLevelMeter effectiveLevel="DRAFT" connectionLevel="SEND_WITH_APPROVAL" />
        {t("filled holds here · hatched the connection allows, but it does not arrive here", { context: "agent-connection-permission-legend" })}
      </span>
      {withOwnerRequest && (
        <span className="inline-flex items-center gap-1.5">
          <span className="inline-flex shrink-0 items-center gap-1 text-[11px] font-bold whitespace-nowrap text-brand-ink">
            <User aria-hidden className="size-3" />
            {t("on your request: …", { context: "agent-connection-permission-legend" })}
          </span>
          {t("not released, but goes one at a time when you ask yourself", { context: "agent-connection-permission-legend" })}
        </span>
      )}
    </div>
  );
};

/** "on your request: send, draft": what the owner's per-request path covers in a cell; nothing without it. */
const OwnerRequestMark = ({ cell, className }: { cell: AgentConnectionPermissionCell | null; className?: string }) => {
  const { t } = useTranslate();
  const requestOperations = wireElementsOf(cell?.ownerRequestOperations);
  if (requestOperations.length === 0) return null;
  return (
    <span className={cn("inline-flex items-center gap-1 text-[11px] font-bold text-brand-ink", className)} data-testid="cell-owner-request">
      <User aria-hidden className="size-3 shrink-0" />
      {t("on your request: %operations%", {
        context: "agent-connection-owner-request",
        replacements: { operations: requestOperations.map((operation) => (AGENT_CONNECTION_REQUEST_OPERATION_LABEL[operation] !== undefined ? t(AGENT_CONNECTION_REQUEST_OPERATION_LABEL[operation], { context: "agent-connection-request-operation" }) : operation.toLowerCase())).join(", ") },
      })}
    </span>
  );
};

interface CellProps {
  row: AgentConnectionPermissionRow;
  cell: AgentConnectionPermissionCell | null;
  isHighlighted: boolean;
  onOpen: () => void;
}

/** One cell: the level that holds, six steps, why, the main mark, the owner's per-request path; a click opens it. */
const PermissionCell = ({ row, cell, isHighlighted, onOpen }: CellProps) => {
  const { t } = useTranslate();
  const { levelLabel, limitLabel } = usePermissionWords();
  if (cell === null || cell.effectiveLevel == null) {
    return (
      <div className="flex min-h-16 flex-col justify-center gap-1 px-3 py-2" data-place-key={cell?.placeKey ?? ""}>
        <span className="text-muted-foreground">—</span>
        <span className="text-[11.5px] text-muted-foreground">{limitLabel(cell?.limitKind ?? "NOT_APPLICABLE")}</span>
      </div>
    );
  }
  return (
    <button
      type="button"
      onClick={onOpen}
      className={cn(
        "group relative flex h-full min-h-16 w-full flex-col justify-center gap-1.5 px-3 py-2 text-left transition-colors hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-emphasis",
        isHighlighted && "z-10 rounded-xl bg-card ring-2 ring-brand-emphasis",
        cell.limitKind === "RESTING" && "opacity-50",
      )}
      aria-label={`${levelLabel(cell.effectiveLevel, row.capability)} · ${limitLabel(cell.limitKind)}`}
      data-place-key={cell.placeKey}
      data-capability={row.capability}
      data-highlighted={isHighlighted ? "" : undefined}
    >
      <span className="flex flex-wrap items-center gap-1.5">
        <PermissionLevelChip level={cell.effectiveLevel} capability={row.capability} />
        {cell.isMain === true && (
          <span className="inline-flex items-center gap-0.5 rounded-full bg-success-soft px-1.5 text-[10.5px] font-bold text-success">
            <Check aria-hidden className="size-3" />
            {t("main", { context: "agent-connection-permissions" })}
          </span>
        )}
      </span>
      <span className="flex flex-wrap items-center gap-1.5">
        <PermissionLevelMeter effectiveLevel={cell.effectiveLevel} connectionLevel={row.ownLevel} />
        <CellLimitMark limitKind={cell.isFollowing === true && cell.limitKind === "SAME" ? "SAME" : cell.limitKind} text={cell.isFollowing === true && cell.limitKind === "SAME" && cell.placeKey !== AGENT_CONNECTION_OWNER_PLACE_KEY ? t("follows the connection", { context: "agent-connection-place-mode" }) : undefined} />
      </span>
      <OwnerRequestMark cell={cell} />
      {cell.mayChange === true && <Pencil aria-hidden className="absolute top-2 right-2 size-3.5 text-brand-ink opacity-0 transition-opacity group-hover:opacity-100" />}
    </button>
  );
};

/** The connection's own level of a row (the column "level of the connection"), with what lowers it. */
const OwnLevelCell = ({ row, onOpen }: { row: AgentConnectionPermissionRow; onOpen?: () => void }) => {
  const content = (
    <>
      <PermissionLevelChip level={row.ownLevel} capability={row.capability} />
      <span className="flex flex-wrap items-center gap-1.5">
        <PermissionLevelMeter effectiveLevel={row.ownLevel} connectionLevel={row.connectionLevel} />
        {row.ownLimitKind !== undefined && row.ownLimitKind !== "SAME" && <CellLimitMark limitKind={row.ownLimitKind} />}
      </span>
    </>
  );
  return onOpen !== undefined ? (
    <button type="button" onClick={onOpen} className="flex h-full min-h-16 w-full flex-col items-start justify-center gap-1.5 bg-muted/30 px-3 py-2 text-left hover:bg-muted/50" data-place-key="connection">
      {content}
    </button>
  ) : (
    <div className="flex h-full min-h-16 flex-col items-start justify-center gap-1.5 bg-muted/30 px-3 py-2" data-place-key="connection">
      {content}
    </div>
  );
};

const PlaceHead = ({ place }: { place: AgentConnectionPermissionPlace }) => (
  <div className="flex flex-col gap-0.5 px-3 pt-3 pb-2.5">
    <span className="flex items-center gap-1.5 text-sm font-bold">
      {place.kind === "OWNER_ONLY" ? <User aria-hidden className="size-4 text-brand-emphasis" /> : <Users aria-hidden className="size-4 text-brand-emphasis" />}
      {place.label}
    </span>
    {place.description != null && place.description !== "" && <span className="text-[11.5px] leading-4 text-muted-foreground">{place.description}</span>}
    <span className="mt-1">
      <PlaceModeTag mode={place.mode} />
    </span>
  </div>
);

interface MatrixProps {
  profile: AgentConnectionPermissionProfile;
  highlight: { capability: string; placeKey: string } | null;
  onOpenCell: (capability: string, placeKey: string, cell: AgentConnectionPermissionCell | null) => void;
}

/** The profile as a matrix (from `md`): capabilities × the connection's level and every place; folders as sub-rows of files. */
const PermissionMatrix = ({ profile, highlight, onOpenCell }: MatrixProps) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel } = usePermissionWords();
  const places = agentConnectionPlacesOf(profile);
  const rows = agentConnectionCapabilityRowsOf(profile);
  const columns = `minmax(11rem,13rem) minmax(10.5rem,12rem) repeat(${Math.max(1, places.length)}, minmax(10rem,1fr))`;
  const ownerPlaceMayChange = profile.mayChange === true;
  return (
    <div className="overflow-x-auto rounded-2xl border bg-card" data-testid="permission-matrix">
      <div role="table" aria-label={t("Permission profile", { context: "agent-connection-permissions" })} className="grid" style={{ gridTemplateColumns: columns, minWidth: `${11 + 10.5 + 10 * Math.max(1, places.length)}rem` }}>
        <div role="row" className="contents">
          <div role="columnheader" className="border-b px-3 pt-3 pb-2.5 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
            {t("Capability", { context: "agent-connection-permissions" })}
          </div>
          <div role="columnheader" className="flex flex-col gap-0.5 border-b bg-muted/30 px-3 pt-3 pb-2.5">
            <span className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">{t("Level of the connection", { context: "agent-connection-limit" })}</span>
            <span className="text-[11.5px] leading-4 text-muted-foreground">{t("the most %agentName% may do with this account", { context: "agent-connection-permissions", replacements: { agentName } })}</span>
          </div>
          {places.map((place) => (
            <div role="columnheader" key={place.placeKey} className="border-b">
              <PlaceHead place={place} />
            </div>
          ))}
        </div>
        {rows.map((row) => {
          const capability = row.capability ?? "";
          const folderRows = agentConnectionFolderRowsOf(profile, capability);
          return [
            <div role="row" key={capability} className="contents" data-capability={capability}>
              <div role="rowheader" className="flex items-center gap-2 border-b px-3 text-sm font-semibold">
                <CapabilityIcon provider={profile.provider} capability={capability as AgentConnectionCapability} />
                {capabilityLabel(capability)}
              </div>
              <div role="cell" className="border-b">
                <OwnLevelCell row={row} onOpen={ownerPlaceMayChange ? () => onOpenCell(capability, AGENT_CONNECTION_OWNER_PLACE_KEY, agentConnectionCellOf(row, AGENT_CONNECTION_OWNER_PLACE_KEY)) : undefined} />
              </div>
              {places.map((place) => {
                const cell = agentConnectionCellOf(row, place.placeKey ?? "");
                return (
                  <div role="cell" key={place.placeKey} className="border-b">
                    <PermissionCell row={row} cell={cell} isHighlighted={highlight?.capability === capability && highlight.placeKey === place.placeKey} onOpen={() => onOpenCell(capability, place.placeKey ?? "", cell)} />
                  </div>
                );
              })}
            </div>,
            ...folderRows.map((folderRow) => (
              <div role="row" key={`${capability}-${folderRow.driveRootId}`} className="contents" data-drive-root-id={folderRow.driveRootId ?? ""}>
                <div role="rowheader" className="flex items-center gap-2 border-b py-2 pr-3 pl-9 text-[13px] font-medium">
                  <span className="grid">
                    {folderRow.driveRootLabel}
                    <span className="text-[11.5px] font-normal text-muted-foreground">{t("own release per space", { context: "agent-connection-permissions" })}</span>
                  </span>
                </div>
                <div role="cell" className="border-b">
                  <OwnLevelCell row={folderRow} />
                </div>
                {places.map((place) => {
                  const cell = agentConnectionCellOf(folderRow, place.placeKey ?? "");
                  return (
                    <div role="cell" key={place.placeKey} className="border-b">
                      <PermissionCell row={folderRow} cell={cell} isHighlighted={false} onOpen={() => onOpenCell(capability, place.placeKey ?? "", cell)} />
                    </div>
                  );
                })}
              </div>
            )),
          ];
        })}
      </div>
    </div>
  );
};

/** The profile on a phone: one place at a time, per capability what holds there and why. */
const PermissionPlacesOnPhone = ({ profile, onOpenCell }: Omit<MatrixProps, "highlight">) => {
  const { t } = useTranslate();
  const { capabilityLabel, levelLabel } = usePermissionWords();
  const places = agentConnectionPlacesOf(profile);
  const [placeKey, setPlaceKey] = useState<string>(places.find((place) => place.kind === "AGENT_SPACE")?.placeKey ?? places[0]?.placeKey ?? AGENT_CONNECTION_OWNER_PLACE_KEY);
  const place = places.find((candidate) => candidate.placeKey === placeKey) ?? places[0] ?? null;
  if (place === null) return null;
  return (
    <div className="grid gap-2.5" data-testid="permission-places-phone">
      <SegmentedControl
        aria-label={t("Place", { context: "agent-connection-permissions" })}
        translate={false}
        value={place.placeKey ?? ""}
        onValueChange={setPlaceKey}
        options={places.map((candidate) => ({ value: candidate.placeKey ?? "", label: candidate.label ?? "" }))}
        fullWidth
        height={40}
      />
      <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <PlaceModeTag mode={place.mode} />
        {place.description}
      </div>
      <Card className="gap-0 py-0">
        <CardContent className="divide-y px-3.5 py-1">
          {agentConnectionCapabilityRowsOf(profile).map((row) => {
            const cell = agentConnectionCellOf(row, place.placeKey ?? "");
            return (
              <button
                key={row.capability}
                type="button"
                className="flex w-full flex-col gap-1.5 py-2 text-left"
                onClick={() => onOpenCell(row.capability ?? "", place.placeKey ?? "", cell)}
                disabled={cell === null || cell.effectiveLevel == null}
                data-capability={row.capability}
              >
                <span className="flex items-center gap-2">
                  <CapabilityIcon provider={profile.provider} capability={(row.capability ?? "MAIL") as AgentConnectionCapability} />
                  <span className="text-sm font-semibold">{capabilityLabel(row.capability)}</span>
                  <span className="ml-auto">{cell?.effectiveLevel != null ? <PermissionLevelChip level={cell.effectiveLevel} capability={row.capability} /> : <span className="text-muted-foreground">—</span>}</span>
                </span>
                <span className="flex flex-wrap items-center justify-end gap-1.5">
                  <span className="text-xs text-muted-foreground">{t("Connection: %level%", { context: "agent-connection-permissions", replacements: { level: levelLabel(row.ownLevel, row.capability) } })}</span>
                  <PermissionLevelMeter effectiveLevel={cell?.effectiveLevel} connectionLevel={row.ownLevel} />
                  <CellLimitMark limitKind={cell?.limitKind ?? "NOT_APPLICABLE"} />
                </span>
                <OwnerRequestMark cell={cell} className="self-end" />
              </button>
            );
          })}
        </CardContent>
      </Card>
    </div>
  );
};

const ProfileCard = ({ title, children, action }: { title: string; children: ReactNode; action?: ReactNode }) => (
  <Card className="gap-0 py-0">
    <CardContent className="flex h-full flex-col gap-2 p-4">
      <h3 className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">{title}</h3>
      {children}
      {action !== undefined && <div className="mt-auto pt-1">{action}</div>}
    </CardContent>
  </Card>
);

/**
 * The permission profile of one connection (in the profile): what it is for and its preset with
 * the deviations ("Change", "Reset to the preset"), where the agent may use it, who approves, what the agent takes it
 * for first, the switch "On your explicit request" of a personal account, the three limits, and the matrix of
 * capabilities × places (a phone shows one place at a time). A cell opens its editor (or, read-only, its explainer);
 * the deep link of a refusal opens the explainer of its cell. States: access revoked, paused, not sorted yet, consent
 * missing, capped, no space to release to, load failed, no access.
 */
export const AgentConnectionPermissionProfileView = ({ connectionId, cell }: AgentConnectionPermissionProfileViewProps) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, approverLabel, purposeLabel } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const sentenceOf = useProfileSentence();
  const query = permissionsApi.useProfileQuery({ connectionId });
  const profile = query.data?.profile ?? null;
  const [cellEdit, setCellEdit] = useState<AgentConnectionPermissionCellEdit | null>(null);
  const [purposeMode, setPurposeMode] = useState<"choose" | "reset" | null>(null);
  const [isApproverOpen, setApproverOpen] = useState(false);
  const mainMarks = useMemo(() => agentConnectionMainMarksOf(profile), [profile]);
  // "View in the admin" of a direct message card asks for the cell's editor: it opens once the profile is there, for a
  // person who may change that cell (anyone else keeps the cell's explainer of the same link)
  const opensLinkedEditor =
    profile !== null &&
    cell !== null &&
    cell.opensEditor === true &&
    profile.mayChange === true &&
    writesAllowed &&
    (cell.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY || agentConnectionCellOf(agentConnectionRowOf(profile, cell.capability), cell.placeKey)?.mayChange === true);
  useEffect(() => {
    if (!opensLinkedEditor || cell === null) return;
    setCellEdit({ capability: cell.capability, placeKey: cell.placeKey, suggestedLevel: null });
    navigation.navigate({ view: "profile", connectionId, cell: null });
    // once per link: the navigation drops the link's cell
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [opensLinkedEditor, cell?.capability, cell?.placeKey]);

  const backToList = (
    <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(null)} className="-ml-2 w-fit">
      <ArrowLeft aria-hidden />
      {t("Connections")}
    </Button>
  );

  if (query.isLoading) {
    return (
      <div className="grid gap-4">
        {backToList}
        <p className="text-sm text-muted-foreground">{t("Loading the profile…", { context: "agent-connection-permissions" })}</p>
      </div>
    );
  }
  if (profile === null) {
    const status = failedStatusOf(query.error);
    return (
      <div className="grid gap-4">
        {backToList}
        {status === 403 ? (
          <StatusCallout tone="warning" icon={Lock} title={t("This page is not unlocked for you", { context: "agent-connection-permissions" })} description={t("Your own connections are in the list.", { context: "agent-connection-permissions" })} />
        ) : status === 404 ? (
          <StatusCallout tone="warning" title={t("This connection is not in your list.")} />
        ) : (
          <StatusCallout
            tone="destructive"
            title={t("The permissions could not be loaded", { context: "agent-connection-permissions" })}
            description={`${t("Nothing was changed.", { context: "agent-connection-permissions" })} ${toFormSubmitError(query.error, "").message}`.trim()}
            actions={<StatusCalloutAction onClick={() => void query.refetch()}>{t("Load again", { context: "agent-connection-permissions" })}</StatusCalloutAction>}
          />
        )}
      </div>
    );
  }

  const state = profileStateOf(profile);
  const places = agentConnectionPlacesOf(profile);
  const hasSpaces = places.some((place) => place.kind === "AGENT_SPACE");
  const deviations = wireElementsOf(profile.deviations);
  const canChange = profile.mayChange === true && writesAllowed;
  const approverRule = isAgentConnectionApproverRule(profile.approverRule) ? profile.approverRule : "OWNER";
  const openCell = (capability: string, placeKey: string, targetCell: AgentConnectionPermissionCell | null) => {
    const isOwnerPlace = placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY;
    if (canChange && (isOwnerPlace || targetCell?.mayChange === true)) setCellEdit({ capability, placeKey, suggestedLevel: null });
    else navigation.navigate({ view: "profile", connectionId, cell: { capability, placeKey, neededLevel: null } });
  };

  return (
    <div className="grid gap-4" data-testid="agent-connection-permission-profile">
      {backToList}
      <Card className="gap-0 py-0">
        <CardContent className="grid gap-3 p-4 sm:p-5">
          <div className="flex flex-wrap items-center gap-3">
            <ProviderMark provider={profile.provider} />
            <div className="min-w-[12rem] flex-1">
              <h2 className="text-xl font-bold break-words sm:truncate">{profile.label}</h2>
              <p className="truncate text-sm text-muted-foreground">{profile.externalAddress}</p>
            </div>
            <AgentConnectionStatusBadge status={profile.status} />
            <Button type="button" variant="outline" size="sm" onClick={() => navigation.navigate({ view: "compare", connectionIds: [connectionId] })}>
              <Columns3 aria-hidden />
              {t("Compare", { context: "agent-connection-permissions" })}
            </Button>
            <Button type="button" variant="outline" size="sm" onClick={() => navigation.navigate({ view: "history", connectionId })}>
              <History aria-hidden />
              {t("History", { context: "agent-connection-permissions" })}
            </Button>
          </div>
          <p className="max-w-4xl text-sm" data-testid="permission-profile-sentence">
            {sentenceOf(profile)}
          </p>
          <div className="flex flex-wrap items-center gap-2 border-t pt-3 text-xs text-muted-foreground">
            <span>{t("What for:", { context: "agent-connection-permissions" })}</span>
            <PurposeChip purpose={profile.purpose} isConfirmed={profile.isPurposeConfirmed !== false} />
            {profile.isPurposeConfirmed === true && <span>{t("sorted so by you", { context: "agent-connection-permissions" })}</span>}
            {canChange && (
              <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => setPurposeMode("choose")}>
                {profile.purpose == null ? t("What is this account for?", { context: "agent-connection-purpose" }) : t("Change", { context: "agent-connection-permissions" })}
              </Button>
            )}
            <span className="grow" />
            {profile.presetPurpose != null && (
              <span>
                {deviations.length === 0
                  ? t("Preset “%purpose%” · no deviation", { context: "agent-connection-permissions", replacements: { purpose: purposeLabel(profile.presetPurpose) } })
                  : deviations.length === 1
                    ? t("Preset “%purpose%” · 1 deviation: %deviation%", { context: "agent-connection-permissions", replacements: { purpose: purposeLabel(profile.presetPurpose), deviation: deviations.map((deviation) => capabilityLabel(deviation.capability ?? deviation.field)).join(", ") } })
                    : t("Preset “%purpose%” · %count% deviations: %deviation%", {
                        context: "agent-connection-permissions",
                        replacements: { purpose: purposeLabel(profile.presetPurpose), count: deviations.length, deviation: deviations.map((deviation) => capabilityLabel(deviation.capability ?? deviation.field)).join(", ") },
                      })}
              </span>
            )}
            {canChange && profile.purpose != null && deviations.length > 0 && (
              <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => setPurposeMode("reset")}>
                {t("Reset to the preset", { context: "agent-connection-purpose" })}
              </Button>
            )}
          </div>
        </CardContent>
      </Card>

      {state.needsReconnect && (
        <StatusCallout
          tone="warning"
          title={t("Access revoked.", { context: "agent-connection-permissions" })}
          description={t("The profile rests. Levels and releases stay stored and apply again after reconnecting.", { context: "agent-connection-permissions" })}
          actions={
            navigation.reconnect !== undefined && canChange ? (
              <StatusCalloutAction onClick={() => navigation.reconnect?.(connectionId)}>
                <RefreshCw aria-hidden />
                {t("Reconnect")}
              </StatusCalloutAction>
            ) : undefined
          }
        />
      )}
      {state.isPaused && <StatusCallout tone="info" title={t("Paused. The profile rests until you resume the connection.", { context: "agent-connection-permissions" })} />}
      {profile.purpose != null && isAgentConnectionPurposeUnconfirmed(profile) && (
        <StatusCallout
          tone="warning"
          title={t("Not sorted yet.", { context: "agent-connection-permissions" })}
          description={t("Connected before this page, so it stands on “%purpose%”. Is it an account for %agentName% or for a team?", { context: "agent-connection-permissions", replacements: { purpose: purposeLabel(profile.purpose), agentName } })}
          actions={canChange ? <StatusCalloutAction onClick={() => setPurposeMode("choose")}>{t("What is this account for?", { context: "agent-connection-purpose" })}</StatusCalloutAction> : undefined}
        />
      )}
      {state.consentMissing.length > 0 && (
        <StatusCallout
          tone="warning"
          icon={ShieldAlert}
          title={t("The provider’s consent is missing for: %capabilities%", { context: "agent-connection-permissions", replacements: { capabilities: state.consentMissing.map(capabilityLabel).join(", ") } })}
          description={t("Until then the level below applies.", { context: "agent-connection-permissions" })}
          actions={
            navigation.requestConsent !== undefined && canChange ? (
              <StatusCalloutAction
                onClick={() => {
                  const capability = state.consentMissing[0] ?? "";
                  const row = agentConnectionCapabilityRowsOf(profile).find((candidate) => candidate.capability === capability);
                  navigation.requestConsent?.(connectionId, capability, row?.connectionLevel ?? "READ");
                }}
              >
                {t("Give the consent", { context: "agent-connection-permissions" })}
              </StatusCalloutAction>
            ) : undefined
          }
        />
      )}
      {state.capped.length > 0 && (
        <StatusCallout
          tone="info"
          icon={Lock}
          title={t("Ceiling of the application for: %capabilities%", { context: "agent-connection-permissions", replacements: { capabilities: state.capped.map(capabilityLabel).join(", ") } })}
          description={t("The set level stays stored and applies again once the ceiling is raised.", { context: "agent-connection-permissions" })}
          actions={<StatusCalloutAction onClick={() => navigation.navigate({ view: "ceilings" })}>{t("View the ceilings", { context: "agent-connection-way-out" })}</StatusCalloutAction>}
        />
      )}

      <div className="grid gap-3 md:grid-cols-3">
        <ProfileCard
          title={t("Where %agentName% may use it", { context: "agent-connection-permissions", replacements: { agentName } })}
          action={
            canChange && navigation.addSpace !== undefined ? (
              <Button type="button" variant="link" size="sm" className="h-auto p-0 has-[>svg]:px-0" onClick={() => navigation.addSpace?.(connectionId)} data-testid="permission-profile-add-space">
                <Plus aria-hidden />
                {t("Add space", { context: "agent-connection-permissions" })}
              </Button>
            ) : undefined
          }
        >
          <ul className="grid gap-1.5">
            {places.map((place) => (
              <li key={place.placeKey} className="flex items-center gap-2 text-sm">
                {place.kind === "OWNER_ONLY" ? <User aria-hidden className="size-4 text-muted-foreground" /> : <Users aria-hidden className="size-4 text-muted-foreground" />}
                <b className="min-w-0 truncate">{place.label}</b>
                <span className="grow" />
                <PlaceModeTag mode={place.mode} />
              </li>
            ))}
          </ul>
          {!hasSpaces && (
            <p className="text-xs text-muted-foreground" data-testid="permission-no-space">
              {t("There is only “Only me” here: you are in no space you can release to. The columns for spaces appear once you are a member of one.", { context: "agent-connection-permissions" })}
            </p>
          )}
        </ProfileCard>
        <ProfileCard
          title={t("Who approves", { context: "agent-connection-permissions" })}
          action={
            canChange ? (
              <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => setApproverOpen(true)}>
                {t("Change", { context: "agent-connection-permissions" })}
              </Button>
            ) : undefined
          }
        >
          <b className="text-sm">{approverLabel(approverRule, profile)}</b>
          <p className="text-xs text-muted-foreground">{t(AGENT_CONNECTION_APPROVER_TEXT[approverRule].text, { context: "agent-connection-approver", replacements: { agentName } })}</p>
        </ProfileCard>
        <ProfileCard
          title={t("%agentName% takes it first for", { context: "agent-connection-permissions", replacements: { agentName } })}
          action={
            hasSpaces ? (
              <Button
                type="button"
                variant="link"
                size="sm"
                className="h-auto p-0 has-[>svg]:px-0"
                onClick={() => navigation.navigate({ view: "choice", agentSpaceId: places.find((place) => place.kind === "AGENT_SPACE")?.agentSpaceId ?? null })}
                data-testid="permission-profile-open-choice"
              >
                <Route aria-hidden />
                {t("View the main connections", { context: "agent-connection-choice" })}
              </Button>
            ) : undefined
          }
        >
          {mainMarks.length === 0 ? (
            <p className="text-sm">{t("Nothing.", { context: "agent-connection-permissions" })}</p>
          ) : (
            <ul className="grid gap-1">
              {mainMarks.map((mark) => (
                <li key={`${mark.capability}-${mark.place.placeKey}`} className="flex items-center gap-2 text-sm">
                  <Check aria-hidden className="size-4 text-success" />
                  {t("%capability% in %place%", { context: "agent-connection-permissions", replacements: { capability: capabilityLabel(mark.capability), place: mark.place.label ?? "" } })}
                </li>
              ))}
            </ul>
          )}
          <p className="text-xs text-muted-foreground">
            {mainMarks.length > 0
              ? t("Where several accounts could do it, %agentName% takes this one there.", { context: "agent-connection-permissions", replacements: { agentName } })
              : t("In spaces %agentName% takes it only where it is released and someone names it, or once when you ask yourself.", { context: "agent-connection-permissions", replacements: { agentName } })}
          </p>
        </ProfileCard>
      </div>

      <AgentConnectionOwnerRequestSwitch profile={profile} />
      <AgentConnectionPermissionRuleStrip />
      <div className="hidden md:block">
        <PermissionMatrix profile={profile} highlight={cell !== null ? { capability: cell.capability, placeKey: cell.placeKey } : cellEdit !== null ? { capability: cellEdit.capability, placeKey: cellEdit.placeKey } : null} onOpenCell={openCell} />
      </div>
      <div className="md:hidden">
        <PermissionPlacesOnPhone profile={profile} onOpenCell={openCell} />
      </div>
      <PermissionLegend withOwnerRequest={profile.isOwnerRequestAvailable === true} />

      <AgentConnectionPermissionCellEditor
        profile={profile}
        edit={cellEdit}
        onClose={() => setCellEdit(null)}
        onExplain={(capability, placeKey) => {
          setCellEdit(null);
          navigation.navigate({ view: "profile", connectionId, cell: { capability, placeKey, neededLevel: null } });
        }}
        onChangeApprover={() => setApproverOpen(true)}
      />
      <AgentConnectionPermissionExplainer
        profile={profile}
        cell={opensLinkedEditor ? null : cell}
        onClose={() => navigation.navigate({ view: "profile", connectionId, cell: null })}
        onEditCell={(capability, placeKey, level) => {
          navigation.navigate({ view: "profile", connectionId, cell: null });
          setCellEdit({ capability, placeKey, suggestedLevel: level });
        }}
      />
      <AgentConnectionPurposeDialog profile={purposeMode !== null ? profile : null} mode={purposeMode ?? "choose"} onClose={() => setPurposeMode(null)} />
      <AgentConnectionApproverDialog profile={isApproverOpen ? profile : null} onClose={() => setApproverOpen(false)} />
    </div>
  );
};

/** The page header of the permission views (the list keeps the screen's own header). */
export const PermissionsViewHeader = ({ title, description, actions }: { title: ReactNode; description?: ReactNode; actions?: ReactNode }) => <PageHeader title={title} description={description} actions={actions} />;
