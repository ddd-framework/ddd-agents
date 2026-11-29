import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { localToday } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { cn, Input, SegmentedControl, type SegmentedControlOption } from "@mgamadeus/ddd-admin-ui/primitives";
import { type AdminPeriod, type AdminPeriodPresetId, type AdminPeriodState, isAdminPeriodDay } from "./admin-period";

export interface AdminPeriodControlProps {
  /** The resolved period (`resolveAdminPeriod` of the screen's state). */
  period: AdminPeriod;
  /** Called with the state to keep (the URL keys `period`, `from`, `to`); a preset of days clears the two days. */
  onChange: (state: AdminPeriodState) => void;
  /** The presets offered, in order; default all five. */
  presets?: readonly AdminPeriodPresetId[];
  className?: string;
}

const PRESET_OPTIONS: Readonly<Record<AdminPeriodPresetId, SegmentedControlOption<AdminPeriodPresetId>>> = {
  "7d": { value: "7d", label: m("7 days", { context: "admin-period" }), context: "admin-period" },
  "14d": { value: "14d", label: m("14 days", { context: "admin-period" }), context: "admin-period" },
  "30d": { value: "30d", label: m("30 days", { context: "admin-period" }), context: "admin-period" },
  "90d": { value: "90d", label: m("90 days", { context: "admin-period" }), context: "admin-period" },
  custom: { value: "custom", label: m("Custom", { context: "admin-period" }), context: "admin-period" },
};

const DEFAULT_PRESETS: readonly AdminPeriodPresetId[] = ["7d", "14d", "30d", "90d", "custom"];

/**
 * The period of an admin screen: the last 7, 14, 30 or 90 days up to today, or two typed days. The custom preset
 * shows two date fields that start with the days of the period shown; each bound limits the other.
 */
export const AdminPeriodControl = ({ period, onChange, presets = DEFAULT_PRESETS, className }: AdminPeriodControlProps) => {
  const { t } = useTranslate();
  const today = localToday();
  return (
    <div data-slot="admin-period-control" className={cn("flex flex-wrap items-center gap-2", className)}>
      <SegmentedControl<AdminPeriodPresetId>
        aria-label={t("Period", { context: "admin-period" })}
        value={period.preset}
        onValueChange={(preset) => onChange(preset === "custom" ? { preset, from: period.from, to: period.to } : { preset, from: "", to: "" })}
        options={presets.map((preset) => PRESET_OPTIONS[preset])}
      />
      {period.preset === "custom" && (
        <span className="flex items-center gap-1.5">
          <Input
            type="date"
            aria-label={t("First day of the period")}
            value={period.from}
            max={period.to}
            onChange={(event) => {
              if (isAdminPeriodDay(event.target.value)) onChange({ preset: "custom", from: event.target.value, to: period.to });
            }}
            className="h-8 w-36"
          />
          <span aria-hidden className="text-muted-foreground">
            –
          </span>
          <Input
            type="date"
            aria-label={t("Last day of the period")}
            value={period.to}
            min={period.from}
            max={today}
            onChange={(event) => {
              if (isAdminPeriodDay(event.target.value)) onChange({ preset: "custom", from: period.from, to: event.target.value });
            }}
            className="h-8 w-36"
          />
        </span>
      )}
    </div>
  );
};
