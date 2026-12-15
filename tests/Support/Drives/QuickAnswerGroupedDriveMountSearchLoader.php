<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Services\Drives\AgentDriveTimedOutMountSearchCompleter;

/**
 * The grouped loader of the store `memory` whose search may pass the deadline (a slow drive service), answering such a
 * mount by name only (`NAMES_ONLY`) when `$answersByNameWhenLate` is on; else it has nothing quick (null)
 */
class QuickAnswerGroupedDriveMountSearchLoader extends GroupedRecordingDriveMountSearchLoader implements AgentDriveTimedOutMountSearchCompleter
{
    public bool $answersByNameWhenLate = true;

    /** @var string[] The mounts answered by name after the deadline */
    public array $quickAnsweredMounts = [];

    public function completeTimedOutMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountSearch $agentDriveMountSearch): ?AgentDriveFindResult
    {
        if (!$this->answersByNameWhenLate) {
            return null;
        }
        $this->quickAnsweredMounts[] = $agentDriveMount->spaceKey;
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->spaceKey;
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->path = $agentDriveMount->spaceKey . '/plan-by-name.md';
        $agentDriveFile->reference = 'drive/name-' . $agentDriveMount->spaceKey;
        $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        $agentDriveFindResult->partialReason = AgentDriveFindResult::PARTIAL_REASON_NAMES_ONLY;
        return $agentDriveFindResult;
    }
}
