import type { AdminWireChangeHistory, AdminWireSet } from "../wire/admin-wire";

/** The intervals of the chronicle, shortest first. */
export type ChronicleInterval = "DAY" | "WEEK" | "MONTH" | "YEAR";

/** The area of every area (`ChronicleNode::AREA_OVERALL`). */
export const CHRONICLE_OVERALL_AREA = "OVERALL";

/** One number of an entry (`ChronicleFact`); an overall entry's keys carry the area in front (`SALES.orders`). */
export interface ChronicleFactWire {
  key?: string | null;
  label?: string | null;
  value?: number | null;
  unit?: string | null;
}

/** A record an entry names (`ChronicleReference`): a kind of the host, or `CHRONICLE_NODE`. */
export interface ChronicleReferenceWire {
  kind?: string | null;
  recordId?: number | null;
  label?: string | null;
  reasonCodes?: string[] | null;
}

/** One entry of the chronicle (`ChronicleNode`). */
export interface ChronicleNodeWire {
  id?: number | string | null;
  area?: string | null;
  periodType?: ChronicleInterval | string | null;
  periodFrom?: string | null;
  periodTo?: string | null;
  headline?: string | null;
  summaryText?: string | null;
  attention?: { items?: string[] | null } | null;
  importance?: number | null;
  facts?: AdminWireSet<ChronicleFactWire> | null;
  references?: AdminWireSet<ChronicleReferenceWire> | null;
  generatedBy?: string | null;
  aiModelName?: string | null;
  changeHistory?: AdminWireChangeHistory | null;
}

/** One area as a reader sees it (`ChronicleArea`). */
export interface ChronicleAreaWire {
  name?: string | null;
  description?: string | null;
}

/** `GET /areas`: the areas the account reads, OVERALL first, and the zone of the chronicle's calendar. */
export interface ChronicleAreasResponse {
  chronicleAreas?: AdminWireSet<ChronicleAreaWire> | null;
  timezone?: string | null;
}

/** `GET /list`: a page of entries. */
export interface ChronicleNodesResponse {
  chronicleNodes?: AdminWireSet<ChronicleNodeWire> | null;
}

/** `GET /{chronicleNodeId}`: one entry. */
export interface ChronicleNodeResponse {
  chronicleNode?: ChronicleNodeWire | null;
}

/** The list read: an area (none = every readable area), an interval and the window. */
export interface ChronicleNodesArg {
  area?: string | null;
  interval: ChronicleInterval;
  top: number;
  skip: number;
}

export interface ChronicleNodeArg {
  chronicleNodeId: number;
}
