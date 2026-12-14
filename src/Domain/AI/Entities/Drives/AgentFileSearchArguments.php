<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The arguments of one `findFiles` call as the file search widget keeps them: "Search again" runs the same search
 * fresh with them (never with the call's continuation: a new search starts at the first page).
 */
class AgentFileSearchArguments extends ValueObject
{
    /** @var string|null The words */
    public ?string $query = null;

    /** @var string|null The folder or mount the search was limited to */
    public ?string $in = null;

    /** @var string[] The kinds asked for */
    public array $kinds = [];

    /** @var string|null Changed on or after this day (`Y-m-d`) */
    public ?string $changedSince = null;

    /** @var string|null Changed on or before this day (`Y-m-d`) */
    public ?string $changedUntil = null;

    /** @var int|null Files of at least this many bytes */
    public ?int $minSizeBytes = null;

    /** @var int|null Files of at most this many bytes */
    public ?int $maxSizeBytes = null;

    /** @var string[] Tags every hit carries */
    public array $tags = [];

    /** @var int|null Hits in total */
    public ?int $limit = null;

    /** @var string[] `sources` of the call (`own`, `all`, connected drives by path) */
    public array $sources = [];

    /** @var string[] `spaces` of the call (spaces of ours by name or path) */
    public array $spaces = [];

    /** @var bool|null `inContent` of the call */
    public ?bool $inContent = null;

    /** @var string|null `createdSince` of the call (`Y-m-d`) */
    public ?string $createdSince = null;

    /** @var string|null `createdUntil` of the call (`Y-m-d`) */
    public ?string $createdUntil = null;

    /** @var string|null `uploadedBy` of the call (`me` or a principal key) */
    public ?string $uploadedBy = null;

    /** @var string[] `origins` of the call */
    public array $origins = [];

    /**
     * The arguments of a tool call as `findFiles` takes them (`continuation` and `readTop` left out: a search again
     * starts fresh and needs no first page).
     *
     * @return array<string, mixed>
     */
    public function toToolArguments(): array
    {
        return array_filter([
            'query' => $this->query,
            'in' => $this->in,
            'kinds' => $this->kinds !== [] ? array_values($this->kinds) : null,
            'changedSince' => $this->changedSince,
            'changedUntil' => $this->changedUntil,
            'minSizeBytes' => $this->minSizeBytes,
            'maxSizeBytes' => $this->maxSizeBytes,
            'tags' => $this->tags !== [] ? array_values($this->tags) : null,
            'limit' => $this->limit,
            'sources' => $this->sources !== [] ? array_values($this->sources) : null,
            'spaces' => $this->spaces !== [] ? array_values($this->spaces) : null,
            'inContent' => $this->inContent,
            'createdSince' => $this->createdSince,
            'createdUntil' => $this->createdUntil,
            'uploadedBy' => $this->uploadedBy,
            'origins' => $this->origins !== [] ? array_values($this->origins) : null,
            'readTop' => false,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * The arguments as they were stored with a call (the widget's record), only the known keys and types.
     *
     * @param array<string, mixed>|object|null $storedArguments
     */
    public static function fromStoredArguments(array|object|null $storedArguments): static
    {
        $values = is_object($storedArguments) ? get_object_vars($storedArguments) : ($storedArguments ?? []);
        $agentFileSearchArguments = new static();
        $agentFileSearchArguments->query = is_string($values['query'] ?? null) ? $values['query'] : null;
        $agentFileSearchArguments->in = is_string($values['in'] ?? null) ? $values['in'] : null;
        $agentFileSearchArguments->kinds = static::readStrings($values['kinds'] ?? null);
        $agentFileSearchArguments->changedSince = is_string($values['changedSince'] ?? null) ? $values['changedSince'] : null;
        $agentFileSearchArguments->changedUntil = is_string($values['changedUntil'] ?? null) ? $values['changedUntil'] : null;
        $agentFileSearchArguments->minSizeBytes = is_int($values['minSizeBytes'] ?? null) ? $values['minSizeBytes'] : null;
        $agentFileSearchArguments->maxSizeBytes = is_int($values['maxSizeBytes'] ?? null) ? $values['maxSizeBytes'] : null;
        $agentFileSearchArguments->tags = static::readStrings($values['tags'] ?? null);
        $agentFileSearchArguments->limit = is_int($values['limit'] ?? null) ? $values['limit'] : null;
        $agentFileSearchArguments->sources = static::readStrings($values['sources'] ?? null);
        $agentFileSearchArguments->spaces = static::readStrings($values['spaces'] ?? null);
        $agentFileSearchArguments->inContent = is_bool($values['inContent'] ?? null) ? $values['inContent'] : null;
        $agentFileSearchArguments->createdSince = is_string($values['createdSince'] ?? null) ? $values['createdSince'] : null;
        $agentFileSearchArguments->createdUntil = is_string($values['createdUntil'] ?? null) ? $values['createdUntil'] : null;
        $agentFileSearchArguments->uploadedBy = is_string($values['uploadedBy'] ?? null) ? $values['uploadedBy'] : null;
        $agentFileSearchArguments->origins = static::readStrings($values['origins'] ?? null);
        return $agentFileSearchArguments;
    }

    /** @return string[] */
    protected static function readStrings(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        return array_values(array_filter($values, static fn (mixed $value): bool => is_string($value) && $value !== ''));
    }
}
