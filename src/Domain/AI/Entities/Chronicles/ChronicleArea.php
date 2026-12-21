<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One area of the chronicle as a reader sees it: its name and what it covers. The admin screen builds its tabs from
 * them; the tools name them.
 */
class ChronicleArea extends ValueObject
{
    /** @var string The area's name: {@see ChronicleNode::AREA_OVERALL} or an area of the host */
    public string $name = '';

    /** @var string What the area covers, in English */
    public string $description = '';

    /**
     * @param string $name
     * @param string $description
     * @return static
     */
    public static function create(string $name, string $description): static
    {
        $chronicleArea = new static();
        $chronicleArea->name = $name;
        $chronicleArea->description = $description;
        return $chronicleArea;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
