<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One thing a tool call did not get or did not do: its subject (a key of the tool's package such as `logo`, or a label
 * such as a file name), a reason code (`NOT_FOUND`, `BLOCKED`, `TIMEOUT`) and a severity
 * ({@see ToolCallOutcome::$issues}). A file a call looked for and did not store is such an issue, never a file row.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeIssue extends ValueObject
{
    public const string SEVERITY_INFO = 'INFO';
    public const string SEVERITY_WARNING = 'WARNING';
    public const string SEVERITY_ERROR = 'ERROR';

    /** @var string[] */
    public const array SEVERITIES = [self::SEVERITY_INFO, self::SEVERITY_WARNING, self::SEVERITY_ERROR];

    /** The text key of the subject (`logo`); null when the subject is a label */
    public ?string $subjectKey = null;

    /** The subject in words when it has no key (`manifest.json`) */
    public ?string $subjectLabel = null;

    /** Upper snake case: `NOT_FOUND`, `BLOCKED`, `TIMEOUT`, `REFUSED`; the view has a text per code of the package */
    public string $reasonCode = '';

    #[Choice(choices: self::SEVERITIES)]
    public string $severity = self::SEVERITY_WARNING;

    public static function of(?string $subjectKey, ?string $subjectLabel, string $reasonCode, string $severity = self::SEVERITY_WARNING): static
    {
        $toolCallOutcomeIssue = new static();
        $toolCallOutcomeIssue->subjectKey = ToolCallOutcomeText::normalizeKey($subjectKey);
        $toolCallOutcomeIssue->subjectLabel = ToolCallOutcomeText::shorten($subjectLabel);
        $normalizedReasonCode = strtoupper((string)preg_replace('/[^A-Za-z0-9_]+/', '_', trim($reasonCode)));
        $toolCallOutcomeIssue->reasonCode = mb_substr($normalizedReasonCode !== '' ? $normalizedReasonCode : 'UNKNOWN', 0, ToolCallOutcomeText::KEY_MAX_CHARS);
        $toolCallOutcomeIssue->severity = in_array($severity, self::SEVERITIES, true) ? $severity : self::SEVERITY_WARNING;
        return $toolCallOutcomeIssue;
    }

    /** The subject as one comparable key: the subject key, else the label in lower case */
    public function buildSubjectKeyOrLabel(): string
    {
        return $this->subjectKey ?? mb_strtolower((string)$this->subjectLabel);
    }
}
