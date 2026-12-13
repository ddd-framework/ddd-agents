<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * The hits of a `findFiles` search, shown to the owner: why each file matched (name, content, meaning; the passage
 * with page, slide, sheet or line), where it lies, where the search looked and what it left out. The block names the
 * search's tool call in {@see $hitsFromToolCallId} and carries no hit: the widget reads the stored search through the
 * conversation route under the rights of the person VIEWING it — a hit that viewer may not open is left out and
 * counted, never shown with the agent's rights ({@see \DDD\Domain\AI\Services\Drives\AgentFileSearchResultsService}).
 * Up to five hits show in the chat; from six on the three best, and the whole list opens in the side view. "Search
 * again" runs the same search fresh; files chosen in the side view go along with the owner's next message.
 * `findFiles` ({@see \DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage}) names the ready block in its result.
 */
class FileSearchResultsConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'FileSearchResults';

    /** @var string The block field naming the `findFiles` call whose stored search the widget shows. */
    public const string FIELD_HITS_FROM_TOOL_CALL_ID = 'hitsFromToolCallId';

    /** @var string `display`: in the chat (at most five hits; more open in the side view on request) */
    public const string DISPLAY_INLINE = 'inline';

    /** @var string `display`: the whole list in the side view at once */
    public const string DISPLAY_CANVAS = 'canvas';

    /** @var int The longest `query` a block carries */
    public const int MAX_QUERY_CHARACTERS = 200;

    /** @var int The longest `title` a block carries */
    public const int MAX_TITLE_CHARACTERS = 120;

    public const string SUMMARY = 'The hits of a findFiles search with why each matched and where it lies; the platform reads them for the viewer.';

    public const string WHEN_TO_USE = 'After `findFiles`, when the owner should SEE the hits or choose among them — copy the block its result names (it carries `hitsFromToolCallId`), one short line before it, and never list the hits again. Exactly one clear hit: show it with `showFiles`. Skip it when you read the files to answer a question (answer with the source), and on a phone call or in Slack (name the three best).';

    public const string OWNER_CONTROL = 'open a hit, choose hits for the next message, search again';

    /** @var string The words searched for (at most {@see MAX_QUERY_CHARACTERS} characters) */
    public string $query = '';

    /** @var string|null A headline instead of the query line (at most {@see MAX_TITLE_CHARACTERS} characters) */
    public ?string $title = null;

    /** @var string|null {@see DISPLAY_INLINE} or {@see DISPLAY_CANVAS}; unset = in the chat up to five hits, the side view above */
    public ?string $display = null;

    /** @var string|null The tool call id of the `findFiles` search the widget shows */
    public ?string $hitsFromToolCallId = null;

    /** The fields in block order; an optional field left null is not written. */
    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'query' => mb_substr($this->query, 0, static::MAX_QUERY_CHARACTERS),
            'title' => $this->title !== null ? mb_substr($this->title, 0, static::MAX_TITLE_CHARACTERS) : null,
            'display' => $this->display,
            self::FIELD_HITS_FROM_TOOL_CALL_ID => $this->hitsFromToolCallId,
        ]);
    }
}
