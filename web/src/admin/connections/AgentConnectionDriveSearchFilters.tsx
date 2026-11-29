import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button, cn, Input, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { SlidersHorizontal } from "lucide-react";
import { type ReactNode, useId } from "react";
import {
  AGENT_CONNECTION_DRIVE_SEARCH_FILTER_FIELDS,
  AGENT_CONNECTION_DRIVE_SEARCH_TYPE_LABEL,
  type AgentConnectionDriveSearchFilterField,
  type AgentConnectionDriveSearchFilterName,
  type AgentConnectionDriveSearchFilters,
  type AgentConnectionDriveSearchType,
  countActiveAgentConnectionDriveSearchFilters,
  EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS,
  isAgentConnectionDriveSearchFilterFieldSupported,
  isAgentConnectionDriveSearchRangeReversed,
} from "./agent-connection-drive-scope";

/** A place the search can stay below; `null` = everywhere. */
export interface AgentConnectionDriveSearchLocation {
  folderId: string | null;
  label: string;
}

const EVERYWHERE = "__everywhere__";

interface FilterToggleProps {
  isOpen: boolean;
  activeCount: number;
  onToggle: () => void;
  controlsId: string;
}

/** "Filters" beside the search field: opens and closes the filters, the number says how many are set. */
export const AgentConnectionDriveSearchFilterToggle = ({ isOpen, activeCount, onToggle, controlsId }: FilterToggleProps) => {
  const { t } = useTranslate();
  return (
    <Button
      type="button"
      variant="outline"
      size="sm"
      className={cn((isOpen || activeCount > 0) && "border-brand-emphasis")}
      aria-expanded={isOpen}
      aria-controls={controlsId}
      onClick={onToggle}
      data-testid="agent-connection-drive-search-filters-toggle"
    >
      <SlidersHorizontal aria-hidden />
      {t("Filters", { context: "agent-connection-drive-search" })}
      {activeCount > 0 && <span className="rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground">{activeCount}</span>}
    </Button>
  );
};

interface FilterFieldProps {
  field: AgentConnectionDriveSearchFilterField;
  label: string;
  supported: readonly AgentConnectionDriveSearchFilterName[];
  warning?: string | null;
  children: (isDisabled: boolean) => ReactNode;
}

const FilterField = ({ field, label, supported, warning = null, children }: FilterFieldProps) => {
  const { t } = useTranslate();
  const isSupported = isAgentConnectionDriveSearchFilterFieldSupported(field, supported);
  return (
    <fieldset className="min-w-0 space-y-1.5" disabled={!isSupported} data-search-filter={field} data-supported={isSupported ? "" : undefined}>
      <legend className="flex flex-wrap items-baseline gap-x-2 text-xs font-medium text-muted-foreground">
        <span>{label}</span>
        {!isSupported && <span className="font-normal">{t("comes soon", { context: "agent-connection-drive-search" })}</span>}
      </legend>
      {children(!isSupported)}
      {warning !== null && isSupported && <p className="text-xs text-warning">{warning}</p>}
    </fieldset>
  );
};

export interface AgentConnectionDriveSearchFiltersPanelProps {
  id: string;
  filters: AgentConnectionDriveSearchFilters;
  onChange: (filters: AgentConnectionDriveSearchFilters) => void;
  /** The filters the server applies (`supportedSearchFilters`); the others are shown off. */
  supported: readonly AgentConnectionDriveSearchFilterName[];
  /** The kinds offered (the picker: folders and shared drives). */
  typeOptions: readonly AgentConnectionDriveSearchType[];
  /** The places the search can stay below, after "Everywhere". */
  locations: readonly AgentConnectionDriveSearchLocation[];
  /** The controls shown (default all; the picker leaves out the size, folders have none). */
  fields?: readonly AgentConnectionDriveSearchFilterField[];
}

/**
 * The filters of a drive search: changed and created between two days, kind, size in megabytes, and the place it stays
 * below. A filter the server does not apply (`supportedSearchFilters`) is shown off with "comes soon" and never sent;
 * a range whose start lies after its end is named, the search still runs.
 */
export const AgentConnectionDriveSearchFiltersPanel = ({
  id,
  filters,
  onChange,
  supported,
  typeOptions,
  locations,
  fields = AGENT_CONNECTION_DRIVE_SEARCH_FILTER_FIELDS,
}: AgentConnectionDriveSearchFiltersPanelProps) => {
  const { t } = useTranslate();
  const idPrefix = useId();
  const set = (changes: Partial<AgentConnectionDriveSearchFilters>) => onChange({ ...filters, ...changes });
  const activeCount = countActiveAgentConnectionDriveSearchFilters(filters, supported);
  const reversedDays = t("The start lies after the end.", {
    context: "agent-connection-drive-search",
  });
  const dayRange = (fromKey: "modifiedFrom" | "createdFrom", toKey: "modifiedTo" | "createdTo", isDisabled: boolean) => (
    <div className="grid grid-cols-2 gap-2">
      <Input
        type="date"
        aria-label={t("From", { context: "agent-connection-drive-search" })}
        value={filters[fromKey]}
        max={filters[toKey] || undefined}
        disabled={isDisabled}
        onChange={(event) => set({ [fromKey]: event.target.value })}
      />
      <Input
        type="date"
        aria-label={t("To", { context: "agent-connection-drive-search" })}
        value={filters[toKey]}
        min={filters[fromKey] || undefined}
        disabled={isDisabled}
        onChange={(event) => set({ [toKey]: event.target.value })}
      />
    </div>
  );

  return (
    <div id={id} className="space-y-3 rounded-xl border bg-muted/30 p-3" data-testid="agent-connection-drive-search-filters">
      <div className="grid gap-3 sm:grid-cols-2">
        {fields.includes("modified") && (
          <FilterField
            field="modified"
            label={t("Changed", { context: "agent-connection-drive-search" })}
            supported={supported}
            warning={isAgentConnectionDriveSearchRangeReversed(filters.modifiedFrom, filters.modifiedTo, "day") ? reversedDays : null}
          >
            {(isDisabled) => dayRange("modifiedFrom", "modifiedTo", isDisabled)}
          </FilterField>
        )}
        {fields.includes("created") && (
          <FilterField
            field="created"
            label={t("Created", { context: "agent-connection-drive-search" })}
            supported={supported}
            warning={isAgentConnectionDriveSearchRangeReversed(filters.createdFrom, filters.createdTo, "day") ? reversedDays : null}
          >
            {(isDisabled) => dayRange("createdFrom", "createdTo", isDisabled)}
          </FilterField>
        )}
        {fields.includes("types") && (
          <FilterField field="types" label={t("Kind", { context: "agent-connection-drive-search" })} supported={supported}>
            {(isDisabled) => (
              <div className="flex flex-wrap gap-1.5">
                {typeOptions.map((type) => {
                  const isOn = filters.types.includes(type);
                  return (
                    <button
                      key={type}
                      type="button"
                      aria-pressed={isOn}
                      disabled={isDisabled}
                      className={cn(
                        "rounded-full border px-2.5 py-1 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-50",
                        isOn ? "border-brand-emphasis bg-brand-light/60 text-foreground" : "bg-card text-muted-foreground hover:text-foreground",
                      )}
                      onClick={() =>
                        set({
                          types: isOn ? filters.types.filter((entry) => entry !== type) : [...filters.types, type],
                        })
                      }
                    >
                      {t(AGENT_CONNECTION_DRIVE_SEARCH_TYPE_LABEL[type], {
                        context: type === "FOLDER" || type === "SHARED_DRIVE" ? "agent-connection-drive" : "agent-connection-drive-type",
                      })}
                    </button>
                  );
                })}
              </div>
            )}
          </FilterField>
        )}
        {fields.includes("size") && (
          <FilterField
            field="size"
            label={t("Size in MB", { context: "agent-connection-drive-search" })}
            supported={supported}
            warning={
              isAgentConnectionDriveSearchRangeReversed(filters.minSizeMegabytes, filters.maxSizeMegabytes, "size")
                ? t("The smallest size is above the largest.", {
                    context: "agent-connection-drive-search",
                  })
                : null
            }
          >
            {(isDisabled) => (
              <div className="grid grid-cols-2 gap-2">
                <Input
                  inputMode="decimal"
                  placeholder={t("at least", {
                    context: "agent-connection-drive-search",
                  })}
                  aria-label={t("At least (MB)", {
                    context: "agent-connection-drive-search",
                  })}
                  value={filters.minSizeMegabytes}
                  disabled={isDisabled}
                  onChange={(event) => set({ minSizeMegabytes: event.target.value })}
                />
                <Input
                  inputMode="decimal"
                  placeholder={t("at most", {
                    context: "agent-connection-drive-search",
                  })}
                  aria-label={t("At most (MB)", {
                    context: "agent-connection-drive-search",
                  })}
                  value={filters.maxSizeMegabytes}
                  disabled={isDisabled}
                  onChange={(event) => set({ maxSizeMegabytes: event.target.value })}
                />
              </div>
            )}
          </FilterField>
        )}
        {fields.includes("location") && (
          <FilterField field="location" label={t("Place", { context: "agent-connection-drive-search" })} supported={supported}>
            {(isDisabled) => (
              <Select value={filters.inFolderId ?? EVERYWHERE} disabled={isDisabled} onValueChange={(value) => set({ inFolderId: value === EVERYWHERE ? null : value })}>
                <SelectTrigger
                  id={`${idPrefix}-place`}
                  className="w-full"
                  aria-label={t("Place", {
                    context: "agent-connection-drive-search",
                  })}
                >
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={EVERYWHERE}>
                    {t("Everywhere", {
                      context: "agent-connection-drive-search",
                    })}
                  </SelectItem>
                  {locations.map((location) =>
                    location.folderId === null ? null : (
                      <SelectItem key={location.folderId} value={location.folderId}>
                        {t("In “%name%”", {
                          context: "agent-connection-drive-search",
                          replacements: { name: location.label },
                        })}
                      </SelectItem>
                    ),
                  )}
                </SelectContent>
              </Select>
            )}
          </FilterField>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-xs text-muted-foreground">
          {supported.length === 0
            ? t("The provider’s search of this connection matches names only for now.", { context: "agent-connection-drive-search" })
            : t("Filters narrow the search by name.", {
                context: "agent-connection-drive-search",
              })}
        </p>
        {activeCount > 0 && (
          <Button type="button" variant="ghost" size="sm" onClick={() => onChange(EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS)}>
            {t("Clear filters", { context: "agent-connection-drive-search" })}
          </Button>
        )}
      </div>
    </div>
  );
};
