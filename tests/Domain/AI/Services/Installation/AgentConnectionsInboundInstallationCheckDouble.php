<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Domain\AI\Services\Connections\Installation\AgentConnectionsInboundInstallationCheckService;
use DDD\Domain\Common\Services\WorkerTransportsService;

/** The inbound check with its providers, transports, routing and worker list set by the test */
class AgentConnectionsInboundInstallationCheckDouble extends AgentConnectionsInboundInstallationCheckService
{
    /** @var string[] */
    public array $inboundProviders = ['SLACK'];

    /** @var string[] transport name => DSN */
    public array $transportDsnsByName = [];

    /** @var string[] message class (or `*`) => transports joined by "," */
    public array $transportNamesByMessageClass = [];

    /** @var bool|null null = no worker list */
    public ?bool $consumedByWorkerList = null;

    protected function findEnabledInboundProviders(): array
    {
        return $this->inboundProviders;
    }

    protected function getWorkerTransportsService(): WorkerTransportsService
    {
        return new WorkerTransportsService(array_keys($this->transportDsnsByName), [], $this->transportDsnsByName, $this->transportNamesByMessageClass);
    }

    protected function isTransportConsumedByWorkerList(string $transport): ?bool
    {
        return $this->consumedByWorkerList;
    }
}
