<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Advisor;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\DontPersistProperty;

/**
 * ONE consultation of the advisor: a stronger model asked once, without tools, with the brief the agent wrote and the
 * pictures it named (pages of a produced document, pictures of a set). The answer comes back inline as the result of
 * `consultAdvisor`, whole ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService}).
 */
class AgentAdvisorConsultation extends ValueObject
{
    /** What the agent asks: the situation, the question, what it already knows; the advisor sees nothing else. */
    #[DontPersistProperty]
    public string $brief = '';

    /** @var string[] The pictures the advisor looks at, as data URLs (`data:image/png;base64,…`), in the order named */
    #[DontPersistProperty]
    public array $pictureDataUrls = [];

    /** The advisor's answer; null before an answer was read or when the call failed. */
    public ?string $answerText = null;

    /** Why the call gave no answer (timeout, transport, empty answer); null when it answered. */
    public ?string $failureReason = null;

    /** The catalog name of the model that answered. */
    public ?string $modelName = null;

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)spl_object_id($this));
    }

    /** Whether the advisor answered with text. */
    public function hasAnswer(): bool
    {
        return $this->answerText !== null && trim($this->answerText) !== '';
    }
}
