<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A file of a conversation whose state a reader asks for: the row it was listed from (a file change, or the outcome
 * of a call), where it lives (mount kind and name, drive space, node) and its path.
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationFileReference extends ValueObject
{
    /** @var string The key the answer is matched by: `fc<fileChangeId>` or `<mountName>|<path>` */
    public string $referenceKey = '';

    public ?int $fileChangeId = null;

    public ?string $mountKind = null;

    public ?string $mountName = null;

    public ?int $driveSpaceId = null;

    public ?int $driveNodeId = null;

    public string $path = '';

    public static function ofFileChange(AIConversationFileChange $fileChange): static
    {
        $agentConversationFileReference = new static();
        $agentConversationFileReference->fileChangeId = $fileChange->id ?? null;
        $agentConversationFileReference->referenceKey = static::buildReferenceKey($fileChange->mountName ?? null, (string)($fileChange->path ?? ''));
        $agentConversationFileReference->mountKind = $fileChange->mountKind ?? null;
        $agentConversationFileReference->mountName = $fileChange->mountName ?? null;
        $agentConversationFileReference->driveSpaceId = $fileChange->driveSpaceId ?? null;
        $agentConversationFileReference->driveNodeId = $fileChange->driveNodeId ?? null;
        $agentConversationFileReference->path = (string)($fileChange->path ?? '');
        return $agentConversationFileReference;
    }

    public static function ofPath(?string $mountName, string $path, ?int $driveNodeId = null): static
    {
        $agentConversationFileReference = new static();
        $agentConversationFileReference->referenceKey = static::buildReferenceKey($mountName, $path);
        $agentConversationFileReference->mountName = $mountName;
        $agentConversationFileReference->driveNodeId = $driveNodeId;
        $agentConversationFileReference->path = $path;
        return $agentConversationFileReference;
    }

    public static function buildReferenceKey(?string $mountName, string $path): string
    {
        return ($mountName ?? '') . '|' . ltrim($path, '/');
    }

    public function uniqueKey(): string
    {
        return $this->referenceKey;
    }
}
