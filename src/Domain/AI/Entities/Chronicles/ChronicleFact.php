<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One number of a chronicle entry, lifted by code from the database (never from the model): `tickets` = 14,
 * `orderValue` = 5321.4. An area source writes it; a roll-up sums or recomputes it for its whole period.
 */
class ChronicleFact extends ValueObject
{
    /** @var string Stable key, e.g. `tickets`, `orders.web`; the web screens translate a label by it */
    public string $key = '';

    /** @var string What it is, in English, e.g. "tickets created" */
    public string $label = '';

    /** @var float The value */
    public float $value = 0;

    /** @var string|null Unit, e.g. `km`, `h`, `%`; null for a count */
    public ?string $unit = null;

    /**
     * @param string $key
     * @param string $label
     * @param float|int $value
     * @param string|null $unit
     * @return static
     */
    public static function create(string $key, string $label, float|int $value, ?string $unit = null): static
    {
        $chronicleFact = new static();
        $chronicleFact->key = $key;
        $chronicleFact->label = $label;
        $chronicleFact->value = round((float)$value, 2);
        $chronicleFact->unit = $unit;
        return $chronicleFact;
    }

    /**
     * @return string `tickets created: 14`, `distance: 5,321.4 km`
     */
    public function toLine(): string
    {
        $isWhole = abs($this->value - round($this->value)) < 0.005;
        $valueText = number_format($this->value, $isWhole ? 0 : 1, '.', ',');
        return $this->label . ': ' . $valueText . ($this->unit !== null ? ' ' . $this->unit : '');
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->key);
    }
}
