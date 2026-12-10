import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import type { CSSProperties } from "react";
import type { AgentInspectWorkspaceFile } from "./agent-inspect-types";
import { useAgentInspectScope } from "./inspect-scope";

/** The name of a file: the last part of its path. */
export const fileNameOf = (path: string): string => path.split("/").filter(Boolean).pop() ?? path;

/** The extension of a file in capitals, for its tile ("PNG"); "FILE" without one. */
export const extensionOf = (path: string): string => {
  const name = fileNameOf(path);
  const dot = name.lastIndexOf(".");
  return dot > 0 && dot < name.length - 1 ? name.slice(dot + 1, dot + 5).toUpperCase() : "FILE";
};

const PICTURE_EXTENSIONS: ReadonlySet<string> = new Set(["PNG", "JPG", "JPEG", "GIF", "WEBP", "SVG", "AVIF", "ICO", "BMP"]);

/** The file is a picture (by its content type, else its extension): only a picture gets a thumbnail. */
export const isPictureFile = (file: AgentInspectWorkspaceFile): boolean =>
  (file.file.contentType ?? "").startsWith("image/") || PICTURE_EXTENSIONS.has(extensionOf(file.file.path));

/** The file waits for its scan or is blocked: the drive releases no bytes, its tile is hatched. */
export const isHeldFile = (file: AgentInspectWorkspaceFile): boolean => file.state === "PENDING_SCAN" || file.state === "BLOCKED" || file.state === "QUARANTINED";

/**
 * The ground under a picture: a checkerboard of two fixed neutral greys, the same in the light and the dark theme, so
 * a white logo shows on a light tile and a dark one on a dark tile.
 */
export const CHECKERBOARD_STYLE: CSSProperties = {
  backgroundColor: "#f4f4f5",
  backgroundImage: "conic-gradient(#d4d4d8 25%, transparent 0 50%, #d4d4d8 0 75%, transparent 0)",
  backgroundSize: "10px 10px",
};

/** The type on the checkerboard (while a thumbnail loads): a fixed dark grey, legible on the fixed light ground. */
const CHECKERBOARD_TEXT_STYLE: CSSProperties = { color: "#3f3f46" };

export interface WorkspaceFileTileProps {
  file: AgentInspectWorkspaceFile;
  /** The edge of the square tile in pixels. Default 40. */
  pixelSize?: number;
  isSelected?: boolean;
  className?: string;
}

/**
 * The tile of a file: its thumbnail on a checkerboard where the reader may see a released picture (the host draws it),
 * a hatched tile with the type while the file waits for its scan or is blocked, else the type on a quiet ground.
 */
export const WorkspaceFileTile = ({ file, pixelSize = 40, isSelected = false, className }: WorkspaceFileTileProps) => {
  const { renderFileThumbnail } = useAgentInspectScope();
  const isHeld = isHeldFile(file);
  const showsThumbnail = !isHeld && file.state === "RELEASED" && file.isVisibleToReader && renderFileThumbnail !== undefined && isPictureFile(file);
  const typeLabel = extensionOf(file.file.path);
  const thumbnail = showsThumbnail ? renderFileThumbnail(file.file, pixelSize, <span style={CHECKERBOARD_TEXT_STYLE}>{typeLabel}</span>) : null;
  const hasThumbnail = thumbnail !== null && thumbnail !== undefined && thumbnail !== false;
  return (
    <span
      aria-hidden
      className={cn(
        "relative flex shrink-0 items-center justify-center overflow-hidden rounded-lg text-[9px] font-bold tracking-wide [&_img]:size-full [&_img]:object-contain",
        isHeld
          ? "bg-[repeating-linear-gradient(135deg,var(--muted),var(--muted)_4px,transparent_4px,transparent_8px)] text-muted-foreground shadow-[inset_0_0_0_1px_var(--border)]"
          : hasThumbnail
            ? "shadow-[inset_0_0_0_1px_var(--border)]"
            : "bg-muted text-foreground",
        isSelected && "shadow-[inset_0_0_0_2px_var(--brand-emphasis)]",
        className,
      )}
      style={{ width: pixelSize, height: pixelSize, ...(hasThumbnail ? CHECKERBOARD_STYLE : {}) }}
      data-slot="agent-workspace-file-tile"
      data-thumbnail={hasThumbnail ? "true" : undefined}
    >
      {hasThumbnail ? thumbnail : typeLabel}
    </span>
  );
};
