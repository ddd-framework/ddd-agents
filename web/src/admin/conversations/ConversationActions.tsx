import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { FormDialog } from "@mgamadeus/ddd-admin-ui/form";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { notify, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { type MoreActionItem, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Label, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Switch, Textarea } from "@mgamadeus/ddd-admin-ui/primitives";
import { Ban, MessageSquarePlus, SlidersHorizontal, Square } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useId, useMemo, useState } from "react";
import { createTraceFormat } from "../../chat/trace/trace-format";
import { CodeBlock } from "../blocks/CodeBlock";
import { DetailModal } from "../blocks/DetailModal";
import { Disclosure } from "../blocks/Disclosure";
import type { AgentInspectApi } from "./agent-inspect-api";
import type { AgentInspectRunSettingsOverride, AgentInspectStep, AgentInspectToolCallReplay } from "./agent-inspect-types";
import type { AgentInspectActions } from "./inspect-scope";

/** The model the conversation is configured with (no override sent). */
const CONFIGURED_MODEL = "";
/** A run setting the dialog leaves as it is. */
const UNCHANGED = "unchanged";

const SETTING_CONTEXT = "agent-run-setting";

/** The choices of the decision model's reasoning effort. */
const DECISION_EFFORT_LABELS: Readonly<Record<string, string>> = {
  inherit: m("as the agent's own", { context: "agent-run-setting" }),
  off: m("off", { context: "agent-run-setting" }),
  low: m("low", { context: "agent-run-setting" }),
  medium: m("medium", { context: "agent-run-setting" }),
  high: m("high", { context: "agent-run-setting" }),
};

/** The kill switch of the decision model, as a choice of the run settings dialog. */
const DECISION_MODEL_SWITCH_LABELS: Readonly<Record<string, string>> = {
  switchedOff: m("off: the rules decide alone", { context: "agent-run-setting" }),
  asConfigured: m("on, as configured", { context: "agent-run-setting" }),
};

/** The choices of the wire API the agent's model calls go over. */
const WIRE_API_LABELS: Readonly<Record<string, string>> = {
  inherit: m("as the model's own", { context: "agent-run-setting" }),
  chatCompletions: m("chat completions", { context: "agent-run-setting" }),
  responses: m("responses", { context: "agent-run-setting" }),
  messages: m("messages", { context: "agent-run-setting" }),
};

interface DriveRequest {
  truncateFromIndex?: number;
  truncateLabel?: string;
  /** The message the dialog opens with (running a turn again starts from the message that started it). */
  initialMessage?: string;
}

interface DriveDialogProps {
  api: AgentInspectApi;
  conversationId: number;
  request: DriveRequest | null;
  onClose: () => void;
  writesAllowed: boolean;
  selectableModelNames: readonly string[];
  configuredModelName: string | null;
}

/** The dialog that writes a message into the conversation as an admin and runs the turn. */
const DriveDialog = ({ api, conversationId, request, onClose, writesAllowed, selectableModelNames, configuredModelName }: DriveDialogProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const [drive, driveState] = api.useDriveMutation();
  const [message, setMessage] = useState("");
  const [modelName, setModelName] = useState(CONFIGURED_MODEL);
  const [budgetBypass, setBudgetBypass] = useState(false);
  const [decisionModelOff, setDecisionModelOff] = useState(false);
  const [decisionEffort, setDecisionEffort] = useState(UNCHANGED);
  const [wireApi, setWireApi] = useState(UNCHANGED);
  const messageId = useId();
  const modelId = useId();
  const budgetId = useId();
  const decisionOffId = useId();
  const decisionEffortId = useId();
  const wireApiId = useId();
  const isBranch = request?.truncateFromIndex !== undefined;
  const initialMessage = request?.initialMessage;
  useEffect(() => {
    if (initialMessage !== undefined) setMessage(initialMessage);
  }, [initialMessage]);

  const reset = () => {
    setMessage("");
    setModelName(CONFIGURED_MODEL);
    setBudgetBypass(false);
    setDecisionModelOff(false);
    setDecisionEffort(UNCHANGED);
    setWireApi(UNCHANGED);
  };
  const close = () => {
    reset();
    onClose();
  };

  const submit = async () => {
    const text = message.trim();
    if (text === "" || request === null) return;
    const runSettingsOverride: AgentInspectRunSettingsOverride = {};
    if (decisionModelOff) runSettingsOverride.decisionModelOff = true;
    if (decisionEffort !== UNCHANGED) runSettingsOverride.decisionModelReasoningEffort = decisionEffort;
    if (wireApi !== UNCHANGED) runSettingsOverride.agentWireApi = wireApi;
    const effects = [
      isBranch
        ? t("Every message from position %index% on leaves the context first (they stay stored, marked as truncated).", { replacements: { index: request.truncateFromIndex ?? 0 } })
        : null,
      t("Your message is written into conversation #%id% as the platform, and the agent answers it as the account of the conversation.", { replacements: { id: conversationId } }),
      modelName !== CONFIGURED_MODEL ? t("The turn runs on %model%.", { replacements: { model: modelName } }) : null,
      budgetBypass ? t("The budget of the account is not checked for this turn.") : null,
      Object.keys(runSettingsOverride).length > 0 ? t("The run settings you changed stay on the conversation.") : null,
    ].filter((effect): effect is string => effect !== null);
    const isConfirmed = await confirm({
      title: isBranch ? t("Branch the conversation and continue as admin?") : t("Continue the conversation as admin?"),
      description: (
        <ul className="list-disc space-y-1 pl-4 text-left">
          {effects.map((effect) => (
            <li key={effect}>{effect}</li>
          ))}
        </ul>
      ),
      confirmLabel: t("Write and run"),
      confirmVariant: isBranch ? "destructive" : "default",
    });
    if (!isConfirmed) return;
    try {
      await drive({
        conversationId,
        message: text,
        ...(modelName !== CONFIGURED_MODEL ? { aiModelName: modelName } : {}),
        ...(budgetBypass ? { budgetBypass: true } : {}),
        ...(request.truncateFromIndex !== undefined ? { truncateFromIndex: request.truncateFromIndex } : {}),
        ...(Object.keys(runSettingsOverride).length > 0 ? { runSettingsOverride } : {}),
      }).unwrap();
      notify.success(t("The message was written; the turn runs."));
      close();
    } catch (error) {
      notify.error(normalizeDddError(error, t("The message could not be written.")).message);
    }
  };

  const settingSelect = (id: string, label: string, value: string, onChange: (value: string) => void, labels: Readonly<Record<string, string>>) => (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Select value={value} onValueChange={onChange}>
        <SelectTrigger id={id} className="w-full">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={UNCHANGED}>{t("leave as it is", { context: "agent-run-setting" })}</SelectItem>
          {Object.entries(labels).map(([choice, choiceLabel]) => (
            <SelectItem key={choice} value={choice}>
              {t(choiceLabel, { context: SETTING_CONTEXT })}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  );

  return (
    <FormDialog
      open={request !== null}
      onOpenChange={(open) => !open && close()}
      title={isBranch ? t("Branch from here and continue as admin") : t("Continue as admin")}
      description={
        isBranch
          ? t("Truncates conversation #%id% from %label% (position %index%) and writes your message in its place.", {
              replacements: { id: conversationId, label: request?.truncateLabel ?? "", index: request?.truncateFromIndex ?? 0 },
            })
          : t("Writes a message into conversation #%id% and runs the agent's turn.", { replacements: { id: conversationId } })
      }
      submitLabel={t("Write and run")}
      pendingLabel={t("Writing…")}
      isPending={driveState.isLoading}
      isDirty={message.trim() !== ""}
      submitDisabled={!writesAllowed || message.trim() === ""}
      submitVariant={isBranch ? "destructive" : "default"}
      submitOnEnter={false}
      className="sm:max-w-xl"
      data-testid="agent-inspect-drive-dialog"
      onSubmit={() => submit()}
    >
      <div className="grid gap-4">
        {!writesAllowed ? <StatusCallout size="compact" tone="info" title={t("Writes are locked in this environment.")} /> : null}
        <div className="grid gap-1.5">
          <Label htmlFor={messageId}>{t("Message", { context: "agent-drive" })}</Label>
          <Textarea id={messageId} value={message} onChange={(event) => setMessage(event.target.value)} rows={5} required placeholder={t("What the agent should do next")} />
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor={modelId}>{t("Model", { context: "agent-drive" })}</Label>
          <Select value={modelName === CONFIGURED_MODEL ? UNCHANGED : modelName} onValueChange={(value) => setModelName(value === UNCHANGED ? CONFIGURED_MODEL : value)}>
            <SelectTrigger id={modelId} className="w-full">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={UNCHANGED}>
                {configuredModelName ? t("as configured (%model%)", { replacements: { model: configuredModelName } }) : t("as configured", { context: "agent-drive" })}
              </SelectItem>
              {selectableModelNames.map((selectableModelName) => (
                <SelectItem key={selectableModelName} value={selectableModelName}>
                  {selectableModelName}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex items-start gap-3">
          <Switch id={budgetId} checked={budgetBypass} onCheckedChange={setBudgetBypass} />
          <div className="grid gap-0.5">
            <Label htmlFor={budgetId}>{t("Lift the budget for this turn")}</Label>
            <span className="text-xs text-muted-foreground">{t("The turn runs even when the account's budget is used up.")}</span>
          </div>
        </div>
        <Disclosure title={t("Run settings")} meta={<Tag size="sm">{t("stay on the conversation")}</Tag>}>
          <div className="grid gap-3 pt-2">
            <div className="flex items-start gap-3">
              <Switch id={decisionOffId} checked={decisionModelOff} onCheckedChange={setDecisionModelOff} />
              <div className="grid gap-0.5">
                <Label htmlFor={decisionOffId}>{t("Decision model off")}</Label>
                <span className="text-xs text-muted-foreground">{t("No side decision is asked of a second model; the rules decide alone.")}</span>
              </div>
            </div>
            {settingSelect(decisionEffortId, t("Reasoning effort of the decision model"), decisionEffort, setDecisionEffort, DECISION_EFFORT_LABELS)}
            {settingSelect(wireApiId, t("Wire API of the agent's model calls"), wireApi, setWireApi, WIRE_API_LABELS)}
          </div>
        </Disclosure>
      </div>
    </FormDialog>
  );
};

interface RunSettingsDialogProps {
  api: AgentInspectApi;
  conversationId: number;
  open: boolean;
  onClose: () => void;
  writesAllowed: boolean;
}

/** The dialog that sets run settings on the conversation alone, without writing a message (they count from its next turn). */
const RunSettingsDialog = ({ api, conversationId, open, onClose, writesAllowed }: RunSettingsDialogProps) => {
  const { t } = useTranslate();
  const [saveRunSettings, saveState] = api.useRunSettingsMutation();
  const [decisionModelOff, setDecisionModelOff] = useState(UNCHANGED);
  const [decisionEffort, setDecisionEffort] = useState(UNCHANGED);
  const [wireApi, setWireApi] = useState(UNCHANGED);
  const decisionOffId = useId();
  const decisionEffortId = useId();
  const wireApiId = useId();
  const runSettingsOverride: AgentInspectRunSettingsOverride = {};
  if (decisionModelOff !== UNCHANGED) runSettingsOverride.decisionModelOff = decisionModelOff === "switchedOff";
  if (decisionEffort !== UNCHANGED) runSettingsOverride.decisionModelReasoningEffort = decisionEffort;
  if (wireApi !== UNCHANGED) runSettingsOverride.agentWireApi = wireApi;
  const hasChange = Object.keys(runSettingsOverride).length > 0;
  const close = () => {
    setDecisionModelOff(UNCHANGED);
    setDecisionEffort(UNCHANGED);
    setWireApi(UNCHANGED);
    onClose();
  };
  const submit = async () => {
    if (!hasChange) return;
    try {
      await saveRunSettings({ conversationId, runSettingsOverride }).unwrap();
      notify.success(t("The run settings were saved; they count from the next turn."));
      close();
    } catch (error) {
      notify.error(normalizeDddError(error, t("The run settings could not be saved.")).message);
    }
  };
  const select = (id: string, label: string, value: string, onChange: (value: string) => void, labels: Readonly<Record<string, string>>) => (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Select value={value} onValueChange={onChange}>
        <SelectTrigger id={id} className="w-full">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={UNCHANGED}>{t("leave as it is", { context: "agent-run-setting" })}</SelectItem>
          {Object.entries(labels).map(([choice, choiceLabel]) => (
            <SelectItem key={choice} value={choice}>
              {t(choiceLabel, { context: SETTING_CONTEXT })}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  );
  return (
    <FormDialog
      open={open}
      onOpenChange={(isOpen) => !isOpen && close()}
      title={t("Run settings of the conversation")}
      description={t("Sets run settings on conversation #%id% without writing a message. They count from its next turn and stay on the conversation.", {
        replacements: { id: conversationId },
      })}
      submitLabel={t("Save the run settings")}
      pendingLabel={t("Saving…")}
      isPending={saveState.isLoading}
      isDirty={hasChange}
      submitDisabled={!writesAllowed || !hasChange}
      className="sm:max-w-lg"
      data-testid="agent-inspect-run-settings-dialog"
      onSubmit={() => submit()}
    >
      <div className="grid gap-3">
        {!writesAllowed ? <StatusCallout size="compact" tone="info" title={t("Writes are locked in this environment.")} /> : null}
        {select(decisionOffId, t("Decision model off"), decisionModelOff, setDecisionModelOff, DECISION_MODEL_SWITCH_LABELS)}
        {select(decisionEffortId, t("Reasoning effort of the decision model"), decisionEffort, setDecisionEffort, DECISION_EFFORT_LABELS)}
        {select(wireApiId, t("Wire API of the agent's model calls"), wireApi, setWireApi, WIRE_API_LABELS)}
      </div>
    </FormDialog>
  );
};

/** The answer of a tool call run again, beside what was stored. */
const ReplayResultModal = ({ replay, onClose }: { replay: AgentInspectToolCallReplay | null; onClose: () => void }) => {
  const { t } = useTranslate();
  const format = useMemo(() => createTraceFormat(), []);
  return (
    <DetailModal
      open={replay !== null}
      onOpenChange={(open) => !open && onClose()}
      title={t("Answer of %tool% now", { replacements: { tool: replay?.toolName ?? t("the tool") } })}
      description={t("The tool ran again with the stored arguments. Nothing of this run is stored.")}
      copyText={replay?.result ?? ""}
      showViewControl={false}
    >
      {replay !== null ? (
        <div className="flex flex-col gap-3" data-testid="agent-inspect-replay-result">
          <div className="flex flex-wrap items-center gap-1.5">
            {replay.isError ? <StatusBadge tone="danger" label={t("the tool answered an error")} /> : null}
            {replay.isSameAsStoredResult === true ? <StatusBadge tone="success" label={t("same as the stored result")} /> : null}
            {replay.isSameAsStoredResult === false ? <StatusBadge tone="warning" label={t("differs from the stored result")} /> : null}
            {replay.durationMs != null ? <Tag>{format.duration(replay.durationMs)}</Tag> : null}
            {replay.resultChars != null ? <Tag>{t("%count% characters", { replacements: { count: formatUiNumber(replay.resultChars) } })}</Tag> : null}
            {replay.isResultCut ? <Tag>{t("shortened", { context: "agent-inspect" })}</Tag> : null}
          </div>
          {replay.argumentsJson ? <CodeBlock code={replay.argumentsJson} language="json" caption={t("Arguments", { context: "agent-inspect" })} /> : null}
          <CodeBlock code={replay.result ?? ""} caption={t("Result", { context: "agent-inspect" })} />
        </div>
      ) : null}
    </DetailModal>
  );
};

export interface UseConversationActionsOptions {
  api: AgentInspectApi;
  conversationId: number;
  /** False: no action is offered at all (the reader may not drive conversations). */
  isDriveAllowed: boolean;
  /** False: the controls show, disabled. */
  writesAllowed: boolean;
  selectableModelNames: readonly string[];
  configuredModelName: string | null;
  /** A turn runs (or is queued, or waits for sub-agents): stop and cancel are offered. */
  isRunActive: boolean;
}

export interface ConversationActionsResult {
  /** Null when the reader may not drive conversations. */
  actions: AgentInspectActions | null;
  /** The buttons of the page header while a turn runs: stop, cancel. */
  headerActions: ReactNode;
  /** The entries of the header's "…" menu: continue as admin, run settings. Empty when the reader may not drive. */
  menuItems: MoreActionItem[];
  /** The dialogs of the actions; render once. */
  dialogs: ReactNode;
}

/**
 * The admin actions on one conversation: continue as admin (optionally from an earlier position), truncate, run a
 * reading tool call again, stop the running turn, cancel the run. Every action names its effect in a confirmation
 * before it runs; the drive mutations refresh the conversation's reads through their cache tags.
 */
export const useConversationActions = ({
  api,
  conversationId,
  isDriveAllowed,
  writesAllowed,
  selectableModelNames,
  configuredModelName,
  isRunActive,
}: UseConversationActionsOptions): ConversationActionsResult => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const [truncate] = api.useTruncateMutation();
  const [replayToolCall] = api.useReplayToolCallMutation();
  const [cancelRun, cancelState] = api.useCancelRunMutation();
  const [stopRun, stopState] = api.useStopRunMutation();
  const [driveRequest, setDriveRequest] = useState<DriveRequest | null>(null);
  const [replay, setReplay] = useState<AgentInspectToolCallReplay | null>(null);
  const [isRunSettingsOpen, setIsRunSettingsOpen] = useState(false);

  const truncateFrom = useCallback(
    async (fromIndex: number, label: string) => {
      const isConfirmed = await confirm({
        title: t("Truncate from %label%?", { replacements: { label } }),
        description: t(
          "Every message of conversation #%id% from position %index% on, and the sub-agents they started, leaves the context. The rows stay stored and show with \"Truncated rows\"; the model no longer reads them.",
          { replacements: { id: conversationId, index: fromIndex } },
        ),
        confirmLabel: t("Truncate"),
        confirmVariant: "destructive",
      });
      if (!isConfirmed) return;
      try {
        const answer = await truncate({ conversationId, fromIndex }).unwrap();
        notify.success(t("{count, plural, one {# message truncated} other {# messages truncated}}", { count: answer.truncatedMessageCount ?? 0 }));
      } catch (error) {
        notify.error(normalizeDddError(error, t("The conversation could not be truncated.")).message);
      }
    },
    [confirm, conversationId, t, truncate],
  );

  const replayStep = useCallback(
    async (step: AgentInspectStep) => {
      if (step.messageId === null) return;
      const isConfirmed = await confirm({
        title: t("Run %tool% again?", { replacements: { tool: step.toolName ?? t("the tool") } }),
        description: t("The tool runs now with the stored arguments, as the account of the conversation. It only reads; its answer is shown and not stored."),
        confirmLabel: t("Run again"),
      });
      if (!isConfirmed) return;
      const pendingToast = notify.loading(t("The tool runs…"));
      try {
        const answer = await replayToolCall({ conversationId, messageId: step.messageId }).unwrap();
        setReplay(answer.replay ?? {});
      } catch (error) {
        notify.error(normalizeDddError(error, t("The tool call could not be run again.")).message);
      } finally {
        notify.dismiss(pendingToast);
      }
    },
    [confirm, conversationId, replayToolCall, t],
  );

  const stop = async () => {
    const isConfirmed = await confirm({
      title: t("Stop the running turn?"),
      description: t("The turn of conversation #%id% ends at its next step. The conversation stays open and can be continued.", { replacements: { id: conversationId } }),
      confirmLabel: t("Stop the turn"),
      confirmVariant: "destructive",
    });
    if (!isConfirmed) return;
    try {
      await stopRun({ conversationId }).unwrap();
      notify.success(t("The turn is asked to stop."));
    } catch (error) {
      notify.error(normalizeDddError(error, t("The turn could not be stopped.")).message);
    }
  };

  const cancel = async () => {
    const isConfirmed = await confirm({
      title: t("Cancel the run?"),
      description: t("The live run of conversation #%id% and the runs of its sub-agents are cancelled, and the conversation is closed.", { replacements: { id: conversationId } }),
      confirmLabel: t("Cancel the run"),
      cancelLabel: t("Keep it running"),
      confirmVariant: "destructive",
    });
    if (!isConfirmed) return;
    try {
      await cancelRun({ conversationId }).unwrap();
      notify.success(t("The run was cancelled."));
    } catch (error) {
      notify.error(normalizeDddError(error, t("The run could not be cancelled.")).message);
    }
  };

  const actions = useMemo(
    (): AgentInspectActions | null =>
      isDriveAllowed
        ? {
            writesAllowed,
            openDrive: (options) =>
              setDriveRequest({ truncateFromIndex: options?.truncateFromIndex, truncateLabel: options?.truncateLabel, initialMessage: options?.initialMessage }),
            truncateFrom: (fromIndex, label) => void truncateFrom(fromIndex, label),
            replayToolCall: (step) => void replayStep(step),
          }
        : null,
    [isDriveAllowed, writesAllowed, truncateFrom, replayStep],
  );

  if (!isDriveAllowed) return { actions: null, headerActions: null, menuItems: [], dialogs: null };
  const lockedTitle = writesAllowed ? undefined : t("Writes are locked in this environment.");
  return {
    actions,
    headerActions: isRunActive ? (
      <>
        <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || stopState.isLoading} title={lockedTitle} onClick={() => void stop()} data-testid="agent-inspect-stop">
          <Square />
          {t("Stop turn")}
        </Button>
        <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || cancelState.isLoading} title={lockedTitle} onClick={() => void cancel()} data-testid="agent-inspect-cancel">
          <Ban />
          {t("Cancel run")}
        </Button>
      </>
    ) : null,
    menuItems: [
      { id: "drive", label: t("Continue as admin"), icon: <MessageSquarePlus />, onSelect: () => setDriveRequest({}), disabled: !writesAllowed },
      { id: "runSettings", label: t("Run settings…"), icon: <SlidersHorizontal />, onSelect: () => setIsRunSettingsOpen(true), disabled: !writesAllowed },
    ],
    dialogs: (
      <>
        <DriveDialog
          api={api}
          conversationId={conversationId}
          request={driveRequest}
          onClose={() => setDriveRequest(null)}
          writesAllowed={writesAllowed}
          selectableModelNames={selectableModelNames}
          configuredModelName={configuredModelName}
        />
        <RunSettingsDialog api={api} conversationId={conversationId} open={isRunSettingsOpen} onClose={() => setIsRunSettingsOpen(false)} writesAllowed={writesAllowed} />
        <ReplayResultModal replay={replay} onClose={() => setReplay(null)} />
      </>
    ),
  };
};
