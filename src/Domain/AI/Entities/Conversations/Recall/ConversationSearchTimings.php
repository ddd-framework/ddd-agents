<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Recall;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where the time of a search across conversations went: `stage;dur=<ms>` entries joined by `, ` in the order the stages
 * ended, an entry optionally with the number of rows or calls of the stage (`stage;dur=<ms>;n=<count>`). Stages whose
 * name holds a `-` after a stage's name (`nodeLeg-vectorQuery`) are details inside that stage, not added to the sum.
 *
 * Filled by {@see \DDD\Domain\AI\Services\Conversations\SemanticSearchService::getTimingsOfLastSearchAcrossConversations()}
 * and the `searchConversations` tool ({@see AgentConversationRecallResult::$searchTimings}).
 */
class ConversationSearchTimings extends ValueObject
{
    /** @var string|null The stages, `stage;dur=<ms>[;n=<count>]` joined by `, `; null before the first stage */
    public ?string $searchTimings = null;

    /** The timings of `$searchTimings` (a string of this format, null = none yet), to add further stages to */
    public static function fromSearchTimings(?string $searchTimings): static
    {
        $conversationSearchTimings = new static();
        $conversationSearchTimings->searchTimings = $searchTimings !== null && trim($searchTimings) !== '' ? $searchTimings : null;
        return $conversationSearchTimings;
    }

    /**
     * Adds a stage: its milliseconds since `$startedAtHr` (an `hrtime(true)` value) and, when given, its count; answers
     * the `hrtime(true)` of now, the start of the next stage
     */
    public function addStage(string $stageName, int $startedAtHr, ?int $count = null): int
    {
        $nowHr = hrtime(true);
        $this->addStageMilliseconds($stageName, (int)round(($nowHr - $startedAtHr) / 1_000_000), $count);
        return $nowHr;
    }

    /** Adds a stage of known milliseconds (and, when given, its count) */
    public function addStageMilliseconds(string $stageName, int $milliseconds, ?int $count = null): void
    {
        $entry = $stageName . ';dur=' . max(0, $milliseconds) . ($count !== null ? ';n=' . max(0, $count) : '');
        $this->searchTimings = $this->searchTimings !== null ? $this->searchTimings . ', ' . $entry : $entry;
    }

    /** Adds the stages of `$searchTimings` (this format), each name prefixed with `$prefix` */
    public function addStagesWithPrefix(string $prefix, ?string $searchTimings): void
    {
        foreach (array_filter(array_map('trim', explode(',', (string)$searchTimings))) as $entry) {
            $this->searchTimings = $this->searchTimings !== null ? $this->searchTimings . ', ' . $prefix . $entry : $prefix . $entry;
        }
    }

    /**
     * The names of the stages, in order
     *
     * @return string[]
     */
    public function getStageNames(): array
    {
        $stageNames = [];
        foreach (array_filter(array_map('trim', explode(',', (string)$this->searchTimings))) as $entry) {
            $stageNames[] = explode(';', $entry)[0];
        }
        return $stageNames;
    }

    /** The milliseconds of the first stage named `$stageName`; null when there is none */
    public function getStageMilliseconds(string $stageName): ?int
    {
        foreach (array_filter(array_map('trim', explode(',', (string)$this->searchTimings))) as $entry) {
            $parts = explode(';', $entry);
            if ($parts[0] !== $stageName) {
                continue;
            }
            foreach (array_slice($parts, 1) as $parameter) {
                if (str_starts_with($parameter, 'dur=')) {
                    return (int)substr($parameter, 4);
                }
            }
        }
        return null;
    }
}
