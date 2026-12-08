<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationPostMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;

/** A consuming application's controller that exposes how a drive request's admin overrides become a run-settings override. */
class AgentConversationAdminOverridesFixtureController extends AgentConversationTraitsFixtureController
{
    public function callBuildRunSettingsOverride(AIConversationPostMessagePostRequestDto|AIConversationStartWithMessagePostRequestDto $requestDto): ?RunSettingsOverride
    {
        return $this->buildRunSettingsOverride($requestDto);
    }
}
