<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChanges;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * @property AIConversationFileChange[] $elements;
 * @method AIConversationFileChange|null first()
 * @method AIConversationFileChange|null getByUniqueKey(string $uniqueKey)
 * @method AIConversationFileChange[] getElements()
 * @method static AIConversationFileChangesService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, repoClass: DBAIConversationFileChanges::class)]
class AIConversationFileChanges extends EntitySet
{
    use QueryOptionsTrait;

    // The flat getService() resolver would look under the domain's `Services` namespace; the service lives under
    // Services\Conversations\FileChanges\, so it is pinned explicitly.
    public const string SERVICE_NAME = AIConversationFileChangesService::class;

    /**
     * The changes grouped by the tool-call row that made them (rows without one are left out).
     *
     * @return array<int, AIConversationFileChange[]>
     */
    public function groupByToolCallMessageId(): array
    {
        $fileChangesByMessageId = [];
        foreach ($this->getElements() as $fileChange) {
            $aiConversationMessageId = $fileChange->aiConversationMessageId ?? null;
            if ($aiConversationMessageId === null) {
                continue;
            }
            $fileChangesByMessageId[$aiConversationMessageId][] = $fileChange;
        }
        return $fileChangesByMessageId;
    }
}
