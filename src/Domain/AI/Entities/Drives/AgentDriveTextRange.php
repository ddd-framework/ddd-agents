<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One marked part of a hit's text (its name or its passage) as the store's search answered it: where it starts and how
 * long it is, in UTF-16 code units (the indices of a JavaScript string: `text.slice(start, start + length)`).
 */
class AgentDriveTextRange extends ValueObject
{
    /** @var int The first marked code unit (0-based, UTF-16) */
    public int $start = 0;

    /** @var int Marked code units (UTF-16) */
    public int $length = 0;

    public static function create(int $start, int $length): static
    {
        $agentDriveTextRange = new static();
        $agentDriveTextRange->start = max(0, $start);
        $agentDriveTextRange->length = max(0, $length);
        return $agentDriveTextRange;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->start . ':' . $this->length);
    }
}
