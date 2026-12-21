import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { MarkdownPreview } from "@mgamadeus/ddd-admin-ui/markdown";
import { EntityDetailShell } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, type PageLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { TriangleAlert } from "lucide-react";
import type { ReactNode } from "react";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentChronicleApi } from "./agent-chronicle-api";
import { CHRONICLE_INTERVAL_CONTEXT, CHRONICLE_INTERVALS, chronicleAreaLabelOf, chronicleFactGroups, chronicleFactsOf, chroniclePeriodLine } from "./agent-chronicle-format";
import type { ChronicleFactWire, ChronicleNodeWire, ChronicleReferenceWire } from "./agent-chronicle-types";
import { ChronicleAreaTag, ChronicleImportance } from "./AgentChronicleParts";

/** The kind of a reference to another chronicle entry (`ChronicleReference::KIND_CHRONICLE_NODE`). */
export const CHRONICLE_NODE_REFERENCE_KIND = "CHRONICLE_NODE";

export interface AgentChronicleEntryScreenProps {
  /** `createAgentChronicleApi(…)` of the host. */
  api: AgentChronicleApi;
  /** The entry's id (from the host's route); an id that is no positive number shows "not found" without a request. */
  chronicleNodeId: number | null | undefined;
  /** The host's route of the list (`AgentChronicleScreen`): the back link. */
  listHref: string;
  /** The host's route of another entry; `null` / absent = covered entries are no links. */
  buildEntryHref?: (chronicleNodeId: number) => string | null;
  /** Where a record the entry names opens in the host (`ORDER`, 812 → `/orders/812`); null = no link. */
  buildReferenceHref?: (kind: string, recordId: number) => string | null;
  /** The title of a group of records by its kind (`ORDER` → "Orders"); null = the kind in words. */
  describeReferenceKind?: (kind: string) => string | null;
  /** The name of a host area for a person; null = the area's name in words. */
  describeArea?: (area: string) => string | null;
  /** What a number counts, by its key (translated by the host); null = the server's English label. */
  describeFactLabel?: (key: string, serverLabel: string) => string | null;
  linkComponent?: PageLinkComponent;
  headerActions?: ReactNode;
}

const SUMMARY_MARKDOWN_CLASS = "text-sm [&_h2]:mt-5! [&_h2]:mb-1.5! [&_h2]:border-0! [&_h2]:pb-0! [&_h2]:text-sm! [&_h2]:font-semibold! [&_h2:first-child]:mt-0!";

const FACT_GRID_CLASS = "grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4";

const CardTitle = ({ children }: { children: string }) => <h2 className="text-base font-semibold">{children}</h2>;

/** A number with its unit (`12 km`); a count has none. */
const factValueOf = (fact: ChronicleFactWire): string => {
  const value = typeof fact.value === "number" ? formatUiNumber(fact.value, { maximumFractionDigits: 1 }) : "—";
  return fact.unit ? `${value} ${fact.unit}` : value;
};

/** A key in words: `REMARKABLE_TICKET` → "Remarkable ticket". */
const wordsOf = (value: string): string => {
  const words = value.toLowerCase().split("_").filter((word) => word !== "");
  return words.length === 0 ? value : words.join(" ").replace(/^./, (first) => first.toUpperCase());
};

interface EntryBodyProps extends Omit<AgentChronicleEntryScreenProps, "api" | "chronicleNodeId" | "listHref" | "headerActions"> {
  node: ChronicleNodeWire;
  knownAreas: string[];
}

const ChronicleFacts = ({ node, knownAreas, describeArea, describeFactLabel }: EntryBodyProps) => {
  const { t } = useTranslate();
  const groups = chronicleFactGroups(chronicleFactsOf(node), knownAreas);
  return (
    <Card>
      <CardContent className="space-y-3">
        <CardTitle>{t("Numbers", { context: "chronicle-entry" })}</CardTitle>
        {groups.map(({ area, facts }) => (
          <section key={area ?? "own"} className="space-y-1.5">
            {area && <h3 className="text-xs font-semibold tracking-[0.08em] text-muted-foreground uppercase">{chronicleAreaLabelOf(area, t, describeArea)}</h3>}
            <dl className={FACT_GRID_CLASS}>
              {facts.map((fact) => {
                const key = fact.key ?? "";
                const ownKey = area ? key.slice(area.length + 1) : key;
                const serverLabel = (fact.label ?? ownKey).replace(area ? `${area}: ` : "", "");
                return (
                  <div key={key || serverLabel} className="flex min-w-0 flex-col-reverse rounded-[10px] bg-surface-warm px-3 py-2">
                    <dt className="text-xs break-words text-muted-foreground" title={key}>
                      {describeFactLabel?.(ownKey, serverLabel) ?? serverLabel}
                    </dt>
                    <dd className="text-lg font-semibold tabular-nums">{factValueOf(fact)}</dd>
                  </div>
                );
              })}
            </dl>
          </section>
        ))}
      </CardContent>
    </Card>
  );
};

const ChronicleReferences = ({ node, buildEntryHref, buildReferenceHref, describeReferenceKind, linkComponent }: EntryBodyProps) => {
  const { t } = useTranslate();
  const references = wireElementsOf<ChronicleReferenceWire>(node.references);
  const kinds = [...new Set(references.map((reference) => reference.kind ?? ""))].filter((kind) => kind !== "");
  const hrefOf = (kind: string, recordId: number | null | undefined): string | null => {
    if (typeof recordId !== "number") return null;
    return kind === CHRONICLE_NODE_REFERENCE_KIND ? (buildEntryHref?.(recordId) ?? null) : (buildReferenceHref?.(kind, recordId) ?? null);
  };
  return (
    <Card>
      <CardContent className="space-y-4">
        <CardTitle>{t("Records", { context: "chronicle-entry" })}</CardTitle>
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {kinds.map((kind) => {
            const items = references.filter((reference) => reference.kind === kind);
            const kindTitle = kind === CHRONICLE_NODE_REFERENCE_KIND ? t("Chronicle entries", { context: "chronicle-reference" }) : (describeReferenceKind?.(kind) ?? wordsOf(kind));
            return (
              <section key={kind} className="min-w-0 space-y-1.5">
                <h3 className="text-xs font-semibold tracking-[0.08em] text-muted-foreground uppercase">{kindTitle}</h3>
                <ul className="space-y-1 text-sm">
                  {items.map((reference) => (
                    <li key={`${reference.recordId ?? "none"}-${reference.label ?? ""}`} className="flex min-w-0 items-baseline gap-2">
                      <AdminHrefLink href={hrefOf(kind, reference.recordId)} linkComponent={linkComponent} className="truncate font-medium">
                        {reference.label?.trim() || `#${reference.recordId ?? "?"}`}
                      </AdminHrefLink>
                      {reference.label?.trim() && typeof reference.recordId === "number" && (
                        <span className="shrink-0 font-mono text-xs text-muted-foreground tabular-nums">#{reference.recordId}</span>
                      )}
                    </li>
                  ))}
                </ul>
              </section>
            );
          })}
        </div>
      </CardContent>
    </Card>
  );
};

const ChronicleEntryBody = (props: EntryBodyProps) => {
  const { t } = useTranslate();
  const { node } = props;
  const attention = (node.attention?.items ?? []).filter((item) => item.trim() !== "");
  return (
    <div className="space-y-4">
      {node.headline && <p className="text-lg font-semibold text-balance">{node.headline}</p>}
      {attention.length > 0 && (
        <Card>
          <CardContent className="space-y-3">
            <CardTitle>{t("Keep an eye on", { context: "chronicle-entry" })}</CardTitle>
            <ul className="space-y-2">
              {attention.map((item) => (
                <li key={item} className="flex gap-2 text-sm">
                  <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
                  <span>{item}</span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
      <Card>
        <CardContent className="space-y-3">
          <CardTitle>{t("Summary", { context: "chronicle-entry" })}</CardTitle>
          {node.summaryText ? (
            <MarkdownPreview source={node.summaryText} untrusted className={SUMMARY_MARKDOWN_CLASS} />
          ) : (
            <p className="text-sm text-muted-foreground">{t("This entry has no summary.")}</p>
          )}
        </CardContent>
      </Card>
      {chronicleFactsOf(node).length > 0 && <ChronicleFacts {...props} />}
      {wireElementsOf(node.references).length > 0 && <ChronicleReferences {...props} />}
      {node.aiModelName && <p className="text-xs text-muted-foreground">{t("Model: %model%", { context: "chronicle-entry", replacements: { model: node.aiModelName } })}</p>}
    </div>
  );
};

/**
 * One entry of the agent's chronicle (`ChronicleNodesControllerTrait`: `GET /{chronicleNodeId}`), read-only: headline,
 * attention items, the summary, the numbers (an overall entry's per area) and the records it names. An entry of an area
 * the account may not read answers "not found".
 */
export const AgentChronicleEntryScreen = ({ api, chronicleNodeId, listHref, headerActions, ...bodyProps }: AgentChronicleEntryScreenProps) => {
  const { t } = useTranslate();
  const validId = typeof chronicleNodeId === "number" && Number.isInteger(chronicleNodeId) && chronicleNodeId > 0 ? chronicleNodeId : null;
  const entryQuery = api.useChronicleNodeQuery({ chronicleNodeId: validId ?? 0 }, { skip: validId === null });
  const areasQuery = api.useChronicleAreasQuery();
  const knownAreas = wireElementsOf(areasQuery.currentData?.chronicleAreas)
    .map((area) => area.name ?? "")
    .filter((name) => name !== "");
  const back = { href: listHref, label: t("Back to the chronicle") };
  const node = validId === null ? null : entryQuery.currentData?.chronicleNode;
  const entryError = validId !== null && !node && entryQuery.isError ? normalizeDddError(entryQuery.error, t("The chronicle entry could not be loaded.")) : null;
  // a 404 (no entry, or one of an area the account may not read) is said in the user's language, never the API's text
  const failure = validId === null || entryError?.status === 404 ? t("Chronicle entry not found.") : entryError?.message;
  const interval = node?.periodType && Object.hasOwn(CHRONICLE_INTERVALS, node.periodType) ? (node.periodType as keyof typeof CHRONICLE_INTERVALS) : null;
  return (
    <EntityDetailShell
      title={node ? chroniclePeriodLine(node, t) : null}
      fallbackTitle={validId === null ? t("Chronicle entry", { context: "chronicle-entry" }) : t("Chronicle entry #%id%", { replacements: { id: String(validId) } })}
      description={
        node ? (
          <span className="inline-flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
            {interval && <span>{t(CHRONICLE_INTERVALS[interval], { context: CHRONICLE_INTERVAL_CONTEXT })}</span>}
            <ChronicleAreaTag area={node.area} describeArea={bodyProps.describeArea} />
            <ChronicleImportance importance={node.importance} />
          </span>
        ) : undefined
      }
      back={back}
      actions={headerActions}
      linkComponent={bodyProps.linkComponent}
      metadata={node ? { id: node.id ?? undefined, changeHistory: node.changeHistory ?? undefined } : undefined}
      isLoading={validId !== null && entryQuery.isFetching && !node}
      error={failure}
    >
      {node ? <ChronicleEntryBody node={node} knownAreas={knownAreas} {...bodyProps} /> : null}
    </EntityDetailShell>
  );
};
