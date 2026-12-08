<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;

/** The application's flow rule: records every target; refuses or wants a yes when told to */
class SlackColleagueRecordingFileFlowPolicyService extends FileFlowPolicyService
{
    public bool $refuses = false;

    public bool $requiresOwnerConsent = false;

    /** @var FileFlowTarget[] */
    public array $targets = [];

    public function decideFileFlow(FileFacts $fileFacts, FileFlowTarget $fileFlowTarget): FileFlowDecision
    {
        $this->targets[] = $fileFlowTarget;
        if ($this->refuses) {
            return FileFlowDecision::refuse('not for this channel.');
        }
        $fileFlowDecision = FileFlowDecision::allow();
        $fileFlowDecision->requiresOwnerConsent = $this->requiresOwnerConsent;
        return $fileFlowDecision;
    }
}
