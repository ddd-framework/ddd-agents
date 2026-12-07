<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;

/**
 * The one-method override the agents reference documents for a host on the audience rule: a PERSONAL file (an
 * attachment of a mailbox only its owner uses) may be copied into the caller's own container, nowhere else.
 */
class OwnDriveForPersonalFilesFileFlowPolicyService extends AudienceRuleFileFlowPolicyService
{
    public function decideFileFlow(FileFacts $fileFacts, FileFlowTarget $fileFlowTarget): FileFlowDecision
    {
        if ($fileFlowTarget->isStore() && $fileFlowTarget->isOwnContainer && $fileFacts->audience === FileAudience::PERSONAL) {
            return FileFlowDecision::allow();
        }
        return parent::decideFileFlow($fileFacts, $fileFlowTarget);
    }
}
