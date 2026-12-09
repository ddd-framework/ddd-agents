import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Checkbox, Input, Label } from "@mgamadeus/ddd-admin-ui/primitives";
import { Filter, Plus, X } from "lucide-react";
import { useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionReadBoundary, AgentConnectionReadBoundaryKind } from "../agent-connections-types";
import {
  AGENT_CONNECTION_READ_BOUNDARY_ALL_LABEL,
  AGENT_CONNECTION_READ_BOUNDARY_KIND_LABEL,
  AGENT_CONNECTION_READ_BOUNDARY_MAXIMUM_VALUES,
  agentConnectionReadBoundaryKindOf,
  agentConnectionReadBoundaryValuesOf,
} from "./agent-connection-permissions-format";
import { usePermissionWords } from "./permission-parts";
import { usePermissionsApi } from "./use-permissions-api";

export interface AgentConnectionReadBoundaryEditorProps {
  connectionId: number;
  capability: string;
  placeKey: string;
  /** The cell's boundary; `null` = the place gets nothing or the capability has no boundary (nothing shown). */
  readBoundary: AgentConnectionReadBoundary | null | undefined;
}

/**
 * "Narrow the reading" of one cell: what the agent may read of the capability in this place, as a chip
 * ("Label: all mails"), and a picker of what the provider lists (labels, calendars, contact groups, the released
 * folders, channels) with free entry where no list exists. Saved on its own (`POST …/readBoundary`), the history keeps
 * it as a revertible entry. The connection's own folders are its drive roots and change with the drives.
 */
export const AgentConnectionReadBoundaryEditor = ({ connectionId, capability, placeKey, readBoundary }: AgentConnectionReadBoundaryEditorProps) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const freeEntryId = useId();
  const kind: AgentConnectionReadBoundaryKind | null = agentConnectionReadBoundaryKindOf(capability);
  const savedValues = useMemo(() => agentConnectionReadBoundaryValuesOf(readBoundary), [readBoundary]);
  const [isPicking, setPicking] = useState(false);
  const [pickedValues, setPickedValues] = useState<string[]>(savedValues);
  const [freeEntry, setFreeEntry] = useState("");
  const choicesQuery = permissionsApi.useReadBoundaryChoicesQuery({ connectionId, capability }, { skip: !isPicking || kind === null });
  const [setReadBoundary, setReadBoundaryState] = permissionsApi.useSetReadBoundaryMutation();

  useEffect(() => {
    setPickedValues(savedValues);
    setPicking(false);
    setFreeEntry("");
  }, [connectionId, capability, placeKey, savedValues]);

  if (kind === null || readBoundary == null) return null;

  const choices = wireElementsOf(choicesQuery.data?.choices?.choices);
  const allowsFreeEntry = choicesQuery.data?.choices?.allowsFreeEntry !== false;
  const labelsByValue = new Map<string, string>();
  for (const boundaryValue of [...wireElementsOf(readBoundary.values), ...choices]) {
    if (boundaryValue.value != null && boundaryValue.label != null && boundaryValue.label !== "") labelsByValue.set(boundaryValue.value, boundaryValue.label);
  }
  const labelOf = (value: string) => labelsByValue.get(value) ?? value;
  const kindLabel = t(AGENT_CONNECTION_READ_BOUNDARY_KIND_LABEL[kind], { context: "agent-connection-read-boundary" });
  const chipText = `${kindLabel}: ${savedValues.length === 0 ? t(AGENT_CONNECTION_READ_BOUNDARY_ALL_LABEL[kind], { context: "agent-connection-read-boundary" }) : savedValues.map(labelOf).join(", ")}`;
  const canChange = readBoundary.mayChange === true && readBoundary.isManagedByDriveRoots !== true && writesAllowed;
  const isChanged = pickedValues.length !== savedValues.length || pickedValues.some((value) => !savedValues.includes(value));
  const isFull = pickedValues.length >= AGENT_CONNECTION_READ_BOUNDARY_MAXIMUM_VALUES;
  // the picked values the provider does not list (typed in, or gone at the provider) stay visible as their own boxes
  const unlistedValues = pickedValues.filter((value) => !choices.some((choice) => choice.value === value));

  const togglePicked = (value: string) => setPickedValues((current) => (current.includes(value) ? current.filter((entry) => entry !== value) : isFull ? current : [...current, value]));
  const addFreeEntry = () => {
    const value = freeEntry.trim();
    if (value === "" || pickedValues.includes(value) || isFull) return;
    setPickedValues((current) => [...current, value]);
    setFreeEntry("");
  };
  const handleSave = async () => {
    try {
      await setReadBoundary({ connectionId, placeKey, capability, values: pickedValues }).unwrap();
      notify.success(t("Saved"));
      setPicking(false);
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The reading could not be narrowed", { context: "agent-connection-read-boundary" })));
    }
  };

  return (
    <div className="grid gap-2 rounded-xl border px-3 py-2.5" data-testid="cell-read-boundary">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-xs font-bold tracking-wider text-muted-foreground uppercase">{t("Narrow the reading", { context: "agent-connection-read-boundary" })}</span>
        <span className="inline-flex h-6 items-center gap-1 rounded-full bg-muted px-2.5 text-xs font-semibold" data-testid="cell-read-boundary-chip">
          <Filter aria-hidden className="size-3" />
          {chipText}
        </span>
        {canChange && !isPicking && (
          <Button type="button" variant="link" size="sm" className="ml-auto h-auto p-0" onClick={() => setPicking(true)} data-testid="cell-read-boundary-change">
            {t("Change", { context: "agent-connection-permissions" })}
          </Button>
        )}
      </div>
      {readBoundary.isManagedByDriveRoots === true && <p className="text-xs text-muted-foreground">{t("Your own folders are the released drives. Change them with the drives.", { context: "agent-connection-read-boundary" })}</p>}
      {readBoundary.isNarrowedByConnection === true && <p className="text-xs text-muted-foreground">{t("The connection itself is narrowed too: %agentName% reads only what both allow.", { context: "agent-connection-read-boundary", replacements: { agentName } })}</p>}
      {isPicking && (
        <div className="grid gap-2" data-testid="cell-read-boundary-picker">
          <p className="text-xs text-muted-foreground">{t("Nothing picked = everything the level allows.", { context: "agent-connection-read-boundary" })}</p>
          {choicesQuery.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
          {choicesQuery.isError && <StatusCallout size="compact" tone="destructive" title={toFormSubmitError(choicesQuery.error, t("The choices could not be loaded", { context: "agent-connection-read-boundary" })).message} />}
          {(choices.length > 0 || unlistedValues.length > 0) && (
            <ul className="grid max-h-60 gap-1 overflow-y-auto">
              {[...choices.map((choice) => choice.value ?? ""), ...unlistedValues]
                .filter((value) => value !== "")
                .map((value) => {
                  const checkboxId = `${freeEntryId}-${value}`;
                  const isPicked = pickedValues.includes(value);
                  return (
                    <li key={value} className="flex items-center gap-2">
                      <Checkbox id={checkboxId} checked={isPicked} disabled={!isPicked && isFull} onCheckedChange={() => togglePicked(value)} />
                      <Label htmlFor={checkboxId} className="min-w-0 truncate text-sm font-normal">
                        {labelOf(value)}
                      </Label>
                      {labelOf(value) !== value && <span className="truncate text-xs text-muted-foreground">{value}</span>}
                    </li>
                  );
                })}
            </ul>
          )}
          {choicesQuery.isSuccess && choices.length === 0 && !allowsFreeEntry && <p className="text-sm text-muted-foreground">{t("Nothing to pick yet.", { context: "agent-connection-read-boundary" })}</p>}
          {allowsFreeEntry && (
            <div className="flex items-center gap-2">
              <Label htmlFor={freeEntryId} className="sr-only">
                {t("Add by name or id", { context: "agent-connection-read-boundary" })}
              </Label>
              <Input
                id={freeEntryId}
                className="h-8"
                value={freeEntry}
                placeholder={t("Add by name or id", { context: "agent-connection-read-boundary" })}
                onChange={(event) => setFreeEntry(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key !== "Enter") return;
                  event.preventDefault();
                  addFreeEntry();
                }}
                data-testid="cell-read-boundary-free-entry"
              />
              <Button type="button" variant="outline" size="sm" onClick={addFreeEntry} disabled={freeEntry.trim() === "" || isFull}>
                <Plus aria-hidden />
                {t("Add", { context: "agent-connection-read-boundary" })}
              </Button>
            </div>
          )}
          {isFull && <p className="text-xs text-warning">{t("At most %count% entries.", { context: "agent-connection-read-boundary", replacements: { count: AGENT_CONNECTION_READ_BOUNDARY_MAXIMUM_VALUES } })}</p>}
          <div className="flex flex-wrap items-center gap-2">
            <Button type="button" size="sm" onClick={() => void handleSave()} disabled={!isChanged || setReadBoundaryState.isLoading} data-testid="cell-read-boundary-save">
              {setReadBoundaryState.isLoading ? t("Saving…") : t("Save the reading", { context: "agent-connection-read-boundary" })}
            </Button>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => {
                setPickedValues(savedValues);
                setPicking(false);
              }}
            >
              <X aria-hidden />
              {t("Cancel")}
            </Button>
          </div>
        </div>
      )}
    </div>
  );
};
