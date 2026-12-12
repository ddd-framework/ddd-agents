<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files\Images;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One picture of a picture set (`generateImageSet`): its short label and what only THIS picture shows; the set's
 * shared description (style, colours, light) is written once beside the items, never repeated in each.
 */
class AgentImageSetItem extends ValueObject
{
    /** @var int The longest label, in characters */
    public const int LABEL_MAX_LENGTH = 40;

    /** @var string|null A short label for the picture, e.g. "card: lion" (used as its file name too) */
    public ?string $label = null;

    /** @var string|null What this picture shows beyond the shared description, e.g. "a lion cub sleeping on a rock" */
    public ?string $prompt = null;
}
