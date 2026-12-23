<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\TeamSpaces;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovePreviewsService;

/**
 * The move preview with a drive store answered from lists: the references each space (by its widget hydration key;
 * `0` = no space) shows the viewer, and a space whose store fails.
 */
class StubbedFilesAgentSpaceMovePreviewsService extends AgentSpaceMovePreviewsService
{
    /** @var array<int, string[]> hydration key (0 = no space) => the references the store shows there */
    public array $readableReferencesByHydrationKey = [];

    /** @var int|null The hydration key whose store fails */
    public ?int $failingHydrationKey = null;

    protected function findReadableFileReferencesInAgentSpace(string $storeName, array $fileReferences, ?int $widgetSelfHydrationKey): ?array
    {
        if ($widgetSelfHydrationKey !== null && $widgetSelfHydrationKey === $this->failingHydrationKey) {
            return null;
        }
        return array_values(array_intersect($fileReferences, $this->readableReferencesByHydrationKey[$widgetSelfHydrationKey ?? 0] ?? []));
    }
}
