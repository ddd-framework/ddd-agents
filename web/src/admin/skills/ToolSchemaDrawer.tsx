import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { CopyButton } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { SegmentedControl, type SegmentedControlOption } from "@mgamadeus/ddd-admin-ui/primitives";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@mgamadeus/ddd-admin-ui/primitives";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { useMemo, useState } from "react";
import { Disclosure } from "../blocks/Disclosure";
import { formatJsonText } from "../blocks/json-tree";
import { JsonTree } from "../blocks/JsonTree";
import { ProportionBar, type ProportionBarSegment } from "../blocks/ProportionBar";
import { formatTokenFigure } from "../blocks/token-figure";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentSkillCatalogApi } from "./agent-skill-catalog-api";
import { skillToolTokenPartFillClassNameOf } from "./skill-catalog-colors";
import { buildSkillToolParameterRows, buildSkillToolTokenParts, skillToolDescriptionOf, type SkillToolTokenPartKind } from "./skill-catalog-tree";

export interface ToolSchemaDrawerProps {
  /** `createAgentSkillCatalogApi(…)` of the host. */
  api: AgentSkillCatalogApi;
  /** The tool shown; `null` closes the drawer. */
  toolName: string | null;
  onClose: () => void;
  /** The skill the tool was opened from; default the skill the documentation names. */
  skillName?: string;
  /** The package the tool was opened from; default the package the documentation names. */
  packageName?: string;
  /** The other skills that expose the same tool. */
  otherSkillNames?: readonly string[];
}

type SchemaView = "tree" | "raw";

const SCHEMA_VIEW_OPTIONS: readonly SegmentedControlOption<SchemaView>[] = [
  { value: "tree", label: m("Tree", { context: "payload-view" }), context: "payload-view" },
  { value: "raw", label: m("Raw", { context: "payload-view" }), context: "payload-view" },
];

/**
 * One tool of the skill catalog in a side sheet: the skill and package that expose it and what its wire schema costs
 * per turn, the tokens of the schema by part (description, every parameter, the structural envelope, shared
 * definitions) as a bar with a legend, the parameters as a table (name, type, required, tokens, description) and the
 * schema exactly as the model receives it (tree, raw, copy).
 */
export const ToolSchemaDrawer = ({ api, toolName, onClose, skillName, packageName, otherSkillNames = [] }: ToolSchemaDrawerProps) => {
  const { t } = useTranslate();
  const [schemaView, setSchemaView] = useState<SchemaView>("tree");
  const query = api.useSkillToolDocumentationQuery({ toolName: toolName ?? "" }, { skip: toolName === null });
  // the data of the tool asked for now, never the previous tool's while the next one loads
  const documentation = toolName === null ? null : (query.currentData?.documentation ?? null);

  const tokenSegments = useMemo((): ProportionBarSegment[] => {
    const positions = new Map<SkillToolTokenPartKind, number>();
    const partLabels: Readonly<Record<SkillToolTokenPartKind, string>> = {
      description: t("Description", { context: "tool-schema-part" }),
      parameter: "",
      envelope: t("Envelope", { context: "tool-schema-part" }),
      definition: "",
    };
    return buildSkillToolTokenParts(documentation?.components).map((part) => {
      const position = positions.get(part.kind) ?? 0;
      positions.set(part.kind, position + 1);
      return {
        key: part.key,
        value: part.tokens,
        colorClassName: skillToolTokenPartFillClassNameOf(part.kind, position),
        label: part.kind === "definition" ? `$defs.${part.name}` : part.name !== "" ? part.name : partLabels[part.kind],
        valueText: formatTokenFigure(part.tokens, { locale: getUiLocale() }),
      };
    });
  }, [documentation, t]);
  const parameterRows = useMemo(() => buildSkillToolParameterRows(documentation?.openAiToolSchema, documentation?.components), [documentation]);
  const schemaText = useMemo(() => formatJsonText(documentation?.openAiToolSchema ?? null), [documentation]);
  const toolDescription = skillToolDescriptionOf(documentation?.openAiToolSchema);
  const shownSkillName = skillName ?? documentation?.skill ?? "";
  const shownPackageName = packageName ?? documentation?.package ?? "";

  return (
    <Sheet
      open={toolName !== null}
      onOpenChange={(isOpen) => {
        if (!isOpen) onClose();
      }}
    >
      <SheetContent side="right" data-slot="tool-schema-drawer" className="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-3xl">
        <SheetHeader className="border-b border-border px-6 py-4 pr-12">
          <SheetTitle className="font-mono text-lg break-all">{toolName ?? ""}</SheetTitle>
          <SheetDescription asChild>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
              {shownSkillName !== "" && (
                <span>
                  {t("Skill", { context: "tool-schema" })} <span className="font-mono font-medium text-foreground">{shownSkillName}</span>
                </span>
              )}
              {shownPackageName !== "" && (
                <span>
                  · {t("Package", { context: "tool-schema" })} <span className="font-mono font-medium text-foreground">{shownPackageName}</span>
                </span>
              )}
              {documentation && (
                <span>
                  · <TokenFigure value={documentation.tokens ?? documentation.components?.total} className="font-medium text-foreground" suffix={t("tokens per turn")} />
                </span>
              )}
            </div>
          </SheetDescription>
          {otherSkillNames.length > 0 && (
            <p className="text-xs text-muted-foreground">
              {t("Also exposed by")}: <span className="font-mono">{otherSkillNames.join(", ")}</span>
            </p>
          )}
        </SheetHeader>

        <div className="min-w-0 space-y-6 px-6 py-5">
          {query.isError ? (
            <StatusCallout size="compact" tone="destructive" title={t("The tool documentation could not be loaded.")} description={normalizeDddError(query.error, "").message} />
          ) : documentation === null ? (
            <div className="space-y-3">
              <Skeleton className="h-5 w-full rounded-md" />
              <Skeleton className="h-4 w-2/3" />
              <Skeleton className="h-40 w-full rounded-lg" />
            </div>
          ) : (
            <>
              <section className="space-y-2">
                <h3 className="text-sm font-semibold">{t("Token breakdown")}</h3>
                {tokenSegments.length > 0 ? (
                  <ProportionBar aria-label={t("Tokens of the tool's wire schema by part")} segments={tokenSegments} />
                ) : (
                  <p className="text-sm text-muted-foreground">{t("No token breakdown for this tool.")}</p>
                )}
              </section>

              <section className="space-y-2">
                <h3 className="text-sm font-semibold">{t("Parameters")}</h3>
                {parameterRows.length === 0 ? (
                  <p className="text-sm text-muted-foreground">{t("This tool takes no parameters.")}</p>
                ) : (
                  <div className="rounded-xl border bg-card">
                    <Table data-slot="tool-parameters" className="table-fixed text-xs">
                      <TableHeader>
                        <TableRow className="hover:bg-transparent">
                          <TableHead className="h-8 w-[28%] px-3 text-xs text-muted-foreground">{t("Parameter")}</TableHead>
                          <TableHead className="h-8 w-[17%] px-3 text-xs text-muted-foreground">{t("Type", { context: "tool-schema" })}</TableHead>
                          <TableHead className="h-8 w-[11%] px-3 text-right text-xs text-muted-foreground">{t("≈ Tokens")}</TableHead>
                          <TableHead className="h-8 px-3 text-xs text-muted-foreground">{t("Description", { context: "tool-schema-part" })}</TableHead>
                        </TableRow>
                      </TableHeader>
                      <TableBody>
                        {parameterRows.map((parameter) => (
                          <TableRow key={parameter.name} className="hover:bg-transparent">
                            <TableCell className="px-3 py-2 align-top font-mono font-medium break-all whitespace-normal">
                              {parameter.name}
                              {parameter.isRequired && (
                                <Badge variant="secondary" className="ml-2 align-middle font-sans text-[10px]">
                                  {t("required", { context: "tool-schema" })}
                                </Badge>
                              )}
                            </TableCell>
                            <TableCell className="px-3 py-2 align-top font-mono break-words whitespace-normal text-muted-foreground">{parameter.type}</TableCell>
                            <TableCell className="px-3 py-2 text-right align-top tabular-nums">
                              {parameter.tokens === null ? "—" : formatTokenFigure(parameter.tokens, { isEstimate: false, locale: getUiLocale() })}
                            </TableCell>
                            <TableCell className="px-3 py-2 align-top break-words whitespace-pre-line text-muted-foreground">{parameter.description}</TableCell>
                          </TableRow>
                        ))}
                      </TableBody>
                    </Table>
                  </div>
                )}
              </section>

              {toolDescription !== "" && (
                <Disclosure title={t("Tool description")} meta={<TokenFigure value={documentation.components?.description} className="text-xs" />} className="rounded-xl border bg-card px-3 py-1.5">
                  <p className="pt-1 pb-2 text-sm break-words whitespace-pre-wrap text-muted-foreground">{toolDescription}</p>
                </Disclosure>
              )}

              <Disclosure title={t("Show raw wire schema (what the model receives)")} className="rounded-xl border bg-card px-3 py-1.5">
                <div data-slot="tool-wire-schema" className="space-y-2 pt-1 pb-2">
                  <div className="flex items-center gap-2">
                    <SegmentedControl<SchemaView> aria-label={m("Schema view")} value={schemaView} onValueChange={setSchemaView} options={SCHEMA_VIEW_OPTIONS} />
                    <CopyButton value={schemaText} label={m("Copy schema")} className="ml-auto" />
                  </div>
                  {schemaView === "tree" ? (
                    <div className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/40 p-3">
                      <JsonTree value={documentation.openAiToolSchema ?? null} defaultExpandDepth={3} aria-label={t("Wire schema of the tool")} />
                    </div>
                  ) : (
                    <pre className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/40 p-3 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap">{schemaText}</pre>
                  )}
                </div>
              </Disclosure>
            </>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
};
