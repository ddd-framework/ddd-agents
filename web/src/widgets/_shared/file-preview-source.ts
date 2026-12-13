import { useEffect, useState } from "react";
import { useAgentsActiveAgentSpaceKey } from "../../provider/AgentsProvider";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";

/**
 * The size of a picture a widget asks for: `THUMBNAIL` for a small tile (at most 320 px), `TILE` for a tile wider than
 * about 200 CSS pixels (at most 960 px), `PREVIEW` for the viewer (at most 2048 px). The variants of Core's file route
 * (`FileSourcesControllerTrait`; `TILE` from ddd 4.6.0, where a source's ready pictures are served too). A `TILE` read
 * that fails with 400 (a host on an older Core) is read again as `PREVIEW` ({@link useFilePictureUrl}).
 */
export type FilePreviewVariant = "THUMBNAIL" | "TILE" | "PREVIEW";

/** The widest tile, in CSS pixels, that reads `THUMBNAIL`; a wider one reads `TILE`. */
export const FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH = 200;

/** The size a tile of this width (CSS pixels) reads: `THUMBNAIL` up to {@link FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH}, else `TILE`. */
export const filePreviewVariantOfTileWidth = (tileWidth: number): FilePreviewVariant =>
  tileWidth > FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH ? "TILE" : "THUMBNAIL";

/**
 * Whether a failed `TILE` read is read again as `PREVIEW`: a refusal with status 400 (Core before 4.6.0 knows no `TILE`)
 * or a failure that names no status (a source that rejects with a plain error). A source names the status as `status`
 * or `response.status` of its rejection.
 */
export const isTileVariantRefusal = (error: unknown): boolean => {
  if (error === null || typeof error !== "object") return true;
  const record = error as { status?: unknown; response?: { status?: unknown } };
  const status = typeof record.status === "number" ? record.status : typeof record.response?.status === "number" ? record.response.status : undefined;
  return status === undefined || status === 400;
};

/**
 * What a picture read knows beyond the reference and the size: an object, so a later field never breaks a source.
 */
export interface FilePreviewReadContext {
  /**
   * The key of the agent space of the conversation the widget is shown in (the backend's `agentSpaceId`): the chat's
   * agent space (`chatAgentSpaceKey`), else the active one (`AgentsEnvironment.useActiveAgentSpaceKey`). Absent when
   * neither is known (a host without agent spaces, a widget outside a chat).
   */
  agentSpaceKey?: number;
}

/**
 * Where the widgets that show files by reference (`ImageGallery`, `AttachedFiles`) read their pictures: a URL the
 * browser may put into an `<img>` for one file reference and size, under the viewer's rights. The one seam between
 * those widgets and the host's backend; the host registers it with {@link registerFilePreviewSource} before the first
 * chat. Typical: fetch the host's file route with the session and hand out an object URL of the answer (no public,
 * presigned or object store URL ever reaches the block).
 */
export interface FilePreviewSource {
  /**
   * The URL of the picture; rejects when the viewer may not read the file, it is no picture, or the read failed. The
   * source may cache the answer per reference, variant and agent space; a widget asks again whenever it mounts.
   *
   * `context` carries the agent space of the conversation (`context.agentSpaceKey`) for a host whose file route is
   * below the agent space. The package always passes it; a source written for three arguments ignores it.
   */
  readPictureUrl: (reference: string, variant: FilePreviewVariant, signal: AbortSignal, context?: FilePreviewReadContext) => Promise<string>;
}

/** The error of a picture read while no source is registered: the tile says the files are not connected. */
export const FILE_PREVIEW_SOURCE_MISSING = "FILE_PREVIEW_SOURCE_MISSING";

let registeredFilePreviewSource: FilePreviewSource | null = null;

/** Registers the source of the pictures. Call it once, outside React, before the first chat; a second call replaces the first. */
export const registerFilePreviewSource = (source: FilePreviewSource): void => {
  registeredFilePreviewSource = source;
};

/** The registered source, or `null` while none is connected. */
export const readFilePreviewSource = (): FilePreviewSource | null => registeredFilePreviewSource;

/** Takes the source off again (tests, a host that disconnects). */
export const unregisterFilePreviewSource = (): void => {
  registeredFilePreviewSource = null;
};

export interface FilePictureState {
  url: string | null;
  status: "loading" | "loaded" | "failed" | "notConnected";
}

/** A positive integer key, else `undefined` (0 is the chat's "no agent space"). */
const positiveAgentSpaceKeyOf = (value: unknown): number | undefined =>
  typeof value === "number" && Number.isInteger(value) && value > 0 ? value : undefined;

/**
 * The agent space of the conversation a widget is shown in: the chat's (`chatAgentSpaceKey` of the widget context),
 * else the active one; `undefined` when neither is a positive key.
 */
export const useFilePreviewAgentSpaceKey = (): number | undefined => {
  const { chatAgentSpaceKey } = useConversationWidgetContext();
  const activeAgentSpaceKey = useAgentsActiveAgentSpaceKey();
  return positiveAgentSpaceKeyOf(chatAgentSpaceKey) ?? positiveAgentSpaceKeyOf(activeAgentSpaceKey);
};

export interface FilePictureUrlOptions {
  /** The agent space handed to the source instead of the conversation's (a widget that knows better). */
  agentSpaceKey?: number;
}

/**
 * The picture of one file reference in one size, read through the registered source with the conversation's agent
 * space ({@link FilePreviewReadContext}); `null` reference reads nothing. A `TILE` read the host refuses
 * ({@link isTileVariantRefusal}) is read again as `PREVIEW`.
 */
export const useFilePictureUrl = (reference: string | null, variant: FilePreviewVariant, options?: FilePictureUrlOptions): FilePictureState => {
  const conversationAgentSpaceKey = useFilePreviewAgentSpaceKey();
  const agentSpaceKey = positiveAgentSpaceKeyOf(options?.agentSpaceKey) ?? conversationAgentSpaceKey;
  const [state, setState] = useState<FilePictureState>({ url: null, status: "loading" });
  useEffect(() => {
    if (reference === null) return undefined;
    const source = readFilePreviewSource();
    if (source === null) {
      setState({ url: null, status: "notConnected" });
      return undefined;
    }
    const abortController = new AbortController();
    setState({ url: null, status: "loading" });
    const readContext = agentSpaceKey === undefined ? {} : { agentSpaceKey };
    source
      .readPictureUrl(reference, variant, abortController.signal, readContext)
      .catch((error: unknown) => {
        if (variant !== "TILE" || abortController.signal.aborted || !isTileVariantRefusal(error)) throw error;
        return source.readPictureUrl(reference, "PREVIEW", abortController.signal, readContext);
      })
      .then((url) => {
        if (!abortController.signal.aborted) setState({ url, status: "loaded" });
      })
      .catch(() => {
        if (!abortController.signal.aborted) setState({ url: null, status: "failed" });
      });
    return () => abortController.abort();
  }, [reference, variant, agentSpaceKey]);
  return reference === null ? { url: null, status: "failed" } : state;
};
