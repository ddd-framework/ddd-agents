<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;

/** The advisor's service on a fixed model name and the default limits, without container. */
class AgentAdvisorConsultationsServiceDouble extends AgentAdvisorConsultationsService
{
    public ?string $advisorModelName = 'TEST.STRONG';

    public function findAdvisorModelName(): ?string
    {
        return $this->advisorModelName;
    }

    protected static function readSettingValue(string $settingPath): mixed
    {
        return null;
    }
}
