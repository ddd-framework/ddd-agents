<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;

/** A purposed root conversation whose purpose is the test's double (no purpose registry, no database). */
class PurposeCloseConversationDouble extends AIConversation
{
    public ?AIConversationPurpose $purposeOfTheTest = null;

    public function findPurpose(): ?AIConversationPurpose
    {
        return $this->purposeOfTheTest;
    }
}
