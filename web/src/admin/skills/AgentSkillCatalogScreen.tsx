import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { NoteList } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { SearchField } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { type EntityTab, EntityTabs, PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { Card, CardContent } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight, ChevronsDownUp, ChevronsUpDown } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import { ScreenHead } from "../shared/ScreenHead";
import { TokenFigure } from "../blocks/TokenFigure";
import { type AdminPeriod, resolveAdminPeriod } from "../period/admin-period";
import { AdminPeriodControl } from "../period/AdminPeriodControl";
import type { AgentSkillCatalogApi } from "./agent-skill-catalog-api";
import type { AgentSkillCatalogNamespaceGroup, AgentSkillCatalogSkillGroup, AgentSkillCatalogTotals } from "./agent-skill-catalog-types";
import { SharedBlocksPanel } from "./SharedBlocksPanel";
import { SKILL_INSTRUCTIONS_FILL_CLASS_NAME, SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME } from "./skill-catalog-colors";
import {
  buildSkillNamespaceSections,
  buildSkillPurposeSections,
  countFilteredSkills,
  type FilteredSkillTreeRow,
  filterSkillTreeRows,
  groupSkillTreeRowsByArea,
  findSkillToolLocations,
  skillLoadCountsByNameOf,
} from "./skill-catalog-tree";
import { SKILL_ROW_GRID_CLASS_NAME, SKILL_ROW_WITH_LOADS_GRID_CLASS_NAME, SkillTreeRowView } from "./SkillTreeRowView";
import { describeSkillPurposeText } from "./skill-purpose-texts";
import { SkillLoadSourcesPanel } from "./SkillLoadSourcesPanel";
import { SkillPurposesPanel } from "./SkillPurposesPanel";
import { ToolSchemaDrawer } from "./ToolSchemaDrawer";

export interface AgentSkillCatalogScreenProps {
  /** `createAgentSkillCatalogApi(…)` of the host. */
  api: AgentSkillCatalogApi;
  /** The page title; default "Agent skills". Already translated. */
  title?: ReactNode;
  /** The line under the title; default says what the token counts are. Already translated. */
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's own content (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  /** The tool whose drawer is open, when the host keeps it (the URL); with it pass `onSelectTool`. */
  selectedToolName?: string | null;
  /** Called with the tool to open, `null` to close. Without `selectedToolName` the screen keeps the tool itself. */
  onSelectTool?: (toolName: string | null) => void;
  /** Draws the markdown of a shared block; default the admin UI's markdown preview for texts of unknown origin. */
  renderMarkdown?: (source: string) => ReactNode;
  /**
   * Where the section (`section`: the skills or the purposes), the period of the usage figures (`period`, `from`,
   * `to`) and, unless `selectedToolName` is given, the open tool (`tool`) live: the host's URL adapter. Without one
   * they live in component state.
   */
  urlStateAdapter?: UrlStateAdapter;
  /**
   * The host's words for a namespace group it configured (name, short and long description: its config is English);
   * a field the host leaves out shows as the server sent it. Already translated.
   */
  describeSkillGroup?: (group: AgentSkillCatalogNamespaceGroup) => { name?: string; shortDescription?: string; description?: string } | null;
  /**
   * The host's description of a purpose it registered (its purpose files are English, written for the model), for the
   * purpose-bound skills and the purposes section; null or empty: the package's words for its own purposes, else the
   * server's. Already translated.
   */
  describeSkillPurpose?: (purposeName: string) => string | null | undefined;
}

/** The kinds of namespace group (`AISkillCatalogNamespaceGroup::kind`), as a badge. */
const SKILL_GROUP_KIND_LABELS: Readonly<Record<string, string>> = {
  agent: m("Agent", { context: "skill-group-kind" }),
  common: m("Shared", { context: "skill-group-kind" }),
  domain: m("Domain", { context: "skill-group-kind" }),
  ungrouped: m("Ungrouped", { context: "skill-group-kind" }),
};

/**
 * The words of a namespace group: the package's own for the group of the skills no configured prefix matches (the
 * server writes it in English), the host's for a group it configured, else what the server sent.
 */
const describeNamespaceGroup = (
  group: AgentSkillCatalogNamespaceGroup,
  t: ReturnType<typeof useTranslate>["t"],
  describeSkillGroup: AgentSkillCatalogScreenProps["describeSkillGroup"],
): { name: string; shortDescription?: string; description?: string } => {
  if (group.isUngrouped) {
    return {
      name: t("Skills without a group"),
      shortDescription: t("General skills whose name matches no configured namespace group."),
      description: t(
        "Every general skill should belong to one of the configured namespace groups. A skill here has a namespace the configuration does not know yet: add its prefix to the right group, or rename the skill.",
      ),
    };
  }
  const hostWords = describeSkillGroup?.(group) ?? null;
  return {
    name: hostWords?.name ?? group.name,
    shortDescription: hostWords?.shortDescription ?? group.shortDescription,
    description: hostWords?.description ?? group.description,
  };
};

/** The sections of the screen. */
export type AgentSkillCatalogSection = "skills" | "purposes";

/** The URL keys of the screen: the section, the period of the usage figures and the open tool. */
export const AGENT_SKILL_CATALOG_URL_KEYS = ["section", "period", "from", "to", "tool"] as const;

const SECTION_TABS: readonly EntityTab[] = [
  { id: "skills", label: m("Skills", { context: "skill-catalog-section" }), context: "skill-catalog-section" },
  { id: "purposes", label: m("Purposes", { context: "skill-catalog-section" }), context: "skill-catalog-section" },
];

/** The tool the drawer shows and where it was opened from. */
interface OpenTool {
  toolName: string;
  skillName?: string;
  packageName?: string;
}

interface TotalsRow {
  key: string;
  label: string;
  hint: string;
  rootSkillCount: number;
  subSkillCount: number;
  toolCount: number;
  catalogTokens: number;
  instructionTokens: number;
  sumOfSkillTotals: number;
}

const SkillCatalogTotalsCard = ({ totals }: { totals: AgentSkillCatalogTotals }) => {
  const { t } = useTranslate();
  const baseRows: TotalsRow[] =
    (totals.baseSkillCount ?? 0) > 0
      ? [
          {
            key: "base",
            label: t("Base (always loaded)", { context: "skill-catalog" }),
            hint: t("{count, plural, one {Pinned into every conversation from the start, without a catalog line: # skill.} other {Pinned into every conversation from the start, without a catalog line: # skills.}}", { count: totals.baseSkillCount ?? 0 }),
            rootSkillCount: totals.baseSkillCount ?? 0,
            subSkillCount: 0,
            toolCount: totals.baseToolCount ?? 0,
            catalogTokens: 0,
            instructionTokens: totals.baseInstructionTokens ?? 0,
            sumOfSkillTotals: totals.baseSkillTokens ?? 0,
          },
        ]
      : [];
  const rows: TotalsRow[] = [
    ...baseRows,
    {
      key: "general",
      label: t("General", { context: "skill-catalog" }),
      hint: t("What a new conversation can load."),
      rootSkillCount: totals.generalRootSkillCount ?? 0,
      subSkillCount: totals.generalSubSkillCount ?? 0,
      toolCount: totals.generalToolCount ?? 0,
      catalogTokens: totals.rootCatalogTokens ?? 0,
      instructionTokens: totals.generalInstructionTokens ?? 0,
      sumOfSkillTotals: totals.generalSumOfSkillTotals ?? 0,
    },
    {
      key: "purposeBound",
      label: t("Purpose-bound", { context: "skill-catalog" }),
      hint: t("{count, plural, one {Only inside the runs of # purpose.} other {Only inside the runs of # purposes.}}", { count: totals.purposeCount ?? 0 }),
      rootSkillCount: totals.purposeBoundRootSkillCount ?? 0,
      subSkillCount: totals.purposeBoundSubSkillCount ?? 0,
      toolCount: totals.purposeBoundToolCount ?? 0,
      catalogTokens: totals.purposeBoundCatalogTokens ?? 0,
      instructionTokens: totals.purposeBoundInstructionTokens ?? 0,
      sumOfSkillTotals: totals.purposeBoundSumOfSkillTotals ?? 0,
    },
    {
      key: "all",
      label: t("All", { context: "skill-catalog" }),
      hint: t("%skills% skills, %tools% distinct tools (tool definitions counted once: %toolTokens% tokens).", {
        replacements: {
          skills: formatUiNumber(totals.skillCount ?? 0),
          tools: formatUiNumber(totals.uniqueToolCount ?? 0),
          toolTokens: `≈${formatUiNumber(totals.uniqueToolDefTokens ?? 0)}`,
        },
      }),
      rootSkillCount: totals.rootSkillCount ?? 0,
      subSkillCount: totals.subSkillCount ?? 0,
      toolCount: totals.uniqueToolCount ?? 0,
      catalogTokens: (totals.rootCatalogTokens ?? 0) + (totals.purposeBoundCatalogTokens ?? 0),
      instructionTokens: totals.instructionTokens ?? 0,
      sumOfSkillTotals: totals.sumOfSkillTotals ?? 0,
    },
  ];
  return (
    <Card data-slot="skill-catalog-totals" className="py-2">
      <CardContent className="px-2">
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead className="px-4 text-xs text-muted-foreground">{t("Scope", { context: "skill-catalog" })}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Root skills")}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Sub-skills")}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Tools", { context: "skill-catalog" })}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Catalog block")}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Instructions", { context: "skill-catalog" })}</TableHead>
              <TableHead className="px-4 text-right text-xs text-muted-foreground">{t("Σ if all loaded")}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((row) => (
              <TableRow key={row.key} data-totals-row={row.key} className={cn("hover:bg-transparent", row.key === "all" && "font-medium")}>
                <TableCell className="px-4 py-2.5 whitespace-normal">
                  <div className="font-medium">{row.label}</div>
                  <div className="text-xs font-normal text-muted-foreground">{row.hint}</div>
                </TableCell>
                <TableCell className="px-4 text-right tabular-nums">{formatUiNumber(row.rootSkillCount)}</TableCell>
                <TableCell className="px-4 text-right tabular-nums">{formatUiNumber(row.subSkillCount)}</TableCell>
                <TableCell className="px-4 text-right tabular-nums">{formatUiNumber(row.toolCount)}</TableCell>
                <TableCell className="px-4 text-right">
                  <TokenFigure value={row.catalogTokens} />
                </TableCell>
                <TableCell className="px-4 text-right">
                  <TokenFigure value={row.instructionTokens} />
                </TableCell>
                <TableCell className="px-4 text-right">
                  <TokenFigure value={row.sumOfSkillTotals} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
};

/** The figures line of a group: roots and sub-skills, tools, catalog lines, instructions, tool definitions, the sum. */
const SkillGroupFigures = ({ group }: { group: AgentSkillCatalogSkillGroup }) => {
  const { t } = useTranslate();
  return (
    <span data-slot="skill-group-figures" className="flex flex-wrap gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
      <span>
        {t("{count, plural, one {# root} other {# roots}}", { count: group.rootSkillCount ?? 0 })} +{" "}
        {t("{count, plural, one {# sub-skill} other {# sub-skills}}", { count: group.subSkillCount ?? 0 })}
      </span>
      <span>· {t("{count, plural, one {# tool} other {# tools}}", { count: group.toolCount ?? 0 })}</span>
      <span>
        · {t("Catalog lines", { context: "skill-catalog" })} <TokenFigure value={group.catalogTokens} />
      </span>
      <span>
        · {t("Instructions", { context: "skill-catalog" })} <TokenFigure value={group.instructionTokens} />
      </span>
      <span>
        · {t("Tool definitions, each counted once", { context: "skill-catalog" })} <TokenFigure value={group.uniqueToolDefTokens} />
      </span>
      <span>
        · {t("Σ if all loaded")} <TokenFigure value={group.sumOfSkillTotals} className="font-medium text-foreground" />
      </span>
    </span>
  );
};

interface SkillGroupCardProps {
  sectionKey: string;
  heading: ReactNode;
  /** One line beside the heading. */
  summary?: ReactNode;
  /** Shown above the skills once the group is open. */
  details?: ReactNode;
  group: AgentSkillCatalogSkillGroup;
  rows: FilteredSkillTreeRow[];
  isOpen: boolean;
  onToggle: () => void;
  openSkillKeys: ReadonlySet<string>;
  onToggleSkill: (skillKey: string) => void;
  onSelectTool: (toolName: string, skillName: string, packageName: string) => void;
  selectedToolName: string | null;
  /** The loads of the period by skill name; `null` = no loads column. */
  loadCountBySkillName: ReadonlyMap<string, number> | null;
  /** Set: the rows are listed by area under a subheading each, the areas taken after this group name as a prefix. */
  areaGroupName?: string;
}

const SkillGroupCard = ({ sectionKey, heading, summary, details, group, rows, isOpen, onToggle, openSkillKeys, onToggleSkill, onSelectTool, selectedToolName, loadCountBySkillName, areaGroupName }: SkillGroupCardProps) => {
  const { t } = useTranslate();
  const areaSections = useMemo(() => (areaGroupName === undefined ? null : groupSkillTreeRowsByArea(rows, areaGroupName)), [rows, areaGroupName]);
  const renderRow = (row: FilteredSkillTreeRow) => (
    <SkillTreeRowView
      key={row.skill.skill.name}
      row={row}
      sectionKey={sectionKey}
      openSkillKeys={openSkillKeys}
      onToggleSkill={onToggleSkill}
      onSelectTool={onSelectTool}
      selectedToolName={selectedToolName}
      loadCountBySkillName={loadCountBySkillName}
    />
  );
  const contentId = `skill-group-${sectionKey.replace(/[^A-Za-z0-9_-]/g, "-")}`;
  return (
    <Card data-slot="skill-group" data-group={sectionKey} className="gap-0 py-0">
      <button
        type="button"
        aria-expanded={isOpen}
        aria-controls={isOpen ? contentId : undefined}
        onClick={onToggle}
        className="flex w-full items-start gap-3 rounded-[inherit] px-4 py-3 text-left outline-none hover:bg-tint focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
      >
        <ChevronRight aria-hidden className={cn("mt-0.5 size-4 shrink-0 text-muted-foreground transition-transform", isOpen && "rotate-90")} />
        <span className="min-w-0 flex-1 space-y-1">
          <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
            {heading}
            {summary !== undefined && summary !== null && <span className="min-w-0 text-sm text-muted-foreground">{summary}</span>}
          </span>
          <SkillGroupFigures group={group} />
        </span>
      </button>
      {isOpen && (
        <div id={contentId} className="border-t border-border px-2 pt-3 pb-2">
          {details !== undefined && details !== null && <div className="mb-3 px-2 text-sm text-muted-foreground">{details}</div>}
          {rows.length === 0 ? (
            <p className="px-2 pb-2 text-sm text-muted-foreground">{t("No skill in this group.")}</p>
          ) : (
            <>
              <div
                aria-hidden
                className={cn(loadCountBySkillName !== null ? SKILL_ROW_WITH_LOADS_GRID_CLASS_NAME : SKILL_ROW_GRID_CLASS_NAME, "px-2 pb-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase")}
              >
                <span>{t("Skill", { context: "tool-schema" })}</span>
                <span className="hidden text-right md:block">{t("Catalog line")}</span>
                <span className="text-right">{t("Total", { context: "skill-catalog" })}</span>
                <span className="hidden md:block">{t("Split", { context: "skill-catalog" })}</span>
                <span className="text-right">{t("Tools", { context: "skill-catalog" })}</span>
                {loadCountBySkillName !== null && <span className="hidden text-right md:block">{t("Loads", { context: "skill-catalog" })}</span>}
              </div>
              {areaSections === null ? (
                <ul className="divide-y divide-border">{rows.map(renderRow)}</ul>
              ) : (
                areaSections.map((areaSection) => (
                  <div key={areaSection.area} data-slot="skill-area" data-area={areaSection.area} className="pt-2 first:pt-0">
                    <h3 className="border-b border-border px-2 pb-1 text-xs font-semibold text-muted-foreground">{areaSection.area}</h3>
                    <ul className="divide-y divide-border">{areaSection.rows.map(renderRow)}</ul>
                  </div>
                ))
              )}
            </>
          )}
        </div>
      )}
    </Card>
  );
};

const SkillNameChips = ({ names }: { names: readonly string[] }) => (
  <span className="inline-flex flex-wrap gap-1 align-middle">
    {names.map((name) => (
      <Badge key={name} variant="outline" className="font-mono text-[11px]">
        {name}
      </Badge>
    ))}
  </span>
);

const toggleKey = (keys: ReadonlySet<string>, key: string): Set<string> => {
  const next = new Set(keys);
  if (next.has(key)) next.delete(key);
  else next.add(key);
  return next;
};

/**
 * The agent's skill catalog with what each part costs per turn: the totals (general, purpose-bound, all), the general
 * skills by namespace group, the purpose-bound skills by purpose, every skill with its packages and tools, the tool's
 * wire schema in a side sheet, and the blocks the system message carries once. Token counts are estimates of one
 * tokenizer and marked `≈`. The search narrows skills, packages and tools by name and opens what it finds.
 */
export const AgentSkillCatalogScreen = ({
  api,
  title,
  description,
  headerActions,
  belowHeader,
  selectedToolName,
  onSelectTool,
  renderMarkdown,
  urlStateAdapter,
  describeSkillGroup,
  describeSkillPurpose,
}: AgentSkillCatalogScreenProps) => {
  const { t } = useTranslate();
  const memory = useMemoryUrlState();
  const urlState = useUrlListState(AGENT_SKILL_CATALOG_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0, pushKeys: ["section"] });
  const section: AgentSkillCatalogSection = urlState.values.section === "purposes" ? "purposes" : "skills";
  const period: AdminPeriod = useMemo(
    () => resolveAdminPeriod({ preset: urlState.values.period, from: urlState.values.from, to: urlState.values.to }, "14d"),
    [urlState.values.period, urlState.values.from, urlState.values.to],
  );
  const catalogQuery = api.useSkillCatalogQuery();
  const loadCountsQuery = api.useSkillLoadCountsQuery({ from: period.from, to: period.to });
  const loadCountsResponse = loadCountsQuery.data ?? null;
  // the loads column shows once the counts arrived and the database can count them
  const loadCountBySkillName = useMemo(
    () => (loadCountsResponse !== null && loadCountsResponse.isLoadCountDataAvailable !== false ? skillLoadCountsByNameOf(loadCountsResponse.loadCounts) : null),
    [loadCountsResponse],
  );
  const catalog = catalogQuery.data?.catalog ?? null;
  const [searchText, setSearchText] = useState("");
  const [openSectionKeys, setOpenSectionKeys] = useState<ReadonlySet<string>>(new Set());
  const [openSkillKeys, setOpenSkillKeys] = useState<ReadonlySet<string>>(new Set());
  const [ownOpenTool, setOwnOpenTool] = useState<OpenTool | null>(null);

  const namespaceSections = useMemo(() => buildSkillNamespaceSections(catalog), [catalog]);
  const purposeSections = useMemo(() => buildSkillPurposeSections(catalog), [catalog]);
  const filteredNamespaceSections = useMemo(
    () => namespaceSections.map((section) => ({ ...section, filteredRows: filterSkillTreeRows(section.rows, searchText) })),
    [namespaceSections, searchText],
  );
  const filteredPurposeSections = useMemo(
    () => purposeSections.map((section) => ({ ...section, filteredRows: filterSkillTreeRows(section.rows, searchText) })),
    [purposeSections, searchText],
  );
  const isSearching = searchText.trim() !== "";
  const shownNamespaceSections = isSearching ? filteredNamespaceSections.filter((section) => section.filteredRows.length > 0) : filteredNamespaceSections;
  const shownPurposeSections = isSearching ? filteredPurposeSections.filter((section) => section.filteredRows.length > 0) : filteredPurposeSections;
  const matchingSkillCount = [...shownNamespaceSections, ...shownPurposeSections].reduce((count, section) => count + countFilteredSkills(section.filteredRows), 0);
  const allSectionKeys = [...namespaceSections, ...purposeSections].map((section) => section.key);
  const areAllSectionsOpen = allSectionKeys.length > 0 && allSectionKeys.every((key) => openSectionKeys.has(key));

  const isToolControlled = selectedToolName !== undefined;
  const openToolName = isToolControlled ? selectedToolName : urlState.values.tool !== "" ? urlState.values.tool : null;
  const openToolOrigin = ownOpenTool !== null && ownOpenTool.toolName === openToolName ? ownOpenTool : null;
  const openToolLocations = useMemo(() => (openToolName ? findSkillToolLocations(catalog, openToolName) : []), [catalog, openToolName]);
  const openToolSkillName = openToolOrigin?.skillName ?? openToolLocations[0]?.skillName;
  const openToolPackageName = openToolOrigin?.packageName ?? openToolLocations[0]?.packageName;
  const selectTool = (toolName: string, skillName: string, packageName: string) => {
    setOwnOpenTool({ toolName, skillName, packageName });
    if (!isToolControlled) urlState.setValue("tool", toolName);
    onSelectTool?.(toolName);
  };
  const closeTool = () => {
    setOwnOpenTool(null);
    if (!isToolControlled) urlState.setValue("tool", "");
    onSelectTool?.(null);
  };

  const header = (
    <ScreenHead
      belowHeader={belowHeader}
      header={
        <PageHeader
          title={title ?? t("Agent skills")}
          description={
            description ??
            t("What every skill adds to the context of a turn, by skill, package and tool. Token counts come from one tokenizer: exact for its model family, an estimate (≈) for the others.")
          }
          actions={headerActions}
        />
      }
    />
  );
  const sectionBar = (
    <div data-slot="skill-catalog-sections" className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
      <EntityTabs
        aria-label={t("Sections of the skill catalog")}
        tabs={SECTION_TABS}
        activeId={section}
        onSelect={(id) => urlState.setValues({ section: id === "purposes" ? "purposes" : "", ...(isToolControlled ? {} : { tool: "" }) })}
        variant="segmented"
      />
      <span className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
        {section === "skills" ? t("Loads counted over") : t("Runs counted over")}
        <AdminPeriodControl period={period} onChange={(next) => urlState.setValues({ period: next.preset, from: next.from, to: next.to })} />
      </span>
    </div>
  );

  if (section === "purposes") {
    return (
      <div data-slot="agent-skill-catalog-screen" data-section="purposes" className="space-y-4">
        {header}
        {sectionBar}
        <SkillPurposesPanel api={api} period={period} describeSkillPurpose={describeSkillPurpose} />
      </div>
    );
  }

  if (catalogQuery.isLoading) {
    return (
      <div data-slot="agent-skill-catalog-screen" className="space-y-4">
        {header}
        {sectionBar}
        <Skeleton className="h-36 w-full rounded-2xl" />
        <Skeleton className="h-20 w-full rounded-2xl" />
        <Skeleton className="h-20 w-full rounded-2xl" />
      </div>
    );
  }
  if (catalogQuery.isError || catalog === null) {
    return (
      <div data-slot="agent-skill-catalog-screen" className="space-y-4">
        {header}
        {sectionBar}
        <StatusCallout
          tone="destructive"
          title={t("The skill catalog could not be loaded.")}
          description={catalogQuery.isError ? normalizeDddError(catalogQuery.error, "").message : undefined}
        />
      </div>
    );
  }

  const groupCardProps = {
    openSkillKeys,
    onToggleSkill: (skillKey: string) => setOpenSkillKeys((keys) => toggleKey(keys, skillKey)),
    onSelectTool: selectTool,
    selectedToolName: openToolName,
    loadCountBySkillName,
  };
  const loadNotes = [
    ...(loadCountsResponse?.isLoadCountDataAvailable === false ? [{ id: "loadsUnavailable", tone: "warning" as const, text: t("Loads cannot be counted on this database: the generated tool columns of the message table are missing.") }] : []),
    ...(loadCountBySkillName !== null
      ? [
          {
            id: "loadsMeaning",
            text: t("Loads are the calls of the skill-loading tool the model made in the period (%calls% counted). A skill a purpose or a decision preloads is not among them.", {
              replacements: { calls: formatUiNumber(loadCountsResponse?.loadCounts?.countedCallCount ?? 0) },
            }),
          },
        ]
      : []),
    ...(loadCountsResponse?.loadCounts?.isTruncated === true ? [{ id: "loadsTruncated", tone: "warning" as const, text: t("The period holds more calls than one read counts: the newest calls were counted.") }] : []),
  ];
  return (
    <div data-slot="agent-skill-catalog-screen" data-section="skills" className="space-y-6">
      {header}
      <div className="space-y-2">
        {sectionBar}
        <NoteList notes={loadNotes} />
      </div>
      {catalog.totals && <SkillCatalogTotalsCard totals={catalog.totals} />}
      <SkillLoadSourcesPanel api={api} period={period} />

      <div className="flex flex-wrap items-center gap-3">
        <SearchField
          value={searchText}
          onChange={setSearchText}
          clearable
          placeholder={t("Search skills, packages and tools")}
          aria-label={t("Search skills, packages and tools")}
          className="w-full sm:w-80"
        />
        {isSearching && (
          <span data-slot="skill-search-count" className="text-sm text-muted-foreground" aria-live="polite">
            {t("{count, plural, one {# skill matches} other {# skills match}}", { count: matchingSkillCount })}
          </span>
        )}
        <span className="ml-auto flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
          <span className="inline-flex items-center gap-1.5">
            <span aria-hidden className={cn("size-2.5 rounded-[3px]", SKILL_INSTRUCTIONS_FILL_CLASS_NAME)} />
            {t("Instructions", { context: "skill-catalog" })}
          </span>
          <span className="inline-flex items-center gap-1.5">
            <span aria-hidden className={cn("size-2.5 rounded-[3px]", SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME)} />
            {t("Tool definitions")}
          </span>
          <Button
            type="button"
            variant="outline"
            size="sm"
            data-slot="skill-groups-toggle-all"
            onClick={() => setOpenSectionKeys(areAllSectionsOpen ? new Set() : new Set(allSectionKeys))}
          >
            {areAllSectionsOpen ? <ChevronsDownUp aria-hidden /> : <ChevronsUpDown aria-hidden />}
            {areAllSectionsOpen ? t("Collapse all groups") : t("Expand all groups")}
          </Button>
        </span>
      </div>

      <section data-slot="skill-general-section" className="space-y-3">
        <div>
          <h2 className="text-lg font-semibold">{t("General skills")}</h2>
          <p className="text-sm text-muted-foreground">{t("Offered in an open conversation, grouped by namespace. A sub-skill is listed under its root.")}</p>
        </div>
        {shownNamespaceSections.length === 0 ? (
          <p className="text-sm text-muted-foreground">{isSearching ? t("No general skill matches the search.") : t("No general skills.")}</p>
        ) : (
          shownNamespaceSections.map((section) => {
            const words = describeNamespaceGroup(section.group, t, describeSkillGroup);
            const kind = section.group.kind ?? "";
            const kindLabel = SKILL_GROUP_KIND_LABELS[kind];
            return (
              <SkillGroupCard
                key={section.key}
                sectionKey={section.key}
                heading={
                  <>
                    <span className="text-base font-semibold">{words.name !== "" ? words.name : t("All general skills")}</span>
                    {kind !== "" && (
                      <Badge variant={section.group.isUngrouped ? "warning" : "secondary"} className="text-[10px]">
                        {kindLabel !== undefined ? t(kindLabel, { context: "skill-group-kind" }) : kind}
                      </Badge>
                    )}
                  </>
                }
                summary={words.shortDescription}
                details={words.description}
                group={section.group}
                rows={section.filteredRows}
                isOpen={isSearching || openSectionKeys.has(section.key)}
                onToggle={() => setOpenSectionKeys((keys) => toggleKey(keys, section.key))}
                areaGroupName={section.group.name}
                {...groupCardProps}
              />
            );
          })
        )}
      </section>

      <section data-slot="skill-purpose-section" className="space-y-3">
        <div>
          <h2 className="text-lg font-semibold">{t("Purpose-bound skills")}</h2>
          <p className="text-sm text-muted-foreground">
            {t("Offered only inside a conversation with one of these purposes, never in an open conversation, so they are not among the general skills.")}
          </p>
        </div>
        {shownPurposeSections.length === 0 ? (
          <p className="text-sm text-muted-foreground">{isSearching ? t("No purpose-bound skill matches the search.") : t("No purpose-bound skills.")}</p>
        ) : (
          shownPurposeSections.map((section) => {
            const preloadSkillNames = section.group.preloadSkillNames ?? [];
            const allowedLoadSkillNames = section.group.allowedLoadSkillNames ?? [];
            return (
              <SkillGroupCard
                key={section.key}
                sectionKey={section.key}
                heading={
                  <>
                    <span className="font-mono text-base font-semibold">{section.group.purposeName}</span>
                    {section.group.isDefined === false && <Badge variant="destructive">{t("no purpose definition")}</Badge>}
                  </>
                }
                summary={describeSkillPurposeText(section.group.purposeName, section.group.description, t, describeSkillPurpose)}
                details={
                  <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5">
                    <dt>{t("Preloads")}</dt>
                    <dd>{preloadSkillNames.length > 0 ? <SkillNameChips names={preloadSkillNames} /> : t("nothing")}</dd>
                    <dt>{t("May load")}</dt>
                    <dd>{allowedLoadSkillNames.length > 0 ? <SkillNameChips names={allowedLoadSkillNames} /> : t("every skill the account is entitled to")}</dd>
                  </dl>
                }
                group={section.group}
                rows={section.filteredRows}
                isOpen={isSearching || openSectionKeys.has(section.key)}
                onToggle={() => setOpenSectionKeys((keys) => toggleKey(keys, section.key))}
                {...groupCardProps}
              />
            );
          })
        )}
      </section>

      <SharedBlocksPanel api={api} renderMarkdown={renderMarkdown} />

      <ToolSchemaDrawer
        api={api}
        toolName={openToolName ?? null}
        onClose={closeTool}
        skillName={openToolSkillName}
        packageName={openToolPackageName}
        otherSkillNames={[...new Set(openToolLocations.map((location) => location.skillName))].filter((name) => name !== openToolSkillName)}
      />
    </div>
  );
};
