import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { MarkdownPreview } from "@mgamadeus/ddd-admin-ui/markdown";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@mgamadeus/ddd-admin-ui/primitives";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import type { ReactNode } from "react";
import { Disclosure } from "../blocks/Disclosure";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentSkillCatalogApi } from "./agent-skill-catalog-api";
import { sharedBlocksOf } from "./skill-catalog-tree";

export interface SharedBlocksPanelProps {
  /** `createAgentSkillCatalogApi(…)` of the host. */
  api: AgentSkillCatalogApi;
  /** Draws a block's markdown; default the admin UI's markdown preview for texts of unknown origin. */
  renderMarkdown?: (source: string) => ReactNode;
  className?: string;
}

/**
 * The blocks the system message carries once per turn whatever is loaded (the query-options grammar, the shared
 * request parameters): title, tokens, and the markdown the agent reads on opening one.
 */
export const SharedBlocksPanel = ({ api, renderMarkdown, className }: SharedBlocksPanelProps) => {
  const { t } = useTranslate();
  const query = api.useSkillSharedBlocksQuery();
  const blocks = sharedBlocksOf(query.data);
  return (
    <Card data-slot="skill-shared-blocks" className={className}>
      <CardHeader>
        <CardTitle>{t("Shared blocks")}</CardTitle>
        <CardDescription>{t("Sent once per turn in the system message, not once per tool: what the tools' parameters share.")}</CardDescription>
      </CardHeader>
      <CardContent>
        {query.isError ? (
          <StatusCallout size="compact" tone="destructive" title={t("The shared blocks could not be loaded.")} description={normalizeDddError(query.error, "").message} />
        ) : query.isLoading ? (
          <div className="space-y-2">
            <Skeleton className="h-6 w-full" />
            <Skeleton className="h-6 w-full" />
          </div>
        ) : blocks.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t("No shared blocks.")}</p>
        ) : (
          <ul className="divide-y divide-border">
            {blocks.map((block) => (
              <li key={block.key} data-shared-block={block.key}>
                <Disclosure
                  title={block.title && block.title !== "" ? block.title : block.key}
                  meta={<TokenFigure value={block.tokens} className="text-xs" suffix={t("tokens")} />}
                  triggerClassName="py-2.5"
                >
                  <div className="min-w-0 pb-3 pl-6 text-sm">
                    {renderMarkdown ? renderMarkdown(block.markdown ?? "") : <MarkdownPreview source={block.markdown ?? ""} untrusted />}
                  </div>
                </Disclosure>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
};
