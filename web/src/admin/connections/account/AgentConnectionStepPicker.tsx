import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button, cn, Popover, PopoverContent, PopoverTrigger } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, ChevronDown, Eye, Hand, Lock, Bot } from "lucide-react";
import { type ReactNode, useState } from "react";
import type { AgentConnectionLevel } from "../agent-connections-types";
import { agentConnectionLevelRank } from "../agent-connection-values";
import { LevelIcon, levelChipClassOf, usePermissionWords } from "../permissions/permission-parts";
import { AGENT_CONNECTION_STEP_GROUP_LABEL, AGENT_CONNECTION_STEP_HELP } from "./agent-connection-account-texts";
import { agentConnectionStepGroupOf, type AgentConnectionStepGroup } from "./agent-connection-account-values";

/** One extra choice above the steps (a team row: "wie oben"). */
export interface AgentConnectionStepExtraChoice {
  value: string;
  label: string;
  help?: string;
}

export interface AgentConnectionStepPickerProps {
  capability: string;
  /** The level shown on the button (a step, or an extra choice's value). */
  value: string;
  /** The steps offered, lowest first (`agentConnectionStepsOf`). */
  steps: readonly AgentConnectionLevel[];
  /** The highest step that may be chosen here; higher ones are locked with `lockReason`. */
  highestSelectable?: AgentConnectionLevel | null;
  /** Why a step above `highestSelectable` is locked ("Von der Anwendung begrenzt …"). */
  lockReason?: string | null;
  /** Steps above this one need the provider's consent first; they offer `onConsent`. */
  highestConsented?: AgentConnectionLevel | null;
  onConsent?: () => void;
  consentLabel?: string;
  /** Choices above the steps ("wie oben"). */
  extraChoices?: readonly AgentConnectionStepExtraChoice[];
  /** The label of the button when `value` is an extra choice. */
  extraLabel?: string;
  onChoose: (value: string) => void;
  disabled?: boolean;
  /** Opens on mount (a link with `cell=edit`). */
  defaultOpen?: boolean;
  size?: "sm" | "default";
  "aria-label"?: string;
}

const GROUP_ICON: Readonly<Record<Exclude<AgentConnectionStepGroup, "off">, ReactNode>> = {
  look: <Eye aria-hidden className="size-3.5" />,
  ask: <Hand aria-hidden className="size-3.5" />,
  alone: <Bot aria-hidden className="size-3.5" />,
};

/**
 * The level of one capability as a button with its step, opening the capability's own steps in three groups ("the agent only looks",
 * "the agent asks first", "the agent does it alone"), each with one line of what it adds. A step
 * above the cap is locked with its reason; a step the provider has not consented to offers the consent.
 */
export const AgentConnectionStepPicker = ({
  capability,
  value,
  steps,
  highestSelectable = null,
  lockReason = null,
  highestConsented = null,
  onConsent,
  consentLabel,
  extraChoices = [],
  extraLabel,
  onChoose,
  disabled = false,
  defaultOpen = false,
  size = "default",
  "aria-label": ariaLabel,
}: AgentConnectionStepPickerProps) => {
  const { t } = useTranslate();
  const { agentName, levelLabel } = usePermissionWords();
  const [isOpen, setOpen] = useState(defaultOpen);
  const isExtra = extraChoices.some((choice) => choice.value === value);
  const shownLevel = (isExtra ? "OFF" : value) as AgentConnectionLevel;
  const groups: { group: AgentConnectionStepGroup; levels: AgentConnectionLevel[] }[] = [];
  for (const level of steps) {
    const group = agentConnectionStepGroupOf(level);
    const last = groups[groups.length - 1];
    if (last !== undefined && last.group === group) last.levels.push(level);
    else groups.push({ group, levels: [level] });
  }
  const choose = (next: string) => {
    setOpen(false);
    if (next !== value) onChoose(next);
  };
  const isLocked = (level: AgentConnectionLevel) => highestSelectable !== null && agentConnectionLevelRank(level) > agentConnectionLevelRank(highestSelectable);
  const needsConsent = (level: AgentConnectionLevel) => highestConsented !== null && agentConnectionLevelRank(level) > agentConnectionLevelRank(highestConsented);

  const option = (level: AgentConnectionLevel) => {
    const locked = isLocked(level);
    const consent = !locked && needsConsent(level);
    const selected = !isExtra && level === value;
    return (
      <div key={level} className={cn("flex items-start gap-2.5 rounded-lg px-2.5 py-2", selected && "bg-muted")} data-step={level}>
        <button
          type="button"
          className="flex min-w-0 flex-1 items-start gap-2.5 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed"
          disabled={locked || consent || disabled}
          onClick={() => choose(level)}
          aria-pressed={selected}
        >
          <span className={cn("mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border", selected ? "border-foreground bg-foreground text-background" : "border-input")}>
            {locked ? <Lock aria-hidden className="size-2.5 text-muted-foreground" /> : selected ? <Check aria-hidden className="size-2.5" /> : null}
          </span>
          <span className="grid min-w-0 gap-0.5">
            <span className={cn("text-sm font-semibold", (locked || consent) && "text-muted-foreground")}>{levelLabel(level, capability)}</span>
            <span className="text-xs text-muted-foreground">{t(AGENT_CONNECTION_STEP_HELP[level], { context: "agent-connection-account", replacements: { agentName } })}</span>
            {locked && lockReason !== null && <span className="text-xs text-warning">{lockReason}</span>}
          </span>
        </button>
        {consent && onConsent !== undefined && (
          <Button type="button" size="sm" variant="outline" className="shrink-0" onClick={() => {
            setOpen(false);
            onConsent();
          }}>
            {consentLabel ?? t("Give consent", { context: "agent-connection-account" })}
          </Button>
        )}
      </div>
    );
  };

  return (
    <Popover open={isOpen} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <button
          type="button"
          disabled={disabled}
          aria-label={ariaLabel}
          data-testid="agent-connection-step-picker"
          data-level={isExtra ? value : shownLevel}
          className={cn(
            "inline-flex shrink-0 items-center gap-1.5 rounded-full font-semibold whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default",
            size === "sm" ? "h-7 px-2.5 text-xs" : "h-8 px-3 text-sm",
            isExtra ? "bg-muted text-foreground" : levelChipClassOf(shownLevel),
            isOpen && "ring-2 ring-brand",
          )}
        >
          {!isExtra && <LevelIcon level={shownLevel} />}
          {isExtra ? (extraLabel ?? value) : levelLabel(shownLevel, capability)}
          {!disabled && <ChevronDown aria-hidden className="size-3.5 opacity-70" />}
        </button>
      </PopoverTrigger>
      <PopoverContent align="end" className="w-[min(22rem,calc(100vw-2rem))] p-1.5" data-testid="agent-connection-step-options">
        {extraChoices.map((choice) => (
          <button
            key={choice.value}
            type="button"
            className={cn("flex w-full items-start gap-2.5 rounded-lg px-2.5 py-2 text-left", choice.value === value && "bg-muted")}
            onClick={() => choose(choice.value)}
            disabled={disabled}
          >
            <span className={cn("mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border", choice.value === value ? "border-foreground bg-foreground text-background" : "border-input")}>
              {choice.value === value ? <Check aria-hidden className="size-2.5" /> : null}
            </span>
            <span className="grid gap-0.5">
              <span className="text-sm font-semibold">{choice.label}</span>
              {choice.help !== undefined && <span className="text-xs text-muted-foreground">{choice.help}</span>}
            </span>
          </button>
        ))}
        {groups.map(({ group, levels }) => (
          <div key={group} className="grid">
            {group !== "off" && (
              <p className="flex items-center gap-1.5 px-2.5 pt-2.5 pb-1 text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                {GROUP_ICON[group]}
                {t(AGENT_CONNECTION_STEP_GROUP_LABEL[group], { context: "agent-connection-account", replacements: { agentName } })}
              </p>
            )}
            {levels.map(option)}
          </div>
        ))}
      </PopoverContent>
    </Popover>
  );
};
