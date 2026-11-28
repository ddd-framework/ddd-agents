<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;

/**
 * The conversations service of a recall seed test: writes and deletes nothing, gives a written conversation the next
 * id, and records per write and per delete whether the rights restrictions were active at that moment.
 */
class AgentEvalConversationsServiceRecordingRightsDouble extends AIConversationsService
{
    /** @var bool[] Whether the rights restrictions were active at each write, in order */
    public array $rightsRestrictionsActivePerWrite = [];

    /** @var bool[] Whether the rights restrictions were active at each delete, in order */
    public array $rightsRestrictionsActivePerDelete = [];

    /** @var int The id the next written conversation gets */
    public int $nextConversationId = 500;

    public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
    {
        $this->rightsRestrictionsActivePerWrite[] = DatabaseRepoEntity::getApplyRightsRestrictions();
        if ($entity instanceof AIConversation && !isset($entity->id)) {
            $entity->id = $this->nextConversationId++;
        }
        return $entity;
    }

    public function delete(Entity $entity): void
    {
        $this->rightsRestrictionsActivePerDelete[] = DatabaseRepoEntity::getApplyRightsRestrictions();
    }
}
