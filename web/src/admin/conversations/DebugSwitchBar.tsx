import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Switch } from "@mgamadeus/ddd-admin-ui/primitives";
import { Bug, Code } from "lucide-react";
import type { ReactNode } from "react";
import {
  AGENT_INSPECT_DEBUG_SWITCH_CONTEXT,
  AGENT_INSPECT_DEBUG_SWITCH_LABELS,
  AGENT_INSPECT_DEBUG_SWITCH_NAMES,
  type AgentInspectDebugSwitchName,
  type AgentInspectDebugSwitches,
} from "./debug-switches";

export interface DebugSwitchBarProps {
  switches: AgentInspectDebugSwitches;
  onSwitchChange: (name: AgentInspectDebugSwitchName, isOn: boolean) => void;
  /** Opens what the newest model call was sent; null hides the action (no model call loaded yet). */
  onViewRequest: (() => void) | null;
  /** More switches after the ten (the truncated rows). */
  extraSwitches?: ReactNode;
}

const SWITCH_CLASS_NAME = "data-[state=checked]:bg-brand data-[state=unchecked]:bg-background/25 dark:data-[state=unchecked]:bg-foreground/20";

/** One labelled switch of the debug bar. */
export const DebugBarSwitch = ({ label, checked, onCheckedChange, testId }: { label: string; checked: boolean; onCheckedChange: (checked: boolean) => void; testId?: string }) => (
  <label className="inline-flex cursor-pointer items-center gap-2 text-[13px] whitespace-nowrap text-background/85 dark:text-foreground/85">
    <Switch size="sm" checked={checked} onCheckedChange={onCheckedChange} className={SWITCH_CLASS_NAME} data-testid={testId} />
    {label}
  </label>
);

/**
 * The dark bar of the debug view: the ten switches of what every turn shows (skills, tool calls, arguments and results,
 * model and effort, tokens and costs, times, compaction, sub-agents, widgets, signals and decisions) and "View request"
 * (what the newest model call was sent). The state is the caller's.
 */
export const DebugSwitchBar = ({ switches, onSwitchChange, onViewRequest, extraSwitches }: DebugSwitchBarProps) => {
  const { t } = useTranslate();
  return (
    <div
      className="flex flex-wrap items-center gap-x-[18px] gap-y-2.5 rounded-[14px] bg-foreground px-4 py-2.5 text-background dark:bg-muted dark:text-foreground"
      role="group"
      aria-label={t("What the debug view shows")}
      data-testid="agent-inspect-debug-bar"
    >
      <span className="inline-flex items-center gap-1.5 text-[13px] font-bold text-brand">
        <Bug className="size-3.5" aria-hidden />
        {t("Debug", { context: "agent-conversation-switch" })}
      </span>
      {AGENT_INSPECT_DEBUG_SWITCH_NAMES.map((name) => (
        <DebugBarSwitch
          key={name}
          label={t(AGENT_INSPECT_DEBUG_SWITCH_LABELS[name], { context: AGENT_INSPECT_DEBUG_SWITCH_CONTEXT })}
          checked={switches[name]}
          onCheckedChange={(checked) => onSwitchChange(name, checked)}
          testId={`agent-inspect-debug-switch-${name}`}
        />
      ))}
      {extraSwitches}
      <span className="grow" />
      {onViewRequest !== null ? (
        <button
          type="button"
          onClick={onViewRequest}
          className="inline-flex items-center gap-2 text-[13px] whitespace-nowrap text-background/85 hover:text-background dark:text-foreground/85 dark:hover:text-foreground"
          data-testid="agent-inspect-view-request"
        >
          <Code className="size-3.5" aria-hidden />
          {t("View request", { context: "agent-debug-switch" })}
        </button>
      ) : null}
    </div>
  );
};
