<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use Attribute;
use ReflectionClass;
use ReflectionMethod;

/**
 * What a connection tool does with its capability, declared on the #[MCPTool] method: the operation of its main step
 * (an {@see AgentConnectionAction} `OPERATION_*`) and, when it differs from the package's `CAPABILITY`, the capability.
 *
 * The level the tool needs is never written down a second time: {@see getNeededLevel()} is
 * {@see AgentConnectionPermission::levelNeededFor()} of the declared operation, the same mapping the runtime check
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService}) applies to every call. A call that
 * reaches people (recipients, attendees) may need more at run time; the declaration names the least level any call of
 * the tool needs, so the declaration never hides a tool a call could use.
 *
 * Read when the tool definitions are built ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPTool::createFromReflectionMethod()}):
 * a tool whose needed level is above the application-wide ceiling of its capability (`AI.agentConnections`
 * `capabilityLevelCeilings`, {@see AgentConnectionsConfiguration::getCapabilityLevelCeiling()} without a provider) is
 * not offered ({@see \DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions::forPackages()}).
 *
 *   #[MCPTool]
 *   #[AgentConnectionToolOperation(AgentConnectionAction::OPERATION_CREATE)]
 *   public function createFile(...): ... {}
 */
#[Attribute(Attribute::TARGET_METHOD)]
readonly class AgentConnectionToolOperation
{
    /**
     * @param string $operation the operation of the tool's main step (`AgentConnectionAction::OPERATION_*`)
     * @param string|null $capability the capability; null = the package's `CAPABILITY` constant
     */
    public function __construct(public string $operation, public ?string $capability = null)
    {
    }

    /** The least level a call of the tool needs: {@see AgentConnectionPermission::levelNeededFor()} without people reached */
    public function getNeededLevel(): string
    {
        return AgentConnectionPermission::levelNeededFor($this->operation, false);
    }

    /** The declared capability, else the package's `CAPABILITY` constant; null when neither names one */
    public function resolveCapability(ReflectionClass $mcpPackageReflectionClass): ?string
    {
        if ($this->capability !== null && $this->capability !== '') {
            return $this->capability;
        }
        $packageCapability = $mcpPackageReflectionClass->hasConstant('CAPABILITY') ? (string)$mcpPackageReflectionClass->getConstant('CAPABILITY') : '';
        return $packageCapability !== '' ? $packageCapability : null;
    }

    /** The declaration of a tool method; null when it declares none */
    public static function findOnToolMethod(ReflectionMethod $reflectionMethod): ?static
    {
        $toolOperationAttributes = $reflectionMethod->getAttributes(static::class);
        return $toolOperationAttributes !== [] ? $toolOperationAttributes[0]->newInstance() : null;
    }
}
