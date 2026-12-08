import { type ReactNode, useCallback, useEffect, useMemo, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationDecisionLayerStatus } from "../../contract/conversation";
import { classNames } from "../../provider/class-names";
import { Checkbox, Select, Tabs } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import {
  AGENT_ADMIN_SETTING_CHOICES,
  countAgentAdminActiveOverrides,
  resetAgentAdminSettings,
  updateAgentAdminSettings,
  useAgentAdminSettings,
  type AgentAdminSettingName,
  type AgentAdminSettings,
} from "./agent-admin-settings";
import styles from "./agent-admin-settings.module.scss";

/** A model the override offers: its name (what is sent), its label and a line under it (tier, price, speed). */
export interface AgentAdminSettingsModel {
  name: string;
  /** Shown as it comes; default the name. */
  label?: string;
  /** Shown as it comes under the picked model and as the option's title. */
  description?: string | null;
}

/** The built-in sections of the admin tab, in their order. */
export type AgentAdminSettingsSectionId = "display" | "overrides" | "decisionLayer";

/** A section of the host in the admin tab (its own switches, a link to its admin console). */
export interface AgentAdminSettingsSection {
  /** The section's id; never one of the built-in ids. */
  id: string;
  /** The heading, shown as it comes (the host translates it). */
  title: string;
  content: ReactNode;
  /** Where the section sits among the sections shown (0 = first); default after them. */
  position?: number;
}

/** What the admin tab can hide: one setting by its name, or the decision-layer section. */
export type AgentAdminSettingsHiddenName = AgentAdminSettingName | "decisionLayer";

/** The reads the admin tab uses: the conversation read (its decision layer) and the model list. */
export type AgentAdminSettingsClient = Pick<AgentsConversationClient, "getConversationMetadata" | "getSelectableModels">;

export interface AgentAdminSettingsPaneProps {
  /** The shown conversation; null before the first message (the decision layer is resolved once it exists). */
  conversationId: number | null;
  /** Default the conversation client of the chat around. */
  client?: AgentAdminSettingsClient | null;
  /**
   * The models the override offers. Default: the client's `getSelectableModels` (the customer's picker list); an admin
   * may run any agent-eligible model, so a host with an admin list passes it here.
   */
  models?: readonly AgentAdminSettingsModel[] | null;
  /** Settings (by name) and the section `decisionLayer` the tab does not show; a hidden setting is set back to its default. */
  hiddenSettings?: readonly AgentAdminSettingsHiddenName[];
  /** The host's sections, placed by `position` among the built-in ones. */
  extraSections?: readonly AgentAdminSettingsSection[];
  /** The decision layer when the host has it; default: read with `getConversationMetadata` (only an admin's read carries it). */
  decisionLayer?: ConversationDecisionLayerStatus | null;
  /** A value that changes when the decision layer should be read again (e.g. after a sent message). */
  refreshKey?: unknown;
  className?: string;
}

type ChoiceSettingName = keyof typeof AGENT_ADMIN_SETTING_CHOICES;

/** The words of every value of a row; a host translates them through its texts. */
const CHOICE_LABELS: Readonly<Record<string, string>> = {
  inherit: textKey("Inherit"),
  on: textKey("On"),
  off: textKey("Off"),
  yes: textKey("Yes"),
  no: textKey("No"),
  low: textKey("Low"),
  medium: textKey("Medium"),
  high: textKey("High"),
  deterministicCounter: textKey("Deterministic counter"),
  decisionModel: textKey("Decision model"),
  counterThenDecisionModel: textKey("Counter, then decision model"),
};

/** The display toggles, in their order. */
const DISPLAY_SETTINGS: ReadonlyArray<{ name: AgentAdminSettingName; label: string }> = [
  { name: "showToolCalls", label: textKey("Tool calls") },
  { name: "showDelegations", label: textKey("Sub-agents") },
  { name: "showTokens", label: textKey("Tokens") },
  { name: "showCost", label: textKey("Cost") },
  { name: "showRequestSnapshot", label: textKey("What the model saw") },
];

/** A decision row: its setting, label, the status line and lock it reads from the decision layer. */
interface DecisionRow {
  name: ChoiceSettingName;
  label: string;
  resolvedLineOf: (status: ConversationDecisionLayerStatus) => string | null;
  isLockedBy: (status: ConversationDecisionLayerStatus) => boolean;
  /** Many or long values: a select instead of the segments. */
  usesSelect?: boolean;
}

const DECISION_ROWS: readonly DecisionRow[] = [
  {
    name: "decisionModelReplyLanguage",
    label: textKey("Reply language"),
    resolvedLineOf: (status) => status.replyLanguageResolvedLine,
    isLockedBy: (status) => status.replyLanguageToggleDisabled,
  },
  {
    name: "decisionModelSkillPreload",
    label: textKey("Skill preload"),
    resolvedLineOf: (status) => status.skillPreloadResolvedLine,
    isLockedBy: (status) => status.skillPreloadToggleDisabled,
  },
  {
    name: "decisionModelTurnClosing",
    label: textKey("Turn closing"),
    resolvedLineOf: (status) => status.turnClosingResolvedLine,
    isLockedBy: (status) => status.turnClosingToggleDisabled,
    usesSelect: true,
  },
  {
    name: "decisionModelReasoningEffort",
    label: textKey("Reasoning effort"),
    resolvedLineOf: (status) => status.reasoningEffortResolvedLine,
    isLockedBy: (status) => status.reasoningEffortToggleDisabled,
  },
  {
    name: "decisionModelStallRecovery",
    label: textKey("Stall recovery"),
    resolvedLineOf: (status) => status.stallRecoveryResolvedLine,
    isLockedBy: (status) => status.stallRecoveryToggleDisabled,
  },
  {
    name: "planDynamicsAskDecisionModel",
    label: textKey("Plan: ask the decision model"),
    resolvedLineOf: (status) => status.planDynamicsResolvedLine,
    isLockedBy: (status) => status.planDynamicsToggleDisabled,
  },
  {
    name: "planDynamicsModelReceivesVerdict",
    label: textKey("Plan: the model receives the verdict"),
    resolvedLineOf: () => null,
    isLockedBy: (status) => status.planDynamicsToggleDisabled || !status.planDynamicsAskDecisionModel,
  },
];

/** The settings the overrides section shows (the decision rows and the three above them). */
const OVERRIDE_SETTING_NAMES: readonly AgentAdminSettingName[] = [
  "modelName",
  "budgetBypass",
  ...DECISION_ROWS.map((row) => row.name),
  "decisionModelOff",
];

/** The models of the client's picker list as override models. */
const useOverrideModels = (models: readonly AgentAdminSettingsModel[] | null | undefined, client: AgentAdminSettingsClient | null) => {
  const [clientModels, setClientModels] = useState<AgentAdminSettingsModel[]>([]);
  const getSelectableModels = client?.getSelectableModels;
  useEffect(() => {
    if (models || !getSelectableModels) return undefined;
    let isCancelled = false;
    getSelectableModels()
      .then((selectableModels) => {
        if (isCancelled) return;
        setClientModels(
          selectableModels.map((model) => ({ name: model.name, label: model.displayName || model.name, description: model.description || null })),
        );
      })
      .catch(() => {
        // the override offers the agent's default alone
        if (!isCancelled) setClientModels([]);
      });
    return () => {
      isCancelled = true;
    };
  }, [models, getSelectableModels]);
  return models ?? clientModels;
};

/** The decision layer of the conversation: the host's, else read once per conversation and `refreshKey`. */
const useDecisionLayer = (
  conversationId: number | null,
  client: AgentAdminSettingsClient | null,
  hostDecisionLayer: ConversationDecisionLayerStatus | null | undefined,
  refreshKey: unknown,
  isShown: boolean,
) => {
  const [readDecisionLayer, setReadDecisionLayer] = useState<ConversationDecisionLayerStatus | null>(null);
  const [readCount, setReadCount] = useState(0);
  const getConversationMetadata = client?.getConversationMetadata;
  const readsItself = isShown && hostDecisionLayer === undefined && conversationId !== null && getConversationMetadata !== undefined;
  useEffect(() => {
    setReadDecisionLayer(null);
    if (!readsItself || conversationId === null || !getConversationMetadata) return undefined;
    let isCancelled = false;
    getConversationMetadata(conversationId)
      .then((conversation) => {
        if (!isCancelled) setReadDecisionLayer(conversation.decisionLayer ?? null);
      })
      .catch(() => {
        // best effort: the rows then say that nothing is resolved
      });
    return () => {
      isCancelled = true;
    };
  }, [readsItself, conversationId, getConversationMetadata, refreshKey, readCount]);
  const readAgain = useCallback(() => setReadCount((count) => count + 1), []);
  return { decisionLayer: hostDecisionLayer !== undefined ? hostDecisionLayer : readDecisionLayer, readAgain: readsItself ? readAgain : undefined };
};

/** The options of a row's values, in the row's order. */
const choiceOptionsOf = (name: ChoiceSettingName) =>
  AGENT_ADMIN_SETTING_CHOICES[name].map((value) => ({ value, label: translateText(CHOICE_LABELS[value] ?? value) }));

/**
 * The body of the side pane's `admin` tab ("Settings"): what the trace shows, the overrides every drive of this
 * browser carries (the server honours them only for an operating admin) and the decision layer of the shown
 * conversation. The settings are kept per browser (`useAgentAdminSettings`); the host decides who sees the tab.
 */
export const AgentAdminSettingsPane = (props: AgentAdminSettingsPaneProps) => {
  const { conversationId, models, hiddenSettings = [], extraSections = [], refreshKey, className } = props;
  const contextClient = useOptionalAgentsConversationClient();
  const client = props.client === undefined ? contextClient : props.client;
  const settings = useAgentAdminSettings();
  const hidden = useMemo(() => new Set<string>(hiddenSettings), [hiddenSettings]);
  const isShown = (name: AgentAdminSettingsHiddenName): boolean => !hidden.has(name);
  const overrideModels = useOverrideModels(models, client);
  const { decisionLayer, readAgain } = useDecisionLayer(conversationId, client, props.decisionLayer, refreshKey, isShown("decisionLayer"));

  // a hidden setting keeps no value of its own: what the tab does not show is not sent either
  const hiddenSettingNames = useMemo(
    () => hiddenSettings.filter((name): name is AgentAdminSettingName => name !== "decisionLayer"),
    [hiddenSettings],
  );
  useEffect(() => {
    if (hiddenSettingNames.length > 0) resetAgentAdminSettings(hiddenSettingNames);
  }, [hiddenSettingNames]);

  const change = <Name extends AgentAdminSettingName>(name: Name, value: AgentAdminSettings[Name]) =>
    updateAgentAdminSettings({ [name]: value } as Partial<AgentAdminSettings>);

  const notResolvedLine =
    conversationId === null ? translateText("Resolved once the conversation exists") : translateText("Not resolved for this conversation");

  const shownDisplaySettings = DISPLAY_SETTINGS.filter((setting) => isShown(setting.name));
  const displaySection: ReactNode =
    shownDisplaySettings.length === 0 ? null : (
      <div className={styles.toggles}>
        {shownDisplaySettings.map((setting) => (
          <Checkbox
            key={setting.name}
            size="compact"
            checked={settings[setting.name] === true}
            label={translateText(setting.label)}
            translate={false}
            onChange={() => change(setting.name, !settings[setting.name])}
            testId={`agent-admin-settings-${setting.name}`}
          />
        ))}
      </div>
    );

  const modelOptions = [
    { value: "", label: translateText("Agent default") },
    ...overrideModels.map((model) => ({ value: model.name, label: model.label ?? model.name, description: model.description ?? undefined })),
  ];
  // a stored model the list does not name stays visible (and can be set back)
  if (settings.modelName !== "" && !overrideModels.some((model) => model.name === settings.modelName)) {
    modelOptions.push({ value: settings.modelName, label: settings.modelName, description: undefined });
  }
  const pickedModelDescription = overrideModels.find((model) => model.name === settings.modelName)?.description ?? null;
  const activeOverrideCount = countAgentAdminActiveOverrides(settings);

  const shownOverrideNames = OVERRIDE_SETTING_NAMES.filter(isShown);
  const overridesSection: ReactNode =
    shownOverrideNames.length === 0 ? null : (
      <>
        <p className={styles.note}>{translateText("Sent with every message from this browser; the server applies them only to an admin.")}</p>
        {isShown("modelName") ? (
          <div className={styles.row} data-testid="agent-admin-settings-row-modelName">
            <span className={styles.rowLabel}>{translateText("Model")}</span>
            <Select
              size="compact"
              value={settings.modelName}
              options={modelOptions}
              onChange={(value) => change("modelName", value)}
              testId="agent-admin-settings-modelName"
            />
            {pickedModelDescription ? <span className={styles.line}>{pickedModelDescription}</span> : null}
          </div>
        ) : null}
        {isShown("budgetBypass") ? (
          <Checkbox
            size="compact"
            checked={settings.budgetBypass}
            label={translateText("Lift the budget")}
            translate={false}
            onChange={() => change("budgetBypass", !settings.budgetBypass)}
            testId="agent-admin-settings-budgetBypass"
          />
        ) : null}
        {DECISION_ROWS.filter((row) => isShown(row.name)).map((row) => {
          const isLocked = decisionLayer !== null && row.isLockedBy(decisionLayer);
          const resolvedLine = decisionLayer !== null ? row.resolvedLineOf(decisionLayer) : null;
          const options = choiceOptionsOf(row.name);
          const value = settings[row.name];
          const onChange = (picked: string) => change(row.name, picked as AgentAdminSettings[typeof row.name]);
          return (
            <fieldset key={row.name} className={styles.row} disabled={isLocked} data-testid={`agent-admin-settings-row-${row.name}`}>
              <legend className={styles.rowLabel}>{translateText(row.label)}</legend>
              {row.usesSelect ? (
                <Select size="compact" value={value} options={options} onChange={onChange} testId={`agent-admin-settings-${row.name}`} />
              ) : (
                <Tabs
                  size="compact"
                  options={options.map((option) => ({ ...option, testId: `agent-admin-settings-${row.name}-${option.value}` }))}
                  value={value}
                  onChange={onChange}
                  ariaLabel={translateText(row.label)}
                />
              )}
              {row.name !== "planDynamicsModelReceivesVerdict" && isShown("decisionLayer") ? (
                <span className={styles.line}>{resolvedLine ?? notResolvedLine}</span>
              ) : null}
              {isLocked ? (
                <span className={styles.line}>
                  {row.name === "planDynamicsModelReceivesVerdict" && !decisionLayer?.planDynamicsToggleDisabled
                    ? translateText("Not asked: the model receives nothing.")
                    : translateText("Switched off in the environment; this row cannot lift it.")}
                </span>
              ) : null}
            </fieldset>
          );
        })}
        {isShown("decisionModelOff") ? (
          <Checkbox
            size="compact"
            checked={settings.decisionModelOff}
            label={translateText("Decision layer off")}
            translate={false}
            onChange={() => change("decisionModelOff", !settings.decisionModelOff)}
            testId="agent-admin-settings-decisionModelOff"
          />
        ) : null}
        {activeOverrideCount > 0 ? (
          <button
            type="button"
            className={styles.resetButton}
            onClick={() => resetAgentAdminSettings(shownOverrideNames)}
            data-testid="agent-admin-settings-reset"
          >
            {translateText("Reset the overrides")}
          </button>
        ) : null}
      </>
    );

  const decisionLayerSection: ReactNode = !isShown("decisionLayer") ? null : (
    <div className={styles.status} data-testid="agent-admin-settings-decision-layer">
      {decisionLayer === null ? (
        <span className={styles.line}>
          {conversationId === null ? notResolvedLine : translateText("The server sent no decision layer for this conversation.")}
        </span>
      ) : (
        <>
          {decisionLayer.globalMode ? (
            <span className={styles.line}>{translateText("Mode: %mode%", { mode: decisionLayer.globalMode })}</span>
          ) : null}
          {decisionLayer.decisionModelOff ? <span className={styles.line}>{translateText("The kill switch of this conversation is set.")}</span> : null}
          {decisionLayer.reasoningEffortBaselineLine ? <span className={styles.line}>{decisionLayer.reasoningEffortBaselineLine}</span> : null}
        </>
      )}
      {readAgain ? (
        <button type="button" className={styles.resetButton} onClick={readAgain} data-testid="agent-admin-settings-read-again">
          {translateText("Read again")}
        </button>
      ) : null}
    </div>
  );

  const builtInSections: Array<{ id: string; title: string; content: ReactNode }> = [
    { id: "display", title: translateText("Show in the trace"), content: displaySection },
    { id: "overrides", title: translateText("Overrides"), content: overridesSection },
    { id: "decisionLayer", title: translateText("Decision layer"), content: decisionLayerSection },
  ].filter((section) => section.content !== null);
  const sections: Array<{ id: string; title: string; content: ReactNode; isHostSection?: boolean }> = [...builtInSections];
  for (const extraSection of extraSections) {
    const position =
      extraSection.position === undefined ? sections.length : Math.min(Math.max(0, Math.trunc(extraSection.position)), sections.length);
    sections.splice(position, 0, { id: extraSection.id, title: extraSection.title, content: extraSection.content, isHostSection: true });
  }

  return (
    <div className={classNames(styles.pane, className)} data-testid="agent-admin-settings">
      {sections.map((section) => (
        <section
          key={section.id}
          className={styles.section}
          data-admin-settings-section={section.id}
          data-admin-settings-host-section={section.isHostSection ? "" : undefined}
        >
          <h3 className={styles.sectionTitle}>{section.title}</h3>
          {section.content}
        </section>
      ))}
    </div>
  );
};
