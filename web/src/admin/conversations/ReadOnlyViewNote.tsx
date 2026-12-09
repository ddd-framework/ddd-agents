import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowDown, Eye } from "lucide-react";
import type { ReactNode, RefObject } from "react";

export interface ReadOnlyViewNoteProps {
  /** Who may write in the conversation (its owner); null: the note names nobody. */
  ownerName: string | null;
  /** The view follows the conversation live (the change signal, or reads at an interval while a turn runs). */
  isLive: boolean;
  /** The element at the end of the transcript: "To the newest" scrolls it into view. */
  newestAnchorRef: RefObject<HTMLElement | null>;
  /** The sentence after "View only." where the view words it itself (a chat connection: the conversation is written in the chat). */
  description?: string;
  /** Further actions beside "To the newest" (the link into the chat app). */
  actions?: ReactNode;
  className?: string;
}

/**
 * The bar under a read-only transcript (the inspection, the transcript of a chat connection) in place of the chat's
 * input: the view only looks — "View only. You are watching live, only Marius can write here." — with "To the
 * newest", which brings the end of the transcript into view. It stays at the bottom of the screen while the
 * transcript scrolls, `--agents-read-only-note-bottom` above the bottom (default 0.5rem; a host with a floating
 * composer of its own sets it higher).
 */
export const ReadOnlyViewNote = ({ ownerName, isLive, newestAnchorRef, description: descriptionOfView, actions, className }: ReadOnlyViewNoteProps) => {
  const { t } = useTranslate();
  const description =
    descriptionOfView ??
    (ownerName !== null && ownerName !== ""
      ? isLive
        ? t("You are watching live, only %name% can write here.", { context: "agent-read-only-view", replacements: { name: ownerName } })
        : t("Only %name% can write here.", { context: "agent-read-only-view", replacements: { name: ownerName } })
      : isLive
        ? t("You are watching live, nobody can write here.", { context: "agent-read-only-view" })
        : t("Nobody can write here.", { context: "agent-read-only-view" }));
  return (
    <div
      className={cn(
        "sticky bottom-[var(--agents-read-only-note-bottom,0.5rem)] z-10 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border bg-background/95 px-3 py-2 text-sm shadow-sm backdrop-blur supports-[backdrop-filter]:bg-background/80",
        className,
      )}
      data-testid="agent-read-only-view-note"
    >
      <Eye className="size-4 shrink-0 text-muted-foreground" aria-hidden />
      <p className="min-w-0 flex-1 basis-48">
        <span className="font-semibold">{t("View only.", { context: "agent-read-only-view" })}</span> <span className="text-muted-foreground">{description}</span>
      </p>
      <span className="flex flex-wrap items-center gap-2">
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => newestAnchorRef.current?.scrollIntoView({ block: "end", behavior: "smooth" })}
          data-testid="agent-read-only-view-newest"
        >
          <ArrowDown aria-hidden />
          {t("To the newest", { context: "agent-read-only-view" })}
        </Button>
        {actions}
      </span>
    </div>
  );
};
