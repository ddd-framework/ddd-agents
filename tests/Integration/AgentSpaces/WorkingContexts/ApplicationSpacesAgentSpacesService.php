<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\DDDService;

/**
 * An application whose spaces are anchored on an entity of its own (projects): who may use one of its spaces is a
 * member list per space — the application's space-access hook. An anchored space keeps the package's rule.
 */
class ApplicationSpacesAgentSpacesService extends AgentSpacesService
{
    /** @var array<int, int[]> space id => the accounts that may use it (the members of its project) */
    public array $memberAccountIdsByAgentSpaceId = [];

    /** @var int How often the hook was asked */
    public int $usabilityQuestionCount = 0;

    public function requireAgentSpaceUsableByAccount(AgentSpace $agentSpace, Account $account): void
    {
        $this->usabilityQuestionCount++;
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        $isAnchoredAgentSpaceUsable = $agentSpaceAnchorsService->isAnchoredAgentSpaceUsableByAccount($agentSpace, $account);
        if ($isAnchoredAgentSpaceUsable !== null) {
            if ($isAnchoredAgentSpaceUsable) {
                return;
            }
            throw new ForbiddenException(static::NO_ACCESS_TO_AGENT_SPACE_MESSAGE);
        }
        $memberAccountIds = $this->memberAccountIdsByAgentSpaceId[(int)($agentSpace->id ?? 0)] ?? [];
        if (!in_array((int)($account->id ?? 0), $memberAccountIds, true)) {
            throw new ForbiddenException(static::NO_ACCESS_TO_AGENT_SPACE_MESSAGE);
        }
    }

    /** The application's tools name the space by the package's argument; its label names the project */
    public function buildAgentSpaceLabelForTheModel(int $agentSpaceId): string
    {
        return 'project:' . $agentSpaceId;
    }
}
