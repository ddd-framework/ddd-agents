<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces;

use DDD\Domain\Base\Entities\ValueObject;
use JsonException;

/**
 * Which spaces a move's timeline line names (`platform:AGENT_SPACE_MOVED`,
 * {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceMovesService::appendMovedTimelineLine()}): kind, id, key and the
 * mover's name of both spaces. It rides in the row's text as a data block on its own line after the readable line —
 * an HTML comment `<!-- agentSpaceMove {"from":{…},"to":{…}} -->` ({@see self::DATA_BLOCK_PREFIX}) that a markdown
 * renderer does not show — so a client names the spaces in its reader's language today and falls back to the stored
 * name. No column of its own: the message row has none for it. A line written before the block existed has none
 * ({@see self::fromTimelineLineText()} answers null). Pure.
 *
 * @phpstan-consistent-constructor
 */
class AgentSpaceMoveLine extends ValueObject
{
    /** @var string The start of the data block, followed by its JSON object and {@see self::DATA_BLOCK_SUFFIX} */
    public const string DATA_BLOCK_PREFIX = '<!-- agentSpaceMove ';

    /** @var string The end of the data block */
    public const string DATA_BLOCK_SUFFIX = ' -->';

    /**
     * @var string The data block in a line's text; group 1 is its JSON object. The JSON is written with `<` and `>`
     * escaped ({@see self::buildDataBlock()}) and on one line, so the object holds neither: a match never runs across a
     * second comment or into the readable line, whatever a space name contains.
     */
    public const string DATA_BLOCK_PATTERN = '/<!--[ \t]*agentSpaceMove[ \t]+(\{[^<>\r\n]*\})[ \t]*-->/';

    /** @var AgentSpaceMoveLineSpace The space the conversation left */
    public AgentSpaceMoveLineSpace $fromSpace;

    /** @var AgentSpaceMoveLineSpace The space the conversation moved into */
    public AgentSpaceMoveLineSpace $toSpace;

    public static function ofSpaces(AgentSpaceMoveLineSpace $fromSpace, AgentSpaceMoveLineSpace $toSpace): static
    {
        $agentSpaceMoveLine = new static();
        $agentSpaceMoveLine->fromSpace = $fromSpace;
        $agentSpaceMoveLine->toSpace = $toSpace;
        return $agentSpaceMoveLine;
    }

    /**
     * The data block: one line, its JSON with `<`, `>` and `&` escaped, so no name ends the comment early.
     *
     * @throws JsonException
     */
    public function buildDataBlock(): string
    {
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        $lineData = ['from' => static::buildSideData($this->fromSpace), 'to' => static::buildSideData($this->toSpace)];
        return static::DATA_BLOCK_PREFIX . json_encode($lineData, $jsonFlags) . static::DATA_BLOCK_SUFFIX;
    }

    /**
     * `$timelineLineText` with the data block on a line of its own after it.
     *
     * @throws JsonException
     */
    public function appendDataBlockToTimelineLineText(string $timelineLineText): string
    {
        return rtrim($timelineLineText) . "\n" . $this->buildDataBlock();
    }

    /**
     * The spaces of a stored line's text, read from its LAST data block (the one the line appends); null for a text
     * without a (readable) data block, e.g. a line before it existed.
     */
    public static function fromTimelineLineText(string $timelineLineText): ?static
    {
        if (!preg_match_all(static::DATA_BLOCK_PATTERN, $timelineLineText, $dataBlockMatches)) {
            return null;
        }
        try {
            $lineData = json_decode((string)end($dataBlockMatches[1]), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        $fromSpace = is_array($lineData) ? static::readSideData($lineData['from'] ?? null) : null;
        $toSpace = is_array($lineData) ? static::readSideData($lineData['to'] ?? null) : null;
        return $fromSpace !== null && $toSpace !== null ? static::ofSpaces($fromSpace, $toSpace) : null;
    }

    /**
     * The readable line of a stored text: the text without its data block(s), trimmed. A text without a block is
     * returned unchanged (byte for byte), so a caller may pass any message text. Used wherever a line's text leaves for
     * a reader that is no markdown renderer: the search excerpt and reranker input
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage::toSearchableText()}) and the
     * compaction input ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::buildLeafCompactionInput()}).
     */
    public static function removeDataBlockFromTimelineLineText(string $timelineLineText): string
    {
        $textWithoutDataBlock = preg_replace(static::DATA_BLOCK_PATTERN, '', $timelineLineText, -1, $removedCount);
        return $removedCount > 0 && $textWithoutDataBlock !== null ? trim($textWithoutDataBlock) : $timelineLineText;
    }

    /**
     * The JSON object of one side (method-local wire shape, wrapped at once into the block).
     *
     * @return array<string, int|string|null>
     */
    protected static function buildSideData(AgentSpaceMoveLineSpace $agentSpaceMoveLineSpace): array
    {
        return [
            'kind' => $agentSpaceMoveLineSpace->kind,
            'id' => $agentSpaceMoveLineSpace->agentSpaceId,
            'key' => $agentSpaceMoveLineSpace->agentSpaceKey,
            'name' => $agentSpaceMoveLineSpace->name,
        ];
    }

    /** One side read back from its decoded JSON object; null when it is no such object */
    protected static function readSideData(mixed $sideData): ?AgentSpaceMoveLineSpace
    {
        if (!is_array($sideData) || !is_string($sideData['name'] ?? null)) {
            return null;
        }
        $agentSpaceMoveLineSpace = new AgentSpaceMoveLineSpace();
        $agentSpaceMoveLineSpace->kind = is_string($sideData['kind'] ?? null) ? $sideData['kind'] : null;
        $agentSpaceMoveLineSpace->agentSpaceId = is_int($sideData['id'] ?? null) ? $sideData['id'] : null;
        $agentSpaceMoveLineSpace->agentSpaceKey = is_int($sideData['key'] ?? null) ? $sideData['key'] : null;
        $agentSpaceMoveLineSpace->name = $sideData['name'];
        return $agentSpaceMoveLineSpace;
    }
}
