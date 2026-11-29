<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Decisions\AgentPreloadOutcomeRecorderService;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * How the skills came into conversations in a period, by source ({@see AISkillCatalogSkillLoadSource}), and the share
 * of the preloading turns that used what was preloaded. Read from the turn events of the skill-preload site — the
 * applied `decision` rows (first pass and follow-up passes, with their admitted skills) and the `preloadOutcome` rows
 * (used / unused at the end of the turn) — and the chat model's own calls of the skill-loading tool
 * ({@see AISkillCatalogSkillLoadCounts}). A skill the chat model loads often while the decision model rarely
 * preloads it is a preload candidate: every such load costs a model call. The elements are the skills, the most loaded
 * by the chat model first.
 *
 * @phpstan-consistent-constructor
 * @property AISkillCatalogSkillLoadSource[] $elements
 * @method AISkillCatalogSkillLoadSource[] getElements()
 * @method AISkillCatalogSkillLoadSource|null first()
 * @method AISkillCatalogSkillLoadSource|null getByUniqueKey(string $uniqueKey)
 */
class AISkillCatalogSkillLoadSources extends ObjectSet
{
    /** @var int The pass number of the decision model's first preload pass; a higher one is a follow-up pass */
    public const int FIRST_PRELOAD_PASS = 1;

    /** @var int The turn events of the skill-preload site that were counted */
    public int $countedEventCount = 0;

    /** @var bool True when the period holds more turn events than one read counts: the newest were counted */
    public bool $isTruncated = false;

    /** @var int Turns whose preload was used: a tool of a preloaded skill was called */
    public int $preloadUsedTurnCount = 0;

    /** @var int Turns whose preload was not used: no tool of a preloaded skill was called */
    public int $preloadUnusedTurnCount = 0;

    /** @var float|null The share of the preloading turns that used the preload (0…1); null without a preloading turn */
    public ?float $preloadUsedShare = null;

    /** @var bool False when the chat model's own loads could not be counted (the generated tool columns are missing) */
    public bool $isModelLoadCountAvailable = true;

    /**
     * The sources of the stored turn events of the skill-preload site and the chat model's loads.
     *
     * @param array<int, array{kind?: mixed, payload?: mixed}> $turnEventRows the rows' `kind` and their stored JSON `payload`
     * @param AISkillCatalogSkillLoadCounts|null $modelLoadCounts the chat model's loads; null = they could not be counted
     * @return static
     */
    public static function fromTurnEventRowsAndModelLoadCounts(array $turnEventRows, ?AISkillCatalogSkillLoadCounts $modelLoadCounts): static
    {
        $skillLoadSources = new static();
        $skillLoadSources->countedEventCount = count($turnEventRows);
        $skillLoadSources->isModelLoadCountAvailable = $modelLoadCounts !== null;
        foreach ($turnEventRows as $turnEventRow) {
            $payload = static::decodePayload($turnEventRow['payload'] ?? null);
            if ($payload === null) {
                continue;
            }
            $kind = (string)($turnEventRow['kind'] ?? '');
            if ($kind === AIConversationTurnEvent::KIND_DECISION) {
                $skillLoadSources->countAppliedPreloadDecision($payload);
            } elseif ($kind === AIConversationTurnEvent::KIND_PRELOAD_OUTCOME) {
                $skillLoadSources->countPreloadOutcome($payload);
            }
        }
        foreach ($modelLoadCounts?->getElements() ?? [] as $modelLoadCount) {
            $skillLoadSource = $skillLoadSources->findOrAddSkill($modelLoadCount->skillName);
            $skillLoadSource->modelLoadCount += $modelLoadCount->loadCount;
        }
        $preloadingTurnCount = $skillLoadSources->preloadUsedTurnCount + $skillLoadSources->preloadUnusedTurnCount;
        $skillLoadSources->preloadUsedShare = $preloadingTurnCount > 0 ? $skillLoadSources->preloadUsedTurnCount / $preloadingTurnCount : null;
        $skillLoadSources->sortByModelLoads();
        return $skillLoadSources;
    }

    /** The source of the skill, added (all counts 0) when the set has none yet. */
    public function findOrAddSkill(string $skillName): AISkillCatalogSkillLoadSource
    {
        $skillLoadSource = $this->getByUniqueKey(AISkillCatalogSkillLoadSource::uniqueKeyStatic($skillName));
        if ($skillLoadSource !== null) {
            return $skillLoadSource;
        }
        $skillLoadSource = new AISkillCatalogSkillLoadSource();
        $skillLoadSource->skillName = $skillName;
        $this->add($skillLoadSource);
        return $skillLoadSource;
    }

    /**
     * An applied preload decision: each admitted skill counts once, as a first-pass or a follow-up-pass preload.
     *
     * @param array<string, mixed> $payload
     */
    protected function countAppliedPreloadDecision(array $payload): void
    {
        if (($payload['applied'] ?? false) !== true) {
            return;
        }
        $isFollowUpPass = (int)($payload['pass'] ?? static::FIRST_PRELOAD_PASS) > static::FIRST_PRELOAD_PASS;
        foreach (static::readSkillNames($payload['admittedSkillNames'] ?? null) as $skillName) {
            $skillLoadSource = $this->findOrAddSkill($skillName);
            if ($isFollowUpPass) {
                $skillLoadSource->subPassPreloadCount++;
            } else {
                $skillLoadSource->preloadCount++;
            }
        }
    }

    /**
     * The outcome of one preloading turn: the turn counts once, and once for each skill it preloaded.
     *
     * @param array<string, mixed> $payload
     */
    protected function countPreloadOutcome(array $payload): void
    {
        $outcome = (string)($payload['outcome'] ?? '');
        if (!in_array($outcome, [AgentPreloadOutcomeRecorderService::OUTCOME_USED, AgentPreloadOutcomeRecorderService::OUTCOME_UNUSED], true)) {
            return;
        }
        $isUsed = $outcome === AgentPreloadOutcomeRecorderService::OUTCOME_USED;
        if ($isUsed) {
            $this->preloadUsedTurnCount++;
        } else {
            $this->preloadUnusedTurnCount++;
        }
        foreach (static::readSkillNames($payload['preloadedSkillNames'] ?? null) as $skillName) {
            $skillLoadSource = $this->findOrAddSkill($skillName);
            if ($isUsed) {
                $skillLoadSource->preloadUsedCount++;
            } else {
                $skillLoadSource->preloadUnusedCount++;
            }
        }
    }

    /** The most loaded by the chat model first, then the most preloaded, equal counts by name. */
    protected function sortByModelLoads(): void
    {
        $skillLoadSources = $this->getElements();
        usort(
            $skillLoadSources,
            static fn (AISkillCatalogSkillLoadSource $sourceA, AISkillCatalogSkillLoadSource $sourceB): int => [$sourceB->modelLoadCount, $sourceB->preloadCount + $sourceB->subPassPreloadCount, $sourceA->skillName]
                <=> [$sourceA->modelLoadCount, $sourceA->preloadCount + $sourceA->subPassPreloadCount, $sourceB->skillName]
        );
        $this->clear();
        foreach ($skillLoadSources as $skillLoadSource) {
            $this->add($skillLoadSource);
        }
    }

    /**
     * A stored payload as an array; a payload stored as a JSON string of the JSON object is read too.
     *
     * @return array<string, mixed>|null
     */
    protected static function decodePayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }
        $decoded = is_string($payload) ? json_decode($payload, true) : null;
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * The distinct non-empty skill names of a stored list.
     *
     * @return string[]
     */
    protected static function readSkillNames(mixed $skillNames): array
    {
        if (!is_array($skillNames)) {
            return [];
        }
        $readSkillNames = [];
        foreach ($skillNames as $skillName) {
            $skillName = is_string($skillName) ? trim($skillName) : '';
            if ($skillName !== '') {
                $readSkillNames[$skillName] = $skillName;
            }
        }
        return array_values($readSkillNames);
    }
}
