<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;

/** @internal reads the owners of a row from a list instead of the database */
class WorkedSubjectsRecordingTestService extends AIConversationWorkedSubjectsService
{
    /** @var AIConversationSubject[][] the owners answered per read, in order */
    public array $ownersByCall = [];

    /** @var bool[] */
    public array $registryCacheByRead = [];

    public function readOwningSubjectsOfRecord(AIConversationSubject $ownedRecord, bool $useEntityRegistryCache = true): AIConversationSubjects
    {
        $this->registryCacheByRead[] = $useEntityRegistryCache;
        $aIConversationSubjects = new AIConversationSubjects();
        foreach (array_shift($this->ownersByCall) ?? [] as $owner) {
            $aIConversationSubjects->addSubjectOnce($owner);
        }
        return $aIConversationSubjects;
    }
}
