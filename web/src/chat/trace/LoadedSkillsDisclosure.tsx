import { useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeLoadedSkillCount, describeToolCount } from "./trace-counts";
import { describeTraceSkillCause, useTraceFormat } from "./trace-format";
import { TraceChevron, useTraceDisclosure } from "./trace-parts";
import type { TraceLoadedSkill } from "./trace-types";
import styles from "./trace-agents.module.scss";

export interface LoadedSkillsDisclosureProps {
  /** The skills loaded at a model call, with their tools. */
  skills: TraceLoadedSkill[];
  /** Controls the list; without it the block keeps its own state, starting at `defaultOpen`. */
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  className?: string;
}

/**
 * The skills the model had loaded at a call: one line "5 skills · 3.4K tokens" that opens the list — each skill with
 * its weight in tokens and a mark when it is new at this call or always loaded — and each skill opens its tools with
 * how often each was called.
 */
export const LoadedSkillsDisclosure = (props: LoadedSkillsDisclosureProps) => {
  const { skills, isOpen, defaultOpen = false, onOpenChange, className } = props;
  const format = useTraceFormat();
  const [shownIsOpen, toggle] = useTraceDisclosure(isOpen, defaultOpen, onOpenChange);
  const [openSkillNames, setOpenSkillNames] = useState<ReadonlySet<string>>(new Set());
  const residentTokens = skills.reduce((sum, skill) => sum + (skill.residentTokens ?? 0), 0);
  const toggleSkill = (skillName: string) =>
    setOpenSkillNames((previous) => {
      const next = new Set(previous);
      if (next.has(skillName)) next.delete(skillName);
      else next.add(skillName);
      return next;
    });

  return (
    <div className={classNames(styles.skills, className)} data-testid="trace-loaded-skills">
      <button type="button" className={styles.skillsHead} aria-expanded={shownIsOpen} onClick={toggle}>
        <Icon name="skill" pixelSize={14} className={styles.chevron} />
        <span className={styles.skillsTitle}>
          {describeLoadedSkillCount(skills.length, format)}
        </span>
        <span className={styles.weight}>{translateText("%count% tokens", { count: format.count(residentTokens) })}</span>
        <TraceChevron isOpen={shownIsOpen} className={styles.chevron} />
      </button>
      {shownIsOpen ? (
        <ul className={styles.skillsList}>
          {skills.map((skill) => {
            const tools = skill.tools ?? [];
            const isSkillOpen = openSkillNames.has(skill.name);
            // What loaded the skill, unless the "always loaded" mark already says it.
            const cause = skill.isAlwaysLoaded || skill.cause === "ALWAYS_LOADED" ? null : describeTraceSkillCause(skill.cause);
            const row = (
              <>
                {tools.length > 0 ? <TraceChevron isOpen={isSkillOpen} className={styles.chevron} /> : <span className={styles.chevronSpace} />}
                <span className={styles.skillName} title={skill.name}>
                  {skill.name}
                </span>
                {skill.isNew ? <span className={classNames(styles.skillMark, styles.skillMarkNew)}>{translateText("new")}</span> : null}
                {skill.isAlwaysLoaded ? <span className={styles.skillMark}>{translateText("always loaded")}</span> : null}
                {skill.outcome === "ALREADY_LOADED" ? <span className={styles.skillMark}>{translateText("already loaded")}</span> : null}
                {skill.outcome === "NOT_LOADED" ? <span className={styles.skillMark}>{translateText("not loaded")}</span> : null}
                {cause !== null ? <span className={styles.skillMark}>{cause}</span> : null}
                <span className={styles.weight}>
                  {tools.length > 0 ? describeToolCount(tools.length, format) : null}
                  {tools.length > 0 && skill.residentTokens != null ? " · " : null}
                  {skill.residentTokens != null ? translateText("%count% tokens", { count: format.count(skill.residentTokens) }) : null}
                </span>
              </>
            );
            return (
              <li key={skill.name}>
                {tools.length > 0 ? (
                  <button
                    type="button"
                    className={classNames(styles.skillRow, styles.skillRowInteractive)}
                    aria-expanded={isSkillOpen}
                    onClick={() => toggleSkill(skill.name)}
                  >
                    {row}
                  </button>
                ) : (
                  <div className={styles.skillRow}>{row}</div>
                )}
                {tools.length > 0 && isSkillOpen ? (
                  <ul className={styles.tools}>
                    {tools.map((tool) => (
                      <li key={tool.name} className={styles.toolRow}>
                        <span className={styles.toolName} title={tool.name}>
                          {tool.name}
                        </span>
                        {tool.usageCount ? (
                          <span className={styles.toolUsage} title={translateText("Calls in this conversation")}>
                            {format.number(tool.usageCount)}×
                          </span>
                        ) : null}
                        {tool.residentTokens != null ? (
                          <span className={styles.weight}>{translateText("%count% tokens", { count: format.count(tool.residentTokens) })}</span>
                        ) : null}
                      </li>
                    ))}
                  </ul>
                ) : null}
              </li>
            );
          })}
        </ul>
      ) : null}
    </div>
  );
};
