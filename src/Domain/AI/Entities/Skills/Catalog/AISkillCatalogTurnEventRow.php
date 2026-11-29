<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One stored turn event of the skill-preload site, reduced to the fields the load sources count: an applied
 * `decision` (its pass and the admitted skills) or a `preloadOutcome` (used / unused and the preloaded skills). Element
 * of {@see AISkillCatalogTurnEventRows} (keyed by object: rows of one kind repeat).
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogTurnEventRow extends ValueObject
{
    /** @var string The event kind (`AIConversationTurnEvent::KIND_*`) */
    public string $kind = '';

    /** @var bool True when the decision was applied (a preload outcome carries none) */
    public bool $isApplied = false;

    /** @var int|null The pass of the decision; null when the payload names none */
    public ?int $pass = null;

    /** @var string[] The skills an applied decision admitted */
    public array $admittedSkillNames = [];

    /** @var string The outcome of a preloading turn (`used`, `unused`, …); '' when none */
    public string $outcome = '';

    /** @var string[] The skills the turn preloaded */
    public array $preloadedSkillNames = [];

    /**
     * The row of a stored payload: a JSON object, the JSON text of one, or that text encoded once more. A payload that
     * does not read as an object gives a row that counts nothing.
     */
    public static function fromKindAndStoredPayload(string $kind, mixed $storedPayload): static
    {
        $turnEventRow = new static();
        $turnEventRow->kind = $kind;
        $payload = static::decodePayload($storedPayload);
        if ($payload === null) {
            return $turnEventRow;
        }
        $turnEventRow->isApplied = ($payload['applied'] ?? false) === true;
        $turnEventRow->pass = isset($payload['pass']) && is_numeric($payload['pass']) ? (int)$payload['pass'] : null;
        $turnEventRow->admittedSkillNames = static::readSkillNames($payload['admittedSkillNames'] ?? null);
        $turnEventRow->outcome = is_string($payload['outcome'] ?? null) ? $payload['outcome'] : '';
        $turnEventRow->preloadedSkillNames = static::readSkillNames($payload['preloadedSkillNames'] ?? null);
        return $turnEventRow;
    }

    /**
     * A stored payload as an array; a payload stored as a JSON string of the JSON object is read too.
     *
     * @return array<string, mixed>|null
     */
    protected static function decodePayload(mixed $storedPayload): ?array
    {
        if (is_array($storedPayload)) {
            return $storedPayload;
        }
        $decoded = is_string($storedPayload) ? json_decode($storedPayload, true) : null;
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
