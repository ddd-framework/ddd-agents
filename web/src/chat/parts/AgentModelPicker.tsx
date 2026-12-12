import { type ReactElement, type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationModelChange, SelectableModel } from "../../contract/conversation";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { AgentChatPartTooltipRenderer } from "./chat-part-tooltip";
import styles from "./chat-parts.module.scss";
import { useDismissableLayer } from "./use-dismissable-layer";

export interface AgentModelPickerProps {
  /** The shown conversation; null for a new one (the pick then travels with its start). */
  conversationId: number | null;
  /** The model a new conversation starts on; null = the agent's default. */
  newConversationModelName: string | null;
  onNewConversationModelChange: (modelName: string | null) => void;
  /**
   * The model stored on the shown conversation (`AgentsConversation.modelName`, null = the agent's default). Undefined:
   * the picker reads it with `getConversationMetadata`.
   */
  conversationModelName?: string | null;
  /** The conversation client; default the one of the chat around (`AgentsProvider`, `AgentChat`). */
  client?: AgentsConversationClient | null;
  /** Whether a pick may be made now (false in a read-only environment: the options are disabled). Default true. */
  isPickAllowed?: boolean;
  /** A model change of the shown conversation was stored (`changeConversationModel`). */
  onConversationModelChanged?: (change: ConversationModelChange) => void;
  /** The icon of the trigger; default the package icon `model`. */
  icon?: ReactNode;
  /** The trigger shows the icon alone (a bar with little room); the model's name stays its accessible name. */
  isCompact?: boolean;
  className?: string;
  triggerClassName?: string;
  /** The host's tooltip around the trigger (its label: "Model: …"); default the native `title`. */
  renderTooltip?: AgentChatPartTooltipRenderer;
  /**
   * Writes a list price (US dollars per 1M tokens, as the entries carry them) in the owner's locale; default
   * `formatAgentModelListPrice` (`Intl.NumberFormat` with the owner's locale, currency USD). A host that shows another
   * currency converts here.
   */
  formatPrice?: (priceInUsd: number, locale: string | undefined) => string;
  /**
   * Where the list opens: `below` the trigger (default, a window bar) or `above` it (the composer's bottom row, where
   * the chat-controls standard places the picker).
   */
  listSide?: "above" | "below";
  /**
   * Shows the picker with a single selectable model too (it names the model; the list holds that one model). Default
   * false: one model is no choice, the picker draws nothing below two models.
   */
  isShownWithSingleModel?: boolean;
}

/** A list price in the owner's locale (`Intl.NumberFormat`, currency USD): whole dollars without decimals, else two or three. */
export const formatAgentModelListPrice = (priceInUsd: number, locale: string | undefined): string =>
  new Intl.NumberFormat(locale, {
    style: "currency",
    currency: "USD",
    ...(Number.isInteger(priceInUsd) ? { maximumFractionDigits: 0 } : { minimumFractionDigits: 2, maximumFractionDigits: 3 }),
  }).format(priceInUsd);

/** The list prices of a model (an application's picker entry carries them) as one or two short lines; nothing without them. */
const ModelListPrices = ({ model, locale, formatPrice }: { model: SelectableModel; locale: string | undefined; formatPrice: (priceInUsd: number, locale: string | undefined) => string }) => {
  const formatListPrice = formatPrice;
  const inputPrice = model.inputCostPer1MUsd;
  const outputPrice = model.outputCostPer1MUsd;
  if (inputPrice == null || outputPrice == null) return null;
  const extras: string[] = [];
  if (model.cachedInputCostPer1MUsd != null) {
    extras.push(translateText("Cache %price%", { price: formatListPrice(model.cachedInputCostPer1MUsd, locale) }));
  }
  if (model.cacheWriteCostPer1MUsd != null) {
    extras.push(translateText("cache write %price%", { price: formatListPrice(model.cacheWriteCostPer1MUsd, locale) }));
  }
  const longContextInputPrice = model.longContextInputCostPer1MUsd;
  const longContextOutputPrice = model.longContextOutputCostPer1MUsd;
  return (
    <span className={styles.quiet} data-testid="agent-model-picker-prices">
      {translateText("%input% / %output% per 1M tokens", {
        input: formatListPrice(inputPrice, locale),
        output: formatListPrice(outputPrice, locale),
      })}
      {extras.length > 0 ? ` · ${extras.join(" · ")}` : null}
      {model.longContextThresholdTokens != null && longContextInputPrice != null && longContextOutputPrice != null ? (
        <span className={styles.quiet}>
          {translateText("above %tokens% tokens: %input% / %output%", {
            tokens: new Intl.NumberFormat(locale).format(model.longContextThresholdTokens),
            input: formatListPrice(longContextInputPrice, locale),
            output: formatListPrice(longContextOutputPrice, locale),
          })}
        </span>
      ) : null}
    </span>
  );
};

/**
 * The model picker of the chat: a compact button with the current model that opens the models the server offers
 * (`getSelectableModels`, the `AgentSelectableModelsTrait` list), each with its list prices and its cost as a factor of
 * the default model when the application's entries carry them. For a new conversation the pick is kept by the host and
 * sent with the start; for a shown conversation it is stored at once (`changeConversationModel`, the
 * `AgentConversationModelChangeTrait` route) and the next answer runs on it.
 *
 * Visibility is the server's: without `getSelectableModels`, or with an empty list (an account that may not pick),
 * nothing is drawn; with one model nothing either (one model is no choice) unless `isShownWithSingleModel`. Without `changeConversationModel` the model of a shown conversation is shown, not changed.
 */
export const AgentModelPicker = (props: AgentModelPickerProps) => {
  const {
    conversationId,
    newConversationModelName,
    onNewConversationModelChange,
    conversationModelName,
    isPickAllowed = true,
    onConversationModelChanged,
    icon,
    isCompact = false,
    className,
    triggerClassName,
    renderTooltip,
    formatPrice = formatAgentModelListPrice,
    listSide = "below",
    isShownWithSingleModel = false,
  } = props;
  const contextClient = useOptionalAgentsConversationClient();
  const client = props.client ?? contextClient;
  const { locale, languageCode } = useAgentsOwnerSettings();
  const shownLocale = locale ?? languageCode ?? undefined;
  const [models, setModels] = useState<SelectableModel[]>([]);
  const [readModelName, setReadModelName] = useState<{ conversationId: number; modelName: string | null } | null>(null);
  const [isOpen, setOpen] = useState(false);
  const [isChanging, setChanging] = useState(false);
  const [failedModelName, setFailedModelName] = useState<string | null>(null);
  const anchorRef = useRef<HTMLDivElement>(null);
  const close = useCallback(() => {
    setOpen(false);
    setFailedModelName(null);
  }, []);
  useDismissableLayer(anchorRef, isOpen, close);

  useEffect(() => {
    const getSelectableModels = client?.getSelectableModels;
    if (!getSelectableModels) return undefined;
    let isCurrent = true;
    getSelectableModels()
      .then((selectableModels) => {
        if (isCurrent) setModels(selectableModels);
      })
      .catch(() => {
        // no list, no picker
        if (isCurrent) setModels([]);
      });
    return () => {
      isCurrent = false;
    };
  }, [client]);

  useEffect(() => {
    if (conversationId === null || conversationModelName !== undefined || !client) return undefined;
    let isCurrent = true;
    client
      .getConversationMetadata(conversationId)
      .then((conversation) => {
        if (isCurrent) setReadModelName({ conversationId, modelName: conversation.modelName ?? null });
      })
      .catch(() => undefined);
    return () => {
      isCurrent = false;
    };
  }, [client, conversationId, conversationModelName]);

  const defaultModel = useMemo(() => models.find((model) => model.isAgentDefault === true) ?? null, [models]);
  if (models.length === 0 || (models.length < 2 && !isShownWithSingleModel)) return null;

  const storedModelName =
    conversationId === null
      ? newConversationModelName
      : conversationModelName !== undefined
        ? conversationModelName
        : readModelName?.conversationId === conversationId
          ? readModelName.modelName
          : null;
  const currentModel = models.find((model) => model.name === storedModelName) ?? defaultModel ?? (storedModelName === null ? models[0] : null);
  const currentLabel = currentModel?.displayName ?? storedModelName ?? "";
  const changeConversationModel = client?.changeConversationModel;
  const canChangeShownConversation = conversationId === null || changeConversationModel !== undefined;

  const pick = async (model: SelectableModel) => {
    setFailedModelName(null);
    if (conversationId === null) {
      onNewConversationModelChange(model.isAgentDefault === true ? null : model.name);
      setOpen(false);
      return;
    }
    if (model.name === currentModel?.name || !changeConversationModel) {
      setOpen(false);
      return;
    }
    setChanging(true);
    try {
      const change = await changeConversationModel(conversationId, model.name);
      setReadModelName({ conversationId, modelName: change.modelName });
      onConversationModelChanged?.(change);
      setOpen(false);
    } catch {
      setFailedModelName(model.name);
    } finally {
      setChanging(false);
    }
  };

  const triggerLabel = translateText("Model: %model%", { model: currentLabel });
  const trigger: ReactElement = (
    <button
      type="button"
      className={classNames(styles.trigger, isCompact && styles.triggerRound, triggerClassName)}
      aria-label={triggerLabel}
      title={renderTooltip ? undefined : triggerLabel}
      aria-haspopup="true"
      aria-expanded={isOpen}
      data-testid="agent-model-picker-trigger"
      onClick={() => (isOpen ? close() : setOpen(true))}
    >
      {icon ?? <Icon name="model" pixelSize={16} />}
      {isCompact ? null : <span className={styles.triggerLabel}>{currentLabel}</span>}
      {isCompact ? null : <Icon name="chevronDown" pixelSize={12} />}
    </button>
  );
  return (
    <div ref={anchorRef} className={classNames(styles.anchor, className)} data-testid="agent-model-picker">
      {renderTooltip ? renderTooltip(trigger, triggerLabel) : trigger}
      {isOpen ? (
        <div className={classNames(styles.layer, listSide === "above" && styles.layerAboveEnd)} data-testid="agent-model-picker-list">
          <p className={styles.layerHeading}>
            {conversationId === null ? translateText("Model of the new conversation") : translateText("Model for the next answers")}
          </p>
          <ul className={styles.paneBody} style={{ gap: 2, margin: 0, padding: 0, listStyle: "none" }}>
            {models.map((model) => {
              const isCurrent = model.name === currentModel?.name;
              const relativeCost = model.costRelativeToAgentDefault;
              return (
                <li key={model.name}>
                  <button
                    type="button"
                    className={classNames(styles.option, isCurrent && styles.optionCurrent)}
                    aria-pressed={isCurrent}
                    disabled={!isPickAllowed || isChanging || (!canChangeShownConversation && !isCurrent)}
                    data-model-name={model.name}
                    onClick={() => void pick(model)}
                  >
                    <span className={classNames(styles.optionMark, !isCurrent && styles.optionMarkHidden)}>
                      <Icon name="check" pixelSize={14} />
                    </span>
                    <span className={styles.optionBody}>
                      <span className={styles.optionHead}>
                        <span className={styles.optionName}>{model.displayName}</span>
                        {model.isAgentDefault === true ? (
                          <span className={styles.defaultChip}>{translateText("Default", undefined, "model")}</span>
                        ) : relativeCost != null && defaultModel !== null ? (
                          <span className={styles.quiet} data-testid="agent-model-picker-factor">
                            {translateText("≈ %factor%× %model%", {
                              factor: new Intl.NumberFormat(shownLocale, { maximumFractionDigits: relativeCost < 1 ? 1 : 0 }).format(relativeCost),
                              model: defaultModel.displayName,
                            })}
                          </span>
                        ) : null}
                      </span>
                      <ModelListPrices model={model} locale={shownLocale} formatPrice={formatPrice} />
                    </span>
                  </button>
                  {failedModelName === model.name ? <p className={styles.error}>{translateText("The model could not be changed.")}</p> : null}
                </li>
              );
            })}
          </ul>
        </div>
      ) : null}
    </div>
  );
};
