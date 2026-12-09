<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbounds;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbounds;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionInboundMessage;
use DDD\Domain\AI\Services\Connections\Adapters\InboundAgentConnectionAdapter;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The fast part of inbound: verify a delivery with the provider's adapter, answer a handshake, and hand every event
 * to a worker ({@see AgentConnectionInboundMessage}). Used by the Events API route and by the Socket Mode loop, so
 * both ways behave the same. Nothing here calls a model or waits for one.
 *
 * An event no worker gets (IGNORED by the adapter, no system connection for its workspace) is logged as one line at
 * debug level ({@see logDroppedInbound()}: reason, event type, workspace id; never text or user content) and kept for
 * the caller of the last dispatch ({@see getDroppedInboundsOfLastDispatch()}; the Socket Mode command prints them with
 * `-v`). Every drop is kept in the list of recent drops (`app:agent:connections:inbound-drops`) with its level, how it
 * arrived, the stage, the keys the connection was looked up by and the author facts (bot id, app, own app, own bot
 * user; never the author's id). A drop that may have cost a person's message
 * ({@see AgentConnectionDroppedInbound::isReportedAsWarning()}) is level `warning` and also a WARNING of the issues log
 * ({@see reportDroppedInbound()}); every other drop is level `debug` ({@see keepDebugDroppedInbound()}).
 *
 * The system connection of an event: the connections of the provider with `ownership` AGENT_OWNED, `environment` equal
 * to the current stage ({@see AgentConnectionsConfiguration::getCurrentStage()}) and a status other than REVOKED
 * ({@see AgentConnectionsService::findOfStage()}), and of those the one whose `externalAccountId` equals the event's
 * workspace (Slack `team_id`). The app id (`api_app_id`) and the inbound mode take no part in the match.
 */
class AgentConnectionInboundDispatchService
{
    protected ?AgentConnectionDroppedInbounds $droppedInboundsOfLastDispatch = null;

    /**
     * @param array<string, string> $headers lower-case header names
     * @return string|null the handshake challenge to echo, else null
     * @throws \DDD\Infrastructure\Exceptions\UnauthorizedException a delivery that fails the verification
     */
    public function acceptDelivery(string $provider, array $headers, string $rawBody): ?string
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $inboundAdapter = $agentConnectionAdaptersService->getAdapter($provider);
        if (!$inboundAdapter instanceof InboundAgentConnectionAdapter) {
            throw new NotFoundException('No inbound for this provider.');
        }
        $inbounds = $inboundAdapter->verifyAndParseDelivery($headers, $rawBody, new DateTime());
        return $this->dispatchInbounds($provider, $inbounds, AgentConnectionsConfiguration::SLACK_INBOUND_EVENTS_API);
    }

    /**
     * A payload that arrived over the authenticated Socket Mode WebSocket (local and dev): the socket itself is the
     * authentication (opened with the app-level token), so there is no signature to check. Refused in production.
     *
     * @param array<string, mixed> $payload
     */
    public function acceptSocketModePayload(string $provider, array $payload): ?string
    {
        if (AgentConnectionsConfiguration::current()->isProductionStage()) {
            throw new NotFoundException('Socket Mode is not used in production.');
        }
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $slackAdapter = $agentConnectionAdaptersService->getAdapter($provider);
        if (!$slackAdapter instanceof SlackAgentConnectionAdapter) {
            throw new NotFoundException('No Socket Mode for this provider.');
        }
        return $this->dispatchInbounds($provider, SlackAgentConnectionAdapter::parsePayload($payload), AgentConnectionsConfiguration::SLACK_INBOUND_SOCKET_MODE);
    }

    /**
     * @param string|null $inboundMode how the events arrived (`EVENTS_API`, `SOCKET_MODE`), for the record of a drop
     * @return string|null the handshake challenge to echo, else null
     */
    public function dispatchInbounds(string $provider, AgentConnectionInbounds $inbounds, ?string $inboundMode = null): ?string
    {
        $this->droppedInboundsOfLastDispatch = new AgentConnectionDroppedInbounds();
        foreach ($inbounds as $inbound) {
            if ($inbound->kind === AgentConnectionInbound::KIND_HANDSHAKE) {
                return $inbound->handshakeChallenge;
            }
            if ($inbound->kind === AgentConnectionInbound::KIND_IGNORED) {
                $this->recordDroppedInbound($this->buildDroppedInbound($provider, AgentConnectionDroppedInbound::REASON_IGNORED, $inbound, $inboundMode));
                continue;
            }
            $agentConnection = $this->findSystemConnectionOfInbound($provider, $inbound);
            if (!$agentConnection instanceof AgentConnection) {
                $this->recordDroppedInbound($this->buildDroppedInbound($provider, AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION, $inbound, $inboundMode));
                continue;
            }
            (new AgentConnectionInboundMessage((int)$agentConnection->id, (string)json_encode($inbound->toObject(false))))->dispatch();
        }
        return null;
    }

    /** The events of the last {@see dispatchInbounds()} that no worker got; empty before the first */
    public function getDroppedInboundsOfLastDispatch(): AgentConnectionDroppedInbounds
    {
        return $this->droppedInboundsOfLastDispatch ?? new AgentConnectionDroppedInbounds();
    }

    protected function recordDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $isReportedAsWarning = $this->isDroppedInboundReportedAsWarning($agentConnectionDroppedInbound);
        $agentConnectionDroppedInbound->level = $isReportedAsWarning ? AgentConnectionDroppedInbound::LEVEL_WARNING : AgentConnectionDroppedInbound::LEVEL_DEBUG;
        $this->logDroppedInbound($agentConnectionDroppedInbound);
        if ($isReportedAsWarning) {
            $this->reportDroppedInbound($agentConnectionDroppedInbound);
        } else {
            $this->keepDebugDroppedInbound($agentConnectionDroppedInbound);
        }
        $this->droppedInboundsOfLastDispatch?->add($agentConnectionDroppedInbound);
    }

    /**
     * Whether the drop is a WARNING (level `warning` in the list of recent drops, else `debug`) ({@see AgentConnectionDroppedInbound::isReportedAsWarning()}).
     * The hook of a host that reports other subtypes than {@see AgentConnectionDroppedInbound::UNREPORTED_MESSAGE_SUBTYPES}
     * (a subclass of this service, e.g. one that checks `getEventSubtype()` against its own list).
     */
    protected function isDroppedInboundReportedAsWarning(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): bool
    {
        return $agentConnectionDroppedInbound->isReportedAsWarning();
    }

    /**
     * The drop with what the dispatch knew: how it arrived, the configured inbound mode, both stages, and for
     * NO_SYSTEM_CONNECTION the keys of the lookup and the workspaces of the stage's system connections
     */
    protected function buildDroppedInbound(string $provider, string $reason, AgentConnectionInbound $inbound, ?string $inboundMode): AgentConnectionDroppedInbound
    {
        $agentConnectionDroppedInbound = AgentConnectionDroppedInbound::ofInbound($provider, $reason, $inbound);
        $agentConnectionDroppedInbound->inboundMode = $inboundMode;
        try {
            $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
            $agentConnectionDroppedInbound->stage = $agentConnectionsConfiguration->getCurrentStage();
            $agentConnectionDroppedInbound->configuredInboundMode = $agentConnectionsConfiguration->getAdapterSettings($provider)->inboundMode;
            $agentConnectionDroppedInbound->configStage = Config::getStage();
        } catch (Throwable) {
            // the record keeps what it has
        }
        if ($reason === AgentConnectionDroppedInbound::REASON_NO_SYSTEM_CONNECTION) {
            $agentConnectionDroppedInbound->lookupKeys = [
                'provider=' . $provider,
                'ownership=' . AgentConnection::OWNERSHIP_AGENT_OWNED,
                'environment=' . (string)$agentConnectionDroppedInbound->stage,
                'status!=' . AgentConnection::STATUS_REVOKED,
                'externalAccountId=' . ($inbound->externalAccountId ?? 'none'),
            ];
            try {
                $agentConnectionDroppedInbound->candidateExternalAccountIds = $this->findSystemConnectionWorkspacesOfStage($provider);
            } catch (Throwable) {
                $agentConnectionDroppedInbound->candidateExternalAccountIds = [];
            }
        }
        return $agentConnectionDroppedInbound;
    }

    /** A drop that may have cost a person's message: the issues log warning and the list of recent drops */
    protected function reportDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        try {
            /** @var AgentConnectionDroppedInboundsService $agentConnectionDroppedInboundsService */
            $agentConnectionDroppedInboundsService = DDDService::instance()->getService(AgentConnectionDroppedInboundsService::class);
            $agentConnectionDroppedInboundsService->reportDroppedInbound($agentConnectionDroppedInbound);
        } catch (Throwable) {
            // a report that cannot be written never stops the dispatch
        }
    }

    /** A debug drop: kept in the list of recent drops only, never in the issues log */
    protected function keepDebugDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        try {
            /** @var AgentConnectionDroppedInboundsService $agentConnectionDroppedInboundsService */
            $agentConnectionDroppedInboundsService = DDDService::instance()->getService(AgentConnectionDroppedInboundsService::class);
            $agentConnectionDroppedInboundsService->rememberDroppedInbound($agentConnectionDroppedInbound);
        } catch (Throwable) {
            // a list that cannot be written never stops the dispatch
        }
    }

    /**
     * The workspaces of the system connections of this stage and provider (`none` for a connection without one)
     *
     * @return string[]
     */
    protected function findSystemConnectionWorkspacesOfStage(string $provider): array
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $externalAccountIds = [];
        foreach ($agentConnectionsService->findOfStage(null, true, $provider)->getElements() as $agentConnection) {
            $externalAccountIds[] = $agentConnection->externalAccountId ?? 'none';
        }
        return $externalAccountIds;
    }

    /** One debug line per dropped event: reason, event type, workspace id; never text or user content */
    protected function logDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        try {
            DDDService::instance()->getLogger()->debug($agentConnectionDroppedInbound->describe());
        } catch (Throwable) {
            // a log that cannot be written never stops the dispatch
        }
    }

    /** The system connection of the provider whose external account (the Slack team) the event belongs to */
    protected function findSystemConnectionOfInbound(string $provider, AgentConnectionInbound $inbound): ?AgentConnection
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $candidates = $agentConnectionsService->findOfStage(null, true, $provider)->getElements();
        foreach ($candidates as $agentConnection) {
            // an exact match of the workspace only: an event without one belongs to no connection
            if ($inbound->externalAccountId !== null && $agentConnection->externalAccountId === $inbound->externalAccountId) {
                return $agentConnection;
            }
        }
        return null;
    }
}
