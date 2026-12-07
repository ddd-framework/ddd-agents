<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;

/** A host's flow rule that adopts Core's audience rule: a PERSONAL file is copied into no store */
class AudienceRuleFileFlowPolicyService extends FileFlowPolicyService
{
    public function decideFileFlow(FileFacts $fileFacts, FileFlowTarget $fileFlowTarget): FileFlowDecision
    {
        return $this->decideFileFlowWithinItsAudience($fileFacts, $fileFlowTarget);
    }
}
