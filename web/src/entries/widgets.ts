// `@mgamadeus/ddd-agents/widgets` — the generic widgets the package registers itself, the canvas card and the modern
// look primitives an app's own widgets build on.
export { CanvasLauncherWidget, type CanvasLauncherWidgetProps } from "../widgets/CanvasLauncherWidget/CanvasLauncherWidget";
/** @deprecated Renamed to `CanvasLauncherWidget` (and `CanvasLauncherWidgetProps`, `CanvasLauncherWidgetCanvas`). */
export {
  CanvasLauncherWidget as CanvasWidgetCard,
  type CanvasLauncherWidgetProps as CanvasWidgetCardProps,
  type CanvasLauncherWidgetCanvas as CanvasWidgetCardCanvas,
} from "../widgets/CanvasLauncherWidget/CanvasLauncherWidget";
export { CanvasWidgetSwitch } from "../widgets/CanvasLauncherWidget/CanvasWidgetSwitch";
export { canvasForMessageWidget } from "../widgets/CanvasLauncherWidget/canvas-for-message-widget";
export { ClockConversationWidget } from "../widgets/ClockConversationWidget/ClockConversationWidget";
export { ConceptExplainerConversationWidget } from "../widgets/ConceptExplainerConversationWidget/ConceptExplainerConversationWidget";
export { ConversationSearchResultsConversationWidget } from "../widgets/ConversationSearchResultsConversationWidget/ConversationSearchResultsConversationWidget";
export { CurrencyConverterConversationWidget } from "../widgets/CurrencyConverterConversationWidget/CurrencyConverterConversationWidget";
export { DriveFilesConversationWidget } from "../widgets/DriveFilesConversationWidget/DriveFilesConversationWidget";
// The DriveFiles card's seam: the cards a host's store reads (`registerDriveFileCardsSource` sits in the root entry).
export {
  DRIVE_FILE_CARDS_READ_TIMED_OUT,
  DRIVE_FILE_CARDS_READ_TIMEOUT_MS,
  DRIVE_FILE_CARDS_SOURCE_MISSING,
  type DriveFileCardsSource,
  readDriveFileCardsSource,
  readFileCardsWithinTimeout,
  unregisterDriveFileCardsSource,
} from "../widgets/DriveFilesConversationWidget/shared/drive-file-cards-source";
export { DriveFileCardsSourceBinding } from "../widgets/DriveFilesConversationWidget/shared/use-drive-file-cards-source-binding";
export {
  DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES,
  type DriveFileCanvasOpener,
  type DriveFileCanvasOpenerOptions,
  type DriveFileCanvasTarget,
  driveFileCanvasTargetOf,
  driveFileStoreOfReference,
  readDriveFileCanvasOpener,
  readDriveFileCanvasOpenerOfReference,
  referenceSourceOf,
  registerDriveFileReferenceSource,
  unregisterDriveFileCanvasOpener,
  unregisterDriveFileReferenceSource,
  withDriveFileCanvasOpenerWidgetNames,
} from "../widgets/DriveFilesConversationWidget/shared/drive-file-canvas-openers";
export {
  DRIVE_FILES_MAX_FILES,
  DRIVE_FILES_WIDGET_TYPE,
  type DriveFileCard,
  type DriveFileLocation,
  type DriveFileContent,
  type DriveFileFamily,
  type DriveFilesRequest,
  driveFileCardToOpen,
  driveFileFamilyOf,
  driveFileTypeLabelOf,
  formatDriveFileSize,
  isDriveFileCardExpired,
  nodeIdOfReference,
  parseDriveDateTimeMs,
  parseDriveFilesPayload,
  safeDriveFileOpenLink,
} from "../widgets/DriveFilesConversationWidget/shared/drive-files";
export { CustomVisualizationConversationWidget } from "../widgets/CustomVisualizationConversationWidget/CustomVisualizationConversationWidget";
// Where the custom visualization's sandbox frame loads from: a host sets `frameUrl` (e.g. to a host of another
// registrable domain, so the frame runs out of process) before the first widget renders.
export {
  CUSTOM_VISUALIZATION_SANDBOX_CONFIG,
  resolveCustomVisualizationFrameUrl,
} from "../widgets/CustomVisualizationConversationWidget/shared/custom-visualization-sandbox-config";
export { EntityMentionConversationWidget } from "../widgets/EntityMentionConversationWidget/EntityMentionConversationWidget";
export { MultiChoiceConversationWidget } from "../widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget";
export { QuickRepliesConversationWidget } from "../widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget";
export { SuggestedActions } from "../widgets/SuggestedActions/SuggestedActions";
export { ToolTraceConversationWidget } from "../widgets/ToolTraceConversationWidget/ToolTraceConversationWidget";
export { WebSearchResultsConversationWidget } from "../widgets/WebSearchResultsConversationWidget/WebSearchResultsConversationWidget";
export { WritingDraftConversationWidget } from "../widgets/WritingDraftConversationWidget/WritingDraftConversationWidget";
export * from "../widgets/_shared/modern";
// The primitives an app's own widgets build on beside the modern look: the label, the footer, the done pill, the
// skeleton shapes, payload validation, the canvas-body update channel, visibility, and the canvas viability.
export type { CanvasLauncherWidgetCanvas } from "../widgets/CanvasLauncherWidget/CanvasLauncherWidget";
export {
  CANVAS_VIABLE_MIN_WIDTH,
  CanvasViabilityContext,
  type CanvasViabilitySource,
  ElementWidthCanvasViability,
  readCanvasViable,
  useCanvasViable,
} from "../widgets/CanvasLauncherWidget/use-canvas-viable";
export { WidgetLabel } from "../widgets/_shared/WidgetLabel";
export { WidgetFooter } from "../widgets/_shared/WidgetFooter";
/** @deprecated Renamed to `WidgetFooter`. */
export { WidgetFooter as CardFooter } from "../widgets/_shared/WidgetFooter";
export { DonePill } from "../widgets/_shared/DonePill";
export { SkeletonCircle, SkeletonLine, SkeletonPill, SkeletonWidgetLabel } from "../widgets/_shared/skeleton-primitives";
export {
  pickAllowed,
  pickAllowedValue,
  pickReviewExternalId,
  pickSafeAlias,
  pickSafeAliases,
  pickText,
} from "../widgets/_shared/widget-payload-validation";
export { createEntityUpdateChannel, type EntityUpdate } from "../widgets/_shared/entity-update-channel";
export { useElementVisible } from "../widgets/_shared/use-element-visible";
export { normalizeSearchHitExcerpt } from "../widgets/ConversationSearchResultsConversationWidget/shared/search-hit-excerpt";
// The parts of a concept explainer type an app writes (its definition is registered through the root entry).
export type {
  ConceptExplainerStep,
  ConceptExplainerStepsInput,
  ConceptExplainerText,
  ConceptExplainerValues,
  ConceptExplainerValuesReading,
  ConceptExplainerVariant,
  ConceptExplainerVisualProps,
} from "../widgets/ConceptExplainerConversationWidget/shared/concept-explainer-type";
export {
  readConceptExplainerNumber,
  readConceptExplainerValue,
} from "../widgets/ConceptExplainerConversationWidget/shared/concept-explainer-widget-payload";
export { formatConceptExplainerNumber } from "../widgets/ConceptExplainerConversationWidget/shared/use-concept-explainer-language";
// The pictures of files by reference and the two widgets on them (`registerFilePreviewSource` sits in the root entry).
export {
  FILE_PREVIEW_SOURCE_MISSING,
  readFilePreviewSource,
  unregisterFilePreviewSource,
  FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH,
  filePreviewVariantOfTileWidth,
  isTileVariantRefusal,
  useFilePictureUrl,
  useFilePreviewAgentSpaceKey,
  type FilePictureState,
  type FilePictureUrlOptions,
  type FilePreviewReadContext,
} from "../widgets/_shared/file-preview-source";
export { ImageGalleryConversationWidget } from "../widgets/ImageGalleryConversationWidget/ImageGalleryConversationWidget";
// The `data-slot` of a gallery tile; its edge is the optional role `--agents-gallery-tile-edge`.
export { IMAGE_GALLERY_TILE_SLOT } from "../widgets/ImageGalleryConversationWidget/ImageGallery";
export {
  IMAGE_GALLERY_MAX_FILES,
  IMAGE_GALLERY_MAX_FILES_WITHOUT_SELECTION,
  IMAGE_GALLERY_WIDGET_TYPE,
  buildImageGalleryDeclineSentence,
  buildImageGalleryPickSentence,
  parseImageGalleryPayload,
  type ImageGalleryFile,
  type ImageGalleryPayload,
} from "../widgets/ImageGalleryConversationWidget/shared/image-gallery-payload";
export { AttachedFilesConversationWidget } from "../widgets/AttachedFilesConversationWidget/AttachedFilesConversationWidget";
export { getAttachedFilesMax } from "../provider/environment";
export {
  AttachedFilesStrip,
  type AttachedFilesStripProps,
  type AttachedFileUpload,
} from "../widgets/AttachedFilesConversationWidget/AttachedFilesStrip";
// The files of the own message and of the composer under the design language (`AttachedFilesStrip` switches to them
// while `useAgentsDesignLanguage()`): the picture block with the file tiles, the composer's 64 px tiles, the layout.
export {
  AttachedFileTile,
  type AttachedFileTileProps,
  AttachedFilesGallery,
  type AttachedFilesGalleryProps,
} from "../widgets/AttachedFilesConversationWidget/AttachedFilesGallery";
export {
  ATTACHED_FILES_COMPOSER_TILES_SLOT,
  AttachedFilesComposerTiles,
  type AttachedFilesComposerTilesProps,
  AttachedFilesStatusLineView,
  type AttachedFilesStatusLineViewProps,
} from "../widgets/AttachedFilesConversationWidget/AttachedFilesComposerTiles";
// One order of the composer's files and uploads: a tile keeps its place, a finished upload's file takes the upload's.
export {
  type AttachedFilesComposerOrder,
  type AttachedFilesComposerSlot,
  type AttachedFilesComposerTile,
  orderAttachedFilesComposerTiles,
} from "../widgets/AttachedFilesConversationWidget/attached-files-composer-order";
export {
  ATTACHED_FILE_TYPE_MARK_TONES,
  ATTACHED_FILES_GALLERY_SHAPES,
  ATTACHED_FILES_GALLERY_TILES_MAX,
  type AttachedFileTypeMark,
  type AttachedFileTypeMarkTone,
  type AttachedFilesGalleryLayout,
  type AttachedFilesGalleryShape,
  type AttachedFilesSplit,
  attachedFileTypeMarkOf,
  attachedFilesGalleryLayoutOf,
  attachedFilesGalleryTileVariantOf,
  splitAttachedFilesIntoPicturesAndFiles,
} from "../widgets/AttachedFilesConversationWidget/attached-files-gallery-layout";
// The file viewer over the page: every picture of the package opens here (`AttachedFiles`, `ImageGallery`, the pictures
// of `DriveFiles`, `openImageGallery` without the app's own lightbox).
export { FileViewer, type FileViewerProps } from "../widgets/FileViewer/FileViewer";
export {
  type FileViewerPicture,
  fileViewerPictureKeyOf,
  isFileViewerPictureUrl,
  useFileViewerPictureUrl,
} from "../widgets/FileViewer/file-viewer-picture";
export {
  closeFileViewerOverPage,
  fileViewerPicturesOfGalleryImages,
  openFileViewerOverPage,
} from "../widgets/FileViewer/open-file-viewer-over-page";
export {
  FILE_VIEWER_KEY_ACTIONS,
  type FileViewerKeyAction,
  fileViewerKeyActionOf,
} from "../widgets/FileViewer/file-viewer-keys";
export {
  FILE_VIEWER_KEY_PAN_STEP_PX,
  FILE_VIEWER_MAX_SCALE,
  FILE_VIEWER_ZOOM_STEPS,
  type FileViewerFrame,
  type FileViewerPoint,
  type FileViewerSize,
  clampFileViewerOffset,
  clampFileViewerScale,
  fileViewerFitScaleOf,
  fileViewerOffsetAfterZoomAt,
  fileViewerScaleAfterWheel,
  fileViewerVisibleFrameOf,
  fileViewerZoomPercentOf,
  isFileViewerZoomedIn,
  nextFileViewerZoomStepOf,
  previousFileViewerZoomStepOf,
} from "../widgets/FileViewer/file-viewer-zoom";
export {
  ATTACHED_FILES_MAX,
  ATTACHED_FILES_WIDGET_TYPE,
  attachedFileUploadPreviewUrlOf,
  attachedFileUploadProgressOf,
  buildAttachedFilesComposerWidget,
  readAttachedFiles,
  type AttachedFile,
  type AttachedFilesStatusLine,
  type AttachedFilesStatusLineAction,
} from "../widgets/AttachedFilesConversationWidget/attached-files";
// The frame of a proposal widget (`StepProposalConversationWidget` on the server): an app's own proposal (its typed
// preview) inside, the stored step's state, "changed meanwhile", Run and Discard around it.
export { StepProposalShell, type StepProposalShellProps } from "../widgets/_shared/step-proposal/StepProposalShell";
export { parseStepProposalBinding, readBlockFields, type StepProposalBinding } from "../widgets/_shared/step-proposal/step-proposal-payload";
// A body per kind of step preview (`AgentStepPreview`) the generic step confirmation draws under its head, the head per
// kind in place of the two consent lines ("Rename a file" with the account), and the name of its Run button per kind
// ("Rename", "Move to the trash" in the danger tone).
export {
  findStepPreviewBody,
  findStepPreviewHeader,
  findStepPreviewRunAction,
  registerStepPreviewBody,
  registerStepPreviewHeader,
  registerStepPreviewRunAction,
  type StepPreviewBodyProps,
  type StepPreviewHeader,
  type StepPreviewHeaderReader,
  type StepPreviewRunAction,
  type StepPreviewRunActionReader,
} from "../widgets/OwnerStepConfirmationConversationWidget/step-previews/step-preview-bodies";
// The account chip, the capability mark and the "as of" line of the connection widgets.
export { ConnectionChip, type ConnectionChipProps } from "../widgets/_shared/connections/ConnectionChip";
export { CapabilityMark, type CapabilityMarkProps } from "../widgets/_shared/connections/CapabilityMark";
export { SnapshotAsOf, type SnapshotAsOfProps } from "../widgets/_shared/connections/SnapshotAsOf";
// The live state of a snapshot's connection: the stored rows dimmed and "Connect again" when it expired or lost its grant.
export {
  SnapshotBody,
  type SnapshotBodyProps,
  SnapshotReconnectNotice,
  type SnapshotReconnectNoticeProps,
} from "../widgets/_shared/connections/SnapshotReconnectNotice";
export { type SnapshotConnectionState, useSnapshotConnection } from "../widgets/_shared/connections/use-snapshot-connection";
