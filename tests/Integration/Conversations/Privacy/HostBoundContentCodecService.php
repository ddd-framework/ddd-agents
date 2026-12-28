<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * A test codec whose {@see isConversationContentPrivate()} answers what an application's own binding says
 * ({@see $boundAsPrivate}; null = the package's setting), as an application that overrides it does — without asking
 * the package's scope of a running content privacy change.
 */
class HostBoundContentCodecService extends ReversibleAIConversationContentCodecService
{
    /** @var bool|null The application's binding: true = private, false = open, null = the package's setting decides */
    public ?bool $boundAsPrivate = null;

    public function isConversationContentPrivate(AIConversation|int $conversation): bool
    {
        if ($this->boundAsPrivate !== null) {
            return $this->boundAsPrivate;
        }
        return parent::isConversationContentPrivate($conversation);
    }
}
