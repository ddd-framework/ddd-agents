import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { useCopyToClipboard } from "@mgamadeus/ddd-admin-ui/logic";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from "@mgamadeus/ddd-admin-ui/primitives";
import { SegmentedControl, type SegmentedControlOption } from "@mgamadeus/ddd-admin-ui/primitives";
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetTitle } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Copy, X } from "lucide-react";
import { type ReactNode, useState } from "react";

/** The two readings of a detail: prepared for reading, or the text exactly as it is. */
export type DetailModalView = "formatted" | "raw";

export interface DetailModalProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: ReactNode;
  /** One muted line under the title. */
  description?: ReactNode;
  /** Between the title and the view control (filters, a badge, a picker). */
  toolbar?: ReactNode;
  /** The Formatted / Raw control (default `true`); without it `children` is always asked for `formatted`. */
  showViewControl?: boolean;
  /** Uncontrolled: the view shown first (default `formatted`). */
  defaultView?: DetailModalView;
  /** Controlled view. */
  view?: DetailModalView;
  onViewChange?: (view: DetailModalView) => void;
  /** With it the Copy button is shown; it writes this text (a function is called on the click). */
  copyText?: string | (() => string);
  /** `dialog` (default): a large centred dialog. `sheet`: a wide panel from the right. */
  presentation?: "dialog" | "sheet";
  /** The content, or a function of the chosen view. It scrolls inside the modal. */
  children: ReactNode | ((view: DetailModalView) => ReactNode);
  className?: string;
  bodyClassName?: string;
}

const VIEW_OPTIONS: readonly SegmentedControlOption<DetailModalView>[] = [
  { value: "formatted", label: m("Formatted", { context: "detail-view" }), context: "detail-view" },
  { value: "raw", label: m("Raw", { context: "detail-view" }), context: "detail-view" },
];

/**
 * A large modal for reading one thing in full: the title, a toolbar slot, the Formatted / Raw control, Copy and Close
 * in a fixed head, the content scrolling below. The view control only switches what `children` is asked for; what
 * "formatted" means (markdown, a tree) is the caller's. Copy turns into a check for a moment once the text is on the
 * clipboard. Escape, the Close button and a click outside close it.
 */
export const DetailModal = ({
  open,
  onOpenChange,
  title,
  description,
  toolbar,
  showViewControl = true,
  defaultView = "formatted",
  view,
  onViewChange,
  copyText,
  presentation = "dialog",
  children,
  className,
  bodyClassName,
}: DetailModalProps) => {
  const { t } = useTranslate();
  const { copy, copied } = useCopyToClipboard();
  const [ownView, setOwnView] = useState<DetailModalView>(defaultView);
  const shownView = showViewControl ? (view ?? ownView) : "formatted";
  const changeView = (next: DetailModalView) => {
    setOwnView(next);
    onViewChange?.(next);
  };
  const isSheet = presentation === "sheet";
  const Title = isSheet ? SheetTitle : DialogTitle;
  const Description = isSheet ? SheetDescription : DialogDescription;
  const Close = isSheet ? SheetClose : DialogClose;

  const content = (
    <>
      <div data-slot="detail-modal-head" className="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-border px-4 py-3">
        <div className="min-w-0 flex-1">
          <Title className="truncate text-base leading-tight font-semibold">{title}</Title>
          {description !== undefined && description !== null ? (
            <Description className="mt-0.5 text-xs">{description}</Description>
          ) : (
            <Description className="sr-only">{t("Details")}</Description>
          )}
        </div>
        {toolbar !== undefined && toolbar !== null && <div className="flex min-w-0 flex-wrap items-center gap-2">{toolbar}</div>}
        <div className="flex shrink-0 items-center gap-2">
          {showViewControl && <SegmentedControl<DetailModalView> aria-label={m("View mode")} value={shownView} onValueChange={changeView} options={VIEW_OPTIONS} />}
          {copyText !== undefined && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              data-slot="detail-modal-copy"
              onClick={() => void copy(typeof copyText === "function" ? copyText() : copyText)}
            >
              {copied ? <Check aria-hidden className="text-success" /> : <Copy aria-hidden />}
              {copied ? t("Copied") : t("Copy")}
            </Button>
          )}
          <Close asChild>
            <Button type="button" variant="outline" size="sm" data-slot="detail-modal-close">
              <X aria-hidden />
              {t("Close", { context: "dialog-close-button" })}
            </Button>
          </Close>
        </div>
      </div>
      <div data-slot="detail-modal-body" className={cn("min-h-0 flex-1 overflow-y-auto px-4 py-4", bodyClassName)}>
        {typeof children === "function" ? children(shownView) : children}
      </div>
    </>
  );

  if (isSheet) {
    return (
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent side="right" showCloseButton={false} className={cn("flex w-full flex-col gap-0 p-0 sm:max-w-4xl", className)}>
          {content}
        </SheetContent>
      </Sheet>
    );
  }
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        className={cn("flex h-[90dvh] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-6xl", className)}
      >
        {content}
      </DialogContent>
    </Dialog>
  );
};
