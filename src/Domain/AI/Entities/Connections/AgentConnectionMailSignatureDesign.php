<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One signature filled into a fixed mail-safe layout by the package (no HTML from the model): its HTML and text form
 * and the checks a mail program needs (contrast of the accent colour on light and dark backgrounds, reading without
 * pictures). Since 0.43.0.
 */
class AgentConnectionMailSignatureDesign extends ValueObject
{
    public const string LAYOUT_PLAIN = 'PLAIN';
    public const string LAYOUT_LOGO_LEFT = 'LOGO_LEFT';
    public const string LAYOUT_COLOR_BAR = 'COLOR_BAR';

    /** @var string[] */
    public const array LAYOUTS = [self::LAYOUT_PLAIN, self::LAYOUT_LOGO_LEFT, self::LAYOUT_COLOR_BAR];

    /** @var string PLAIN, LOGO_LEFT or COLOR_BAR */
    public string $layout = self::LAYOUT_PLAIN;

    /** @var string The HTML form (a picture in the text is `cid:signature-logo`) */
    public string $html = '';

    /** @var string The text form */
    public string $text = '';

    /** @var string|null The accent colour (#rrggbb) */
    public ?string $accentColor = null;

    /** @var float|null The contrast of the accent colour on white */
    public ?float $contrastOnLight = null;

    /** @var float|null The contrast of the accent colour on a dark mail program (#1f1f1f) */
    public ?float $contrastOnDark = null;

    /** @var bool Every line reads as text without the logo (the logo has an alt text and carries no line) */
    public bool $readsWithoutPictures = true;

    /** @var string[] What the owner should know (a colour too weak in dark mode, a Gmail copy without logo) */
    public array $notes = [];
}
