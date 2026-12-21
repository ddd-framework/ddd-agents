<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One section of a fact sheet: a title and its lines, in the order the area source added them.
 */
class ChronicleFactSheetSection extends ValueObject
{
    /** @var string The section's title, e.g. "Tickets" */
    public string $title = '';

    /** @var string[] The lines */
    public array $lines = [];

    /**
     * @param string $title
     * @return static
     */
    public static function create(string $title): static
    {
        $chronicleFactSheetSection = new static();
        $chronicleFactSheetSection->title = $title;
        return $chronicleFactSheetSection;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->title);
    }
}
