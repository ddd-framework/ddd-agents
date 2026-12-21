<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What writing one chronicle entry came to: the entry (written now or existing already), or the error that stopped it.
 */
class ChronicleNodeWriteResult extends ValueObject
{
    /** @var string The area */
    public string $area = '';

    /** @var string The interval and the period, e.g. `DAY 2026-11-25 (Wednesday)` */
    public string $period = '';

    /** @var int|null The entry's id; null when it was not written and none exists */
    public ?int $nodeId = null;

    /** @var bool Whether the entry was written now (false: it existed, it failed, or a dry run) */
    public bool $written = false;

    /** @var string|null Why it was not written: the class and message of the error */
    public ?string $error = null;

    /**
     * @param string $area
     * @param ChroniclePeriod $chroniclePeriod
     * @return static
     */
    public static function create(string $area, ChroniclePeriod $chroniclePeriod): static
    {
        $chronicleNodeWriteResult = new static();
        $chronicleNodeWriteResult->area = $area;
        $chronicleNodeWriteResult->period = $chroniclePeriod->periodType . ' ' . $chroniclePeriod->describe();
        return $chronicleNodeWriteResult;
    }

    /**
     * @return bool Whether writing failed
     */
    public function hasFailed(): bool
    {
        return $this->error !== null;
    }

    /**
     * @return string `DAY 2026-11-25 (Wednesday) SUPPORT: written #41` (or `exists #41`, `missing`, `FAILED …`)
     */
    public function toLine(): string
    {
        $line = $this->period . ' ' . $this->area . ': ';
        if ($this->error !== null) {
            return $line . 'FAILED ' . $this->error;
        }
        if ($this->nodeId === null) {
            return $line . 'missing';
        }
        return $line . ($this->written ? 'written #' : 'exists #') . $this->nodeId;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
