<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Voice;

use DDD\Presentation\Api\Admin\Voice\AdminAgentVoiceCallsTrait;

/** An application's voice calls controller with the trait's own hooks: every signed-in account reads its own calls. */
class AdminAgentVoiceCallsFixtureController
{
    use AdminAgentVoiceCallsTrait;
}
