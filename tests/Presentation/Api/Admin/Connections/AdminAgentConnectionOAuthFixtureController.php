<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionOAuthCompletion;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOAuthStartPostRequestDto;

/** A controller that mounts the connections trait for the OAuth return URL and the connect's levels of a test */
class AdminAgentConnectionOAuthFixtureController
{
    use AdminAgentConnectionsTrait;

    public function buildOAuthCallbackCompletedUrlForTest(string $settingsUrl, AgentConnectionOAuthCompletion $agentConnectionOAuthCompletion): string
    {
        return $this->buildOAuthCallbackCompletedUrl($settingsUrl, $agentConnectionOAuthCompletion);
    }

    public function resolveConnectLevelRequestsForTest(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, Account $account): AgentConnectionLevelRequests
    {
        return $this->resolveConnectLevelRequests($requestDto, $account);
    }

    protected function getConnectsServiceOfEndpoints(): AgentConnectionConnectsService
    {
        return new AgentConnectionConnectsService();
    }
}
