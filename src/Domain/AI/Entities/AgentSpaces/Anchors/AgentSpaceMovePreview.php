<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a move of a conversation into another space would leave behind, read before the move and changing nothing
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovePreviewsService}): whether the move is possible, whether the
 * owner must confirm the sharing, how many files the conversation names that the target does not show, which
 * connections the conversation can use that the target does not reach, and that the memories of the source space stay
 * there. Counts and names only: no file name, no content.
 */
class AgentSpaceMovePreview extends ValueObject
{
    /** @var int The conversation */
    public int $aiConversationId = 0;

    /** @var string|null The key of the target space when it is an anchored space (`personal`, `shared:<audienceKey>`) */
    public ?string $targetAgentSpaceKey = null;

    /** @var int|null The id of the target space; null while an anchored target is not created yet */
    public ?int $targetAgentSpaceId = null;

    /**
     * @var string|null Why the move is not possible (the text the move would answer with); null = it is possible, after
     * the confirmation when {@see self::$isSharingConfirmationRequired}
     */
    public ?string $reasonAgainstMove = null;

    /** @var bool Whether the move needs the owner's confirmation of the sharing (`confirmSharing`) */
    public bool $isSharingConfirmationRequired = false;

    /** @var bool Whether others than the owner read the conversation in the target space */
    public bool $isTargetReadByOthers = false;

    /**
     * @var int The files the conversation names (attached to a message, shown in a file widget) that the owner reads in
     * the source space and that the target space does not show (they stay behind); 0 when the move is not possible
     */
    public int $fileReferencesStayingBehindCount = 0;

    /** @var bool False when a file store could not answer: its files are counted as staying behind */
    public bool $isFileCountComplete = true;

    /**
     * @var string[] The names of the connections the conversation can use in its source space (released to it, or the
     * owner's own where nobody else reads) that are not usable in the target space
     */
    public array $connectionNamesNotUsableInTarget = [];

    /**
     * @var bool Whether memories of the source space stay behind: memories never move; the memories of a space stay with
     * that space, the owner's own memories hold wherever they held. True whenever the conversation works in a space
     */
    public bool $sourceSpaceMemoriesStayBehind = false;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->aiConversationId . ':' . ($this->targetAgentSpaceKey ?? ('id:' . ($this->targetAgentSpaceId ?? ''))));
    }
}
