<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleAttention;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeText;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;

/** The writer of a test: the model's part is scripted, and the fact sheet texts it got are kept. */
class ChronicleWriterServiceWithScriptedTextDouble extends ChronicleWriterService
{
    /** @var string[] The fact sheet texts the writer sent */
    public array $sentFactSheetTexts = [];

    /** @var string[] The previous entry texts the writer sent */
    public array $sentPreviousNodeTexts = [];

    /** @var bool Whether the next text comes back without a headline (a failed answer) */
    public bool $answersWithoutHeadline = false;

    protected function writeNodeText(string $factSheetText, string $previousNodeText, int $maxSummaryLength): ChronicleNodeText
    {
        $this->sentFactSheetTexts[] = $factSheetText;
        $this->sentPreviousNodeTexts[] = $previousNodeText;
        $chronicleNodeText = new ChronicleNodeText();
        $chronicleNodeText->headline = $this->answersWithoutHeadline ? null : 'Headline ' . count($this->sentFactSheetTexts);
        $chronicleNodeText->summary = '## Course' . "\n" . 'Written from ' . strlen($factSheetText) . ' characters.';
        $chronicleNodeText->attention = ChronicleAttention::fromModelItems(['look at order #812']);
        $chronicleNodeText->importance = 3;
        $chronicleNodeText->aiModelName = 'TEST.MODEL';
        $chronicleNodeText->failureReason = $this->answersWithoutHeadline ? 'no headline' : null;
        return $chronicleNodeText;
    }
}
