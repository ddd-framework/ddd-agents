import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Button, Icon, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { textKey } from "../../provider/text-key";
import { translateText } from "../../provider/environment";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { DonePill } from "../_shared/DonePill";
import { FileViewer } from "../FileViewer/FileViewer";
import { type FilePreviewVariant, filePreviewVariantOfTileWidth, useFilePictureUrl } from "../_shared/file-preview-source";
import {
  buildImageGalleryDeclineSentence,
  buildImageGalleryPickSentence,
  IMAGE_GALLERY_LARGE_VISIBLE_FILES,
  type ImageGalleryFile,
  type ImageGalleryPayload,
} from "./shared/image-gallery-payload";
import styles from "./ImageGalleryConversationWidget.module.scss";

export interface ImageGalleryProps {
  gallery: ImageGalleryPayload;
  /** The controls may be used (a live or newest message, no newer owner message past it). */
  interactive: boolean;
  /** `canvas`: more columns, the title as a heading. */
  surface: "inline" | "canvas";
  testId: string;
}

/**
 * The `data-slot` of every gallery tile, for a host's selector (`[data-slot="image-gallery-tile"]`); its edge is the
 * optional role `--agents-gallery-tile-edge` (unset: `--agents-brd-gl`).
 */
export const IMAGE_GALLERY_TILE_SLOT = "image-gallery-tile";

/**
 * The size a tile reads its picture in: `startVariant` (by the grid's columns) until the tile is measured, then by its
 * width ({@link filePreviewVariantOfTileWidth}); it only grows, so a picture is never read again smaller.
 */
const useGalleryTileVariant = (startVariant: FilePreviewVariant) => {
  const tileRef = useRef<HTMLButtonElement | null>(null);
  const [variant, setVariant] = useState<FilePreviewVariant>(startVariant);
  useEffect(() => {
    setVariant((current) => (current === "THUMBNAIL" ? startVariant : current));
  }, [startVariant]);
  useEffect(() => {
    const tile = tileRef.current;
    if (tile === null || typeof ResizeObserver === "undefined") return undefined;
    const resizeObserver = new ResizeObserver((entries) => {
      const tileWidth = entries[0]?.contentRect.width ?? 0;
      if (filePreviewVariantOfTileWidth(tileWidth) === "TILE") setVariant("TILE");
    });
    resizeObserver.observe(tile);
    return () => resizeObserver.disconnect();
  }, []);
  return { tileRef, variant };
};

/**
 * One tile: the letter, the picture, label and caption; a click on the picture enlarges it (the viewer reads PREVIEW).
 * The picture is THUMBNAIL in a tile up to ~200 CSS pixels wide, else TILE.
 */
const ImageGalleryTile = ({
  file,
  isSelectable,
  isSelected,
  isDisabled,
  isLarge,
  startVariant,
  onToggle,
  onEnlarge,
  testId,
}: {
  file: ImageGalleryFile;
  /** A tile of the `large` layout: wider than tall */
  isLarge: boolean;
  /** The size read before the tile is measured: TILE in the wide grids (one or two columns), else THUMBNAIL */
  startVariant: FilePreviewVariant;
  isSelectable: boolean;
  isSelected: boolean;
  isDisabled: boolean;
  onToggle: () => void;
  onEnlarge: () => void;
  testId: string;
}) => {
  const { tileRef, variant } = useGalleryTileVariant(startVariant);
  const picture = useFilePictureUrl(file.reference, variant);
  const enlargeLabel = translateText("Enlarge picture %letter%", { letter: file.letter });
  return (
    <div
      className={classNames(styles.tile, isSelected && styles.tileSelected)}
      data-testid={`${testId}-tile-${file.letter}`}
      data-slot={IMAGE_GALLERY_TILE_SLOT}
      data-selected={isSelected ? "true" : undefined}
      data-picture-variant={variant}
    >
      <button
        type="button"
        ref={tileRef}
        className={classNames(styles.picture, isLarge && styles.pictureLarge)}
        onClick={onEnlarge}
        aria-label={enlargeLabel}
        title={file.reference}
      >
        {picture.url !== null ? (
          <img src={picture.url} alt={file.label ?? file.reference} loading="lazy" />
        ) : (
          <span className={styles.pictureState}>
            {picture.status === "loading" ? (
              <span className={styles.pictureLoading} />
            ) : (
              <Text role="caption" textAlign="center">
                {picture.status === "notConnected" ? "Pictures are not connected here" : "Picture could not be loaded"}
              </Text>
            )}
          </span>
        )}
        <span className={styles.letter} aria-hidden>
          {file.letter}
        </span>
      </button>
      {(file.label || file.caption) && (
        <div className={styles.texts}>
          {file.label && (
            <Text role="help" weight="medium" translate={false} ellipsis>
              {file.label}
            </Text>
          )}
          {file.caption && (
            <Text role="caption" translate={false} ellipsis>
              {file.caption}
            </Text>
          )}
        </div>
      )}
      {isSelectable && (
        <button
          type="button"
          className={classNames(styles.pick, isSelected && styles.pickSelected)}
          onClick={onToggle}
          disabled={isDisabled}
          aria-pressed={isSelected}
          data-testid={`${testId}-pick-${file.letter}`}
        >
          {isSelected && <Icon name="check" pixelSize={14} />}
          <Text role="help" translate={false}>
            {file.letter}
          </Text>
        </button>
      )}
    </div>
  );
};

/**
 * The gallery itself, in the message and in the canvas: lettered tiles, the file viewer (`FileViewer`) over the page
 * for an enlarged picture, the `large` layout in the message (the first four pictures large, a "more" tile with the
 * count of the rest that shows them all), and with `selection` `one` or
 * `many` the pick. The pick and the decline post a FRONTEND_WIDGET_CLICK signal (`injectSignal`) whose sentence is the
 * stored contract of `image-gallery-widget-contract.json`; the gallery locks once the host confirms the send and shows
 * what was picked in its place.
 */
export const ImageGallery = ({ gallery, interactive, surface, testId }: ImageGalleryProps) => {
  const { injectSignal } = useConversationWidgetContext();
  const [selectedLetters, setSelectedLetters] = useState<string[]>([]);
  const [lightboxPosition, setLightboxPosition] = useState<number | null>(null);
  const [sentAnswer, setSentAnswer] = useState<{ kind: "picked" | "declined"; letters: string[] } | null>(null);
  const [pending, setPending] = useState(false);
  const [showsAllPictures, setShowsAllPictures] = useState(false);
  const pendingRef = useRef(false);

  const isLargeLayout = gallery.layout === "large" && surface === "inline";
  const visibleFiles =
    isLargeLayout && !showsAllPictures ? gallery.files.slice(0, IMAGE_GALLERY_LARGE_VISIBLE_FILES) : gallery.files;
  const hiddenPictureCount = gallery.files.length - visibleFiles.length;

  const isSelectable = gallery.selection !== "none";
  const isLocked = sentAnswer !== null;
  const isDisabled = !interactive || isLocked || pending;
  const selectedFiles = useMemo(
    () => gallery.files.filter((file) => selectedLetters.includes(file.letter)),
    [gallery.files, selectedLetters],
  );

  const toggle = useCallback(
    (letter: string) => {
      setSelectedLetters((current) => {
        if (gallery.selection === "one") return current.includes(letter) ? [] : [letter];
        return current.includes(letter) ? current.filter((selected) => selected !== letter) : [...current, letter];
      });
    },
    [gallery.selection],
  );

  const send = async (sentence: string, answer: { kind: "picked" | "declined"; letters: string[] }) => {
    if (isDisabled || pendingRef.current) return;
    pendingRef.current = true;
    setPending(true);
    try {
      const result = await injectSignal(sentence);
      if (result !== false) setSentAnswer(answer);
    } catch {
      // not accepted: the gallery stays usable
    } finally {
      pendingRef.current = false;
      setPending(false);
    }
  };

  const columnsClass = isLargeLayout
    ? gallery.files.length === 1
      ? styles.gridOne
      : styles.gridTwo
    : surface === "canvas"
      ? styles.gridCanvas
      : gallery.files.length <= 2
        ? styles.gridTwo
        : styles.gridInline;

  // one or two columns are wider than ~200 px in every chat; the auto-fill grids start small and grow by measurement
  const tileStartVariant: FilePreviewVariant = columnsClass === styles.gridOne || columnsClass === styles.gridTwo ? "TILE" : "THUMBNAIL";

  return (
    <div className={classNames(styles.gallery, surface === "canvas" && styles.galleryCanvas)} data-testid={testId}>
      {gallery.title && (
        <Text role={surface === "canvas" ? "title" : "body"} weight="medium" translate={false} testId={`${testId}-title`}>
          {gallery.title}
        </Text>
      )}
      <div className={classNames(styles.grid, columnsClass)} role="list">
        {visibleFiles.map((file, position) => (
          <div role="listitem" key={file.reference}>
            <ImageGalleryTile
              file={file}
              isSelectable={isSelectable && !isLocked}
              isSelected={(sentAnswer?.letters ?? selectedLetters).includes(file.letter)}
              isDisabled={isDisabled}
              isLarge={isLargeLayout}
              startVariant={tileStartVariant}
              onToggle={() => toggle(file.letter)}
              onEnlarge={() => setLightboxPosition(position)}
              testId={testId}
            />
          </div>
        ))}
        {hiddenPictureCount > 0 && (
          <div role="listitem">
            <button
              type="button"
              className={styles.more}
              onClick={() => setShowsAllPictures(true)}
              data-testid={`${testId}-more`}
            >
              <Text role="body" weight="medium" replacements={{ count: hiddenPictureCount }}>
                {textKey("+%count% more")}
              </Text>
            </button>
          </div>
        )}
      </div>
      <div aria-live="polite">
        {sentAnswer !== null ? (
          <DonePill
            status={sentAnswer.kind === "picked" ? "success" : "neutral"}
            translate={false}
            testId={`${testId}-done`}
          >
            {sentAnswer.kind === "picked" ? sentAnswer.letters.join(", ") : "—"}
          </DonePill>
        ) : (
          isSelectable && (
            <div className={styles.actions}>
              <Button
                variant="muted"
                size="small"
                disabled={isDisabled}
                onClick={() => send(buildImageGalleryDeclineSentence(gallery.name), { kind: "declined", letters: [] })}
                testId={`${testId}-decline`}
              >
                None of these
              </Button>
              <Button
                size="small"
                disabled={isDisabled || selectedFiles.length === 0}
                isLoading={pending}
                onClick={() =>
                  send(buildImageGalleryPickSentence(gallery.name, selectedFiles), {
                    kind: "picked",
                    letters: selectedFiles.map((file) => file.letter),
                  })
                }
                replacements={{ count: selectedFiles.length, letter: selectedFiles[0]?.letter ?? "" }}
                testId={`${testId}-confirm`}
              >
                {gallery.selection === "many" && selectedFiles.length > 1
                  ? textKey("Use %count% pictures")
                  : selectedFiles.length === 1
                    ? textKey("Use picture %letter%")
                    : textKey("Pick a picture")}
              </Button>
            </div>
          )
        )}
      </div>
      {lightboxPosition !== null && (
        <FileViewer
          pictures={gallery.files.map((file) => ({ reference: file.reference, name: file.label ?? file.reference }))}
          startIndex={lightboxPosition}
          onClose={() => setLightboxPosition(null)}
          testId={`${testId}-lightbox`}
        />
      )}
    </div>
  );
};
