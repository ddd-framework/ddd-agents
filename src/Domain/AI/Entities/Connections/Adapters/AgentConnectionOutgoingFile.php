<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file a call names for an outward step (a chat post, a mail), resolved under the caller's rights by
 * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionOutgoingFilesService}: its reference and the facts the
 * file source states, with the flow rule's decision for the step's target. Never the bytes. Since 0.43.0.
 */
class AgentConnectionOutgoingFile extends ValueObject
{
    /** @var string The file source reference (`drive/812`, `mail/…`, `chatfile/…`) */
    public string $reference = '';

    /** @var string The plain file name (no folder, unsafe characters escaped) */
    public string $name = '';

    public ?int $sizeBytes = null;

    public ?string $contentType = null;

    /** @var string|null The sha256 the file source states */
    public ?string $sha256 = null;

    /** @var string|null Where the file lies, as a person reads it (the source's container label) */
    public ?string $containerLabel = null;

    /** @var bool The flow rule wants the owner's yes for this file into the target */
    public bool $requiresOwnerConsent = false;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->reference);
    }
}
