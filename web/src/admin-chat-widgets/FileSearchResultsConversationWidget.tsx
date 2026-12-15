import { extensionOf, FileFamilyIcon } from "@mgamadeus/ddd-admin-ui/files";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import {
  DEFAULT_FILE_SEARCH_HIT_LABELS,
  type FileSearchHitLabels,
  FileSearchHitRow,
  FileSearchHitTile,
  fileSearchLocationOf,
} from "@mgamadeus/ddd-admin-ui/search-hit";
import { type KeyboardEvent, type MouseEvent, useEffect, useId, useMemo, useRef, useState } from "react";
import {
  type ConversationFileSearch,
  type ConversationFileSearchHit,
  type ConversationFileSearchResultSet,
  fileSearchResultSetsOf,
} from "../contract/conversation-file-search";
import { getAttachedFilesMax } from "../provider/environment";
import { useConversationWidgetContext } from "../renderer/ConversationWidgetCallbacksContext";
import { useIsReadOnlyTranscript } from "../renderer/ConversationTranscriptReadOnlyContext";
import type { CanvasBodyProps } from "../renderer/canvas/canvas-body-props";
import { useAnchorWidgetPayload } from "../renderer/canvas/use-anchor-widget-payload";
import type { PayloadConversationWidgetProps } from "../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../renderer/render-report/widget-render-report";
import { canvasForMessageWidget } from "../widgets/CanvasLauncherWidget/canvas-for-message-widget";
import { ATTACHED_FILES_WIDGET_TYPE, readAttachedFiles } from "../widgets/AttachedFilesConversationWidget/attached-files";
import { driveFileCanvasTargetOf } from "../widgets/DriveFilesConversationWidget/shared/drive-file-canvas-openers";
import type { DriveFileCard } from "../widgets/DriveFilesConversationWidget/shared/drive-files";
import { useFilePictureUrl } from "../widgets/_shared/file-preview-source";
import {
  FILE_SEARCH_INLINE_ROWS_LIMIT,
  FILE_SEARCH_PICTURE_TILES,
  FILE_SEARCH_RESULTS_CANVAS_ID,
  FILE_SEARCH_RESULTS_WIDGET_TYPE,
  FILE_SEARCH_TOP_ROWS,
  type FileSearchResultsPayload,
  fileFamilyOfHit,
  fileSearchResultsFormOf,
  formatSnapshotTime,
  isPictureHit,
  mergeHitsIntoAttachedFiles,
  parseFileSearchResultsPayload,
  toFileSearchHitData,
} from "./file-search-results";
import { type ConversationFileSearchState, useConversationFileSearch } from "./use-conversation-file-search";

/** What a host may change of the widget. */
export interface FileSearchResultsWidgetOptions {
  /** The words of the reason marks (`Name`, `Content`, `Meaning`, `Page 3`); default: translated English. */
  hitLabels?: FileSearchHitLabels;
  /** A read that answers nothing within this time fails (default 15 s). */
  readTimeoutMs?: number;
}

/** The card a hit opens with: the store's canvas opener reads it, with the place of the passage. */
const driveFileCardOfHit = (hit: ConversationFileSearchHit): DriveFileCard => {
  const location = hit.passage ? fileSearchLocationOf(hit) : null;
  return {
    reference: hit.reference,
    name: hit.name,
    path: hit.path,
    isFolder: hit.isFolder,
    sizeBytes: hit.sizeBytes,
    contentType: hit.contentType,
    modifiedAt: hit.modifiedAt,
    openLink: hit.openLink,
    openAtLocation: location,
  };
};

const useHitLabels = (hitLabels: FileSearchHitLabels | undefined): FileSearchHitLabels => {
  const { t } = useTranslate();
  return useMemo(
    () =>
      hitLabels ?? {
        name: t(DEFAULT_FILE_SEARCH_HIT_LABELS.name),
        content: t(DEFAULT_FILE_SEARCH_HIT_LABELS.content),
        meaning: t(DEFAULT_FILE_SEARCH_HIT_LABELS.meaning),
        location: (location) =>
          t(
            location.kind === "slide" ? "Slide %number%" : location.kind === "sheet" ? "Sheet %number%" : location.kind === "line" ? "Line %number%" : "Page %number%",
            { replacements: { number: location.number } },
          ),
      },
    [hitLabels, t],
  );
};

/** Opens a hit: in its store's canvas at the place of the passage, else its application link in a new tab. */
const useOpenHit = (messageId: string | number | undefined) => {
  const { openCanvas, hostHasCanvasSurface } = useConversationWidgetContext();
  return (hit: ConversationFileSearchHit) => {
    const card = driveFileCardOfHit(hit);
    const target = hostHasCanvasSurface ? driveFileCanvasTargetOf(null, card, messageId) : null;
    if (target !== null) {
      openCanvas({ ...target, origin: "widgetClick", justDelivered: false });
      return;
    }
    if (hit.openLink) window.open(hit.openLink, "_blank", "noopener");
  };
};

interface HitListboxProps {
  hits: readonly ConversationFileSearchHit[];
  label: string;
  layout: "rows" | "grid";
  /** Rows show the passage (2–5 hits, the canvas). */
  withPassage: boolean;
  labels: FileSearchHitLabels;
  onOpen: (hit: ConversationFileSearchHit) => void;
  /** Selection on (the canvas): Space or the mark toggles a hit; the chosen references. */
  selectedReferences?: ReadonlySet<string>;
  onToggleSelected?: (hit: ConversationFileSearchHit) => void;
  testId: string;
}

/**
 * The hits as one listbox with one tab stop (`aria-activedescendant`): arrows, Home and End move, Enter opens the hit,
 * Space chooses it where choosing is on. No interactive element inside an option.
 */
const HitListbox = ({ hits, label, layout, withPassage, labels, onOpen, selectedReferences, onToggleSelected, testId }: HitListboxProps) => {
  const listboxId = useId();
  const [activeIndex, setActiveIndex] = useState(0);
  const isSelectable = onToggleSelected !== undefined;
  const optionIdOf = (index: number) => `${listboxId}-hit-${index}`;
  const boundedActiveIndex = Math.min(activeIndex, Math.max(hits.length - 1, 0));

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const step = layout === "grid" ? { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 1, ArrowUp: -1 } : { ArrowDown: 1, ArrowUp: -1 };
    const move = (step as Record<string, number>)[event.key];
    if (move !== undefined) {
      event.preventDefault();
      setActiveIndex(Math.min(Math.max(boundedActiveIndex + move, 0), hits.length - 1));
    } else if (event.key === "Home" || event.key === "End") {
      event.preventDefault();
      setActiveIndex(event.key === "Home" ? 0 : hits.length - 1);
    } else if (event.key === "Enter") {
      event.preventDefault();
      const hit = hits[boundedActiveIndex];
      if (hit) onOpen(hit);
    } else if (event.key === " " && isSelectable) {
      event.preventDefault();
      const hit = hits[boundedActiveIndex];
      if (hit) onToggleSelected(hit);
    }
  };

  const onOptionClick = (event: MouseEvent<HTMLDivElement>, hit: ConversationFileSearchHit, index: number) => {
    setActiveIndex(index);
    const onMark = (event.target as HTMLElement).closest("[data-select-mark]") !== null;
    if (isSelectable && (onMark || event.metaKey || event.ctrlKey)) onToggleSelected(hit);
    else onOpen(hit);
  };

  return (
    <div
      role="listbox"
      aria-label={label}
      aria-multiselectable={isSelectable || undefined}
      aria-activedescendant={hits.length > 0 ? optionIdOf(boundedActiveIndex) : undefined}
      tabIndex={0}
      onKeyDown={onKeyDown}
      data-testid={testId}
      className={
        layout === "grid"
          ? "grid grid-cols-3 gap-1 rounded-2xl outline-none focus-visible:ring-2 focus-visible:ring-brand-emphasis sm:grid-cols-4"
          : "flex flex-col rounded-2xl outline-none focus-visible:ring-2 focus-visible:ring-brand-emphasis"
      }
    >
      {hits.map((hit, index) => {
        const isSelected = selectedReferences?.has(hit.reference) ?? false;
        return (
          // biome-ignore lint/a11y/useKeyWithClickEvents: the listbox handles the keys (one tab stop)
          <div
            key={hit.reference}
            id={optionIdOf(index)}
            role="option"
            aria-selected={isSelectable ? isSelected : index === boundedActiveIndex}
            data-active={index === boundedActiveIndex ? "" : undefined}
            data-testid={`${testId}-option`}
            onClick={(event) => onOptionClick(event, hit, index)}
            className="relative cursor-pointer rounded-2xl data-[active]:bg-tint"
          >
            {layout === "grid" ? (
              <HitTile hit={hit} labels={labels} selected={isSelected} />
            ) : (
              <FileSearchHitRow
                hit={toFileSearchHitData(hit, { withPassage })}
                icon={<HitKindIcon hit={hit} size="md" />}
                badge={<HitKindIcon hit={hit} size="xs" />}
                labels={labels}
                selected={isSelected}
              />
            )}
            {isSelectable && (
              <span
                aria-hidden
                data-select-mark=""
                className={`absolute top-2 right-2 size-4 rounded-full border ${isSelected ? "border-brand-emphasis bg-brand-emphasis" : "border-muted-foreground bg-background"}`}
              />
            )}
          </div>
        );
      })}
    </div>
  );
};

/** The icon of a hit without a picture, as the drive's search rows draw it: the folder, or the file's type. */
const HitKindIcon = ({ hit, size }: { hit: ConversationFileSearchHit; size: "xs" | "md" | "preview" }) => (
  <FileFamilyIcon family={fileFamilyOfHit(hit)} extension={hit.isFolder ? null : extensionOf(hit.name)} size={size} />
);

/** A hit as a tile: a picture read through the host's `FilePreviewSource`, else the icon of its type. */
const HitTile = ({ hit, labels, selected }: { hit: ConversationFileSearchHit; labels: FileSearchHitLabels; selected: boolean }) => {
  const picture = useFilePictureUrl(isPictureHit(hit) ? hit.reference : null, "TILE");
  return (
    <FileSearchHitTile
      hit={toFileSearchHitData(hit, { withPassage: false, thumbnailUrl: picture.url })}
      icon={<HitKindIcon hit={hit} size="preview" />}
      labels={labels}
      selected={selected}
    />
  );
};

interface FileSearchResultSetGroupProps {
  resultSet: ConversationFileSearchResultSet;
  surface: "inline" | "canvas";
  labels: FileSearchHitLabels;
  onOpen: (hit: ConversationFileSearchHit) => void;
  fileSearchState: ConversationFileSearchState;
  isReadOnly: boolean;
  selectedReferences?: ReadonlySet<string>;
  onToggleSelected?: (hit: ConversationFileSearchHit) => void;
  testId: string;
}

/**
 * ONE place's set of the search (our drive, or one connected root): its heading with the count and "more", its own
 * listbox (the arrows move inside this set only) and its own "More" that reads the next page of this place alone.
 */
const FileSearchResultSetGroup = ({ resultSet, surface, labels, onOpen, fileSearchState, isReadOnly, selectedReferences, onToggleSelected, testId }: FileSearchResultSetGroupProps) => {
  const { t } = useTranslate();
  const [isExpanded, setIsExpanded] = useState(false);
  const hits = resultSet.hits;
  const isCanvas = surface === "canvas";
  const isGrid = hits.length > 1 && hits.filter(isPictureHit).length * 2 > hits.length;
  const isShownWhole = isCanvas || isExpanded || hits.length <= FILE_SEARCH_INLINE_ROWS_LIMIT;
  const shownHits = isShownWhole ? hits : hits.slice(0, isGrid ? FILE_SEARCH_PICTURE_TILES : FILE_SEARCH_TOP_ROWS);
  const restCount = hits.length - shownHits.length;
  const isLoadingMore = fileSearchState.loadingPlaceKeys.has(resultSet.placeKey);
  const canLoadMore = resultSet.hasMore && resultSet.continuation !== null && fileSearchState.canLoadMoreOfPlace && !isReadOnly;
  const isTimedOut = resultSet.status === "TIMED_OUT";
  const groupTestId = `${testId}-set`;
  return (
    <div className="flex flex-col gap-1" data-testid={groupTestId} data-place-key={resultSet.placeKey}>
      <div className="flex flex-wrap items-baseline justify-between gap-x-2 px-1">
        <span className="text-[13px] font-semibold" data-testid={`${groupTestId}-name`}>
          {resultSet.name}
        </span>
        <span className="text-[12px] text-muted-foreground" data-testid={`${groupTestId}-count`}>
          {isTimedOut
            ? t("Not searched in time")
            : resultSet.hasMore
              ? t("%count% hits, more exist", { count: resultSet.hitCount, replacements: { count: resultSet.hitCount } })
              : t("%count% hits", { count: resultSet.hitCount, replacements: { count: resultSet.hitCount } })}
          {resultSet.isCutByDeadline && !isTimedOut ? ` · ${t("not searched completely")}` : ""}
          {resultSet.partialReason === "PASSAGES_NOT_LOADED" && !isTimedOut ? ` · ${t("passages not loaded in time")}` : ""}
          {resultSet.partialReason === "NAMES_ONLY" && !isTimedOut ? ` · ${t("found by name only, content not searched in time")}` : ""}
        </span>
      </div>
      {shownHits.length > 0 ? (
        <HitListbox
          hits={shownHits}
          label={resultSet.name}
          layout={isGrid ? "grid" : "rows"}
          withPassage={isCanvas || hits.length <= FILE_SEARCH_INLINE_ROWS_LIMIT || isExpanded}
          labels={labels}
          onOpen={onOpen}
          selectedReferences={selectedReferences}
          onToggleSelected={onToggleSelected}
          testId={`${groupTestId}-hits`}
        />
      ) : (
        !isTimedOut && <span className="px-1 text-[12px] text-muted-foreground">{t("Nothing found here.")}</span>
      )}
      <div className="flex flex-wrap items-center gap-2 px-1">
        {resultSet.hiddenHitCount > 0 && (
          <span className="text-[12px] text-muted-foreground">
            {t("%count% more hits you may not open", { count: resultSet.hiddenHitCount, replacements: { count: resultSet.hiddenHitCount } })}
          </span>
        )}
        {restCount > 0 && (
          <Button variant="ghost" size="xs" onClick={() => setIsExpanded(true)} data-testid={`${groupTestId}-expand`}>
            {t("Show all %count%", { count: hits.length, replacements: { count: hits.length } })}
          </Button>
        )}
        {canLoadMore && (
          <Button
            variant="outline"
            size="xs"
            onClick={() => {
              setIsExpanded(true);
              fileSearchState.loadMoreOfPlace(resultSet.placeKey);
            }}
            disabled={isLoadingMore}
            loading={isLoadingMore}
            data-testid={`${groupTestId}-more`}
          >
            {isTimedOut ? t("Search this place again") : t("More from %place%", { replacements: { place: resultSet.name } })}
          </Button>
        )}
        {fileSearchState.failedPlaceKeys.has(resultSet.placeKey) && (
          <span className="text-[12px] text-destructive">{t("The next hits of this place could not be loaded.")}</span>
        )}
      </div>
    </div>
  );
};

interface FileSearchResultsViewProps {
  payload: FileSearchResultsPayload;
  options: FileSearchResultsWidgetOptions;
  /** `inline`: the chat's form by the number of hits; `canvas`: the whole list with choosing. */
  surface: "inline" | "canvas";
  messageId?: string | number;
  justDelivered?: boolean;
  /** The canvas this block opens (inline only). */
  canvasPayload?: string;
}

const FileSearchResultsView = ({ payload, options, surface, messageId, justDelivered = false, canvasPayload }: FileSearchResultsViewProps) => {
  const { t, languageCode } = useTranslate();
  const labels = useHitLabels(options.hitLabels);
  const isReadOnly = useIsReadOnlyTranscript();
  const context = useConversationWidgetContext();
  const { conversationId, openCanvas, hostHasCanvasSurface, composerWidgets, addComposerWidget, replaceComposerWidgetFields, sendMessageToChat, prefillComposer } = context;
  const fileSearchState = useConversationFileSearch(conversationId, payload.hitsFromToolCallId, options.readTimeoutMs);
  const { search } = fileSearchState;
  const openHit = useOpenHit(messageId);
  const [selectedReferences, setSelectedReferences] = useState<ReadonlySet<string>>(new Set());
  const [attachedCount, setAttachedCount] = useState<number | null>(null);
  const testId = surface === "canvas" ? "file-search-results-widget-canvas" : "file-search-results-widget";
  const canvas = surface === "inline" && canvasPayload !== undefined && hostHasCanvasSurface
    ? canvasForMessageWidget(FILE_SEARCH_RESULTS_CANVAS_ID, messageId, canvasPayload)
    : undefined;
  const form = search === null ? null : fileSearchResultsFormOf(search);

  useReportWidgetRenderStatus(
    fileSearchState.status === "loading" ? "pending" : fileSearchState.status === "loaded" ? "mounted" : fileSearchState.status === "failed" ? "failed" : "empty",
    fileSearchState.status === "unavailable" ? "NO_DATA" : undefined,
    fileSearchState.status === "unavailable" ? "The FileSearchResults widget cannot read the search of its call here." : undefined,
  );

  // 6+ hits delivered right now: the whole list opens in the canvas once (the chat keeps the best three)
  const hasAutoOpenedRef = useRef(false);
  useEffect(() => {
    if (hasAutoOpenedRef.current || !justDelivered || canvas === undefined) return;
    if (form !== "top" && form !== "grid") return;
    hasAutoOpenedRef.current = true;
    openCanvas({ ...canvas, origin: "deliveredInMessage", justDelivered: true });
  }, [justDelivered, canvas, form, openCanvas]);

  const query = search?.query || payload.query;
  const headline = payload.title ?? (query === "" ? t("Files found") : t("Files for “%query%”", { replacements: { query } }));
  const snapshotTime = formatSnapshotTime(search?.searchedAt ?? null, languageCode);

  const toggleSelected = (hit: ConversationFileSearchHit) =>
    setSelectedReferences((current) => {
      const next = new Set(current);
      if (next.has(hit.reference)) next.delete(hit.reference);
      else next.add(hit.reference);
      return next;
    });

  const attachSelection = () => {
    if (search === null) return;
    const chosenHits = search.hits.filter((hit) => selectedReferences.has(hit.reference));
    if (chosenHits.length === 0) return;
    const attachedFilesWidget = composerWidgets.find((widget) => widget.widgetName === ATTACHED_FILES_WIDGET_TYPE);
    const attachedFiles = mergeHitsIntoAttachedFiles(attachedFilesWidget ? readAttachedFiles(attachedFilesWidget.fields) : [], chosenHits, getAttachedFilesMax());
    if (attachedFilesWidget) replaceComposerWidgetFields(attachedFilesWidget.composerWidgetId, { files: attachedFiles });
    else addComposerWidget(ATTACHED_FILES_WIDGET_TYPE, { files: attachedFiles });
    setAttachedCount(chosenHits.length);
    setSelectedReferences(new Set());
  };

  const liveText =
    fileSearchState.isSearchingAgain
      ? t("Searching again…")
      : attachedCount !== null
        ? t("%count% files attached to your next message", { count: attachedCount, replacements: { count: attachedCount } })
        : search === null
          ? ""
          : t("%count% hits", { count: search.hits.length, replacements: { count: search.hits.length } });

  const header = (
    <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
      <span className="text-[14px] font-semibold" data-testid={`${testId}-title`}>
        {headline}
      </span>
      <span className="flex items-center gap-2 text-[12px] text-muted-foreground">
        {snapshotTime !== null && <span data-testid={`${testId}-snapshot`}>{t("As of %time%", { replacements: { time: snapshotTime } })}</span>}
        {fileSearchState.canSearchAgain && !isReadOnly && fileSearchState.status === "loaded" && (
          <Button variant="ghost" size="xs" onClick={fileSearchState.searchAgain} disabled={fileSearchState.isSearchingAgain} data-testid={`${testId}-search-again`}>
            {t("Search again")}
          </Button>
        )}
      </span>
    </div>
  );

  const liveRegion = (
    <span role="status" aria-live="polite" className="sr-only" data-testid={`${testId}-live`}>
      {liveText}
    </span>
  );

  if (fileSearchState.status === "unavailable") {
    return (
      <section className="flex flex-col gap-1 rounded-2xl border p-3 text-sm" data-testid={testId} data-state="unavailable">
        <span className="font-semibold">{headline}</span>
        <span className="text-muted-foreground">{t("These search hits cannot be shown here.")}</span>
      </section>
    );
  }
  if (fileSearchState.status === "failed" || search === null) {
    const isLoading = fileSearchState.status === "loading";
    return (
      <section className="flex flex-col gap-2 rounded-2xl border p-3 text-sm" aria-busy={isLoading} data-testid={testId} data-state={fileSearchState.status}>
        <span className="font-semibold">{headline}</span>
        {isLoading ? (
          <span className="text-muted-foreground">{t("Loading the search hits…")}</span>
        ) : (
          <span className="flex items-center gap-2 text-muted-foreground">
            {t("The search hits could not be loaded.")}
            <Button variant="outline" size="xs" onClick={fileSearchState.reload} data-testid={`${testId}-retry`}>
              {t("Try again")}
            </Button>
          </span>
        )}
      </section>
    );
  }

  const hiddenLine =
    search.hiddenHitCount > 0 ? (
      <span className="text-[12px] text-muted-foreground" data-testid={`${testId}-hidden`}>
        {t("%count% more hits you may not open", { count: search.hiddenHitCount, replacements: { count: search.hiddenHitCount } })}
      </span>
    ) : null;
  const searchAgainFailedLine = fileSearchState.hasSearchAgainFailed ? (
    <span className="text-[12px] text-destructive">{t("The search could not run again.")}</span>
  ) : null;

  if (form === "empty") {
    const nextSteps: { label: string; run: () => void }[] = [];
    if (!isReadOnly && search.searchedIn !== null && query !== "") {
      nextSteps.push({ label: t("Search everywhere"), run: () => void sendMessageToChat(t("Search everywhere for “%query%”", { replacements: { query } })) });
    }
    if (!isReadOnly) nextSteps.push({ label: t("Other words"), run: () => prefillComposer(t("Search for ")) });
    return (
      <section className="flex flex-col gap-2 rounded-2xl border p-3 text-sm" data-testid={testId} data-form="empty">
        {header}
        {liveRegion}
        <span>{t("Nothing found.")}</span>
        {search.searchedPlaces.length > 0 && (
          <span className="text-muted-foreground" data-testid={`${testId}-searched-places`}>
            {t("Searched: %places%", { replacements: { places: search.searchedPlaces.map((place) => place.name).join(", ") } })}
          </span>
        )}
        {search.skippedPlaces.length > 0 && (
          <ul className="text-muted-foreground" data-testid={`${testId}-skipped-places`}>
            {search.skippedPlaces.map((place) => (
              <li key={place.name}>{t("Not searched: %place% (%reason%)", { replacements: { place: place.name, reason: place.reason } })}</li>
            ))}
          </ul>
        )}
        {hiddenLine}
        {searchAgainFailedLine}
        {nextSteps.length > 0 && (
          <div className="flex flex-wrap gap-2" data-testid={`${testId}-next-steps`}>
            {nextSteps.map((nextStep) => (
              <Button key={nextStep.label} variant="outline" size="sm" onClick={nextStep.run}>
                {nextStep.label}
              </Button>
            ))}
          </div>
        )}
      </section>
    );
  }

  const resultSets = fileSearchResultSetsOf(search);
  if (resultSets.length > 1) {
    // several places: one set each, one after another; no merged list, each set navigates and pages on its own
    const isCanvasSurface = surface === "canvas";
    const canChooseInSets = isCanvasSurface && !isReadOnly;
    const openAllSets = canvas === undefined ? undefined : () => openCanvas({ ...canvas, origin: "widgetClick", justDelivered: false });
    return (
      <section className="flex flex-col gap-3 rounded-2xl border p-2 text-sm" data-testid={testId} data-form={isCanvasSurface ? "canvas-sets" : "sets"}>
        <div className="px-1">{header}</div>
        {liveRegion}
        {resultSets.map((resultSet) => (
          <FileSearchResultSetGroup
            key={resultSet.placeKey}
            resultSet={resultSet}
            surface={surface}
            labels={labels}
            onOpen={openHit}
            fileSearchState={fileSearchState}
            isReadOnly={isReadOnly}
            selectedReferences={canChooseInSets ? selectedReferences : undefined}
            onToggleSelected={canChooseInSets ? toggleSelected : undefined}
            testId={testId}
          />
        ))}
        <div className="flex flex-wrap items-center justify-between gap-2 px-1">
          <span className="flex flex-col">{searchAgainFailedLine}</span>
          <span className="flex flex-wrap items-center gap-2">
            {!isCanvasSurface && openAllSets !== undefined && search.hits.length > FILE_SEARCH_INLINE_ROWS_LIMIT && (
              <Button variant="outline" size="sm" onClick={openAllSets} data-testid={`${testId}-all`}>
                {t("All %count% in the view", { count: search.hits.length, replacements: { count: search.hits.length } })}
              </Button>
            )}
            {canChooseInSets && (
              <Button size="sm" onClick={attachSelection} disabled={selectedReferences.size === 0} data-testid={`${testId}-attach`}>
                {t("Use %count% in my next message", { count: selectedReferences.size, replacements: { count: selectedReferences.size } })}
              </Button>
            )}
          </span>
        </div>
      </section>
    );
  }
  const onlyResultSet = resultSets[0];
  const canLoadMoreOfOnlySet =
    onlyResultSet !== undefined && onlyResultSet.hasMore && onlyResultSet.continuation !== null && fileSearchState.canLoadMoreOfPlace && !isReadOnly;

  const isGrid = form === "grid";
  const isCanvas = surface === "canvas";
  const shownHits = isCanvas ? search.hits : isGrid ? search.hits.slice(0, FILE_SEARCH_PICTURE_TILES) : form === "top" ? search.hits.slice(0, FILE_SEARCH_TOP_ROWS) : search.hits;
  const restCount = search.hits.length - shownHits.length;
  const openAll = canvas === undefined ? undefined : () => openCanvas({ ...canvas, origin: "widgetClick", justDelivered: false });
  const canChoose = isCanvas && !isReadOnly;

  return (
    <section className="flex flex-col gap-2 rounded-2xl border p-2 text-sm" data-testid={testId} data-form={isCanvas ? "canvas" : form}>
      <div className="px-1">{header}</div>
      {liveRegion}
      <HitListbox
        hits={shownHits}
        label={headline}
        layout={isGrid ? "grid" : "rows"}
        withPassage={isCanvas || form === "single" || form === "list"}
        labels={labels}
        onOpen={openHit}
        selectedReferences={canChoose ? selectedReferences : undefined}
        onToggleSelected={canChoose ? toggleSelected : undefined}
        testId={`${testId}-hits`}
      />
      <div className="flex flex-wrap items-center justify-between gap-2 px-1">
        <span className="flex flex-col">
          {hiddenLine}
          {searchAgainFailedLine}
        </span>
        <span className="flex flex-wrap items-center gap-2">
          {restCount > 0 && (
            <Button variant="outline" size="sm" onClick={openAll} disabled={openAll === undefined} data-testid={`${testId}-all`}>
              {isGrid
                ? t("+%count% more", { count: restCount, replacements: { count: restCount } })
                : t("All %count% in the view", { count: search.hits.length, replacements: { count: search.hits.length } })}
            </Button>
          )}
          {canLoadMoreOfOnlySet && (
            <Button
              variant="outline"
              size="sm"
              onClick={() => fileSearchState.loadMoreOfPlace(onlyResultSet.placeKey)}
              disabled={fileSearchState.loadingPlaceKeys.has(onlyResultSet.placeKey)}
              loading={fileSearchState.loadingPlaceKeys.has(onlyResultSet.placeKey)}
              data-testid={`${testId}-more`}
            >
              {t("More hits")}
            </Button>
          )}
          {canChoose && (
            <Button size="sm" onClick={attachSelection} disabled={selectedReferences.size === 0} data-testid={`${testId}-attach`}>
              {t("Use %count% in my next message", { count: selectedReferences.size, replacements: { count: selectedReferences.size } })}
            </Button>
          )}
        </span>
      </div>
    </section>
  );
};

/**
 * Builds the chat widget of `FileSearchResults` — the hits of a `findFiles` call, read through the conversation client
 * with the viewer's rights (`getConversationFileSearch`), never retyped by the model. The form follows the number of
 * hits (board SU-W8): nothing found (where it searched, what it left out, next steps), one file, 2–5 rows with their
 * passage, the best three and "All n in the view" (the canvas opens by itself when delivered live), mostly pictures
 * as a grid of up to 11 with "+N". "As of HH:MM" names the snapshot; "Search again" refreshes it without a message.
 */
export const createFileSearchResultsConversationWidget = (readOptions: () => FileSearchResultsWidgetOptions) => {
  const FileSearchResultsConversationWidget = ({ payload, messageId, justDelivered = false }: PayloadConversationWidgetProps) => {
    const { t } = useTranslate();
    const parsedPayload = useMemo(() => parseFileSearchResultsPayload(payload), [payload]);
    if (parsedPayload === null) {
      return <div className="text-sm text-muted-foreground">{t("These search hits cannot be shown.")}</div>;
    }
    return (
      <FileSearchResultsView
        payload={parsedPayload}
        options={readOptions()}
        surface="inline"
        messageId={messageId}
        justDelivered={justDelivered}
        canvasPayload={payload}
      />
    );
  };
  return FileSearchResultsConversationWidget;
};

/** The canvas body: the whole list of the anchor message's block, with choosing for the next message. */
export const createFileSearchResultsCanvasBody = (readOptions: () => FileSearchResultsWidgetOptions) => {
  const FileSearchResultsCanvasBody = ({ canvas, anchorMessageMarkdown }: CanvasBodyProps) => {
    const payload = useAnchorWidgetPayload(canvas, anchorMessageMarkdown, FILE_SEARCH_RESULTS_WIDGET_TYPE);
    const parsedPayload = useMemo(() => (payload === undefined ? null : parseFileSearchResultsPayload(payload)), [payload]);
    if (parsedPayload === null) return null;
    return (
      <div className="h-full overflow-y-auto p-4">
        <FileSearchResultsView payload={parsedPayload} options={readOptions()} surface="canvas" messageId={canvas.anchor.kind === "message" ? canvas.anchor.messageId : undefined} />
      </div>
    );
  };
  return FileSearchResultsCanvasBody;
};

export type { ConversationFileSearch };
