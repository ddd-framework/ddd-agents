<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Conversations\Widgets\Composed\Bindings\ComposedViewBindableResult;
use DDD\Domain\AI\Entities\Conversations\Widgets\FileSearchResultsConversationWidget;
use DDD\Domain\AI\Entities\Drives\AgentFileSearchResult;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolResponsePlatformNoteProvider;
use DDD\Domain\Base\Entities\LlmMarkdownRenderable;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `findFiles`: one result set per place (our drive, each connected root), one after another, each with
 * its heading (place, hits, "more" and the continuation of that place only), its identity line and its hits; what was
 * left out. A continuation pages its own place only; `continuation` is set when the answer has exactly one place. The
 * platform's guidance (what to do next, what to do on no hits) is the platform note, never part of the result: the
 * injection screening reads only the result and removed a "nothing found" answer for its instructions.
 *
 * The search is also kept whole for the file search widget ({@see $fileSearch}: places searched and skipped with
 * their reasons, duration, time, the hits with rank class, passage and marked ranges), stored with the call as its
 * structured shape ({@see ComposedViewBindableResult}); the platform note names the ready `FileSearchResults` block
 * ({@see $fileSearchResultsWidget}) the model copies to show the hits — never retyping them.
 */
class AgentDriveFindMcpResponseDto extends RestResponseDto implements LlmMarkdownRenderable, MCPToolResponsePlatformNoteProvider, ComposedViewBindableResult
{
    /** @var string The platform note that names the ready block: what to copy and when */
    public const string FILE_SEARCH_WIDGET_GUIDANCE_LINE = 'To SHOW these hits to the owner (they should see them or choose files): one short line in the owner\'s language, then a `widget` block with exactly this JSON (you may add a short `title`; never list the hits again): %s For exactly one clear hit use showFiles instead. To answer a question from the files: read them and answer with the source, without the block.';

    /** @var string The platform note of a cut answer without a block: the continuation pages on */
    public const string MORE_HITS_GUIDANCE_LINE = 'More hits: call findFiles again with the continuation in the heading of that place; it pages that place only, the other places stay as they are.';

    /**
     * @var string The platform note of a cut answer with a block: the block pages itself, the continuation is for an
     *     answer in words only
     */
    public const string MORE_HITS_WITH_BLOCK_GUIDANCE_LINE = 'More hits exist. To SHOW the hits, ONE findFiles call is enough: the block pages each place itself, never call findFiles again for it. Use the continuation of a place (in its heading) only when you answer in words and its page does not suffice; it pages that place only.';

    /**
     * @var string The platform note of a cut answer: the counts per place stand in the headings; paging never counts
     *     (one place paged eleven times to count its hits)
     */
    public const string COUNT_HITS_GUIDANCE_LINE = 'Never page to count hits: a place\'s heading states its total when the place knows it ("40 of 340 hits"); "total unknown" means it cannot be counted here, so say "more than N" instead of paging.';

    /** @var string The platform note where no block renders (the phone line, a chat app's thread): the hits in words */
    public const string FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE = 'The owner reads this where no block renders (a phone call or a chat app\'s thread): name the three best hits in one or two short sentences, never a list of all of them.';

    /** Whether the hits are shown where no block renders: the platform note asks for words instead of the block */
    protected bool $isShownWhereNoBlockRenders = false;

    /** @var string[] The platform's guidance lines for the model (next steps with references and paths, hints, places not mounted) */
    protected array $guidanceLines = [];

    /** @var string[] The answer, line by line: per place its heading (`## Place n of m: …`), its identity lines (`### …`) and its hits */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public array $lines = [];

    /**
     * @var string|null The continuation of the answer's only place (pass it with the same words and filters); null with
     *      several places: each place's heading names its own continuation
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $continuation = null;

    /** @var string|null What the answer leaves out (cut, places not searched, filters not applied) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    /**
     * @var AgentFileSearchResult|null The whole search for the file search widget (places searched and skipped, duration,
     *      time, the hits with their reasons); stored with the call, read by the widget under the viewer's rights
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentFileSearchResult $fileSearch = null;

    /**
     * @var string|null The JSON of the ready `FileSearchResults` block (`type`, `query`, `hitsFromToolCallId` = this
     *      call); null outside the agent loop
     */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $fileSearchResultsWidget = null;

    /**
     * Keeps the search for the widget and names the block of this call: none without a tool call id (outside the agent
     * loop nothing renders a block) and none where no block renders (`$blockRenders` false: the owner on the phone
     * line, a conversation that answers in a chat app's thread) — there the platform note asks for the best hits in
     * words ({@see FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE}).
     */
    public function setFileSearch(AgentFileSearchResult $agentFileSearchResult, ?string $toolCallId, bool $blockRenders = true): void
    {
        $this->fileSearch = $agentFileSearchResult;
        $this->fileSearchResultsWidget = null;
        $this->isShownWhereNoBlockRenders = false;
        if ($toolCallId === null || trim($toolCallId) === '') {
            return;
        }
        if (!$blockRenders) {
            $this->isShownWhereNoBlockRenders = true;
            return;
        }
        $widgetJson = json_encode([
            'type' => FileSearchResultsConversationWidget::WIDGET_TYPE,
            'query' => mb_substr($agentFileSearchResult->query, 0, FileSearchResultsConversationWidget::MAX_QUERY_CHARACTERS),
            FileSearchResultsConversationWidget::FIELD_HITS_FROM_TOOL_CALL_ID => $toolCallId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->fileSearchResultsWidget = is_string($widgetJson) ? $widgetJson : null;
    }

    public function toLlmMarkdown(): string
    {
        $markdownLines = $this->lines !== [] ? $this->lines : ['(nothing found)'];
        if ($this->note !== null && $this->note !== '') {
            $markdownLines[] = $this->note;
        }
        if ($this->continuation !== null) {
            $markdownLines[] = 'continuation: ' . $this->continuation;
        }
        return implode("\n", $markdownLines);
    }

    /** @param string[] $guidanceLines */
    public function setGuidanceLines(array $guidanceLines): void
    {
        $this->guidanceLines = array_values(array_filter(array_map('strval', $guidanceLines), static fn(string $line): bool => trim($line) !== ''));
    }

    public function buildPlatformNoteForModel(): ?string
    {
        $noteLines = $this->guidanceLines;
        if ($this->continuation !== null || ($this->fileSearch?->resultSets->hasMore() ?? false)) {
            $noteLines[] = $this->fileSearchResultsWidget !== null ? static::MORE_HITS_WITH_BLOCK_GUIDANCE_LINE : static::MORE_HITS_GUIDANCE_LINE;
            $noteLines[] = static::COUNT_HITS_GUIDANCE_LINE;
        }
        if ($this->fileSearchResultsWidget !== null) {
            $noteLines[] = sprintf(static::FILE_SEARCH_WIDGET_GUIDANCE_LINE, $this->fileSearchResultsWidget);
        } elseif ($this->isShownWhereNoBlockRenders) {
            $noteLines[] = static::FILE_SEARCH_WITHOUT_WIDGET_GUIDANCE_LINE;
        }
        return $noteLines !== [] ? implode("\n", $noteLines) : null;
    }
}
