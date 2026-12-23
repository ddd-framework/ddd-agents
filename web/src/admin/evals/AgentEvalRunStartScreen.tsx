import { useConfirmDialog } from "@mgamadeus/ddd-admin-ui/form";
import { formatUiNumber, getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import {
  Button,
  Card,
  CardContent,
  Checkbox,
  cn,
  Input,
  Label,
  type PageLinkComponent,
  SegmentedControl,
  type SegmentedControlOption,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  Skeleton,
} from "@mgamadeus/ddd-admin-ui/primitives";
import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { Play } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useRef, useState } from "react";
import { formatShare, formatUsdAmount } from "../control-panel/control-panel-statistics";
import { formatQualityDuration } from "../quality/agent-quality-format";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { ScreenHead } from "../shared/ScreenHead";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentEvalsApi } from "./agent-evals-api";
import {
  AGENT_EVAL_RUN_START_URL_KEYS,
  agentEvalRunStartRefusalOf,
  buildAgentEvalRunSelection,
  EMPTY_EVAL_RUN_SELECTION_DRAFT,
  evalCostLinesOfEstimate,
  evalEstimateUnitCountsOf,
  evalFlavorsOfSuites,
  evalRunProgressFiguresOf,
  evalRunRemainingSecondsOf,
  evalRunSelectionDraftOf,
  type EvalRunSelectionDraft,
  type EvalRunSelectionMode,
  evalSelectionSuiteCountsOf,
  hasAgentEvalRunSelectionContent,
  isEmptyEvalFollowUpSelection,
  parseAgentEvalFollowUpReference,
} from "./agent-evals-format";
import type { AgentEvalFlavor, AgentEvalFollowUpReference, AgentEvalRun, AgentEvalRunEstimate, AgentEvalRunStartRefusal, AgentEvalSuiteCatalogEntry } from "./agent-evals-types";
import { evalCapCheckOf, evalCapPresetsOf, evalCostToCoverOf, evalMaxCapOf, type EvalStartBlocker, evalStartBlockersOf, evalStartedCaseRunsOf, parseEvalCapInput } from "./eval-cap";
import { EvalCapMeter } from "./EvalCapMeter";
import { EvalCostBreakdown } from "./EvalCostBreakdown";
import { EvalFollowUpEmptyReason } from "./EvalFollowUpEmptyReason";

export interface AgentEvalRunStartScreenProps {
  /** `createAgentEvalsApi(…)` of the host. */
  evalsApi: AgentEvalsApi;
  /** The agent's display name ("%agentName% on %modelName%" in the cost lines); default "Agent". */
  agentName?: string;
  /** The catalog names of the models the host offers to run on, beside the stage's default model. */
  modelNames?: readonly string[];
  /** The host's display name of a model by its catalog name; null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** The host's name of a stage (`production` → "Production"); null = the stage's name. */
  describeStage?: (stage: string) => string | null;
  /** The host's name of an account (who started the running run); null = "Account #id". */
  describeAccount?: (accountId: number) => string | null;
  /** A follow-up to prepare (rest run, repeat, one case). Without it the screen reads it from the URL (`AGENT_EVAL_RUN_START_URL_KEYS`). */
  followUp?: AgentEvalFollowUpReference | null;
  /** Where the follow-up reference lives: the host's URL adapter. Without one it lives in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** The page title; default "Start run". Already translated. */
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's own content (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The host's route of one run (`AgentEvalRunScreen`): the running run's link and the started run's. */
  buildEvalRunHref?: (evalRunId: number) => string | null;
  /** Called with the started run (201): the host opens its page. */
  onEvalRunStarted?: (evalRun: AgentEvalRun) => void;
  /** The host's settings page where the cost log is switched on; absent = no link. */
  usageLogSettingsHref?: string | null;
  /** How long the screen waits after a change before it asks for the estimate, in ms (default 400). */
  estimateDelayMs?: number;
}

const MODE_OPTIONS: readonly SegmentedControlOption<EvalRunSelectionMode>[] = [
  { value: "suites", label: m("Suites", { context: "agent-eval-start" }), context: "agent-eval-start" },
  { value: "cases", label: m("Single cases", { context: "agent-eval-start" }), context: "agent-eval-start" },
];

type FlavorChoice = AgentEvalFlavor | "both";

const FLAVOR_OPTIONS: readonly SegmentedControlOption<FlavorChoice>[] = [
  { value: "both", label: m("Both", { context: "agent-eval-flavor" }), context: "agent-eval-flavor" },
  { value: "call", label: m("Single shot", { context: "agent-eval-flavor" }), context: "agent-eval-flavor" },
  { value: "judge", label: m("Rated conversation", { context: "agent-eval-flavor" }), context: "agent-eval-flavor" },
];

/** At most this many matching cases are listed in the case picker; the search narrows them. */
const CASE_PICKER_LIMIT = 50;

const DEFAULT_OPTION = "__default__";

interface EstimateState {
  key: string;
  estimate: AgentEvalRunEstimate;
}

const StepHeading = ({ step, children, aside }: { step: number; children: ReactNode; aside?: ReactNode }) => (
  <div className="mb-3 flex flex-wrap items-center gap-2">
    <span aria-hidden className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold tabular-nums">
      {step}
    </span>
    <h2 className="min-w-0 flex-1 text-base font-semibold">{children}</h2>
    {aside}
  </div>
);

/**
 * Starts an eval run, cost first. Left: what runs (suites or single cases, a skill filter, or the exact case runs of a
 * follow-up), on which models (each with its cost per case run and how many units are measured or assumed), in which
 * flavor (when a chosen suite has two), the cap (required; presets above the estimate) and the harness models. Right:
 * what the run costs on this stage, line by line with case runs, units and their source, the sum, the range of former
 * runs of the same selection, the cap against the estimate, the duration, the writing and the skipped case runs, and
 * every reason the start is blocked (a run already running, the cost log off, no cap, a cap below the estimate, …).
 * "Continue to confirmation" asks once more with every line; the start sends the confirmed estimate. One run per stage:
 * while one runs the screen still prepares and estimates, and links to the running run.
 */
export const AgentEvalRunStartScreen = ({
  evalsApi,
  agentName,
  modelNames = [],
  describeModelName,
  describeStage,
  describeAccount,
  followUp,
  urlStateAdapter,
  title,
  description,
  headerActions,
  belowHeader,
  linkComponent,
  buildEvalRunHref,
  onEvalRunStarted,
  usageLogSettingsHref,
  estimateDelayMs = 400,
}: AgentEvalRunStartScreenProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const idPrefix = useId();
  const memory = useMemoryUrlState();
  const urlState = useUrlListState(AGENT_EVAL_RUN_START_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const followUpReference = followUp !== undefined ? followUp : parseAgentEvalFollowUpReference(urlState.values);
  const followUpKey = followUpReference === null ? "" : JSON.stringify(followUpReference);

  const suitesQuery = evalsApi.useEvalSuitesQuery(undefined);
  const activeRunQuery = evalsApi.useActiveEvalRunQuery(undefined);
  const followUpQuery = evalsApi.useEvalFollowUpSelectionQuery(followUpReference ?? { kind: "REST", evalRunId: 0 }, { skip: followUpReference === null });
  const [requestEstimate] = evalsApi.useEvalEstimateMutation();
  const [startRun, startState] = evalsApi.useStartEvalRunMutation();
  const { confirm, dialog } = useConfirmDialog();

  const catalog = useMemo(() => wireElementsOf<AgentEvalSuiteCatalogEntry>(suitesQuery.data?.suites), [suitesQuery.data]);
  const environment = suitesQuery.data?.environment ?? null;
  const [draft, setDraft] = useState<EvalRunSelectionDraft>(EMPTY_EVAL_RUN_SELECTION_DRAFT);
  const [capText, setCapText] = useState("");
  const [caseSearch, setCaseSearch] = useState("");
  const [estimateState, setEstimateState] = useState<EstimateState | null>(null);
  const [estimateError, setEstimateError] = useState<string | null>(null);
  const [conflict, setConflict] = useState<AgentEvalRunStartRefusal | null>(null);
  const [refusal, setRefusal] = useState<AgentEvalRunStartRefusal | null>(null);
  const [startError, setStartError] = useState<string | null>(null);
  const [startedRun, setStartedRun] = useState<AgentEvalRun | null>(null);

  // a follow-up's selection replaces the choice once per reference
  const appliedFollowUpKey = useRef("");
  const followUpSelection = followUpQuery.data?.selection ?? null;
  useEffect(() => {
    if (followUpKey === "" || followUpSelection === null || appliedFollowUpKey.current === followUpKey) return;
    appliedFollowUpKey.current = followUpKey;
    setDraft(evalRunSelectionDraftOf(followUpSelection));
  }, [followUpKey, followUpSelection]);

  const selection = useMemo(() => buildAgentEvalRunSelection(draft, catalog), [draft, catalog]);
  const selectionKey = JSON.stringify(selection);
  const hasSelection = hasAgentEvalRunSelectionContent(selection);
  const latestSelectionKey = useRef(selectionKey);
  latestSelectionKey.current = selectionKey;

  useEffect(() => {
    setEstimateError(null);
    if (!hasSelection) return undefined;
    let isCancelled = false;
    const timer = setTimeout(() => {
      requestEstimate({ selection: JSON.parse(selectionKey) })
        .unwrap()
        .then((response) => {
          if (isCancelled || latestSelectionKey.current !== selectionKey || response.estimate === null || response.estimate === undefined) return;
          setEstimateState({ key: selectionKey, estimate: response.estimate });
        })
        .catch((error: unknown) => {
          if (!isCancelled) setEstimateError(normalizeDddError(error, t("The estimate could not be calculated.")).message);
        });
    }, estimateDelayMs);
    return () => {
      isCancelled = true;
      clearTimeout(timer);
    };
    // the selection key carries the selection; `t` and the mutation are stable for the screen
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectionKey, hasSelection, estimateDelayMs]);

  const estimate = estimateState !== null && estimateState.key === selectionKey ? estimateState.estimate : null;
  const activeRun: AgentEvalRun | null =
    conflict !== null && conflict.evalRunId !== null
      ? { id: conflict.evalRunId, status: conflict.runStatus, origin: conflict.origin, startedByAccountId: conflict.startedByAccountId, startedAt: conflict.startedAt }
      : (activeRunQuery.data?.evalRun ?? suitesQuery.data?.activeRun ?? null);
  const blockers = evalStartBlockersOf({ environment, activeRun, hasSelection, estimate, capText });
  const capInUSD = parseEvalCapInput(capText);
  const capCheck = evalCapCheckOf(capInUSD, estimate);
  const maxCapInUSD = evalMaxCapOf(estimate, environment);
  const presets = evalCapPresetsOf(estimate, environment?.capPresetPercents ?? undefined, maxCapInUSD);
  const costLines = evalCostLinesOfEstimate(estimate);
  const units = evalEstimateUnitCountsOf(estimate);
  const stage = estimate?.stage ?? environment?.stage ?? null;
  const stageLabel = stage !== null ? (describeStage?.(stage) ?? stage) : t("this stage");
  const modelLabel = (modelName: string) => describeModelName?.(modelName) ?? modelName;
  const defaultModelName = environment?.defaultModelName ?? null;
  const modelChoices = [...new Set([...(defaultModelName !== null ? [defaultModelName] : []), ...modelNames])];
  const chosenModelNames = draft.modelNames.length > 0 ? draft.modelNames : defaultModelName !== null ? [defaultModelName] : [];
  const suiteFlavors = evalFlavorsOfSuites(catalog, selection.suites ?? []);
  const suiteCounts = evalSelectionSuiteCountsOf(selection, catalog);
  const caseRunCount = draft.caseRuns?.length ?? 0;
  const isFollowUpLoading = followUpReference !== null && followUpQuery.isLoading;
  const isFollowUpEmpty = followUpReference !== null && !isFollowUpLoading && isEmptyEvalFollowUpSelection(followUpQuery.data);

  const setDraftValues = (values: Partial<EvalRunSelectionDraft>) => {
    setDraft((current) => ({ ...current, ...values }));
    setRefusal(null);
    setStartError(null);
  };
  const toggleIn = (list: readonly string[], value: string, isOn: boolean): string[] => (isOn ? [...new Set([...list, value])] : list.filter((item) => item !== value));

  const accountName = (accountId: number | null | undefined): string | null =>
    typeof accountId === "number" ? (describeAccount?.(accountId) ?? t("Account #%id%", { replacements: { id: String(accountId) } })) : null;

  const blockerText = (blocker: EvalStartBlocker): string => {
    switch (blocker.code) {
      case "already_running":
        return t("Locked while run #%id% is running.", { replacements: { id: String(activeRun?.id ?? "") } });
      case "eval_run_schema_missing":
        return blocker.message ?? t("The eval-run columns are missing in the database: a run cannot start here yet.");
      case "usage_log_off":
        return t("Start locked: the cost log is off.");
      case "nothing_selected":
        return t("Choose what should run.");
      case "estimate_pending":
        return estimateError ?? t("The estimate is being calculated.");
      case "nothing_to_run":
        return blocker.message ?? t("Nothing to run: every chosen case run is skipped here.");
      case "cap_missing":
        return t("Set a cap: without one no run starts.");
      case "cap_invalid":
        return t("The cap is not an amount in USD.");
      case "cap_above_maximum":
        return t("The cap is above the highest cap allowed here (%max%).", { replacements: { max: formatUsdAmount(maxCapInUSD ?? 0, locale) } });
      case "estimate_above_maximum_cap":
        return t("The estimate is above the highest cap allowed here (%max%). Choose fewer case runs.", { replacements: { max: formatUsdAmount(maxCapInUSD ?? 0, locale) } });
      case "cap_below_estimate":
        return t("The estimate is above the cap. Choose less, or raise the cap to at least %cover%.", { replacements: { cover: formatUsdAmount(capCheck.costToCoverInUSD, locale) } });
      default:
        return blocker.message ?? blocker.code;
    }
  };

  const describeSelection = (): string => {
    const cases = suiteCounts.reduce((total, suite) => total + suite.caseCount, 0);
    const suites = suiteCounts.map((suite) => `${suite.suiteName} (${formatUiNumber(suite.caseCount)})`).join(", ");
    const models = draft.caseRuns !== null ? "" : chosenModelNames.map(modelLabel).join(", ");
    if (draft.caseRuns !== null) return t("{count, plural, one {# case run: %suites%} other {# case runs: %suites%}}", { count: caseRunCount, replacements: { suites } });
    return t("{count, plural, one {# case on %models%: %suites%} other {# cases on %models%: %suites%}}", { count: cases, replacements: { models: models === "" ? t("the default model") : models, suites } });
  };

  const unitsDetail = (currentEstimate: AgentEvalRunEstimate): string => {
    const parts: string[] = [];
    if (units.assumed + units.default > 0) {
      parts.push(t("%assumed% of %total% case runs assumed", { replacements: { assumed: formatUiNumber(units.assumed + units.default), total: formatUiNumber(units.total) } }));
    } else if (units.total > 0) {
      parts.push(t("Every case run measured"));
    }
    if (typeof currentEstimate.rangeMinInUSD === "number" && typeof currentEstimate.rangeMaxInUSD === "number") {
      parts.push(
        t("range of %count% runs of this selection: %min% to %max%", {
          replacements: { count: formatUiNumber(currentEstimate.rangeRunCount ?? 0), min: formatUsdAmount(currentEstimate.rangeMinInUSD, locale), max: formatUsdAmount(currentEstimate.rangeMaxInUSD, locale) },
        }),
      );
    } else {
      parts.push(t("no range: this selection never ran"));
    }
    return parts.join(" · ");
  };

  const consequences = (currentEstimate: AgentEvalRunEstimate): string[] =>
    [
      t("Environment: %stage%", { replacements: { stage: stageLabel } }),
      (currentEstimate.estimatedSeconds ?? 0) > 0 ? t("About %duration%", { replacements: { duration: formatQualityDuration(currentEstimate.estimatedSeconds) } }) : "",
      (currentEstimate.writingCaseRuns ?? 0) > 0
        ? t("{count, plural, one {# case run writes to the database of this stage and restores its state afterwards.} other {# case runs write to the database of this stage and restore their state afterwards.}}", { count: currentEstimate.writingCaseRuns ?? 0 })
        : t("No case run writes."),
      (currentEstimate.skippedCaseRuns ?? 0) > 0
        ? `${t("{count, plural, one {# case run is skipped:} other {# case runs are skipped:}}", { count: currentEstimate.skippedCaseRuns ?? 0 })} ${currentEstimate.writeCasesRefusalReason ?? environment?.writeCasesRefusalReason ?? t("cases that write are not allowed here.")}`
        : "",
    ].filter((line) => line !== "");

  const confirmAndStart = async () => {
    if (estimate === null || capInUSD === null || blockers.length > 0) return;
    const shownEstimate = estimate;
    const confirmed = await confirm({
      title: t("Start this run?"),
      description: (
        <div data-slot="agent-eval-run-confirmation" className="space-y-3 text-sm">
          <p>{describeSelection()}</p>
          <p className="text-muted-foreground">{t("Every call goes through the application's model access and shows in the cost log afterwards.")}</p>
          <EvalCostBreakdown lines={costLines} agentName={agentName} describeModelName={describeModelName} totalDetail={unitsDetail(shownEstimate)} showBar={false} />
          <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
            {consequences(shownEstimate).map((line) => (
              <li key={line}>{line}</li>
            ))}
          </ul>
          <p>
            <span className="font-semibold">{t("Cap %cap%.", { replacements: { cap: formatUsdAmount(capInUSD, locale) } })}</span>{" "}
            {t("From this amount on no further case run starts. Running case runs are finished and can raise the total above it.")}
          </p>
        </div>
      ),
      confirmLabel: t("Start run · about %cost%", { replacements: { cost: formatUsdAmount(shownEstimate.costInUSD ?? 0, locale) } }),
      cancelLabel: t("Back", { context: "agent-eval-start" }),
    });
    if (!confirmed) return;
    setStartError(null);
    setRefusal(null);
    try {
      const response = await startRun({
        selection,
        maxCostInUSD: capInUSD,
        confirmedEstimatedCostInUSD: shownEstimate.costInUSD ?? 0,
        followUpOfEvalRunId: followUpQuery.data?.followUpOfEvalRunId ?? (followUpReference !== null && followUpReference.kind !== "CASE" ? followUpReference.evalRunId : null),
      }).unwrap();
      const evalRun = response.evalRun ?? null;
      setStartedRun(evalRun);
      if (evalRun !== null) onEvalRunStarted?.(evalRun);
    } catch (error) {
      const parsed = agentEvalRunStartRefusalOf(error);
      if (parsed.status === 409 || parsed.refusalCode === "eval_run_already_running") {
        setConflict(parsed);
        return;
      }
      if (parsed.estimate !== null) setEstimateState({ key: selectionKey, estimate: parsed.estimate });
      if (parsed.refusalCode !== null) setRefusal(parsed);
      else setStartError(parsed.message ?? normalizeDddError(error, t("The run could not be started.")).message);
    }
  };

  const activeFigures = evalRunProgressFiguresOf(activeRun);
  const activeRemaining = activeRun !== null ? evalRunRemainingSecondsOf(activeRun, Date.now()) : null;
  const activeRunHref = activeRun?.id !== undefined ? (buildEvalRunHref?.(activeRun.id) ?? null) : null;
  const startedRunHref = typeof startedRun?.id === "number" ? (buildEvalRunHref?.(startedRun.id) ?? null) : null;

  const visibleCases = useMemo(() => {
    const needle = caseSearch.trim().toLowerCase();
    const all = catalog.flatMap((suite) => wireElementsOf(suite.cases).map((catalogCase) => ({ suiteName: suite.suiteName ?? "", catalogCase })));
    const matching = needle === "" ? all : all.filter(({ suiteName, catalogCase }) => [catalogCase.caseId, catalogCase.skillName, suiteName].some((text) => typeof text === "string" && text.toLowerCase().includes(needle)));
    return { shown: matching.slice(0, CASE_PICKER_LIMIT), total: matching.length };
  }, [catalog, caseSearch]);

  return (
    <div data-slot="agent-eval-run-start-screen" className="space-y-4">
      <ScreenHead
        belowHeader={belowHeader}
        header={<PageHeader title={title ?? t("Start run", { context: "agent-eval-start" })} description={description ?? t("Choose what should run. The cost shows before you start.")} actions={headerActions} />}
      />

      {activeRun !== null && (
        <StatusCallout
          tone="warning"
          title={t("Run #%id% is already running.", { replacements: { id: String(activeRun.id ?? "") } })}
          description={[
            [
              typeof activeRun.suiteLabel === "string" && activeRun.suiteLabel !== "" ? activeRun.suiteLabel : "",
              activeFigures.planned > 0 ? t("%finished% of %planned% case runs finished", { replacements: { finished: formatUiNumber(activeFigures.finished), planned: formatUiNumber(activeFigures.planned) } }) : "",
              activeRemaining !== null ? t("about %duration% left", { replacements: { duration: formatQualityDuration(activeRemaining) } }) : "",
              activeRun.origin === "CONSOLE" ? t("started on the console") : accountName(activeRun.startedByAccountId) !== null ? t("started by %who%", { replacements: { who: accountName(activeRun.startedByAccountId) ?? "" } }) : "",
            ]
              .filter((part) => part !== "")
              .join(" · "),
            t("One run at a time per environment. You can prepare the selection and look at the cost; starting works as soon as it has ended."),
          ]
            .filter((part) => part !== "")
            .join(" ")}
          actions={
            activeRunHref !== null ? (
              <AdminHrefLink href={activeRunHref} linkComponent={linkComponent} className="text-sm font-medium">
                {t("View running run")}
              </AdminHrefLink>
            ) : undefined
          }
        />
      )}
      {environment?.usageLogEnabled === false && (
        <StatusCallout
          tone="destructive"
          title={t("Start locked: the cost log is off.")}
          description={t("Without the cost log a run measures only part of its cost, and the cap cannot hold. Switch the cost log on in the settings.")}
          actions={
            typeof usageLogSettingsHref === "string" && usageLogSettingsHref !== "" ? (
              <AdminHrefLink href={usageLogSettingsHref} linkComponent={linkComponent} className="text-sm font-medium">
                {t("To the settings")}
              </AdminHrefLink>
            ) : undefined
          }
        />
      )}
      {startedRun !== null && (
        <StatusCallout
          tone="success"
          title={t("Run #%id% was started.", { replacements: { id: String(startedRun.id ?? "") } })}
          description={t("A worker takes it in a moment; its page shows the progress.")}
          actions={
            startedRunHref !== null ? (
              <AdminHrefLink href={startedRunHref} linkComponent={linkComponent} className="text-sm font-medium">
                {t("View run")}
              </AdminHrefLink>
            ) : undefined
          }
        />
      )}
      {suitesQuery.isError && suitesQuery.data === undefined && <StatusCallout tone="destructive" title={t("The suites could not be loaded.")} description={normalizeDddError(suitesQuery.error, "").message} />}

      <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-4">
          <Card data-slot="agent-eval-start-selection" className="gap-0 py-0">
            <CardContent className="px-5 py-4">
              <StepHeading
                step={1}
                aside={draft.caseRuns === null && <SegmentedControl<EvalRunSelectionMode> aria-label={t("What should run?")} value={draft.mode} onValueChange={(mode) => setDraftValues({ mode })} options={MODE_OPTIONS} />}
              >
                {t("What should run?")}
              </StepHeading>
              {isFollowUpEmpty && (
                <div data-slot="agent-eval-start-follow-up-empty" className="mb-3 space-y-1 rounded-lg border border-border bg-muted/40 p-3 text-sm">
                  <p className="font-medium">
                    {followUpReference?.kind === "REPEAT"
                      ? t("Repeat of run #%id%", { replacements: { id: String(followUpReference.evalRunId) } })
                      : followUpReference?.kind === "REST"
                        ? t("Rest of run #%id%", { replacements: { id: String(followUpReference.evalRunId) } })
                        : t("Prepare repeat", { context: "agent-eval-run" })}
                  </p>
                  <EvalFollowUpEmptyReason response={followUpQuery.data} />
                </div>
              )}
              {isFollowUpLoading ? (
                <Skeleton className="h-16 w-full" />
              ) : draft.caseRuns !== null ? (
                <div data-slot="agent-eval-start-follow-up" className="space-y-2 rounded-lg border border-border bg-muted/40 p-3 text-sm">
                  <p className="font-medium">
                    {followUpReference?.kind === "REPEAT"
                      ? `${t("Repeat of run #%id%", { replacements: { id: String(followUpReference.evalRunId) } })} · `
                      : followUpReference?.kind === "REST"
                        ? `${t("Rest of run #%id%", { replacements: { id: String(followUpReference.evalRunId) } })} · `
                        : ""}
                    {t("{count, plural, one {# chosen case run} other {# chosen case runs}}", { count: caseRunCount })}
                  </p>
                  <p className="text-muted-foreground">{suiteCounts.map((suite) => `${suite.suiteName} (${formatUiNumber(suite.caseCount)})`).join(", ")}</p>
                  <Button type="button" variant="outline" size="sm" onClick={() => setDraftValues({ caseRuns: null })}>
                    {t("Choose freely instead")}
                  </Button>
                </div>
              ) : suitesQuery.data === undefined ? (
                <div className="space-y-2">
                  <Skeleton className="h-10 w-full" />
                  <Skeleton className="h-10 w-full" />
                </div>
              ) : draft.mode === "suites" ? (
                catalog.length === 0 ? (
                  <p className="py-4 text-sm text-muted-foreground">{t("No suite found.")}</p>
                ) : (
                  <ul className="grid gap-2 sm:grid-cols-2">
                    {catalog.map((suite) => {
                      const suiteName = suite.suiteName ?? "";
                      const id = `${idPrefix}-suite-${suiteName}`;
                      const isUnreadable = typeof suite.unreadableReason === "string" && suite.unreadableReason !== "";
                      return (
                        <li key={suiteName} data-slot="agent-eval-start-suite" data-suite={suiteName} className={cn("flex items-start gap-2.5 rounded-lg border border-border p-3", draft.suites.includes(suiteName) && "border-primary bg-tint")}>
                          <Checkbox id={id} checked={draft.suites.includes(suiteName)} disabled={isUnreadable} onCheckedChange={(checked) => setDraftValues({ suites: toggleIn(draft.suites, suiteName, checked === true) })} />
                          <Label htmlFor={id} className="block min-w-0 flex-1 cursor-pointer font-normal">
                            <span className="block font-mono text-sm font-semibold break-all">{suiteName}</span>
                            <span className="block text-xs text-muted-foreground">
                              {[
                                t("{count, plural, one {# case} other {# cases}}", { count: suite.caseCount ?? 0 }),
                                (suite.flavors ?? []).map((flavor) => (flavor === "judge" ? t("Rated conversation", { context: "agent-eval-flavor" }) : flavor === "call" ? t("Single shot", { context: "agent-eval-flavor" }) : flavor)).join(", "),
                                suite.isDefault === false ? t("not in the standard run") : "",
                                (suite.writingCaseCount ?? 0) > 0 ? t("{count, plural, one {# writes} other {# write}}", { count: suite.writingCaseCount ?? 0 }) : "",
                              ]
                                .filter((part) => part !== "")
                                .join(" · ")}
                            </span>
                            {isUnreadable && <span className="block text-xs text-destructive">{suite.unreadableReason}</span>}
                          </Label>
                        </li>
                      );
                    })}
                  </ul>
                )
              ) : (
                <div className="space-y-2">
                  <Input value={caseSearch} onChange={(event) => setCaseSearch(event.target.value)} placeholder={t("Search cases by id, skill or suite")} aria-label={t("Search cases by id, skill or suite")} />
                  <p className="text-xs text-muted-foreground">
                    {t("%selected% chosen · %shown% of %total% matching shown", { replacements: { selected: formatUiNumber(draft.caseIds.length), shown: formatUiNumber(visibleCases.shown.length), total: formatUiNumber(visibleCases.total) } })}
                  </p>
                  <ul className="max-h-80 divide-y divide-border overflow-y-auto rounded-lg border border-border">
                    {visibleCases.shown.map(({ suiteName, catalogCase }) => {
                      const caseId = catalogCase.caseId ?? "";
                      const id = `${idPrefix}-case-${suiteName}-${caseId}`;
                      return (
                        <li key={`${suiteName}:${caseId}`} data-slot="agent-eval-start-case" className="flex items-start gap-2.5 px-3 py-2">
                          <Checkbox id={id} checked={draft.caseIds.includes(caseId)} onCheckedChange={(checked) => setDraftValues({ caseIds: toggleIn(draft.caseIds, caseId, checked === true) })} />
                          <Label htmlFor={id} className="block min-w-0 flex-1 cursor-pointer font-normal">
                            <span className="block font-mono text-xs font-semibold break-all">{caseId}</span>
                            <span className="block text-xs text-muted-foreground">{[suiteName, catalogCase.skillName, catalogCase.writes === true ? t("writes", { context: "agent-eval-case" }) : ""].filter((part) => typeof part === "string" && part !== "").join(" · ")}</span>
                          </Label>
                        </li>
                      );
                    })}
                  </ul>
                </div>
              )}
              {draft.caseRuns === null && (
                <div className="mt-3 space-y-1">
                  <Label htmlFor={`${idPrefix}-skill`} className="text-xs text-muted-foreground">
                    {t("Only cases of one skill (optional)")}
                  </Label>
                  <Input id={`${idPrefix}-skill`} value={draft.skill} onChange={(event) => setDraftValues({ skill: event.target.value })} placeholder={t("Skill name")} className="max-w-sm" />
                </div>
              )}
            </CardContent>
          </Card>

          {draft.caseRuns === null && (
            <Card data-slot="agent-eval-start-models" className="gap-0 py-0">
              <CardContent className="px-5 py-4">
                <StepHeading step={2}>{t("On which models?")}</StepHeading>
                <ul className="grid gap-2 sm:grid-cols-2">
                  {modelChoices.map((modelName) => {
                    const id = `${idPrefix}-model-${modelName}`;
                    const isChosen = chosenModelNames.includes(modelName);
                    const agentLine = costLines.find((line) => line.part === "AGENT" && line.modelName === modelName) ?? null;
                    return (
                      <li key={modelName} data-slot="agent-eval-start-model" data-model={modelName} className={cn("flex items-start gap-2.5 rounded-lg border border-border p-3", isChosen && "border-primary bg-tint")}>
                        <Checkbox
                          id={id}
                          checked={isChosen}
                          onCheckedChange={(checked) => {
                            const next = toggleIn(chosenModelNames, modelName, checked === true);
                            setDraftValues({ modelNames: next.length === 1 && next[0] === defaultModelName ? [] : next });
                          }}
                        />
                        <Label htmlFor={id} className="block min-w-0 flex-1 cursor-pointer font-normal">
                          <span className="block text-sm font-semibold break-all">{modelLabel(modelName)}</span>
                          {modelName === defaultModelName && <span className="block text-xs text-muted-foreground">{t("Default model")}</span>}
                          {agentLine !== null && agentLine.unitCostInUSD !== null && (
                            <span className="block text-xs text-muted-foreground">
                              {t("≈ %unit% per case run for %agentName%", { replacements: { unit: formatUsdAmount(agentLine.unitCostInUSD, locale), agentName: agentName ?? t("Agent", { context: "agent-eval-cost-part" }) } })}
                              {" · "}
                              <span className={cn(agentLine.assumedCaseRuns + agentLine.defaultCaseRuns > 0 && "font-medium text-warning")}>
                                {t("%measured% measured, %assumed% assumed", { replacements: { measured: formatUiNumber(agentLine.measuredCaseRuns), assumed: formatUiNumber(agentLine.assumedCaseRuns + agentLine.defaultCaseRuns) } })}
                              </span>
                            </span>
                          )}
                        </Label>
                      </li>
                    );
                  })}
                </ul>
                <p className="mt-3 text-xs text-muted-foreground">
                  {t("Cost per case run for this selection. Measured: from the last 20 runs. Assumed: the model's mean in the same flavor.")}
                </p>
                {estimate !== null && (
                  <p className="mt-1 text-sm font-medium tabular-nums">
                    {t("{count, plural, one {# case run} other {# case runs}}", { count: estimate.plannedCaseRuns ?? 0 })}
                    {(estimate.skippedCaseRuns ?? 0) > 0 && `, ${t("{count, plural, one {# of them skipped} other {# of them skipped}}", { count: estimate.skippedCaseRuns ?? 0 })}`}
                  </p>
                )}
              </CardContent>
            </Card>
          )}

          {draft.caseRuns === null && suiteFlavors.length > 1 && (
            <Card data-slot="agent-eval-start-flavor" className="gap-0 py-0">
              <CardContent className="px-5 py-4">
                <StepHeading step={3}>{t("In which flavor?")}</StepHeading>
                <SegmentedControl<FlavorChoice> aria-label={t("In which flavor?")} value={draft.flavor === "" ? "both" : draft.flavor} onValueChange={(choice) => setDraftValues({ flavor: choice === "both" ? "" : choice })} options={FLAVOR_OPTIONS} />
                <ul className="mt-3 space-y-1 text-xs text-muted-foreground">
                  <li>
                    <span className="font-medium text-foreground">{t("Single shot", { context: "agent-eval-flavor" })}:</span> {t("one task, fixed checks, no judge. Cheap and fast.")}
                  </li>
                  <li>
                    <span className="font-medium text-foreground">{t("Rated conversation", { context: "agent-eval-flavor" })}:</span> {t("a simulated user leads the conversation, a judge rates it. Costs more per case run.")}
                  </li>
                </ul>
              </CardContent>
            </Card>
          )}

          <Card data-slot="agent-eval-start-cap" className="gap-0 py-0">
            <CardContent className="px-5 py-4">
              <StepHeading step={draft.caseRuns !== null ? 2 : suiteFlavors.length > 1 ? 4 : 3} aside={<span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium">{t("Required")}</span>}>
                {t("Cap for this run")}
              </StepHeading>
              <div className="flex flex-wrap items-center gap-2">
                <div className="flex items-center gap-2">
                  <Input
                    id={`${idPrefix}-cap`}
                    inputMode="decimal"
                    value={capText}
                    onChange={(event) => {
                      setCapText(event.target.value);
                      setRefusal(null);
                    }}
                    aria-label={t("Cap for this run")}
                    aria-invalid={capText.trim() !== "" && capInUSD === null}
                    className="w-32 text-right tabular-nums"
                    data-slot="agent-eval-start-cap-input"
                  />
                  <span className="text-sm text-muted-foreground">USD</span>
                </div>
                {presets.map((preset) => (
                  <Button key={preset.percentAboveEstimate} type="button" variant="outline" size="sm" data-slot="agent-eval-start-cap-preset" onClick={() => setCapText(preset.capInUSD.toFixed(2))}>
                    {t("+%share% · %cap%", { replacements: { share: formatShare(preset.percentAboveEstimate / 100, locale), cap: formatUsdAmount(preset.capInUSD, locale) } })}
                  </Button>
                ))}
              </div>
              <p className="mt-2 text-xs text-muted-foreground">
                {t("From this amount on no further case run starts. Running case runs are finished and can raise the total above it. The cap must cover at least the estimate.")}
                {maxCapInUSD !== null && (
                  <span data-slot="agent-eval-start-cap-maximum">
                    {" "}
                    {t("Highest cap allowed here: %max%.", { replacements: { max: formatUsdAmount(maxCapInUSD, locale) } })}
                  </span>
                )}
              </p>
            </CardContent>
          </Card>

          {draft.caseRuns === null && suiteFlavors.includes("judge") && modelChoices.length > 0 && (
            <Card data-slot="agent-eval-start-settings" className="gap-0 py-0">
              <CardContent className="grid gap-3 px-5 py-4 sm:grid-cols-2">
                <div className="sm:col-span-2">
                  <StepHeading step={suiteFlavors.length > 1 ? 5 : 4}>{t("Further settings")}</StepHeading>
                </div>
                {(["judgeModelName", "driverModelName"] as const).map((name) => {
                  const fallback = name === "judgeModelName" ? environment?.defaultJudgeModelName : environment?.defaultDriverModelName;
                  return (
                    <div key={name} className="space-y-1">
                      <Label htmlFor={`${idPrefix}-${name}`} className="text-xs text-muted-foreground">
                        {name === "judgeModelName" ? t("Judge", { context: "agent-eval-cost-part" }) : t("Simulated user", { context: "agent-eval-cost-part" })}
                      </Label>
                      <Select value={draft[name] === "" ? DEFAULT_OPTION : draft[name]} onValueChange={(value) => setDraftValues({ [name]: value === DEFAULT_OPTION ? "" : value })}>
                        <SelectTrigger id={`${idPrefix}-${name}`} className="w-full">
                          <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value={DEFAULT_OPTION}>{typeof fallback === "string" && fallback !== "" ? t("Default (%model%)", { replacements: { model: modelLabel(fallback) } }) : t("Default", { context: "agent-eval-start" })}</SelectItem>
                          {modelChoices.map((modelName) => (
                            <SelectItem key={modelName} value={modelName}>
                              {modelLabel(modelName)}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  );
                })}
              </CardContent>
            </Card>
          )}
        </div>

        <Card data-slot="agent-eval-start-estimate" className="gap-0 py-0 lg:sticky lg:top-4">
          <CardContent className="space-y-4 px-5 py-4">
            <div>
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="text-base font-semibold">{t("What this run costs")}</h2>
                <span className="text-xs text-muted-foreground">{t("Environment: %stage%", { replacements: { stage: stageLabel } })}</span>
              </div>
              <p className="text-xs text-muted-foreground">{t("Calculated before anything starts. Each line: who runs, how often, what it costs.")}</p>
            </div>
            {!hasSelection ? (
              <p className="py-6 text-center text-sm text-muted-foreground">{t("Choose what should run.")}</p>
            ) : estimate === null ? (
              estimateError !== null ? (
                <StatusCallout size="compact" tone="destructive" title={t("The estimate could not be calculated.")} description={estimateError} />
              ) : (
                <div className="space-y-2" data-slot="agent-eval-start-estimate-loading">
                  <Skeleton className="h-8 w-full" />
                  <Skeleton className="h-8 w-full" />
                  <Skeleton className="h-8 w-full" />
                </div>
              )
            ) : (
              <>
                {estimate.isHistoryReadable === false && (
                  <StatusCallout
                    size="compact"
                    tone="warning"
                    title={t("The measurements of former runs cannot be read right now.")}
                    description={t("Fallback estimate: %runs% case runs × %unit% default = %cost%. A start needs a cap of at least that.", {
                      replacements: { runs: formatUiNumber(evalStartedCaseRunsOf(estimate)), unit: formatUsdAmount(estimate.defaultCaseRunCostInUSD ?? environment?.defaultCaseRunCostInUSD ?? 0, locale), cost: formatUsdAmount(estimate.costInUSD ?? 0, locale) },
                    })}
                  />
                )}
                <EvalCostBreakdown lines={costLines} agentName={agentName} describeModelName={describeModelName} totalDetail={unitsDetail(estimate)} />
                <EvalCapMeter
                  valueInUSD={evalCostToCoverOf(estimate)}
                  capInUSD={capInUSD}
                  label={t("Estimate against the cap")}
                  footnote={capCheck.isCovered ? t("The headroom holds as long as no running case run raises the total above it.") : undefined}
                />
                {capCheck.capInUSD !== null && !capCheck.isCovered && (
                  <StatusCallout
                    size="compact"
                    tone="destructive"
                    title={t("The estimate is above the cap.")}
                    description={t("The cap covers %share% of the estimated cost; after that no case run starts. Choose less, or raise the cap to at least %cover%.", {
                      replacements: { share: formatShare(capCheck.coverShare, locale), cover: formatUsdAmount(capCheck.costToCoverInUSD, locale) },
                    })}
                  />
                )}
                <div className="space-y-1 text-xs text-muted-foreground" data-slot="agent-eval-start-sources">
                  <p className="font-medium text-foreground">{t("Where the numbers come from")}</p>
                  {units.measured > 0 && <p>{t("{count, plural, one {# case run measured, from the last 20 runs.} other {# case runs measured, from the last 20 runs.}}", { count: units.measured })}</p>}
                  {units.assumed > 0 && <p className="font-medium text-warning">{t("{count, plural, one {# case run assumed: the model's mean in the same flavor.} other {# case runs assumed: the model's mean in the same flavor.}}", { count: units.assumed })}</p>}
                  {units.default > 0 && (
                    <p className="font-medium text-warning">
                      {t("{count, plural, one {# case run at the default unit of %unit%: no measurement yet.} other {# case runs at the default unit of %unit%: no measurement yet.}}", {
                        count: units.default,
                        replacements: { unit: formatUsdAmount(estimate.defaultCaseRunCostInUSD ?? environment?.defaultCaseRunCostInUSD ?? 0, locale) },
                      })}
                    </p>
                  )}
                  {consequences(estimate).slice(1).map((line) => (
                    <p key={line}>{line}</p>
                  ))}
                </div>
              </>
            )}

            {refusal !== null && (
              <StatusCallout
                size="compact"
                tone="destructive"
                title={refusal.refusalCode === "estimate_changed" ? t("The estimate changed. Check it and confirm again.") : t("The run was not started.")}
                description={refusal.message ?? undefined}
              />
            )}
            {startError !== null && <StatusCallout size="compact" tone="destructive" title={t("The run could not be started.")} description={startError} />}
            {blockers.length > 0 && hasSelection && (
              <ul data-slot="agent-eval-start-blockers" className="space-y-1 text-sm">
                {blockers.map((blocker) => (
                  <li key={blocker.code} data-blocker={blocker.code} className="flex gap-2 text-muted-foreground">
                    <span aria-hidden>•</span>
                    <span>{blockerText(blocker)}</span>
                  </li>
                ))}
              </ul>
            )}
            <Button type="button" className="w-full" data-slot="agent-eval-start-continue" disabled={blockers.length > 0 || startState.isLoading} onClick={() => void confirmAndStart()}>
              <Play aria-hidden />
              {t("Continue to confirmation")}
            </Button>
          </CardContent>
        </Card>
      </div>
      {dialog}
    </div>
  );
};
