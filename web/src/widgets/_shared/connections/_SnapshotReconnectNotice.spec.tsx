// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationConnectionStatus } from "../../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../renderer/ConversationWidgetCallbacksContext";
import { SnapshotBody, SnapshotReconnectNotice } from "./SnapshotReconnectNotice";
import { forgetSnapshotConnectionReads, useSnapshotConnection } from "./use-snapshot-connection";

/**
 * A stored snapshot reads its connection live once: an expired connection or a revoked grant dims the rows and offers
 * "Connect again" to its owner; after the reconnect the notice goes. Snapshots of one conversation share the read.
 */
describe("SnapshotReconnectNotice", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    forgetSnapshotConnectionReads();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const mailbox: ConversationConnectionStatus = {
    connectionId: 12,
    name: "Anna (Google)",
    provider: "GOOGLE",
    externalAddress: "anna@example.com",
    status: "EXPIRED",
    visibility: "OWNER_ONLY",
    isDefault: true,
    isAgentOwned: false,
    mayManage: true,
    levels: [],
    lowerLevelNote: null,
    lastErrorText: null,
    lastErrorAt: null,
    lastUsedAt: null,
  };

  const buildClient = (connections: ConversationConnectionStatus[]) =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Mail",
            titleManuallyEdited: false,
            summary: null,
            created: null,
            updated: null,
            purposeName: null,
            initiatorType: null,
            scheduleId: null,
            entryPointKey: null,
            progressSteps: [],
          },
          messages: [],
          connections,
        },
      ],
    });

  const Snapshot = ({ connectionId, testId }: { connectionId: number | null; testId: string }) => {
    const snapshotConnection = useSnapshotConnection(connectionId);
    return (
      <div>
        <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${testId}-body`}>
          <button type="button">row</button>
        </SnapshotBody>
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={testId} />
      </div>
    );
  };

  const renderSnapshots = (client: ReturnType<typeof buildClient>, testIds: string[]) =>
    render(
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          {testIds.map((testId) => (
            <Snapshot key={testId} connectionId={12} testId={testId} />
          ))}
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  it("dims an expired connection's rows, offers the reconnect and drops the notice once connected", async () => {
    let mailboxStatus = "EXPIRED";
    const client = buildClient([mailbox]);
    client.getConversationConnections = async () => [{ ...mailbox, status: mailboxStatus }];
    setAgentsEnvironment({
      reconnectConnection: async () => {
        mailboxStatus = "CONNECTED";
        return true;
      },
    });
    renderSnapshots(client, ["mail"]);
    expect(await screen.findByTestId("mail-reconnect-needed")).toHaveTextContent("anna@example.com");
    expect(screen.getByTestId("mail-body")).toHaveAttribute("data-stale", "true");
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-reconnect"));
    });
    await waitFor(() => expect(screen.queryByTestId("mail-reconnect-needed")).toBeNull());
    expect(screen.getByTestId("mail-body")).not.toHaveAttribute("data-stale");
  });

  it("names a revoked grant, offers no reconnect to a viewer who does not manage it, and reads once for many snapshots", async () => {
    let readCount = 0;
    const client = buildClient([mailbox]);
    client.getConversationConnections = async () => {
      readCount += 1;
      return [{ ...mailbox, status: "GRANT_REVOKED", mayManage: false }];
    };
    setAgentsEnvironment({ reconnectConnection: async () => true });
    renderSnapshots(client, ["first", "second"]);
    expect(await screen.findByTestId("first-reconnect-needed")).toHaveTextContent("The provider revoked the access to anna@example.com.");
    expect(await screen.findByTestId("second-reconnect-needed")).toBeTruthy();
    expect(screen.queryByTestId("first-reconnect")).toBeNull();
    expect(readCount).toBe(1);
  });

  it("leaves a working connection, a snapshot without a connection and a chat without the port alone", async () => {
    const client = buildClient([{ ...mailbox, status: "CONNECTED" }]);
    renderSnapshots(client, ["mail"]);
    await waitFor(() => expect(screen.getByTestId("mail-body")).toBeTruthy());
    expect(screen.queryByTestId("mail-reconnect-needed")).toBeNull();
    cleanup();
    render(<Snapshot connectionId={null} testId="none" />);
    expect(screen.queryByTestId("none-reconnect-needed")).toBeNull();
    expect(screen.getByTestId("none-body")).not.toHaveAttribute("data-stale");
  });
});
