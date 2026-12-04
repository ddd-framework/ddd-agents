import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import type { ComposedNodeSchemaApplicationPart } from "./composed-node-schema";
import {
  addComposedNodeSchemaApplicationPart,
  type ComposedNodeSchemaPackagePart,
  composedNodeSchema,
  getComposedNodeSchema,
  registerComposedNodeSchemaPart,
} from "./composed-node-schema";
import { readComposedViewTree } from "./composed-view-tree";

const exampleApplicationPart: ComposedNodeSchemaApplicationPart = {
  nodeTypes: { ExampleCard: { ...composedNodeSchema.nodeTypes.Text } },
  embeddableWidgets: { AExampleTile: { sizeClass: "compact" } },
  widgetTypes: ["AExampleTile", "ExampleStandalone"],
  entityTypes: ["exampleRecord"],
};

describe("composed-node-schema — the app's part", () => {
  let environmentBefore = getAgentsEnvironment();
  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
  });
  afterEach(() => setAgentsEnvironment(environmentBefore));

  it("adds every section of the app's part beside the package's types, sorted by type name as the backend sorts", () => {
    const schema = addComposedNodeSchemaApplicationPart(composedNodeSchema, exampleApplicationPart);
    expect(schema.budgets).toBe(composedNodeSchema.budgets);
    expect(Object.keys(schema.nodeTypes)).toEqual(
      [...Object.keys(composedNodeSchema.nodeTypes), "ExampleCard"].sort((first, second) =>
        first < second ? -1 : first > second ? 1 : 0,
      ),
    );
    expect(Object.keys(schema.embeddableWidgets)[0]).toBe("AExampleTile");
    expect(schema.embeddableWidgets.CustomVisualization).toEqual(composedNodeSchema.embeddableWidgets.CustomVisualization);
    expect(schema.widgetTypes).toContain("ComposedView");
    expect(schema.widgetTypes).toContain("ExampleStandalone");
    expect(schema.widgetTypes?.[0]).toBe("AExampleTile");
    expect(schema.entityTypes).toEqual([...composedNodeSchema.entityTypes, "exampleRecord"].sort());
  });

  it("drops the package's embeddable entry of a widget the app replaces and keeps the app's own entry", () => {
    const replacedWidgetName = "CustomVisualization";
    expect(composedNodeSchema.embeddableWidgets[replacedWidgetName]).toBeDefined();
    const withoutOwnEntry = addComposedNodeSchemaApplicationPart(composedNodeSchema, {
      replacedPackageWidgets: [replacedWidgetName],
      widgetTypes: [replacedWidgetName],
    });
    expect(withoutOwnEntry.embeddableWidgets[replacedWidgetName]).toBeUndefined();
    expect(withoutOwnEntry.widgetTypes).toContain(replacedWidgetName);
    const withOwnEntry = addComposedNodeSchemaApplicationPart(composedNodeSchema, {
      replacedPackageWidgets: [replacedWidgetName],
      embeddableWidgets: { [replacedWidgetName]: { sizeClass: "compact" } },
    });
    expect(withOwnEntry.embeddableWidgets[replacedWidgetName]).toEqual({ sizeClass: "compact" });
  });

  it("reads the part the app declares at call time, the same object while the part is the same", () => {
    setAgentsEnvironment({});
    expect(getComposedNodeSchema()).toBe(composedNodeSchema);
    setAgentsEnvironment({ composedNodeSchemaApplicationPart: exampleApplicationPart });
    const schemaWithPart = getComposedNodeSchema();
    expect(schemaWithPart.nodeTypes.ExampleCard).toBeDefined();
    expect(getComposedNodeSchema()).toBe(schemaWithPart);
  });
});

/** A sister package's part, in the form its backend writes (`composed-node-schema-part.json`). */
const examplePackagePart: ComposedNodeSchemaPackagePart = {
  version: 1,
  generatedBy: "app:agent:export-composed-view-node-schema",
  nodeTypes: {},
  embeddableWidgets: {},
  widgetTypes: ["ExampleDriveFolder", "ExampleDriveLocation"],
  dataSources: {},
  entityTypes: [],
};

describe("composed-node-schema — a sister package's part", () => {
  let environmentBefore = getAgentsEnvironment();
  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
  });
  afterEach(() => setAgentsEnvironment(environmentBefore));

  it("lifts a Widget node of a type only the registered part names; unknown before", () => {
    setAgentsEnvironment({});
    expect(readComposedViewTree({ view: { type: "Widget", widget: "ExampleDriveFolder" } }).liftedWidgets).toEqual([]);
    registerComposedNodeSchemaPart(examplePackagePart);
    const tree = readComposedViewTree({ view: { type: "Widget", widget: "ExampleDriveFolder" } });
    expect(tree.liftedWidgets.map((liftedWidget) => liftedWidget.widget)).toEqual(["ExampleDriveFolder"]);
    expect(getComposedNodeSchema().widgetTypes).toEqual(expect.arrayContaining(["ComposedView", "ExampleDriveFolder", "ExampleDriveLocation"]));
  });

  it("adds the part and the app's part together, and a second registration of the same part changes nothing", () => {
    setAgentsEnvironment({ composedNodeSchemaApplicationPart: exampleApplicationPart });
    registerComposedNodeSchemaPart(examplePackagePart);
    const schema = getComposedNodeSchema();
    expect(schema.widgetTypes).toEqual(expect.arrayContaining(["ExampleDriveLocation", "ExampleStandalone", "MailDraftPreview"]));
    expect(schema.nodeTypes.ExampleCard).toBeDefined();
    registerComposedNodeSchemaPart({ ...examplePackagePart });
    expect(getComposedNodeSchema()).toBe(schema);
    expect(schema.widgetTypes?.filter((widgetType) => widgetType === "ExampleDriveFolder")).toHaveLength(1);
  });

  it("drops the merged schema when a new part arrives", () => {
    setAgentsEnvironment({});
    const schemaBefore = getComposedNodeSchema();
    registerComposedNodeSchemaPart({ widgetTypes: ["ExampleLaterWidget"] });
    expect(getComposedNodeSchema()).not.toBe(schemaBefore);
    expect(getComposedNodeSchema().widgetTypes).toContain("ExampleLaterWidget");
  });
});
