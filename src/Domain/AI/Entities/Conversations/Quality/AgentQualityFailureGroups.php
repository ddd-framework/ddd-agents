<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The failures of a period, grouped by kind and by the tool or model they happened with. Built by adding one
 * occurrence after the other ({@see self::addOccurrence()}); the groups are sorted once at the end
 * ({@see self::sortGroups()}).
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityFailureGroups extends ValueObject
{
    /** @var AgentQualityFailureGroup[] The groups, the most frequent first */
    public array $groups = [];

    /** @var bool True when one of the reads reached its row limit: the counts are a lower bound */
    public bool $isTruncated = false;

    /** @var string[] The parts that could not be read (the name of each read); empty = everything was read */
    public array $unavailableParts = [];

    /**
     * Counts one occurrence in its group and keeps the newest conversation of the group.
     *
     * @param string $kind one of {@see AgentQualityFailureKind::KINDS}
     * @param string|null $toolName
     * @param string|null $modelName
     * @param string|null $errorCode
     * @param int|null $conversationId
     * @param DateTime|null $occurredAt
     * @param int $count how many occurrences the fact stands for
     * @return void
     */
    public function addOccurrence(string $kind, ?string $toolName, ?string $modelName, ?string $errorCode, ?int $conversationId, ?DateTime $occurredAt, int $count = 1): void
    {
        $toolName = $toolName !== null && trim($toolName) !== '' ? trim($toolName) : null;
        $modelName = $modelName !== null && trim($modelName) !== '' ? trim($modelName) : null;
        $errorCode = $errorCode !== null && trim($errorCode) !== '' ? trim($errorCode) : null;
        $groupKey = AgentQualityFailureGroup::buildGroupKey($kind, $toolName, $modelName, $errorCode);
        $agentQualityFailureGroup = null;
        foreach ($this->groups as $existingGroup) {
            if ($existingGroup->uniqueKey() === $groupKey) {
                $agentQualityFailureGroup = $existingGroup;
                break;
            }
        }
        if ($agentQualityFailureGroup === null) {
            $agentQualityFailureGroup = new AgentQualityFailureGroup();
            $agentQualityFailureGroup->kind = $kind;
            $agentQualityFailureGroup->toolName = $toolName;
            $agentQualityFailureGroup->modelName = $modelName;
            $agentQualityFailureGroup->errorCode = $errorCode;
            $this->groups[] = $agentQualityFailureGroup;
        }
        $agentQualityFailureGroup->count += max(1, $count);
        $isNewest = $agentQualityFailureGroup->latestAt === null || ($occurredAt !== null && $occurredAt > $agentQualityFailureGroup->latestAt);
        if ($isNewest && ($occurredAt !== null || $agentQualityFailureGroup->latestConversationId === null)) {
            $agentQualityFailureGroup->latestAt = $occurredAt ?? $agentQualityFailureGroup->latestAt;
            $agentQualityFailureGroup->latestConversationId = $conversationId ?? $agentQualityFailureGroup->latestConversationId;
        }
    }

    /**
     * Sorts the groups: the most frequent first; equal counts by the order of
     * {@see AgentQualityFailureKind::KINDS}, then by tool, model and code.
     *
     * @return void
     */
    public function sortGroups(): void
    {
        $kindPositions = array_flip(AgentQualityFailureKind::KINDS);
        usort($this->groups, static function (AgentQualityFailureGroup $first, AgentQualityFailureGroup $second) use ($kindPositions): int {
            return [$second->count, $kindPositions[$first->kind] ?? PHP_INT_MAX, $first->toolName ?? '', $first->modelName ?? '', $first->errorCode ?? '']
                <=> [$first->count, $kindPositions[$second->kind] ?? PHP_INT_MAX, $second->toolName ?? '', $second->modelName ?? '', $second->errorCode ?? ''];
        });
    }

    /**
     * How many occurrences of a kind the groups hold.
     *
     * @param string $kind
     * @return int
     */
    public function countOfKind(string $kind): int
    {
        $count = 0;
        foreach ($this->groups as $agentQualityFailureGroup) {
            if ($agentQualityFailureGroup->kind === $kind) {
                $count += $agentQualityFailureGroup->count;
            }
        }
        return $count;
    }

    /**
     * The conversations the groups point at.
     *
     * @return int[]
     */
    public function getLatestConversationIds(): array
    {
        $conversationIds = [];
        foreach ($this->groups as $agentQualityFailureGroup) {
            if ($agentQualityFailureGroup->latestConversationId !== null) {
                $conversationIds[$agentQualityFailureGroup->latestConversationId] = $agentQualityFailureGroup->latestConversationId;
            }
        }
        return array_values($conversationIds);
    }

    /**
     * Sets the title of the newest conversation on each group.
     *
     * @param array<int, string> $titlesByConversationId
     * @return void
     */
    public function applyConversationTitles(array $titlesByConversationId): void
    {
        foreach ($this->groups as $agentQualityFailureGroup) {
            if ($agentQualityFailureGroup->latestConversationId !== null) {
                $agentQualityFailureGroup->latestConversationTitle = $titlesByConversationId[$agentQualityFailureGroup->latestConversationId] ?? null;
            }
        }
    }
}
