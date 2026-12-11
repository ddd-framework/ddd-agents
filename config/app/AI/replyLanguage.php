<?php

declare(strict_types=1);

/**
 * The reply-language decision — read key by key with `Config::getSetting()` by
 * {@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageSettings::current()}. An application
 * file `config/app/AI/replyLanguage.php` sets only the keys it changes; a key it leaves out keeps this default.
 *
 * - `minimumWrittenProbabilityWithMargin`, `minimumWrittenMarginOverSecondLanguage`: a written answer below the
 *   confidence floor (0.9) still decides when its language has at least the first value and leads the next language
 *   of the reported distribution by at least the second (clear German split with Luxembourgish: de 0.89 / lb 0.11).
 *   Both 0 … 1; a margin of 1.0 switches the rule off.
 */
return [
    'minimumWrittenProbabilityWithMargin' => 0.8,
    'minimumWrittenMarginOverSecondLanguage' => 0.5,
];
