/**
 * Fill classes for parts of a whole (proportion bars, legends): the slots of the host's categorical series palette
 * (`--series-1` … `--series-8`, a fixed, validated order) and two neutral slots. A host without the series properties
 * gets the colour role named as the fallback. Each slot has three steps of one hue (full, 70 %, 45 %): neighbours of the
 * same kind take different steps, so the 2 px gap between them is not the only thing that separates them. The classes
 * are literals, so the host's Tailwind build finds them in the package's JavaScript.
 */
export type SeriesFillSlot = "series1" | "series2" | "series3" | "series4" | "series5" | "series6" | "series7" | "series8" | "neutral" | "ink";

/** The three steps of one slot, strongest first. */
export type SeriesFillSteps = readonly [string, string, string];

export const SERIES_FILL_CLASS_NAMES: Readonly<Record<SeriesFillSlot, SeriesFillSteps>> = {
  series1: [
    "bg-[color:var(--series-1,var(--brand))]",
    "bg-[color:var(--series-1,var(--brand))]/70",
    "bg-[color:var(--series-1,var(--brand))]/45",
  ],
  series2: [
    "bg-[color:var(--series-2,var(--warning))]",
    "bg-[color:var(--series-2,var(--warning))]/70",
    "bg-[color:var(--series-2,var(--warning))]/45",
  ],
  series3: [
    "bg-[color:var(--series-3,var(--primary))]",
    "bg-[color:var(--series-3,var(--primary))]/70",
    "bg-[color:var(--series-3,var(--primary))]/45",
  ],
  series4: [
    "bg-[color:var(--series-4,var(--warning))]",
    "bg-[color:var(--series-4,var(--warning))]/70",
    "bg-[color:var(--series-4,var(--warning))]/45",
  ],
  series5: [
    "bg-[color:var(--series-5,var(--destructive))]",
    "bg-[color:var(--series-5,var(--destructive))]/70",
    "bg-[color:var(--series-5,var(--destructive))]/45",
  ],
  series6: [
    "bg-[color:var(--series-6,var(--success))]",
    "bg-[color:var(--series-6,var(--success))]/70",
    "bg-[color:var(--series-6,var(--success))]/45",
  ],
  series7: [
    "bg-[color:var(--series-7,var(--info))]",
    "bg-[color:var(--series-7,var(--info))]/70",
    "bg-[color:var(--series-7,var(--info))]/45",
  ],
  series8: [
    "bg-[color:var(--series-8,var(--destructive))]",
    "bg-[color:var(--series-8,var(--destructive))]/70",
    "bg-[color:var(--series-8,var(--destructive))]/45",
  ],
  neutral: ["bg-muted-foreground", "bg-muted-foreground/60", "bg-muted-foreground/30"],
  ink: ["bg-foreground/80", "bg-foreground/55", "bg-foreground/30"],
};

/** The fill class of a slot for the n-th part of that slot (0-based): the steps repeat, strongest first. */
export const seriesFillClassNameOf = (slot: SeriesFillSlot, positionInSlot = 0): string => {
  const steps = SERIES_FILL_CLASS_NAMES[slot];
  return steps[((positionInSlot % steps.length) + steps.length) % steps.length] ?? steps[0];
};
