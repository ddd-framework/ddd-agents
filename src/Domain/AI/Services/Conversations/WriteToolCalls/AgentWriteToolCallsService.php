<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCalls;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCall;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCalls;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use ReflectionMethod;

/**
 * The audit of writing tool calls ({@see AgentWriteToolCall}): whether it is on (`AI.writeToolCallAudit.enabled`, off
 * by default), which call leaves a row, what a finished call did, the one write as the system, and the read of an
 * evaluation harness that deletes what its cases created.
 *
 * @method AgentWriteToolCall find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentWriteToolCalls findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentWriteToolCall getEntityRepoClassInstance()
 * @method DBAgentWriteToolCalls getEntitySetRepoClassInstance()
 */
class AgentWriteToolCallsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentWriteToolCall::class;

    /** @var int The most rows one read of an evaluation harness returns */
    public const int MAX_CALLS_PER_READ = 500;

    /**
     * @return bool Whether every finished writing call of an admin-audience tool leaves a row (`AI.writeToolCallAudit.enabled`)
     */
    public function isAuditEnabled(): bool
    {
        return Config::getSetting('AI.writeToolCallAudit.enabled') === true;
    }

    /**
     * @param string|null $effect The declared effect of a tool (MCPToolEffect::*), null for a tool that declares none
     * @return bool Whether a call of a tool with this effect leaves a row. A tool without a declared effect is treated
     *     like a write. A WORKSPACE call changes only the space's own sandbox workspace and stays out, as a read does
     */
    public static function isAuditedEffect(?string $effect): bool
    {
        return $effect !== MCPToolEffect::READ && $effect !== MCPToolEffect::WORKSPACE;
    }

    /**
     * @param ReflectionMethod $toolMethod
     * @return string|null The effect the tool declares; null without a declaration
     */
    public static function findDeclaredEffectOfToolMethod(ReflectionMethod $toolMethod): ?string
    {
        $effectAttributes = $toolMethod->getAttributes(MCPToolEffect::class);
        if ($effectAttributes === []) {
            return null;
        }
        /** @var MCPToolEffect $mcpToolEffect */
        $mcpToolEffect = $effectAttributes[0]->newInstance();
        return $mcpToolEffect->effect;
    }

    /**
     * What a finished call of a writing tool did, read off its result:
     * - an exception that left the executor, or an error result without structured fields (an internal error): FAILED;
     * - an error result written for the caller, a gate refusal and a final refusal: REFUSED;
     * - a completed result that declares `applied: false`: NO_CHANGE;
     * - every other completed result: APPLIED.
     *
     * @param MCPToolResponse|null $mcpToolResponse
     * @param string|null $exceptionClass
     * @return string One of AgentWriteToolCall::OUTCOME_*
     */
    public static function describeOutcomeOfFinishedCall(?MCPToolResponse $mcpToolResponse, ?string $exceptionClass): string
    {
        if ($exceptionClass !== null || $mcpToolResponse === null) {
            return AgentWriteToolCall::OUTCOME_FAILED;
        }
        if ($mcpToolResponse->refusalKind !== null || $mcpToolResponse->isFinalRefusal()) {
            return AgentWriteToolCall::OUTCOME_REFUSED;
        }
        if ($mcpToolResponse->isError) {
            return $mcpToolResponse->structuredContent !== null ? AgentWriteToolCall::OUTCOME_REFUSED : AgentWriteToolCall::OUTCOME_FAILED;
        }
        $structuredContent = $mcpToolResponse->structuredContent;
        $applied = is_array($structuredContent) ? ($structuredContent['applied'] ?? null) : ($structuredContent->applied ?? null);
        return $applied === false ? AgentWriteToolCall::OUTCOME_NO_CHANGE : AgentWriteToolCall::OUTCOME_APPLIED;
    }

    /**
     * Stores the row of one finished call as the system (no account writes the audit with its own rights). A row that
     * cannot be stored is an error of the call: the exception is not caught, so a write without its audit row never
     * passes unnoticed.
     *
     * @param AgentWriteToolCall $agentWriteToolCall
     * @return AgentWriteToolCall
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws OptimisticLockException
     * @throws ReflectionException
     */
    public function recordFinishedCall(AgentWriteToolCall $agentWriteToolCall): AgentWriteToolCall
    {
        // the journal of a private conversation keeps the facts of the write (tool, outcome, ids), never its texts
        if (($agentWriteToolCall->conversationId ?? null) !== null) {
            /** @var AIConversationContentCodecService $aIConversationContentCodecService */
            $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
            if ($aIConversationContentCodecService->isConversationContentPrivate((int)$agentWriteToolCall->conversationId)) {
                $agentWriteToolCall->argumentsSummary = null;
                $agentWriteToolCall->reason = null;
            }
        }
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            /** @var AgentWriteToolCall $storedAgentWriteToolCall */
            $storedAgentWriteToolCall = $this->update($agentWriteToolCall);
            return $storedAgentWriteToolCall;
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The rows of the given conversations for one tool and one outcome, oldest first, read as the system: the audit is
     * the one place that names the conversation of every write (an evaluation harness deletes what a case created).
     *
     * @param int[] $conversationIds
     * @param string $toolName
     * @param string $outcome One of AgentWriteToolCall::OUTCOME_*
     * @return AgentWriteToolCalls
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCallsOfConversations(array $conversationIds, string $toolName, string $outcome): AgentWriteToolCalls
    {
        if ($conversationIds === []) {
            return AgentWriteToolCalls::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder()
            ->andWhere("$baseModelAlias.conversationId IN (:conversationIds)")
            ->andWhere("$baseModelAlias.toolName = :toolName")
            ->andWhere("$baseModelAlias.outcome = :outcome")
            ->setParameter('conversationIds', array_values($conversationIds))
            ->setParameter('toolName', $toolName)
            ->setParameter('outcome', $outcome)
            ->addOrderBy("$baseModelAlias.id", 'ASC')
            ->setMaxResults(static::MAX_CALLS_PER_READ);
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            return $repoClass->find($queryBuilder) ?? AgentWriteToolCalls::newInstance();
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }
}
