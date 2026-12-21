<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\AI\Repo\Argus\Chronicles\ArgusChronicleNodeText;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The model's part of one chronicle entry: headline, prose, attention items and importance, written once from the fact
 * sheet the code composed ({@see ChronicleFactSheet::toModelText()}). Loaded through {@see ArgusChronicleNodeText}.
 */
#[LazyLoadRepo(LazyLoadRepo::ARGUS, ArgusChronicleNodeText::class)]
class ChronicleNodeText extends ValueObject
{
    /** @var string The fact sheet as text (input) */
    public string $factSheetText = '';

    /** @var string The previous entry of the same area and interval, or '' (input) */
    public string $previousNodeText = '';

    /** @var int The longest prose (input) */
    public int $maxSummaryLength = 3000;

    /** @var string|null One sentence */
    public ?string $headline = null;

    /** @var string|null The prose in markdown */
    public ?string $summary = null;

    /** @var ChronicleAttention|null What someone should look at */
    public ?ChronicleAttention $attention = null;

    /** @var int|null 1–5 */
    public ?int $importance = null;

    /** @var string|null The model that wrote it */
    public ?string $aiModelName = null;

    /** @var string|null Why no text was written (the load's failure), null when it was */
    public ?string $failureReason = null;

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic(md5($this->factSheetText . '|' . $this->previousNodeText));
    }
}
