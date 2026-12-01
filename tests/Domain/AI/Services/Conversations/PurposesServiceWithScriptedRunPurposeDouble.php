<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;

/** The purposes service that answers every purpose name with one scripted run purpose */
class PurposesServiceWithScriptedRunPurposeDouble extends AIConversationPurposesService
{
    public function __construct(public ScheduleRunPurposeWithScriptedWorkDouble $runPurpose)
    {
    }

    public function getPurposeByName(string $purposeName): ?AIConversationPurpose
    {
        $this->runPurpose->name = $purposeName;
        return $this->runPurpose;
    }
}
