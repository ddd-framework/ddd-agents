import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight } from "lucide-react";
import { ProportionBar } from "../blocks/ProportionBar";
import { formatTokenFigure } from "../blocks/token-figure";
import { TokenFigure } from "../blocks/TokenFigure";
import { SKILL_INSTRUCTIONS_FILL_CLASS_NAME, SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME } from "./skill-catalog-colors";
import { type FilteredSkill, type FilteredSkillTreeRow, heaviestToolTokensOf, sumSubSkillTotals } from "./skill-catalog-tree";

/**
 * The columns of a skill line and of the lines inside it, so figures sit below each other: name, catalog line, total,
 * the bar, tools. Below `md` the catalog line and the bar are left out.
 */
export const SKILL_ROW_GRID_CLASS_NAME =
  "grid grid-cols-[minmax(0,1fr)_6rem_4.5rem] items-center gap-x-4 md:grid-cols-[minmax(0,1fr)_5.5rem_6.5rem_8rem_4.5rem]";

/** The same columns with one more at the end from `md`: how often the skill was loaded in a period. */
export const SKILL_ROW_WITH_LOADS_GRID_CLASS_NAME =
  "grid grid-cols-[minmax(0,1fr)_6rem_4.5rem] items-center gap-x-4 md:grid-cols-[minmax(0,1fr)_5.5rem_6.5rem_8rem_4.5rem_4.5rem]";

export interface SkillTreeRowViewProps {
  row: FilteredSkillTreeRow;
  /** The key prefix of the section the row sits in (a skill can sit in several sections). */
  sectionKey: string;
  /** The keys of the open skills (`<sectionKey>/<skill name>`). */
  openSkillKeys: ReadonlySet<string>;
  onToggleSkill: (skillKey: string) => void;
  onSelectTool: (toolName: string, skillName: string, packageName: string) => void;
  /** The tool whose drawer is open, marked in its line. */
  selectedToolName?: string | null;
  /**
   * How often each skill was loaded in a period, by skill name: with it every skill line ends with its loads (0 for a
   * skill the map does not name). Absent or `null`: no loads column.
   */
  loadCountBySkillName?: ReadonlyMap<string, number> | null;
}

interface SkillLineProps extends Omit<SkillTreeRowViewProps, "row"> {
  filteredSkill: FilteredSkill;
  /** How many sub-skills the root lists and what they total (counted beside the root). */
  subSkillCount?: number;
  subSkillTotal?: number;
  isSubSkillLine?: boolean;
}

const SkillLine = ({
  filteredSkill,
  sectionKey,
  openSkillKeys,
  onToggleSkill,
  onSelectTool,
  selectedToolName,
  loadCountBySkillName = null,
  subSkillCount = 0,
  subSkillTotal = 0,
  isSubSkillLine = false,
}: SkillLineProps) => {
  const { t } = useTranslate();
  const hasLoads = loadCountBySkillName !== null;
  const gridClassName = hasLoads ? SKILL_ROW_WITH_LOADS_GRID_CLASS_NAME : SKILL_ROW_GRID_CLASS_NAME;
  const { skill, packages } = filteredSkill;
  const skillKey = `${sectionKey}/${skill.name}`;
  const hasContent = packages.length > 0;
  const isOpen = hasContent && (filteredSkill.isOpenedBySearch || openSkillKeys.has(skillKey));
  const heaviestToolTokens = heaviestToolTokensOf(skill);
  const locale = getUiLocale();
  const contentId = `skill-content-${skillKey.replace(/[^A-Za-z0-9_-]/g, "-")}`;
  return (
    <div data-slot="skill-row" data-skill={skill.name} className="min-w-0">
      <div
        className={cn(
          gridClassName,
          "relative rounded-lg px-2 py-2 focus-within:ring-2 focus-within:ring-ring",
          hasContent && "hover:bg-tint",
        )}
      >
        <span className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
          {/* the button's hit area is the whole line (`after:inset-0`); the bar sits above it for its tooltips */}
          <button
            type="button"
            disabled={!hasContent}
            aria-expanded={hasContent ? isOpen : undefined}
            aria-controls={isOpen ? contentId : undefined}
            onClick={() => onToggleSkill(skillKey)}
            className="flex min-w-0 items-center gap-2 text-left outline-none after:absolute after:inset-0 after:rounded-lg enabled:cursor-pointer"
          >
            <ChevronRight aria-hidden className={cn("size-4 shrink-0 text-muted-foreground transition-transform", isOpen && "rotate-90", !hasContent && "invisible")} />
            <span className={cn("min-w-0 font-mono text-sm break-all", isSubSkillLine ? "font-medium" : "font-semibold")}>{skill.name}</span>
          </button>
          {isSubSkillLine && (
            <Badge variant="outline" className="text-[10px]">
              {t("sub-skill")}
            </Badge>
          )}
          {skill.isBaseSkill === true && (
            <Badge variant="secondary" className="text-[10px]" title={t("Pinned into every conversation from its start")}>
              {t("base skill")}
            </Badge>
          )}
          {skill.isPurposeBound === true && (skill.offeredUnderPurposeNames ?? []).length > 1 && (
            <span className="text-xs text-muted-foreground">
              {t("{count, plural, one {under # purpose} other {under # purposes}}", { count: (skill.offeredUnderPurposeNames ?? []).length })}
            </span>
          )}
          {subSkillCount > 0 && (
            <span className="text-xs text-muted-foreground">
              {t("own share")} · {t("{count, plural, one {+# sub-skill} other {+# sub-skills}}", { count: subSkillCount })}{" "}
              {formatTokenFigure(subSkillTotal, { locale })} {t("(counted separately)")}
            </span>
          )}
        </span>
        <span className="hidden text-right text-xs text-muted-foreground md:block">
          <TokenFigure value={skill.catalogLineTokens} />
        </span>
        <span className="text-right text-sm font-medium">
          <TokenFigure value={skill.total} />
        </span>
        <div className="relative z-[1] hidden md:block">
          <ProportionBar
            size="sm"
            showLegend={false}
            aria-label={t("Tokens of %skill%", { replacements: { skill: skill.name } })}
            segments={[
              { key: "instructions", value: skill.instructionTokens ?? 0, colorClassName: SKILL_INSTRUCTIONS_FILL_CLASS_NAME, label: t("Instructions", { context: "skill-catalog" }) },
              { key: "toolDefinitions", value: skill.toolDefTokens ?? 0, colorClassName: SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME, label: t("Tool definitions") },
            ]}
            formatValue={(value) => formatTokenFigure(value, { locale })}
          />
        </div>
        <span className="text-right text-xs text-muted-foreground tabular-nums">{t("{count, plural, one {# tool} other {# tools}}", { count: skill.toolCount ?? 0 })}</span>
        {hasLoads && (
          <span data-slot="skill-load-count" className={cn("hidden text-right text-sm tabular-nums md:block", (loadCountBySkillName.get(skill.name) ?? 0) === 0 && "text-muted-foreground")}>
            {formatUiNumber(loadCountBySkillName.get(skill.name) ?? 0)}
          </span>
        )}
      </div>

      {isOpen && (
        <div id={contentId} data-slot="skill-packages" className="mb-2 ml-4 space-y-2 border-l border-border pl-4">
          {packages.map((skillPackage) => (
            <div key={skillPackage.name} data-package={skillPackage.name} className="min-w-0">
              <div className={cn(gridClassName, "px-2 py-1 text-xs text-muted-foreground")}>
                <span className="min-w-0 font-mono break-all">{skillPackage.name}</span>
                <span className="hidden md:block" />
                <span className="text-right">
                  <TokenFigure value={skillPackage.total} />
                </span>
                <span className="hidden md:block" />
                <span className="text-right tabular-nums">{t("{count, plural, one {# tool} other {# tools}}", { count: skillPackage.toolCount ?? (skillPackage.tools ?? []).length })}</span>
              </div>
              <ul>
                {(skillPackage.tools ?? []).map((tool) => {
                  const hasBreakdown = tool.components !== null && tool.components !== undefined;
                  const widthPercent = heaviestToolTokens > 0 ? Math.max(2, ((tool.tokens ?? 0) / heaviestToolTokens) * 100) : 0;
                  return (
                    <li key={tool.name}>
                      <button
                        type="button"
                        data-slot="skill-tool"
                        data-tool={tool.name}
                        aria-current={selectedToolName === tool.name ? "true" : undefined}
                        onClick={() => onSelectTool(tool.name, skill.name, skillPackage.name)}
                        className={cn(
                          gridClassName,
                          "w-full rounded-md px-2 py-1 text-left outline-none hover:bg-tint focus-visible:ring-2 focus-visible:ring-ring aria-[current=true]:bg-tint-strong",
                        )}
                      >
                        <span className="min-w-0 pl-3 font-mono text-xs break-all text-primary-emphasis">{tool.name}</span>
                        <span className="hidden md:block" />
                        <span className="text-right text-xs">{hasBreakdown ? <TokenFigure value={tool.tokens} /> : <span className="text-destructive">{t("not readable")}</span>}</span>
                        <span aria-hidden className="hidden h-1.5 overflow-hidden rounded-full bg-muted md:block">
                          <span className={cn("block h-full rounded-full", SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME)} style={{ width: `${widthPercent}%` }} />
                        </span>
                        <span />
                      </button>
                    </li>
                  );
                })}
              </ul>
            </div>
          ))}
        </div>
      )}
    </div>
  );
};

/**
 * One skill of the catalog as a line that opens: its name, what it adds to the catalog block, its own total, the split
 * between instructions and tool definitions as a two-colour bar, its tool count; opened, its packages with their tools
 * (each tool with a bar against the skill's heaviest tool and its tokens; a click opens the tool). The sub-skills of a
 * root sit indented below it, each a line of its own: their tokens are counted beside the root's, never inside.
 */
export const SkillTreeRowView = ({ row, sectionKey, openSkillKeys, onToggleSkill, onSelectTool, selectedToolName, loadCountBySkillName }: SkillTreeRowViewProps) => (
  <li data-slot="skill-tree-row" className="min-w-0">
    <SkillLine
      filteredSkill={row.skill}
      sectionKey={sectionKey}
      openSkillKeys={openSkillKeys}
      onToggleSkill={onToggleSkill}
      onSelectTool={onSelectTool}
      selectedToolName={selectedToolName}
      loadCountBySkillName={loadCountBySkillName}
      subSkillCount={row.subSkills.length}
      subSkillTotal={sumSubSkillTotals(row.subSkills.map((subSkill) => subSkill.skill))}
    />
    {row.subSkills.length > 0 && (
      <div data-slot="skill-sub-skills" className="mb-1 ml-4 border-l border-border pl-2">
        {row.subSkills.map((subSkill) => (
          <SkillLine
            key={subSkill.skill.name}
            filteredSkill={subSkill}
            sectionKey={`${sectionKey}/${row.skill.skill.name}`}
            openSkillKeys={openSkillKeys}
            onToggleSkill={onToggleSkill}
            onSelectTool={onSelectTool}
            selectedToolName={selectedToolName}
            loadCountBySkillName={loadCountBySkillName}
            isSubSkillLine
          />
        ))}
      </div>
    )}
  </li>
);
