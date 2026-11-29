import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell } from "@mgamadeus/ddd-admin-ui/list";
import { DefinitionList, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { type PageLinkComponent, Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import type { AdminPeriod } from "../period/admin-period";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import type { AgentToolResponseSample, AgentToolResponseStat } from "./agent-control-panel-types";

export interface ToolResponseSamplesDrawerProps {
  api: Pick<AgentControlPanelApi, "useToolResponseSamplesQuery">;
  /** The tool shown; `null` closes the drawer. */
  toolName: string | null;
  onClose: () => void;
  period: Pick<AdminPeriod, "from" | "to">;
  /** The tool's row of the statistics, for the figures above the list. */
  stat?: AgentToolResponseStat | null;
  /** How many responses are listed (default 20, at most 100). */
  limit?: number;
  linkComponent?: PageLinkComponent;
  buildConversationHref?: (conversationId: number) => string | null;
}

/**
 * The largest responses of one tool in a period, in a side sheet: the tool's figures of the range and one line per
 * stored response (when, the size of the result and of the arguments in characters, the conversation it happened in).
 */
export const ToolResponseSamplesDrawer = ({ api, toolName, onClose, period, stat, limit = 20, linkComponent, buildConversationHref }: ToolResponseSamplesDrawerProps) => {
  const { t } = useTranslate();
  const query = api.useToolResponseSamplesQuery({ toolName: toolName ?? "", from: period.from, to: period.to, limit }, { skip: toolName === null });
  const samples = toolName === null ? [] : wireElementsOf<AgentToolResponseSample>(query.currentData?.samples);
  const isLoading = toolName !== null && query.currentData === undefined && !query.isError;
  return (
    <Sheet
      open={toolName !== null}
      onOpenChange={(isOpen) => {
        if (!isOpen) onClose();
      }}
    >
      <SheetContent side="right" data-slot="tool-response-samples-drawer" className="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-2xl">
        <SheetHeader className="border-b border-border px-6 py-4 pr-12">
          <SheetTitle className="font-mono text-lg break-all">{toolName ?? ""}</SheetTitle>
          <SheetDescription>{t("The largest responses of this tool in the period, in characters.")}</SheetDescription>
        </SheetHeader>
        <div className="min-w-0 space-y-5 px-6 py-5">
          {stat && (
            <DefinitionList
              columns={2}
              items={[
                { label: t("Calls", { context: "agent-statistics" }), value: formatUiNumber(stat.callCount ?? 0) },
                { label: t("Failed", { context: "agent-statistics" }), value: stat.failedCallCount === null || stat.failedCallCount === undefined ? "–" : formatUiNumber(stat.failedCallCount) },
                { label: t("Ø size"), value: formatUiNumber(stat.avgResultChars ?? 0) },
                { label: t("Largest", { context: "agent-statistics" }), value: formatUiNumber(stat.maxResultChars ?? 0) },
                { label: t("Total size"), value: formatUiNumber(stat.sumResultChars ?? 0) },
              ]}
            />
          )}
          {query.isError ? (
            <StatusCallout size="compact" tone="destructive" title={t("The responses could not be loaded.")} description={normalizeDddError(query.error, "").message} />
          ) : isLoading ? (
            <div className="space-y-2">
              <Skeleton className="h-9 w-full" />
              <Skeleton className="h-9 w-full" />
              <Skeleton className="h-9 w-full" />
            </div>
          ) : samples.length === 0 ? (
            <p className="py-6 text-center text-sm text-muted-foreground">{t("No stored response of this tool in the period.")}</p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="text-xs text-muted-foreground">{t("When", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="text-right text-xs text-muted-foreground">{t("Result", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="text-right text-xs text-muted-foreground">{t("Arguments", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="text-xs text-muted-foreground">{t("Conversation", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="text-right text-xs text-muted-foreground">{t("Message", { context: "agent-statistics" })}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {samples.map((sample) => (
                  <TableRow key={sample.messageId} data-message={sample.messageId} className="hover:bg-transparent">
                    <TableCell className="py-2">
                      <DateCell value={sample.created} />
                    </TableCell>
                    <TableCell className="py-2 text-right font-medium tabular-nums">{formatUiNumber(sample.resultChars ?? 0)}</TableCell>
                    <TableCell className="py-2 text-right text-muted-foreground tabular-nums">{formatUiNumber(sample.argumentsChars ?? 0)}</TableCell>
                    <TableCell className="py-2">
                      <AdminHrefLink href={buildConversationHref?.(sample.conversationId) ?? null} linkComponent={linkComponent} className="font-mono text-xs">
                        #{sample.conversationId}
                      </AdminHrefLink>
                    </TableCell>
                    <TableCell className="py-2 text-right font-mono text-xs text-muted-foreground">#{sample.messageId}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
};
