<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a provider answered to a send, a create or a post.
 */
class AgentConnectionSendResult extends ValueObject
{
    public string $externalId = '';
    public ?string $threadId = null;
    public ?string $channelId = null;

    /** @var string|null The revision a write left a document at, when the provider names it (an edit of a native document) */
    public ?string $revisionId = null;

    /** @var string[] A batch step: one line per part that was written (`<path> → <item id>`) */
    public array $writtenLines = [];

    /** @var string[] A batch step: one line per part that was refused, with the reason */
    public array $refusedLines = [];

    /** @var string[] A batch step: one line per folder part that was made or found there (`<path>/ → <item id>`) */
    public array $folderLines = [];
}
