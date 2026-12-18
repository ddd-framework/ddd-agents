import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { type EntityTab, EntityTabs, PageHeader } from "@mgamadeus/ddd-admin-ui/page";
import { Label, type PageLinkComponent, SegmentedControl, type SegmentedControlOption, Switch } from "@mgamadeus/ddd-admin-ui/primitives";
import { type ReactNode, useId, useMemo } from "react";
import { ScreenHead } from "../shared/ScreenHead";
import { type AdminPeriodGranularity, resolveAdminPeriod } from "../period/admin-period";
import { AdminPeriodControl } from "../period/AdminPeriodControl";
import type { AgentSchedulesApi } from "../schedules/agent-schedules-api";
import type { AgentSchedulePlace, AgentSchedulesScope } from "../schedules/agent-schedules-types";
import { AgentSchedulesPanel } from "../schedules/AgentSchedulesPanel";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import type { AgentControlPanelSpace, AgentTopConversationsOrder } from "./agent-control-panel-types";
import { BudgetsTab } from "./BudgetsTab";
import { SettingsTab } from "./SettingsTab";
import { SpacesTab } from "./SpacesTab";
import { StatisticsTab } from "./StatisticsTab";
import type { AgentTimeSeriesChartRenderer } from "./time-series-chart";

/** The tabs of the control panel, in order. */
export const AGENT_CONTROL_PANEL_TABS = ["statistics", "settings", "spaces", "schedules", "budgets"] as const;
export type AgentControlPanelTab = (typeof AGENT_CONTROL_PANEL_TABS)[number];

/**
 * The URL keys of the screen: the tab, the period (`period`, `from`, `to`), the bucket of the charts, the switch that
 * leaves test users out, the order of the top conversations, the tool whose responses are open and the schedule whose
 * runs are open.
 */
export const AGENT_CONTROL_PANEL_URL_KEYS = ["tab", "period", "from", "to", "bucket", "noTest", "topBy", "tool", "schedule"] as const;

export interface AgentControlPanelScreenProps {
  /** `createAgentControlPanelApi(…)` of the host. */
  api: AgentControlPanelApi;
  /** `createAgentSchedulesApi(…)` of the host; without it the Schedules tab is left out. */
  schedulesApi?: AgentSchedulesApi;
  /** Whose schedules the Schedules tab lists: `own` (default) or `all` (every account's, with the owner; the server decides who may). */
  schedulesScope?: AgentSchedulesScope;
  /** Where the tab, the period and the other choices live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** The page title; default "Control centre". Already translated. */
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's own content (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  /** False: the settings cannot be saved and the schedule actions are off. Default true. */
  writesAllowed?: boolean;
  /** Why writes are off; already translated. */
  writesBlockedReason?: ReactNode;
  /** The host's router link; default the provider's, else a plain `<a>`. */
  linkComponent?: PageLinkComponent;
  /** The link of a conversation in the host's agent screens; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** The link of an account in the host; `null` = no link. */
  buildAccountHref?: (accountId: number) => string | null;
  /** The link of an agent space (the record behind it) in the host; `null` = no link. */
  buildSpaceHref?: (space: AgentControlPanelSpace) => string | null;
  /** The host's name of a kind of space. Already translated. */
  describeSpaceKind?: (kind: string) => string;
  /** The host's name of a space when the server's label is its own English words; null = the label. Already translated. */
  describeSpaceLabel?: (space: AgentControlPanelSpace) => string | null;
  /** The host's name of the place a schedule lives in. Already translated. */
  describeSchedulePlace?: (place: AgentSchedulePlace) => ReactNode;
  /** The host's words for the cron expression of a recurring schedule; null = the expression. Already translated. */
  describeCronSchedule?: (expression: string) => string | null;
  /** The host's display name of a model by its catalog name ("GPT-6 Luna"); null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /**
   * The host's words for the environment the settings apply to, from the server's name and its English label; null =
   * the label as sent. Already translated.
   */
  describeEnvironment?: (environment: string, environmentLabel: string | null) => string | null;
  /** Draws the charts of the statistics with the host's chart library; default the package's own bars. */
  renderTimeSeriesChart?: AgentTimeSeriesChartRenderer;
  /** Tabs of the host after the package's (route tabs with an `href`: its skills page, its connections). */
  extraTabs?: readonly EntityTab[];
  /** Tabs of the package the host leaves out. */
  hiddenTabs?: readonly AgentControlPanelTab[];
}

const TAB_LABELS: Readonly<Record<AgentControlPanelTab, string>> = {
  statistics: m("Statistics", { context: "agent-control-tab" }),
  settings: m("Settings", { context: "agent-control-tab" }),
  spaces: m("Spaces", { context: "agent-control-tab" }),
  schedules: m("Schedules", { context: "agent-control-tab" }),
  budgets: m("Budgets", { context: "agent-control-tab" }),
};

const GRANULARITY_OPTIONS: readonly SegmentedControlOption<AdminPeriodGranularity>[] = [
  { value: "DAY", label: m("Daily", { context: "agent-statistics" }), context: "agent-statistics" },
  { value: "WEEK", label: m("Weekly", { context: "agent-statistics" }), context: "agent-statistics" },
];

const TOP_ORDERS: readonly AgentTopConversationsOrder[] = ["totalCostInUSD", "totalTokens", "messageCount"];

/**
 * The control centre of the agent: the statistics of a period (key figures, cost, conversations, tokens, tools, top
 * conversations), the runtime settings with their change log, the agent spaces of the period, the schedules and the
 * budget meters. The tab and every choice are kept in the URL through the host's adapter.
 */
export const AgentControlPanelScreen = ({
  api,
  schedulesApi,
  schedulesScope,
  urlStateAdapter,
  title,
  description,
  headerActions,
  belowHeader,
  writesAllowed = true,
  writesBlockedReason,
  linkComponent,
  buildConversationHref,
  buildAccountHref,
  buildSpaceHref,
  describeSpaceKind,
  describeSpaceLabel,
  describeSchedulePlace,
  describeCronSchedule,
  describeModelName,
  describeEnvironment,
  renderTimeSeriesChart,
  extraTabs = [],
  hiddenTabs = [],
}: AgentControlPanelScreenProps) => {
  const { t } = useTranslate();
  const switchId = useId();
  const memory = useMemoryUrlState();
  const state = useUrlListState(AGENT_CONTROL_PANEL_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0, pushKeys: ["tab"] });
  const values = state.values;

  const shownTabs = AGENT_CONTROL_PANEL_TABS.filter((tab) => !hiddenTabs.includes(tab) && (tab !== "schedules" || schedulesApi !== undefined));
  const activeTab: AgentControlPanelTab = shownTabs.find((tab) => tab === values.tab) ?? shownTabs[0] ?? "statistics";
  const period = useMemo(() => resolveAdminPeriod({ preset: values.period, from: values.from, to: values.to }, "30d"), [values.period, values.from, values.to]);
  const granularity: AdminPeriodGranularity = values.bucket === "week" ? "WEEK" : "DAY";
  const excludeTestUsers = values.noTest === "1";
  const topConversationsOrder = TOP_ORDERS.find((order) => order === values.topBy) ?? "totalCostInUSD";
  const selectedScheduleId = /^\d+$/.test(values.schedule) ? Number(values.schedule) : null;

  const tabs: EntityTab[] = [...shownTabs.map((tab): EntityTab => ({ id: tab, label: TAB_LABELS[tab], context: "agent-control-tab" })), ...extraTabs];
  const periodControl = <AdminPeriodControl period={period} onChange={(next) => state.setValues({ period: next.preset, from: next.from, to: next.to })} />;
  const tabControls =
    activeTab === "statistics" ? (
      <>
        {periodControl}
        <SegmentedControl<AdminPeriodGranularity> aria-label={t("Bucket of the charts")} value={granularity} onValueChange={(next) => state.setValue("bucket", next === "WEEK" ? "week" : "")} options={GRANULARITY_OPTIONS} />
        <span className="flex items-center gap-2">
          <Switch id={switchId} checked={excludeTestUsers} onCheckedChange={(isChecked) => state.setValue("noTest", isChecked ? "1" : "")} />
          <Label htmlFor={switchId} className="text-sm font-normal">
            {t("Exclude test users")}
          </Label>
        </span>
      </>
    ) : activeTab === "spaces" ? (
      periodControl
    ) : null;

  return (
    <div data-slot="agent-control-panel-screen" data-tab={activeTab} className="space-y-4">
      <ScreenHead
        belowHeader={belowHeader}
        header={
          <PageHeader
            title={title ?? t("Control centre")}
            description={description ?? t("How the agent works and what it costs: usage, tools, schedules and the settings of the agent.")}
            actions={headerActions}
          />
        }
      />
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <EntityTabs
          aria-label={t("Sections of the control centre")}
          tabs={tabs}
          activeId={activeTab}
          onSelect={(id) => state.setValues({ tab: id === shownTabs[0] ? "" : id, tool: "", schedule: "" })}
          linkComponent={linkComponent}
          variant="segmented"
        />
        {tabControls !== null && <div className="flex flex-wrap items-center gap-x-4 gap-y-2">{tabControls}</div>}
      </div>

      {activeTab === "statistics" && (
        <StatisticsTab
          api={api}
          period={period}
          granularity={granularity}
          excludeTestUsers={excludeTestUsers}
          topConversationsOrder={topConversationsOrder}
          onTopConversationsOrderChange={(order) => state.setValue("topBy", order === "totalCostInUSD" ? "" : order)}
          selectedToolName={values.tool !== "" ? values.tool : null}
          onSelectTool={(toolName) => state.setValue("tool", toolName ?? "")}
          linkComponent={linkComponent}
          buildConversationHref={buildConversationHref}
          buildAccountHref={buildAccountHref}
          renderTimeSeriesChart={renderTimeSeriesChart}
        />
      )}
      {activeTab === "settings" && (
        <SettingsTab
          api={api}
          writesAllowed={writesAllowed}
          writesBlockedReason={writesBlockedReason}
          linkComponent={linkComponent}
          buildAccountHref={buildAccountHref}
          describeModelName={describeModelName}
          describeEnvironment={describeEnvironment}
        />
      )}
      {activeTab === "spaces" && (
        <SpacesTab api={api} period={period} linkComponent={linkComponent} buildSpaceHref={buildSpaceHref} buildAccountHref={buildAccountHref} describeSpaceKind={describeSpaceKind} describeSpaceLabel={describeSpaceLabel} />
      )}
      {activeTab === "schedules" && schedulesApi !== undefined && (
        <AgentSchedulesPanel
          api={schedulesApi}
          scope={schedulesScope}
          buildAccountHref={buildAccountHref}
          writesAllowed={writesAllowed}
          linkComponent={linkComponent}
          buildConversationHref={buildConversationHref}
          describePlace={describeSchedulePlace}
          describeCronSchedule={describeCronSchedule}
          selectedScheduleId={selectedScheduleId}
          onSelectSchedule={(scheduleId) => state.setValue("schedule", scheduleId === null ? "" : String(scheduleId))}
        />
      )}
      {activeTab === "budgets" && <BudgetsTab api={api} linkComponent={linkComponent} buildAccountHref={buildAccountHref} />}
    </div>
  );
};
