<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Fake;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * A Gmail search query as the fake mailbox reads it, so that the operators the Mail skill teaches find the fixture's
 * mails as they would in a real mailbox:
 *
 * - plain words (each one must occur in sender, recipients, subject, snippet, text or an attachment name) and quoted
 *   phrases (`"wedding cake"`), case-insensitive;
 * - `from:`, `to:`, `cc:`, `subject:` (a part of the header; `subject:(two words)` and `subject:"a phrase"` too),
 *   `filename:`;
 * - `is:unread`, `is:read`, `is:starred`, `is:important`; `has:attachment`;
 * - `in:inbox` (a mail without labels counts as in the inbox unless it is a draft or sent), `in:sent`, `in:drafts`,
 *   `in:trash`, `in:spam`, `in:anywhere`, `label:<name>`;
 * - `after:` / `before:` (`2026/12/01`, `2026-12-01` or a Unix time; `before:` excludes its day), `newer_than:` /
 *   `older_than:` (`7d`, `2m`, `1y`, also `h` and `w`), measured from {@see $now};
 * - `-term` negates a term, `OR` and `{a b}` join terms of which one must match; `AND` is dropped.
 *
 * An operator it does not know (`category:`, `size:`, `list:` …), an operator without a value (`is:`, `label:`) or a
 * value it cannot read (`after:yesterday`, `after:2026/13/45`) is dropped, never read as a word: an unknown operator
 * never empties the result. A `newer_than:` / `older_than:` too large to compute is clamped (all mails, or none). A
 * date filter keeps a mail without a date. Odd input never throws: the query is cut at {@see MAX_QUERY_LENGTH}
 * characters and braces are read {@see MAX_BRACE_DEPTH} levels deep (deeper ones as plain words). The parsed terms
 * are kept in a protected list and never leave the class.
 */
#[Exclude]
class FakeMailSearchQuery
{
    /** @var string Group 1: `-`, group 2: the operator, group 3: the value (quoted, in parentheses, in braces or a word) */
    public const string TOKEN_PATTERN = '/(-?)(?:([A-Za-z_]+):)?("[^"]*"|\([^)]*\)|\{[^}]*\}|\S+)/u';

    /** Characters of the query that are read; the rest is ignored. */
    public const int MAX_QUERY_LENGTH = 2000;

    /** Nesting levels of `{…}` read as groups; a brace deeper inside is read as plain words. */
    public const int MAX_BRACE_DEPTH = 2;

    /** Pattern of a token that is an operator without a value (`is:`, `label:`): dropped. */
    public const string OPERATOR_WITHOUT_VALUE_PATTERN = '/^[A-Za-z_]+:$/';

    /** @var array<string, int> Seconds per unit of `newer_than:` / `older_than:` */
    public const array RELATIVE_UNIT_SECONDS = ['h' => 3600, 'd' => 86400, 'w' => 604800, 'm' => 2592000, 'y' => 31536000];

    /**
     * @var array<int, array<int, array{negated: bool, operator: string, value: string}>> The terms: every group must
     *      match, one term of a group is enough (OR). Implementation detail, never serialised or returned.
     */
    protected array $termGroups = [];

    public function __construct(public string $query, public DateTime $now)
    {
        $this->termGroups = $this->parseTermGroups(mb_substr($query, 0, static::MAX_QUERY_LENGTH));
    }

    /** Whether the mail matches every group of the query; an empty query matches every mail. */
    public function matches(AgentConnectionMailMessage $mailMessage): bool
    {
        foreach ($this->termGroups as $termGroup) {
            $groupMatches = null;
            foreach ($termGroup as $term) {
                $termMatches = $this->matchesTerm($mailMessage, $term['operator'], $term['value']);
                if ($termMatches === null) {
                    continue;
                }
                $termMatches = $term['negated'] ? !$termMatches : $termMatches;
                $groupMatches = ($groupMatches ?? false) || $termMatches;
            }
            if ($groupMatches === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * @return array<int, array<int, array{negated: bool, operator: string, value: string}>>
     */
    protected function parseTermGroups(string $query, int $braceDepth = 0): array
    {
        $termGroups = [];
        $joinsPreviousGroup = false;
        preg_match_all(static::TOKEN_PATTERN, $query, $tokenMatches, PREG_SET_ORDER);
        foreach ($tokenMatches as $tokenMatch) {
            $isNegated = $tokenMatch[1] === '-';
            $operator = mb_strtolower($tokenMatch[2]);
            $rawValue = $tokenMatch[3];
            if ($operator === '' && !$isNegated && ($rawValue === 'OR' || $rawValue === '|')) {
                $joinsPreviousGroup = $termGroups !== [];
                continue;
            }
            if ($operator === '' && !$isNegated && $rawValue === 'AND') {
                continue;
            }
            if ($operator === '' && preg_match(static::OPERATOR_WITHOUT_VALUE_PATTERN, $rawValue) === 1) {
                // `is:`, `-label:`: an operator without a value is dropped, never read as the word `is:`
                continue;
            }
            if ($operator === '' && preg_match('/^[})]+$/', $rawValue) === 1) {
                // the closing brackets left over by a nested `{…}` are no word
                continue;
            }
            $tokenTerms = $this->buildTermsOfToken($isNegated, $operator, $rawValue, $braceDepth);
            if ($tokenTerms === []) {
                continue;
            }
            // `{a b}`: one group; `-{a b}`: none of them, so each negated term is its own group
            $isBraceGroup = str_starts_with($rawValue, '{') && !$isNegated;
            if ($joinsPreviousGroup) {
                $termGroups[count($termGroups) - 1] = array_merge($termGroups[count($termGroups) - 1], $tokenTerms);
            } elseif ($isBraceGroup) {
                $termGroups[] = $tokenTerms;
            } else {
                foreach ($tokenTerms as $tokenTerm) {
                    $termGroups[] = [$tokenTerm];
                }
            }
            $joinsPreviousGroup = false;
        }
        return $termGroups;
    }

    /**
     * The terms one token stands for: a quoted value is one phrase, a value in parentheses or braces one term per
     * word (with the token's operator). Braces below {@see MAX_BRACE_DEPTH} are read as plain words, so a deep nesting
     * never recurses further.
     *
     * @return array<int, array{negated: bool, operator: string, value: string}>
     */
    protected function buildTermsOfToken(bool $isNegated, string $operator, string $rawValue, int $braceDepth = 0): array
    {
        if (str_starts_with($rawValue, '{') && $operator === '' && $braceDepth < static::MAX_BRACE_DEPTH) {
            // `{from:a from:b}`: the inner terms, each with its own operator, one of which must match
            $innerTerms = [];
            foreach ($this->parseTermGroups($this->stripOuterBrackets($rawValue), $braceDepth + 1) as $innerTermGroup) {
                foreach ($innerTermGroup as $innerTerm) {
                    $innerTerm['negated'] = $innerTerm['negated'] !== $isNegated;
                    $innerTerms[] = $innerTerm;
                }
            }
            return $innerTerms;
        }
        if (str_starts_with($rawValue, '"')) {
            $values = [trim($rawValue, '"')];
        } elseif (str_starts_with($rawValue, '(') || str_starts_with($rawValue, '{')) {
            $values = preg_split('/\s+/u', trim(trim($rawValue, '{}()'))) ?: [];
        } else {
            $values = [$rawValue];
        }
        $terms = [];
        foreach ($values as $value) {
            $value = trim($value);
            if ($value === '' || $value === 'OR' || $value === 'AND') {
                continue;
            }
            $terms[] = ['negated' => $isNegated, 'operator' => $operator, 'value' => $value];
        }
        return $terms;
    }

    /** The value inside its first bracket and, when the token closes it, its last (`{a b}` → `a b`, `{a` → `a`). */
    protected function stripOuterBrackets(string $rawValue): string
    {
        $innerValue = mb_substr($rawValue, 1);
        return str_ends_with($innerValue, '}') || str_ends_with($innerValue, ')') ? mb_substr($innerValue, 0, -1) : $innerValue;
    }

    /** Whether the mail matches one term; null when the term is dropped (unknown operator or unreadable value). */
    protected function matchesTerm(AgentConnectionMailMessage $mailMessage, string $operator, string $value): ?bool
    {
        $loweredValue = mb_strtolower($value);
        return match ($operator) {
            '' => str_contains($this->buildSearchableText($mailMessage), $loweredValue),
            'from' => str_contains(mb_strtolower($mailMessage->from . ' ' . ($mailMessage->fromName ?? '')), $loweredValue),
            'to' => str_contains(mb_strtolower(implode(' ', $mailMessage->to)), $loweredValue),
            'cc' => str_contains(mb_strtolower(implode(' ', $mailMessage->cc)), $loweredValue),
            'subject' => str_contains(mb_strtolower($mailMessage->subject), $loweredValue),
            'filename' => str_contains(mb_strtolower($this->buildAttachmentNames($mailMessage)), $loweredValue),
            'is' => $this->matchesState($mailMessage, $loweredValue),
            'has' => $loweredValue === 'attachment' ? ($mailMessage->hasAttachments || $mailMessage->attachments->count() > 0) : null,
            'in' => $this->matchesFolder($mailMessage, $loweredValue),
            'label' => $this->hasLabel($mailMessage, $loweredValue),
            'after', 'newer' => $this->compareSentAt($mailMessage, $this->readDateBoundary($value), true),
            'before', 'older' => $this->compareSentAt($mailMessage, $this->readDateBoundary($value), false),
            'newer_than' => $this->compareSentAt($mailMessage, $this->readRelativeBoundary($loweredValue), true),
            'older_than' => $this->compareSentAt($mailMessage, $this->readRelativeBoundary($loweredValue), false),
            default => null,
        };
    }

    protected function buildSearchableText(AgentConnectionMailMessage $mailMessage): string
    {
        return mb_strtolower(implode(' ', [
            $mailMessage->from, $mailMessage->fromName ?? '', implode(' ', $mailMessage->to), implode(' ', $mailMessage->cc),
            $mailMessage->subject, $mailMessage->snippet, $mailMessage->bodyText ?? '', $this->buildAttachmentNames($mailMessage),
        ]));
    }

    protected function buildAttachmentNames(AgentConnectionMailMessage $mailMessage): string
    {
        $attachmentNames = [];
        foreach ($mailMessage->attachments->getElements() as $mailAttachment) {
            $attachmentNames[] = (string)$mailAttachment->fileName;
        }
        return implode(' ', $attachmentNames);
    }

    protected function matchesState(AgentConnectionMailMessage $mailMessage, string $state): ?bool
    {
        return match ($state) {
            'unread' => $mailMessage->isUnread,
            'read' => !$mailMessage->isUnread,
            'starred' => $this->hasLabel($mailMessage, 'starred'),
            'important' => $this->hasLabel($mailMessage, 'important'),
            default => null,
        };
    }

    protected function matchesFolder(AgentConnectionMailMessage $mailMessage, string $folder): bool
    {
        return match ($folder) {
            'anywhere', 'all' => true,
            'inbox' => $this->hasLabel($mailMessage, 'inbox')
                || (!$mailMessage->isDraft && !$this->hasLabel($mailMessage, 'sent') && !$this->hasLabel($mailMessage, 'draft')
                    && !$this->hasLabel($mailMessage, 'trash') && !$this->hasLabel($mailMessage, 'spam') && $this->hasNoFolderLabel($mailMessage)),
            'drafts', 'draft' => $mailMessage->isDraft || $this->hasLabel($mailMessage, 'draft'),
            default => $this->hasLabel($mailMessage, $folder),
        };
    }

    /** Whether the mail carries none of the system folder labels (a fixture mail written without labels). */
    protected function hasNoFolderLabel(AgentConnectionMailMessage $mailMessage): bool
    {
        foreach (['inbox', 'sent', 'draft', 'trash', 'spam'] as $folderLabel) {
            if ($this->hasLabel($mailMessage, $folderLabel)) {
                return false;
            }
        }
        return true;
    }

    /** Label names compare case-insensitive, with `-`, `_`, `/` and spaces alike (Gmail writes `my-label` for "My label"). */
    protected function hasLabel(AgentConnectionMailMessage $mailMessage, string $labelName): bool
    {
        $normalizedLabelName = $this->normalizeLabel($labelName);
        foreach ($mailMessage->labels as $label) {
            if ($this->normalizeLabel((string)$label) === $normalizedLabelName) {
                return true;
            }
        }
        return false;
    }

    protected function normalizeLabel(string $labelName): string
    {
        $normalizedLabelName = (string)preg_replace('/[\s_\/-]+/u', '-', mb_strtolower(trim($labelName)));
        return $normalizedLabelName === 'drafts' ? 'draft' : $normalizedLabelName;
    }

    /**
     * `after:` / `before:` values: `2026/12/01`, `2026-12-01`, `2026/1/5` or a Unix time; null when unreadable or no
     * calendar day (`2026/13/45` is dropped, never rolled over to a later day).
     */
    protected function readDateBoundary(string $value): ?int
    {
        if (preg_match('/^\d{9,11}$/', $value) === 1) {
            return (int)$value;
        }
        if (preg_match('/^(\d{4})[\/.-](\d{1,2})[\/.-](\d{1,2})$/', $value, $dateMatch) !== 1) {
            return null;
        }
        if (!checkdate((int)$dateMatch[2], (int)$dateMatch[3], (int)$dateMatch[1])) {
            return null;
        }
        $boundary = DateTime::fromString(sprintf('%04d-%02d-%02d', (int)$dateMatch[1], (int)$dateMatch[2], (int)$dateMatch[3]), ['!Y-m-d']);
        return $boundary instanceof DateTime ? $boundary->getTimestamp() : null;
    }

    /**
     * `newer_than:` / `older_than:` values (`7d`, `2m`, `1y`, `12h`, `2w`) as a moment before now; null when unreadable.
     * A number too large to compute is clamped to the largest span the integer range holds (every mail is newer, none older).
     */
    protected function readRelativeBoundary(string $value): ?int
    {
        if (preg_match('/^(\d+)([hdwmy])$/', $value, $relativeMatch) !== 1) {
            return null;
        }
        $unitSeconds = static::RELATIVE_UNIT_SECONDS[$relativeMatch[2]];
        $maxAmount = intdiv(PHP_INT_MAX, $unitSeconds);
        $amountDigits = ltrim($relativeMatch[1], '0');
        $maxAmountDigits = (string)$maxAmount;
        $isTooLarge = strlen($amountDigits) > strlen($maxAmountDigits)
            || (strlen($amountDigits) === strlen($maxAmountDigits) && strcmp($amountDigits, $maxAmountDigits) > 0);
        $amount = $isTooLarge ? $maxAmount : (int)$amountDigits;
        return $this->now->getTimestamp() - $amount * $unitSeconds;
    }

    /**
     * Whether the mail was sent at or after (`$isAfter`) or before the boundary; null when the boundary is unreadable
     * (the term is dropped); true for a mail without a date (kept).
     */
    protected function compareSentAt(AgentConnectionMailMessage $mailMessage, ?int $boundaryTimestamp, bool $isAfter): ?bool
    {
        if ($boundaryTimestamp === null) {
            return null;
        }
        if (!$mailMessage->sentAt instanceof DateTime) {
            return true;
        }
        $sentTimestamp = $mailMessage->sentAt->getTimestamp();
        return $isAfter ? $sentTimestamp >= $boundaryTimestamp : $sentTimestamp < $boundaryTimestamp;
    }
}
