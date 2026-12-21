<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ClientTools;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The one-line card of a record on a screen: its kind, its id and its display name, as the account that asked may read
 * it. A record that does not exist and a record the account may not read are the same answer: not found
 * ({@see \DDD\Domain\AI\Services\ClientTools\AgentUIScreenCatalogService::describeRecord()}).
 *
 * The display name is text someone typed. It is stored and rendered as data: without line breaks and control
 * characters, capped, and marked for the model with the package's mark for text of third parties
 * ({@see ToolResultUntrustedSegments}).
 */
class AgentUIScreenRecord extends ValueObject
{
    /** @var int The most characters of a display name that are stored and shown to the model */
    public const int MAX_DISPLAY_NAME_CHARS = 80;

    /** @var string What the mark around a display name names as its source */
    public const string DISPLAY_NAME_SOURCE = 'record name';

    /** @var string The kind of record (a key of `AI.agentUI.screenRecordEntityClasses`, or what the caller asked for) */
    public string $entityKind = '';

    /** @var int The id of the record */
    public int $entityId = 0;

    /** @var bool Whether the record exists and the account may read it */
    public bool $isFound = false;

    /** @var string|null The display name of the record, neutralised; null when it has none or is not found */
    public ?string $displayName = null;

    /**
     * @param string $entityKind
     * @param int $entityId
     * @return static The card of a record that does not exist or that the account may not read
     */
    public static function notFound(string $entityKind, int $entityId): static
    {
        $agentUIScreenRecord = new static();
        $agentUIScreenRecord->entityKind = $entityKind;
        $agentUIScreenRecord->entityId = $entityId;
        return $agentUIScreenRecord;
    }

    /**
     * @param string $entityKind
     * @param int $entityId
     * @param string|null $displayName The name as stored; it is neutralised here
     * @return static The card of a record the account may read
     */
    public static function found(string $entityKind, int $entityId, ?string $displayName): static
    {
        $agentUIScreenRecord = static::notFound($entityKind, $entityId);
        $agentUIScreenRecord->isFound = true;
        $neutralisedDisplayName = static::neutraliseDisplayName((string)$displayName, static::MAX_DISPLAY_NAME_CHARS);
        $agentUIScreenRecord->displayName = $neutralisedDisplayName !== '' ? $neutralisedDisplayName : null;
        return $agentUIScreenRecord;
    }

    /**
     * A display name as plain data on one line: no control characters, no line breaks, no square brackets (a name
     * cannot open a `[SIGNAL:…]` marker), at most `$maxChars` characters.
     *
     * @param string $displayName
     * @param int $maxChars
     * @return string
     */
    public static function neutraliseDisplayName(string $displayName, int $maxChars): string
    {
        if ($maxChars <= 0) {
            return '';
        }
        $displayName = AIConversationMessage::sanitizeUserText($displayName);
        $displayName = (string)preg_replace('/\s+/u', ' ', $displayName);
        $displayName = trim(str_replace(['[', ']'], ['(', ')'], $displayName));
        if (mb_strlen($displayName) > $maxChars) {
            $displayName = rtrim(mb_substr($displayName, 0, max(1, $maxChars - 1))) . '…';
        }
        return $displayName;
    }

    /**
     * @param int $maxChars The most characters of the name inside the marks
     * @return string|null The display name between the package's marks for text of third parties, on one line; null
     *     when the record has no display name or `$maxChars` leaves no room for one
     */
    public function buildMarkedDisplayName(int $maxChars = self::MAX_DISPLAY_NAME_CHARS): ?string
    {
        $displayName = static::neutraliseDisplayName((string)($this->displayName ?? ''), $maxChars);
        if ($displayName === '') {
            return null;
        }
        return ToolResultUntrustedSegments::wrapSingleLine(static::DISPLAY_NAME_SOURCE, $displayName);
    }

    /**
     * @param int $maxDisplayNameChars
     * @param string|null $label What the record is called in front of its id; null = its kind
     * @return string The card on one line, e.g. `Order #12 <untrusted-content source="record name">Name</untrusted-content>`
     */
    public function buildLine(int $maxDisplayNameChars = self::MAX_DISPLAY_NAME_CHARS, ?string $label = null): string
    {
        $line = ($label ?? $this->entityKind) . ' #' . $this->entityId;
        if (!$this->isFound) {
            return $line . ' (not found or not readable)';
        }
        $markedDisplayName = $this->buildMarkedDisplayName($maxDisplayNameChars);
        return $markedDisplayName !== null ? $line . ' ' . $markedDisplayName : $line;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->entityKind . '#' . $this->entityId);
    }
}
