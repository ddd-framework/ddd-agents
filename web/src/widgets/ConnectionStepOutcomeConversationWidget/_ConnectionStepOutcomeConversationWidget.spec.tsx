// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConnectionStepOutcomeConversationWidget } from "./ConnectionStepOutcomeConversationWidget";
import { parseConnectionStepOutcomePayload } from "./connection-step-outcome-payload";
import fixtures from "./connection-step-outcome.preview-fixtures.json";

/** The one line names whose account the step went through: "your" for the owner, the owner's name for everybody else. */
describe("ConnectionStepOutcome widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const payload = JSON.stringify(fixtures.fixtures[0]!.payload);

  it("names the owner's account for everybody else", () => {
    setAgentsEnvironment({ viewerAccountId: 32 });
    render(<ConnectionStepOutcomeConversationWidget payload={payload} />);
    expect(screen.getByTestId("connection-step-outcome-widget-line").textContent).toBe("Sent through Anna's Google account → a.huber@example.com · 1 attachment");
  });

  it("reads 'your account' for the owner", () => {
    setAgentsEnvironment({ viewerAccountId: 31 });
    render(<ConnectionStepOutcomeConversationWidget payload={payload} />);
    expect(screen.getByTestId("connection-step-outcome-widget-line").textContent).toBe("Sent through your Google account → a.huber@example.com · 1 attachment");
  });

  it("parses the payload leniently", () => {
    expect(parseConnectionStepOutcomePayload(JSON.stringify({ connectionId: 12 }))).toBeNull();
    expect(parseConnectionStepOutcomePayload(JSON.stringify({ connectionId: 12, operation: "CREATE", targets: [3, "x"] }))?.targets).toEqual(["x"]);
  });
});
