<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a new top-level chat conversation reads of its channel before it started, in two parts: the messages of
 * trusted authors as plain text and the others marked as untrusted content. A part without a message is null.
 */
class AgentConnectionChatChannelContext extends ValueObject
{
    /** @var string|null The messages of trusted authors (linked people, the agent's own posts), with their header */
    public ?string $trustedText = null;

    /** @var string|null The messages of everyone else, each marked as untrusted content, with their header */
    public ?string $untrustedText = null;

    public static function fromTexts(?string $trustedText, ?string $untrustedText): static
    {
        $chatChannelContext = new static();
        $chatChannelContext->trustedText = $trustedText;
        $chatChannelContext->untrustedText = $untrustedText;
        return $chatChannelContext;
    }

    public function isEmpty(): bool
    {
        return $this->trustedText === null && $this->untrustedText === null;
    }
}
