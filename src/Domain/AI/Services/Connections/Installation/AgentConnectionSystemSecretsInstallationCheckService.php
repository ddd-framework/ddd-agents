<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Installation;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Installation\AgentInstallationCheckInterface;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * `connectionSystemSecrets`: the system connections (AGENT_OWNED) of this stage whose adapter is enabled and whose
 * secret is an environment variable (the Slack bot token). A connection reads its secret through the variable the
 * adapter is configured with, then through the name stored when it was made; names only, never a value.
 * - WARNING: the stored name differs from the configured one (a connection made before a rename). It works and heals
 *   itself; the finding says which name it reads now.
 * - BLOCKING: neither variable has a value in this stage: the connection is not usable.
 */
class AgentConnectionSystemSecretsInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'connectionSystemSecrets';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        $enabledProviders = $this->findEnabledProviders();
        if ($enabledProviders === []) {
            return $agentInstallationFindings;
        }
        $agentConnectionCredentialSetsService = $this->getCredentialSetsService();
        foreach ($this->findSystemConnectionsOfStage()->getElements() as $agentConnection) {
            if (!in_array((string)$agentConnection->provider, $enabledProviders, true)) {
                continue;
            }
            $storedVariableName = $agentConnectionCredentialSetsService->findStoredSystemSecretVariableName($agentConnection);
            if ($storedVariableName === null) {
                continue;
            }
            $configuredVariableName = $agentConnectionCredentialSetsService->findConfiguredSystemSecretVariableName($agentConnection);
            $subject = 'connection #' . $agentConnection->id . ' (' . $agentConnection->provider . ')';
            $unreadableText = $agentConnectionCredentialSetsService->findSystemSecretUnreadableText($agentConnection);
            if ($unreadableText !== null) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_BLOCKING,
                    $subject,
                    'The system connection "' . $agentConnection->getLabel() . '" is not usable: ' . $unreadableText,
                    'Set ' . ($configuredVariableName ?? $storedVariableName) . ' in the environment of this stage (from the secret manager), then restart the workers.'
                );
                continue;
            }
            if ($configuredVariableName !== null && $configuredVariableName !== $storedVariableName) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    $subject,
                    'The system connection "' . $agentConnection->getLabel() . '" was made under the variable ' . $storedVariableName
                    . ', the adapter is configured with ' . $configuredVariableName . '; it reads ' . $this->describeVariableInUse($configuredVariableName, $storedVariableName) . ' now.',
                    'Nothing to migrate: the configured name wins at every read. Once ' . $configuredVariableName . ' is set everywhere, remove ' . $storedVariableName . ' from the environment.'
                );
            }
        }
        return $agentInstallationFindings;
    }

    /** Which of the two names holds the value the connection reads (the configured one first) */
    protected function describeVariableInUse(string $configuredVariableName, string $storedVariableName): string
    {
        $configuredValue = AgentConnectionsConfiguration::readEnvironmentValue($configuredVariableName);
        return $configuredValue !== null && $configuredValue !== '' ? $configuredVariableName : $storedVariableName . ' (the legacy name)';
    }

    /** @return string[] the providers whose adapter is enabled (overridable for a test) */
    protected function findEnabledProviders(): array
    {
        return AgentConnectionsConfiguration::current()->getEnabledProviders();
    }

    /** The system connections of this stage, not revoked (overridable for a test) */
    protected function findSystemConnectionsOfStage(): AgentConnections
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService->findOfStage(null, true);
    }

    /** The credentials service (overridable for a test) */
    protected function getCredentialSetsService(): AgentConnectionCredentialSetsService
    {
        /** @var AgentConnectionCredentialSetsService $agentConnectionCredentialSetsService */
        $agentConnectionCredentialSetsService = DDDService::instance()->getService(AgentConnectionCredentialSetsService::class);
        return $agentConnectionCredentialSetsService;
    }
}
