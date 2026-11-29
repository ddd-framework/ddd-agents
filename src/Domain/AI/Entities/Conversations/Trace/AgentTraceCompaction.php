<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One compaction node as the trace shows it: its level, the rows it covers, the size before and after, the model that
 * wrote it. The summary text is built at the DEBUG level only.
 */
class AgentTraceCompaction extends ValueObject
{
    /** @var int Characters of a summary in the trace */
    public const int SUMMARY_MAX_CHARS = 8000;

    /** @var int|null The id of the node */
    public ?int $compactionNodeId = null;

    /** @var int|null The level of the node: 0 = over stored rows, higher = over nodes */
    public ?int $level = null;

    /** @var int|null The first covered position (`indexInConversation`) */
    public ?int $coveredFromMessageIndex = null;

    /** @var int|null The last covered position */
    public ?int $coveredToMessageIndex = null;

    /** @var int|null Rows the node covers */
    public ?int $coveredMessageCount = null;

    /** @var int|null Tokens of the covered rows */
    public ?int $coveredTokens = null;

    /** @var int|null Tokens of the summary */
    public ?int $summaryTokens = null;

    /** @var string|null The model that wrote the summary */
    public ?string $modelName = null;

    /** @var bool|null Whether the node was written from stored rows (true) or from other nodes (false) */
    public ?bool $fromRawMessages = null;

    /** @var DateTime|null When the node was written */
    public ?DateTime $createdAt = null;

    /** @var int|null Tokens the summary saved: the covered tokens less the tokens of the summary */
    public ?int $savedTokens = null;

    /** @var float|null The share of the covered tokens the summary saved, 0–100 */
    public ?float $compressionPercent = null;

    /** @var string|null DEBUG: the summary */
    public ?string $summaryText = null;

    /** @var bool|null DEBUG: whether {@see $summaryText} was cut */
    public ?bool $isSummaryCut = null;

    /** @var string|null DEBUG: the facts the node keeps beside its summary, as JSON */
    public ?string $preservedFactsJson = null;

    /** @var bool|null DEBUG: whether {@see $preservedFactsJson} was cut */
    public ?bool $isPreservedFactsCut = null;

    /**
     * @param AIConversationCompactionNode $compactionNode
     * @param bool $withSummary the DEBUG field
     * @return static
     */
    public static function fromNode(AIConversationCompactionNode $compactionNode, bool $withSummary): static
    {
        $agentTraceCompaction = new static();
        $agentTraceCompaction->compactionNodeId = $compactionNode->id ?? null;
        $agentTraceCompaction->level = $compactionNode->level ?? null;
        $agentTraceCompaction->coveredFromMessageIndex = $compactionNode->coveredFromMessageIndex ?? null;
        $agentTraceCompaction->coveredToMessageIndex = $compactionNode->coveredToMessageIndex ?? null;
        $agentTraceCompaction->coveredMessageCount = $compactionNode->coveredMessageCount ?? null;
        $agentTraceCompaction->coveredTokens = $compactionNode->coveredTokens ?? null;
        $agentTraceCompaction->summaryTokens = $compactionNode->summaryTokens ?? null;
        $agentTraceCompaction->modelName = $compactionNode->aiModelName ?? null;
        $agentTraceCompaction->fromRawMessages = $compactionNode->fromRawMessages ?? null;
        $agentTraceCompaction->createdAt = $compactionNode->getCreatedTime();
        if ($agentTraceCompaction->coveredTokens !== null && $agentTraceCompaction->summaryTokens !== null) {
            $agentTraceCompaction->savedTokens = max(0, $agentTraceCompaction->coveredTokens - $agentTraceCompaction->summaryTokens);
            $agentTraceCompaction->compressionPercent = $agentTraceCompaction->coveredTokens > 0
                ? round(100 * $agentTraceCompaction->savedTokens / $agentTraceCompaction->coveredTokens, 1)
                : null;
        }
        if ($withSummary) {
            $summaryText = (string)($compactionNode->summaryText ?? '');
            $agentTraceCompaction->isSummaryCut = mb_strlen($summaryText) > self::SUMMARY_MAX_CHARS;
            $agentTraceCompaction->summaryText = $agentTraceCompaction->isSummaryCut ? mb_substr($summaryText, 0, self::SUMMARY_MAX_CHARS) : $summaryText;
        }
        return $agentTraceCompaction;
    }

    /**
     * The line of the step for people: how many rows were folded, their range, the tokens before and after.
     *
     * @return string
     */
    public function buildLine(): string
    {
        $line = 'Compacted ' . ($this->coveredMessageCount !== null ? $this->coveredMessageCount . ($this->coveredMessageCount === 1 ? ' message' : ' messages') : 'messages');
        if ($this->coveredFromMessageIndex !== null && $this->coveredToMessageIndex !== null) {
            $line .= ' (#' . $this->coveredFromMessageIndex . '–#' . $this->coveredToMessageIndex . ')';
        }
        if ($this->coveredTokens !== null && $this->summaryTokens !== null) {
            $line .= ': ' . number_format($this->coveredTokens) . ' → ' . number_format($this->summaryTokens) . ' tokens';
        }
        return $line;
    }
}
