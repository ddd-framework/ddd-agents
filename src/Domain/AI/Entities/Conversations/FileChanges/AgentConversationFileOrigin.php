<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where downloaded files of a conversation come from: the conversation
 * and its root, the tool-call row and call id of the call that started the download, the tool, the owner and the space,
 * the background job of the slice (null when the step stored the files itself) and the address fetched. A tool that
 * downloads hands it to {@see \DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFilesRecorder} with
 * the files of one slice.
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationFileOrigin extends ValueObject
{
    public ?int $aiConversationId = null;

    public ?int $rootConversationId = null;

    public ?int $toolCallMessageId = null;

    public ?string $toolCallId = null;

    public ?string $toolName = null;

    public ?int $accountId = null;

    public ?int $agentSpaceId = null;

    public ?int $agentBackgroundJobId = null;

    /** @var string|null The page or file address the slice fetched; stored as host and path only */
    public ?string $sourceUrl = null;
}
