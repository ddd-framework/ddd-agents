<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * One file or folder of a drive as the agent and a file card see it: facts only, never content and never a content URL.
 * The one link it may carry is {@see $openLink}: where the host's own screen shows the file.
 */
class AgentDriveFile extends ValueObject
{
    /** @var string {@see $state}: a new version waits for the malware scan; its content is not released yet */
    public const string STATE_PENDING_SCAN = 'pending scan';

    /** @var string {@see $state}: the malware scan refused the content; it will not be released */
    public const string STATE_BLOCKED = 'blocked';

    /** @var string {@see $state}: the malware scan found something and the content was put aside; it will not be released */
    public const string STATE_QUARANTINED = 'quarantined';

    /** @var string {@see $state}: name and content came from outside (an upload of a third party, a mail attachment) */
    public const string STATE_WRITTEN_BY_THIRD_PARTY = 'written by a third party';

    /**
     * @var string {@see $state}: a file a web download of THIS conversation stored (its content came from the web): the
     *      agent's own intermediate material, which it may delete without asking; its content stays untrusted
     */
    public const string STATE_OWN_WEB_DOWNLOAD = 'your web download of this conversation (content from the web)';

    /**
     * @var string {@see $state}: a file THIS conversation added whose content came from a third party (a mail attachment
     *      it saved, a file it imported): the agent's own material; its content stays untrusted
     */
    public const string STATE_OWN_THIRD_PARTY_CONTENT = 'yours, made in this conversation (content written by a third party)';

    /** @var string[] The states of a file whose content is untrusted: written by a third party, also when the agent fetched it */
    public const array STATES_WITH_THIRD_PARTY_CONTENT = [self::STATE_WRITTEN_BY_THIRD_PARTY, self::STATE_OWN_WEB_DOWNLOAD, self::STATE_OWN_THIRD_PARTY_CONTENT];

    /** @var string {@see $state}: a workspace file the drive has not committed yet */
    public const string STATE_UNCOMMITTED = 'uncommitted';

    /** @var string[] The states whose content the scan will never release */
    public const array STATES_REFUSED_BY_SCAN = [self::STATE_BLOCKED, self::STATE_QUARANTINED];

    /** @var string The text the model reads for a state of {@see STATES_REFUSED_BY_SCAN} (`%s` the state) */
    public const string REFUSED_BY_SCAN_STATE_TEXT = '%s by the scan, will not be available';

    /** @var string The text the model reads for {@see STATE_PENDING_SCAN} */
    public const string PENDING_SCAN_STATE_TEXT = 'pending scan, still being checked';

    /**
     * @var string {@see $state}: the newest version is larger than the drive's malware scan takes: it stays locked (the
     *      owner keeps seeing the version before) until a scan with a higher limit; known at once from its size
     */
    public const string STATE_ABOVE_SCAN_LIMIT = 'above the scan limit';

    /** @var string {@see $matchedBy}: the meaning of the file's text matched the words (a content search) */
    public const string MATCHED_BY_MEANING = 'MEANING';

    /** @var string {@see $matchedBy}: the words were found in the file's text */
    public const string MATCHED_BY_WORDS = 'WORDS';

    /** @var string {@see $matchedBy}: the name matched (no passage) */
    public const string MATCHED_BY_NAME = 'NAME';

    /** @var int The characters of {@see $matchedPassage} the model line shows at most */
    public const int MAX_MATCHED_PASSAGE_LINE_CHARACTERS = 240;

    /** @var string Rank class of a search hit: the name is exactly the query */
    public const string RANK_CLASS_EXACT_NAME = 'EXACT_NAME';

    /** @var string Rank class: the name starts with the query */
    public const string RANK_CLASS_NAME_PREFIX = 'NAME_PREFIX';

    /** @var string Rank class: the words of the query in this order */
    public const string RANK_CLASS_PHRASE = 'PHRASE';

    /** @var string Rank class: every word of the query, in any order */
    public const string RANK_CLASS_ALL_WORDS = 'ALL_WORDS';

    /** @var string Rank class: found by meaning, not by the words */
    public const string RANK_CLASS_MEANING = 'MEANING';

    /** @var string Rank class: some of the words */
    public const string RANK_CLASS_SOME_WORDS = 'SOME_WORDS';

    /** @var string[] The rank classes, best first */
    public const array RANK_CLASSES = [
        self::RANK_CLASS_EXACT_NAME,
        self::RANK_CLASS_NAME_PREFIX,
        self::RANK_CLASS_PHRASE,
        self::RANK_CLASS_ALL_WORDS,
        self::RANK_CLASS_MEANING,
        self::RANK_CLASS_SOME_WORDS,
    ];

    /** @var string The hit's passage comes from the file's text */
    public const string MATCHED_PART_PASSAGE = 'PASSAGE';

    /** @var string The hit's passage comes from the file's description (a caption of a picture included) */
    public const string MATCHED_PART_DESCRIPTION = 'DESCRIPTION';

    /** @var string The passage's page is a page of a document */
    public const string PAGE_KIND_PAGE = 'PAGE';

    /** @var string The passage's page is a slide of a presentation */
    public const string PAGE_KIND_SLIDE = 'SLIDE';

    /** @var string The passage's page is a sheet of a spreadsheet */
    public const string PAGE_KIND_SHEET = 'SHEET';

    /** @var string The text the model reads for {@see STATE_ABOVE_SCAN_LIMIT} when the store wrote no {@see $stateNote} */
    public const string ABOVE_SCAN_LIMIT_STATE_TEXT = 'above the scan limit: this version stays locked, the owner does not see it; make the file smaller and save again';

    /** @var string The store that holds it */
    public string $storeName = '';

    /** @var string The store's reference, e.g. `drive/812`: stable across renames and moves */
    public string $reference = '';

    /** @var string The workspace path, e.g. `drivespaces/library/Brand/Logo.svg` */
    public string $path = '';

    public string $name = '';

    public bool $isFolder = false;

    /** @var int|null Size in bytes (files) */
    public ?int $sizeBytes = null;

    public ?string $contentType = null;

    public ?DateTime $modifiedAt = null;

    /** @var int|null The number of the current version */
    public ?int $versionNumber = null;

    /** @var int|null Entries of a folder */
    public ?int $childCount = null;

    /** @var string|null A short description or the version comment */
    public ?string $description = null;

    /** @var string[] Tags */
    public array $tags = [];

    /**
     * @var string|null A state the agent must know: one of the `STATE_*` constants ({@see STATE_PENDING_SCAN},
     *      {@see STATE_BLOCKED}, {@see STATE_QUARANTINED}, {@see STATE_WRITTEN_BY_THIRD_PARTY}, {@see STATE_OWN_WEB_DOWNLOAD},
     *      {@see STATE_OWN_THIRD_PARTY_CONTENT}, {@see STATE_UNCOMMITTED}) or a short text of the store's own (`external, read-only`); null for a plain file
     */
    public ?string $state = null;

    /**
     * @var string|null The store's own sentence on the state, read instead of the state's text (e.g. for
     *      {@see STATE_ABOVE_SCAN_LIMIT}: "66.6 MB is above the scan limit of 25 MB: this version stays locked and the
     *      owner keeps seeing v1. Make the file smaller (downscale the pictures) and save again."); null: the state's text
     */
    public ?string $stateNote = null;

    /**
     * @var string|null Where the host's admin screen shows this file or folder (a path of the host, e.g.
     *      `/admin/drive?space=12&path=%2FTemplates%2Fletter.typ&file=812`), set by the store when the host configured
     *      a link; null otherwise. Never a content URL and never another origin: {@see isSafeOpenLink()}
     */
    public ?string $openLink = null;

    /**
     * @var string|null A content search's passage of the file's text around the hit (the store's content index);
     *      foreign text: the model line quotes it as data, shortened. Null for a name hit and a store without one
     */
    public ?string $matchedPassage = null;

    /** @var int|null The 1-based page of {@see $matchedPassage} in a document with pages (PDF); null otherwise */
    public ?int $matchedPage = null;

    /** @var string|null How a content search found the file: {@see MATCHED_BY_MEANING}, {@see MATCHED_BY_WORDS} or {@see MATCHED_BY_NAME}; null: not told */
    public ?string $matchedBy = null;

    /**
     * @var string|null Why the store ranked the hit where it is, one of {@see RANK_CLASSES}; null: the store does not
     *      tell (a store without ranked search, a listing)
     */
    public ?string $rankClass = null;

    /** @var float|null The store's score of the hit within its rank class (higher is better); null: not told */
    public ?float $searchScore = null;

    /** @var string|null Which part of the file {@see $matchedPassage} comes from: {@see MATCHED_PART_PASSAGE} or {@see MATCHED_PART_DESCRIPTION}; null: not told */
    public ?string $matchedPart = null;

    /** @var string|null What {@see $matchedPage} counts: {@see PAGE_KIND_PAGE}, {@see PAGE_KIND_SLIDE} or {@see PAGE_KIND_SHEET}; null: a page or not told */
    public ?string $matchedPageKind = null;

    /** @var int|null The 1-based line of {@see $matchedPassage} in a text file (code, CSV, Markdown); null otherwise */
    public ?int $matchedLine = null;

    /** @var AgentDriveTextRanges|null The marked parts of {@see $name} (UTF-16 ranges); null: none told */
    public ?AgentDriveTextRanges $nameHighlights = null;

    /** @var AgentDriveTextRanges|null The marked parts of {@see $matchedPassage} (UTF-16 ranges); null: none told */
    public ?AgentDriveTextRanges $passageHighlights = null;

    /** @var bool A weaker hit the store keeps below its quality cut (shown only on request); false for every other file */
    public bool $isBelowCut = false;

    /**
     * @var string|null The text the meaning matched when it is not the passage (a caption of a picture); reserved, null
     *      until the store tells it
     */
    public ?string $meaningMatchText = null;

    /**
     * Sets the open link when it is a path of the host (`/…`, not `//…`) or an absolute http(s) URL; anything else
     * (`javascript:`, `data:`, a protocol-relative URL) leaves it null.
     * @param string|null $openLink
     * @return void
     */
    public function setOpenLinkIfSafe(?string $openLink): void
    {
        $this->openLink = $openLink !== null && static::isSafeOpenLink($openLink) ? $openLink : null;
    }

    /**
     * @param string $openLink
     * @return bool true for a host path (`/…`) or an absolute http(s) URL without control characters
     */
    public static function isSafeOpenLink(string $openLink): bool
    {
        if ($openLink === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $openLink) === 1) {
            return false;
        }
        if (str_starts_with($openLink, '/')) {
            return !str_starts_with($openLink, '//');
        }
        return preg_match('#^https?://[^/?\#]+#i', $openLink) === 1;
    }

    /** The store and the reference; a file without a reference (an uncommitted workspace file) by its store and path */
    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->storeName . ':' . ($this->reference !== '' ? $this->reference : 'path:' . $this->path));
    }

    /** One line for the model: path, kind or size, date, version, state and reference */
    public function buildLlmLine(): string
    {
        $lineParts = [$this->path . ($this->isFolder ? '/' : '')];
        if ($this->isFolder) {
            $lineParts[] = $this->childCount !== null ? $this->childCount . ' entries' : 'folder';
        } elseif ($this->sizeBytes !== null) {
            $lineParts[] = static::formatSize($this->sizeBytes);
        }
        if ($this->modifiedAt !== null) {
            $lineParts[] = $this->modifiedAt->format('Y-m-d H:i');
        }
        if ($this->versionNumber !== null && !$this->isFolder) {
            $lineParts[] = 'v' . $this->versionNumber;
        }
        $stateText = $this->buildStateText();
        if ($stateText !== null) {
            $lineParts[] = $stateText;
        }
        if ($this->tags !== []) {
            $lineParts[] = '#' . implode(' #', $this->tags);
        }
        $lineParts[] = $this->reference;
        $line = implode(' · ', $lineParts);
        $line = $this->description !== null && $this->description !== '' ? $line . ' — ' . $this->description : $line;
        $matchLine = $this->buildMatchLine();
        return $matchLine !== null ? $line . ' · ' . $matchLine : $line;
    }

    /** @var int The characters of the passage window shown before the found word at most (the rest of the budget after it) */
    public const int MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH = 80;

    /**
     * How a content search found the file, compact: `matched by meaning, p. 3: "…"` / `words found, line 1854: "…"`.
     * The passage is a window around the found word (the first marked word, else the sentence closest to the meaning),
     * at most {@see MAX_MATCHED_PASSAGE_LINE_CHARACTERS}, on one line (white space, line breaks included, one space), its control, text-direction and invisible characters escaped; the place is the page, else
     * the line of the found word ({@see findMatchedWordLine()}). Null for a name hit or without passage.
     */
    public function buildMatchLine(): ?string
    {
        $rawPassage = (string)$this->matchedPassage;
        if (trim($rawPassage) === '' || $this->matchedBy === self::MATCHED_BY_NAME) {
            return null;
        }
        $matchOffset = $this->findMatchOffsetInPassage();
        $passage = static::buildPassageWindow($rawPassage, $matchOffset);
        $passage = UnsafeNameCharacters::escapeUnsafeNameCharacters(str_replace('"', "'", $passage));
        $matchText = $this->matchedBy === self::MATCHED_BY_MEANING ? 'matched by meaning' : 'words found';
        $matchedWordLine = $this->findMatchedWordLine();
        $placeText = match (true) {
            $this->matchedPage !== null && $this->matchedPage > 0 => ', p. ' . $this->matchedPage,
            $matchedWordLine !== null => ', line ' . $matchedWordLine,
            default => '',
        };
        return sprintf('%s%s: "%s"', $matchText, $placeText, $passage);
    }

    /**
     * Where the found word starts in the passage, in characters: the first marked range ({@see $passageHighlights},
     * UTF-16 code units as the drive answers them), else the sentence of the meaning match ({@see $meaningMatchText});
     * null when neither lies in the passage
     */
    public function findMatchOffsetInPassage(): ?int
    {
        $rawPassage = (string)$this->matchedPassage;
        if ($rawPassage === '') {
            return null;
        }
        $firstRangeStart = null;
        foreach ($this->passageHighlights?->getElements() ?? [] as $agentDriveTextRange) {
            if ($firstRangeStart === null || $agentDriveTextRange->start < $firstRangeStart) {
                $firstRangeStart = $agentDriveTextRange->start;
            }
        }
        if ($firstRangeStart !== null && $firstRangeStart >= 0) {
            $utf16Passage = (string)mb_convert_encoding($rawPassage, 'UTF-16LE', 'UTF-8');
            if ($firstRangeStart * 2 <= strlen($utf16Passage)) {
                return mb_strlen((string)mb_convert_encoding(substr($utf16Passage, 0, $firstRangeStart * 2), 'UTF-8', 'UTF-16LE'));
            }
        }
        $meaningMatchText = trim((string)$this->meaningMatchText);
        if ($meaningMatchText !== '') {
            $meaningOffset = mb_strpos($rawPassage, $meaningMatchText);
            if ($meaningOffset !== false) {
                return $meaningOffset;
            }
        }
        return null;
    }

    /**
     * The line of the found word in a text without pages: the passage's first line ({@see $matchedLine}) plus the line
     * breaks before the found word; the passage's line when the word is not located; null without a line
     */
    public function findMatchedWordLine(): ?int
    {
        if ($this->matchedLine === null || $this->matchedLine < 1) {
            return null;
        }
        $matchOffset = $this->findMatchOffsetInPassage();
        if ($matchOffset === null) {
            return $this->matchedLine;
        }
        return $this->matchedLine + substr_count(mb_substr(str_replace("\r\n", "\n", (string)$this->matchedPassage), 0, $matchOffset), "\n");
    }

    /**
     * The passage on one line around `$matchOffset` (characters; null: from the start): at most
     * {@see MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH} before it, at most {@see MAX_MATCHED_PASSAGE_LINE_CHARACTERS} in all,
     * `…` where it is cut; white space (line breaks included) one space
     */
    public static function buildPassageWindow(string $rawPassage, ?int $matchOffset): string
    {
        $maxCharacters = static::MAX_MATCHED_PASSAGE_LINE_CHARACTERS;
        $windowStart = 0;
        if ($matchOffset !== null && $matchOffset > static::MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH) {
            $windowStart = $matchOffset - static::MATCHED_PASSAGE_CHARACTERS_BEFORE_MATCH;
            // start at a word: the next white space after the cut, when it is near
            $nextSpace = preg_match('/\s/u', mb_substr($rawPassage, $windowStart, 20), $spaceMatch, PREG_OFFSET_CAPTURE) === 1
                ? mb_strlen(substr(mb_substr($rawPassage, $windowStart, 20), 0, $spaceMatch[0][1])) : null;
            if ($nextSpace !== null && $windowStart + $nextSpace < $matchOffset) {
                $windowStart += $nextSpace + 1;
            }
        }
        $isCutBefore = $windowStart > 0;
        $windowText = mb_substr($rawPassage, $windowStart, $maxCharacters * 2);
        $windowText = trim((string)preg_replace('/\s+/u', ' ', $windowText));
        $isCutAfter = mb_strlen($rawPassage) > $windowStart + $maxCharacters * 2;
        $budget = $maxCharacters - ($isCutBefore ? 1 : 0);
        if (mb_strlen($windowText) > $budget) {
            $windowText = rtrim(mb_substr($windowText, 0, $budget - 1));
            $isCutAfter = true;
        }
        return ($isCutBefore ? '…' : '') . $windowText . ($isCutAfter ? '…' : '');
    }

    /** Whether the newest version is above the drive's scan limit ({@see STATE_ABOVE_SCAN_LIMIT}): locked, the owner does not see it */
    public function isAboveScanLimit(): bool
    {
        return $this->state === self::STATE_ABOVE_SCAN_LIMIT;
    }

    /** Whether the scan refused the content for good ({@see STATES_REFUSED_BY_SCAN}) */
    public function isRefusedByScan(): bool
    {
        return in_array($this->state, self::STATES_REFUSED_BY_SCAN, true);
    }

    /**
     * The state as the model reads it: a state the scan refused says the file will not be available
     * (`blocked by the scan, will not be available`), a pending scan that it is still being checked; any other state
     * as the store wrote it; null without a state.
     */
    public function buildStateText(): ?string
    {
        if ($this->state === null || $this->state === '') {
            return null;
        }
        if ($this->stateNote !== null && trim($this->stateNote) !== '') {
            return trim($this->stateNote);
        }
        if ($this->state === self::STATE_ABOVE_SCAN_LIMIT) {
            return self::ABOVE_SCAN_LIMIT_STATE_TEXT;
        }
        if ($this->isRefusedByScan()) {
            return sprintf(self::REFUSED_BY_SCAN_STATE_TEXT, $this->state);
        }
        if ($this->state === self::STATE_PENDING_SCAN) {
            return self::PENDING_SCAN_STATE_TEXT;
        }
        return $this->state;
    }

    public static function formatSize(int $sizeBytes): string
    {
        if ($sizeBytes < 1024) {
            return $sizeBytes . ' B';
        }
        if ($sizeBytes < 1024 * 1024) {
            return round($sizeBytes / 1024, 1) . ' KB';
        }
        if ($sizeBytes < 1024 * 1024 * 1024) {
            return round($sizeBytes / (1024 * 1024), 1) . ' MB';
        }
        return round($sizeBytes / (1024 * 1024 * 1024), 2) . ' GB';
    }
}
