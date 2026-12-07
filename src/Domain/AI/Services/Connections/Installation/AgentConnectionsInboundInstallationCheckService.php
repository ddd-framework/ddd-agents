<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Installation;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionInboundHandler;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionInboundMessage;
use DDD\Domain\AI\MessageHandlers\Connections\AgentConnectionsMessengerTransports;
use DDD\Domain\AI\Services\Connections\Adapters\InboundAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Installation\AgentInstallationCheckInterface;
use DDD\Domain\Common\Services\WorkerDefinitionsService;
use DDD\Domain\Common\Services\WorkerTransportsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * `connectionsInbound`: while AgentConnections runs an adapter that receives events (Slack; the FAKE adapter does not
 * count), the inbound handler ({@see AgentConnectionInboundHandler}) binds to the transport
 * {@see AgentConnectionsMessengerTransports::INBOUND}. Without the transport, without the routing of
 * {@see AgentConnectionInboundMessage} to it, or without a consumer, every mention, direct message and approval button
 * is received but never handled, and nothing reports it. Each missing piece is a BLOCKING finding:
 * - the transport is not defined in the Messenger configuration;
 * - the message is not routed to it (its own entry, a parent class or interface, or `*`);
 * - the framework's worker list exists and has no consumer of it (a synchronous transport needs none; without a worker
 *   list the package cannot see the workers and says nothing about them).
 */
class AgentConnectionsInboundInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'connectionsInbound';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        $inboundProviders = $this->findEnabledInboundProviders();
        if ($inboundProviders === []) {
            return $agentInstallationFindings;
        }
        $transport = AgentConnectionsMessengerTransports::INBOUND;
        $workerTransportsService = $this->getWorkerTransportsService();
        $enabledLine = 'The connection adapter ' . implode(', ', $inboundProviders) . ' receives events';
        if (!$workerTransportsService->hasReceiver($transport)) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_BLOCKING,
                $transport,
                $enabledLine . ', but the Messenger transport "' . $transport . '" is not defined: its handler never runs, every mention is lost.',
                'Add the transport ' . $transport . ' to messenger.yaml (the agent skill\'s templates/messenger.yaml), route ' . AgentConnectionInboundMessage::class . ' to it and give it a consumer.'
            );
        }
        if (!$this->isInboundMessageRoutedToTransport($workerTransportsService, $transport)) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_BLOCKING,
                AgentConnectionInboundMessage::class,
                $enabledLine . ', but ' . AgentConnectionInboundMessage::class . ' is not routed to "' . $transport . '": its handler binds to that transport, so the event is never handled.',
                'Add the routing line of ' . AgentConnectionsMessengerTransports::class . '::ROUTING_BY_MESSAGE_CLASS to messenger.yaml.'
            );
        }
        if ($workerTransportsService->hasReceiver($transport) && !$workerTransportsService->isSynchronousTransport($transport)
            && $this->isTransportConsumedByWorkerList($transport) === false) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_BLOCKING,
                $transport,
                $enabledLine . ', but the worker list has no consumer of "' . $transport . '": every event waits in the queue unanswered.',
                'Add {transport: ' . $transport . ', replicas: 1, min: 1} to the worker list (examples/workers.yaml of the package).'
            );
        }
        return $agentInstallationFindings;
    }

    /** @return string[] The enabled providers whose adapter receives events; FAKE does not count */
    protected function findEnabledInboundProviders(): array
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        if (!$agentConnectionsConfiguration->isEnabled()) {
            return [];
        }
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $inboundProviders = [];
        foreach ($agentConnectionsConfiguration->getEnabledProviders() as $provider) {
            if ($provider === AgentConnection::PROVIDER_FAKE) {
                continue;
            }
            try {
                $adapter = $agentConnectionAdaptersService->getAdapter($provider);
            } catch (Throwable) {
                continue;
            }
            if ($adapter instanceof InboundAgentConnectionAdapter) {
                $inboundProviders[] = $provider;
            }
        }
        return $inboundProviders;
    }

    /** Whether the inbound message reaches the transport: by its own entry, a parent class, an interface or `*` */
    protected function isInboundMessageRoutedToTransport(WorkerTransportsService $workerTransportsService, string $transport): bool
    {
        $routingKeys = [AgentConnectionInboundMessage::class, ...array_values(class_parents(AgentConnectionInboundMessage::class) ?: []), ...array_values(class_implements(AgentConnectionInboundMessage::class) ?: []), WorkerDefinitionsService::ROUTING_WILDCARD];
        foreach ($routingKeys as $routingKey) {
            if (in_array($transport, $workerTransportsService->getTransportNamesForMessageClass($routingKey), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the framework's worker list has a consumer of the transport; null when there is no worker list (the
     * workers live elsewhere, e.g. supervisor files the package cannot see) or it cannot be read
     */
    protected function isTransportConsumedByWorkerList(string $transport): ?bool
    {
        try {
            $workerDefinitions = $this->getWorkerDefinitionsService()->getWorkerDefinitions(true);
        } catch (Throwable) {
            return null;
        }
        if (!$workerDefinitions->definitionFileExists) {
            return null;
        }
        return $workerDefinitions->consumers->getByTransport($transport) !== null;
    }

    protected function getWorkerTransportsService(): WorkerTransportsService
    {
        /** @var WorkerTransportsService $workerTransportsService */
        $workerTransportsService = DDDService::instance()->getService(WorkerTransportsService::class);
        return $workerTransportsService;
    }

    protected function getWorkerDefinitionsService(): WorkerDefinitionsService
    {
        /** @var WorkerDefinitionsService $workerDefinitionsService */
        $workerDefinitionsService = DDDService::instance()->getService(WorkerDefinitionsService::class);
        return $workerDefinitionsService;
    }
}
