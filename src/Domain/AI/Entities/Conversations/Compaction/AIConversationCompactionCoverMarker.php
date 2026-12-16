<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Compaction;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the conversation's compaction cover is for: a REGULAR cover (made by the threshold round, the model reads it in
 * place of the rows it covers) or a COMPLETION_ONLY cover (made by the finalize completion pass below the threshold:
 * it serves the closing analytics — search within compactions, episodic memory, the final summary — and the model
 * keeps reading the raw rows above the regular edge while they fit below the threshold).
 *
 * Kept in the working state slice `compactionCoverMarker` ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState}),
 * a key of the existing JSON merge column: no column of its own. A conversation without the marker is read by
 * {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::getCompletionOnlyCoverRegularEdgeIndex()}.
 *
 * @phpstan-consistent-constructor
 */
class AIConversationCompactionCoverMarker extends ValueObject
{
    /** The cover is regular: it replaces the rows it covers in the model's context. */
    public const string KIND_REGULAR = 'REGULAR';

    /** The nodes past {@see $regularCoveredUpToIndex} were made by the completion pass only. */
    public const string KIND_COMPLETION_ONLY = 'COMPLETION_ONLY';

    /** @var string {@see KIND_REGULAR} or {@see KIND_COMPLETION_ONLY} */
    public string $kind = self::KIND_REGULAR;

    /** @var int The highest message index a regular cover covers; -1 = no regular cover (the model reads every row). */
    public int $regularCoveredUpToIndex = -1;

    /** @var int The highest message index the whole tree covers (the completion edge); -1 = nothing covered. */
    public int $coveredUpToIndex = -1;

    /** @var string|null When the marker was written (Y-m-d H:i:s). */
    public ?string $markedAt = null;

    /** A completion-only cover: the regular part ends at `$regularCoveredUpToIndex`, the tree at `$coveredUpToIndex`. */
    public static function completionOnly(int $regularCoveredUpToIndex, int $coveredUpToIndex): static
    {
        $marker = new static();
        $marker->kind = self::KIND_COMPLETION_ONLY;
        $marker->regularCoveredUpToIndex = max(-1, $regularCoveredUpToIndex);
        $marker->coveredUpToIndex = max($marker->regularCoveredUpToIndex, $coveredUpToIndex);
        $marker->markedAt = date('Y-m-d H:i:s');
        return $marker;
    }

    /** A regular cover up to `$coveredUpToIndex` (also the promotion of a completion-only cover). */
    public static function regular(int $coveredUpToIndex): static
    {
        $marker = new static();
        $marker->kind = self::KIND_REGULAR;
        $marker->regularCoveredUpToIndex = max(-1, $coveredUpToIndex);
        $marker->coveredUpToIndex = $marker->regularCoveredUpToIndex;
        $marker->markedAt = date('Y-m-d H:i:s');
        return $marker;
    }

    public function isCompletionOnly(): bool
    {
        return $this->kind === self::KIND_COMPLETION_ONLY;
    }

    /** @return array<string, int|string|null> */
    public function toRepositoryArray(): array
    {
        return [
            'kind' => $this->kind,
            'regularCoveredUpToIndex' => $this->regularCoveredUpToIndex,
            'coveredUpToIndex' => $this->coveredUpToIndex,
            'markedAt' => $this->markedAt,
        ];
    }

    /**
     * The marker of a stored slice; null for a slice without a known kind (a broken slice reads as no marker).
     *
     * @param array<string, mixed> $repositoryFields
     */
    public static function fromRepositoryArray(array $repositoryFields): ?static
    {
        $kind = $repositoryFields['kind'] ?? null;
        if ($kind !== self::KIND_REGULAR && $kind !== self::KIND_COMPLETION_ONLY) {
            return null;
        }
        $marker = new static();
        $marker->kind = $kind;
        $marker->regularCoveredUpToIndex = is_numeric($repositoryFields['regularCoveredUpToIndex'] ?? null) ? max(-1, (int)$repositoryFields['regularCoveredUpToIndex']) : -1;
        $marker->coveredUpToIndex = is_numeric($repositoryFields['coveredUpToIndex'] ?? null)
            ? max($marker->regularCoveredUpToIndex, (int)$repositoryFields['coveredUpToIndex'])
            : $marker->regularCoveredUpToIndex;
        $marker->markedAt = is_string($repositoryFields['markedAt'] ?? null) ? $repositoryFields['markedAt'] : null;
        return $marker;
    }
}
