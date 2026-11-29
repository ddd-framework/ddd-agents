<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One line of the failures of a period: a kind, the tool or the model it happened with, how often, and the newest
 * conversation it happened in.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityFailureGroup extends ValueObject
{
    /** @var string The kind, one of {@see AgentQualityFailureKind::KINDS} */
    public string $kind = '';

    /** @var string|null The tool the failure happened in; null for a failure without a tool */
    public ?string $toolName = null;

    /** @var string|null The model the failed call went to; null when the row names none */
    public ?string $modelName = null;

    /** @var string|null The error code (a provider status, a stable stop code); null when none is known */
    public ?string $errorCode = null;

    /** @var int How often it happened in the period */
    public int $count = 0;

    /** @var int|null The conversation of the newest occurrence */
    public ?int $latestConversationId = null;

    /** @var string|null The title of that conversation; null when it has none */
    public ?string $latestConversationTitle = null;

    /** @var DateTime|null When the newest occurrence happened */
    public ?DateTime $latestAt = null;

    /**
     * The key occurrences are grouped by.
     *
     * @param string $kind
     * @param string|null $toolName
     * @param string|null $modelName
     * @param string|null $errorCode
     * @return string
     */
    public static function buildGroupKey(string $kind, ?string $toolName, ?string $modelName, ?string $errorCode): string
    {
        return $kind . '|' . ($toolName ?? '') . '|' . ($modelName ?? '') . '|' . ($errorCode ?? '');
    }

    public function uniqueKey(): string
    {
        return static::buildGroupKey($this->kind, $this->toolName, $this->modelName, $this->errorCode);
    }
}
