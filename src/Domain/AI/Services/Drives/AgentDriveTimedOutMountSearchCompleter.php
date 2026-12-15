<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;

/**
 * Optional beside {@see AgentDriveMountSearchLoader} (2.26.1): a store whose prepared search did not answer by the
 * deadline of `findFiles` answers what it can have quickly instead (e.g. a search by name only), marked with
 * {@see AgentDriveFindResult::$partialReason}. The place then counts as searched with that part missing, not as timed
 * out: its continuation is not offered as the remedy (a slow service is not helped by the same search again). Null =
 * nothing quick to answer: the place stays timed out, its continuation searches it again.
 */
interface AgentDriveTimedOutMountSearchCompleter
{
    /**
     * The quick answer of a mount whose search (`$agentDriveMountSearch`, unanswered) passed the deadline; null when
     * there is none. Runs after the deadline: it keeps itself short (a second or two at most).
     */
    public function completeTimedOutMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountSearch $agentDriveMountSearch): ?AgentDriveFindResult;
}
