<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A stored text as the trace shows it ({@see AgentTraceMessage::buildShownText()}).
 */
class AgentTraceShownText extends ValueObject
{
    /** @var string The shown text: the marker removed, credentials shortened, cut */
    public string $text = '';

    /** @var int Characters of the whole shown text, before the cut */
    public int $textChars = 0;

    /** @var bool Whether {@see $text} was cut */
    public bool $isTextCut = false;

    /**
     * @param string $text
     * @param int $textChars
     * @param bool $isTextCut
     * @return static
     */
    public static function of(string $text, int $textChars, bool $isTextCut): static
    {
        $agentTraceShownText = new static();
        $agentTraceShownText->text = $text;
        $agentTraceShownText->textChars = $textChars;
        $agentTraceShownText->isTextCut = $isTextCut;
        return $agentTraceShownText;
    }
}
