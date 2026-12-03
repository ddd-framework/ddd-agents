<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationOwnedSubjectInterface;
use DDD\Domain\Base\Entities\Entity;

/** @internal a row that belongs to a customer and a group; the test service answers its owners */
class WorkedSubjectsTestOrder extends Entity implements AIConversationOwnedSubjectInterface
{
    public function findOwningAIConversationSubjects(): AIConversationSubjects
    {
        return new AIConversationSubjects();
    }
}
