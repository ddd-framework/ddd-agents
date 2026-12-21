<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The attention items of a chronicle entry: what someone should look at (a setup that looks wrong, failures after a
 * release, a sudden jump). Written by the model from the fact sheet's attention candidates; read by the situation block
 * without parsing the prose.
 */
class ChronicleAttention extends ValueObject
{
    public const int MAX_ITEMS = 5;

    public const int MAX_ITEM_LENGTH = 300;

    /** @var string[] One sentence each, most important first */
    public array $items = [];

    /**
     * @param mixed $items The model's list
     * @return static At most {@see self::MAX_ITEMS} non-empty sentences, each cut to {@see self::MAX_ITEM_LENGTH}
     */
    public static function fromModelItems(mixed $items): static
    {
        $chronicleAttention = new static();
        if (!is_array($items)) {
            return $chronicleAttention;
        }
        foreach ($items as $item) {
            if (!is_string($item) || trim($item) === '') {
                continue;
            }
            $chronicleAttention->items[] = mb_substr(trim($item), 0, static::MAX_ITEM_LENGTH);
            if (count($chronicleAttention->items) >= static::MAX_ITEMS) {
                break;
            }
        }
        return $chronicleAttention;
    }
}
