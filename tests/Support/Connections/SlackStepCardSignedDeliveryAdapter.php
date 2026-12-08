<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAdapterSettings;

/**
 * The scripted Slack adapter with a signing secret of its own: its settings name the environment variable
 * {@see SIGNING_SECRET_ENVIRONMENT_VARIABLE}, which the test sets, so a delivery runs through the real verification.
 */
class SlackStepCardSignedDeliveryAdapter extends ScriptedSlackAgentConnectionAdapter
{
    public const string SIGNING_SECRET_ENVIRONMENT_VARIABLE = 'AGENTS_TEST_SLACK_STEP_CARD_SIGNING_SECRET';

    protected function getSettings(): AgentConnectionAdapterSettings
    {
        return AgentConnectionAdapterSettings::fromConfiguration(['signingSecretEnvironmentVariable' => static::SIGNING_SECRET_ENVIRONMENT_VARIABLE]);
    }
}
