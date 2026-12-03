<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Subjects;

use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubjects;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * @property AIConversationWorkedSubject[] $elements
 * @method AIConversationWorkedSubject|null first()
 * @method AIConversationWorkedSubject[] getElements()
 * @method static AIConversationWorkedSubjectsService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAIConversationWorkedSubjects::class)]
class AIConversationWorkedSubjects extends EntitySet
{
    use QueryOptionsTrait;

    /** @var string The service lives under Services/Conversations/ */
    public const string SERVICE_NAME = AIConversationWorkedSubjectsService::class;
}
