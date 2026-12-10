<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * What one tool call did, as typed facts for a reader: the action (a
 * text key of the tool's package), the target, a status, counts, issues, notes, the readable order, an attempt key,
 * the phases and the files. The view composes the step's sentence from these facts in the reader's language
 * (`<action>(<target>) · <count> <unit> · <subject> <reason>`); the tool never writes a sentence and no model writes
 * one. The model's result text does not change.
 *
 * A tool reports it through its result ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseOutcomeProvider}) or
 * through its call context ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::reportOutcome()});
 * the loop stores it on the call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$outcome}, inside the
 * `toolCall` JSON column, no DDL) when the call ends, and the trace copies it to the step at STEPS and DEBUG.
 *
 * Free of secrets and raw arguments: every label passes {@see ToolCallOutcomeText} (secret shortener, 160 characters),
 * an address keeps host and path, and the lists are capped ({@see MAX_COUNTS}, {@see MAX_ISSUES}, {@see MAX_NOTES},
 * {@see MAX_ORDER_FACTS}, {@see MAX_PHASES}, {@see MAX_FILE_REFERENCES}); what a cap cut is counted in
 * {@see $omittedFileReferenceCount} for files and dropped for the rest.
 *
 * Attempt key rule (shared by every package, so attempts of different tools meet): `<what>@<host or record>` in lower
 * case, e.g. `logo@example.com`, `invoice@order:4711` ({@see buildAttemptKey()}).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcome extends ValueObject
{
    /** The call did what it was asked */
    public const string STATUS_DONE = 'DONE';

    /** The call did part of it: some of what it looked for is missing ({@see $issues}) */
    public const string STATUS_PARTIAL = 'PARTIAL';

    /** The call ran and found nothing to do or nothing at all */
    public const string STATUS_NOTHING = 'NOTHING';

    /** The call failed although it answered (the tool reports the failure as a fact, not as an error of the call) */
    public const string STATUS_FAILED = 'FAILED';

    /** The call was stopped (by the owner, a limit, the turn's end) */
    public const string STATUS_STOPPED = 'STOPPED';

    /** @var string[] */
    public const array STATUSES = [self::STATUS_DONE, self::STATUS_PARTIAL, self::STATUS_NOTHING, self::STATUS_FAILED, self::STATUS_STOPPED];

    /** @var string[] The statuses the "Auffällig" rules count as no success of an attempt */
    public const array UNSUCCESSFUL_STATUSES = [self::STATUS_PARTIAL, self::STATUS_NOTHING, self::STATUS_FAILED, self::STATUS_STOPPED];

    public const int MAX_COUNTS = 6;
    public const int MAX_ISSUES = 6;
    public const int MAX_NOTES = 4;
    public const int MAX_ORDER_FACTS = 8;
    public const int MAX_PHASES = 8;
    public const int MAX_FILE_REFERENCES = 50;

    /** The action as a text key of the tool's package: `web.pageSaved`, `files.copied`, `chat.posted` */
    public string $actionKey = '';

    public ?ToolCallOutcomeTarget $target = null;

    #[Choice(choices: self::STATUSES)]
    public string $status = self::STATUS_DONE;

    public ?ToolCallOutcomeCounts $counts = null;

    public ?ToolCallOutcomeIssues $issues = null;

    public ?ToolCallOutcomeNotes $notes = null;

    /** What the call tried to get; calls with the same key form a group of attempts ("Logo 1/3") */
    public ?string $attemptKey = null;

    public ?ToolCallPhases $phases = null;

    /** The readable arguments: only the fields the tool declares readable */
    public ?ToolCallOutcomeFacts $order = null;

    public ?ToolCallOutcomeFileReferences $fileReferences = null;

    /** The files beyond {@see MAX_FILE_REFERENCES}: counted, not listed */
    public int $omittedFileReferenceCount = 0;

    public static function of(string $actionKey, string $status = self::STATUS_DONE, ?ToolCallOutcomeTarget $target = null): static
    {
        $toolCallOutcome = new static();
        $toolCallOutcome->actionKey = (string)ToolCallOutcomeText::normalizeKey($actionKey);
        $toolCallOutcome->status = in_array($status, self::STATUSES, true) ? $status : self::STATUS_DONE;
        $toolCallOutcome->target = $target;
        return $toolCallOutcome;
    }

    /**
     * The shared attempt key rule: `<what>@<host or record>` in lower case; a URL keeps its host without `www.`.
     */
    public static function buildAttemptKey(string $what, string $hostOrRecord): string
    {
        $hostOrRecord = trim($hostOrRecord);
        if (str_contains($hostOrRecord, '/') || str_contains($hostOrRecord, '.')) {
            $host = parse_url(str_contains($hostOrRecord, '://') ? $hostOrRecord : 'https://' . $hostOrRecord, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $hostOrRecord = str_starts_with(mb_strtolower($host), 'www.') ? mb_substr($host, 4) : $host;
            }
        }
        return mb_substr(mb_strtolower(trim($what) . '@' . $hostOrRecord), 0, ToolCallOutcomeText::LABEL_MAX_CHARS);
    }

    public function setStatus(string $status): static
    {
        if (in_array($status, self::STATUSES, true)) {
            $this->status = $status;
        }
        return $this;
    }

    public function setAttemptKey(?string $attemptKey): static
    {
        $this->attemptKey = $attemptKey !== null && trim($attemptKey) !== ''
            ? mb_substr(mb_strtolower(trim($attemptKey)), 0, ToolCallOutcomeText::LABEL_MAX_CHARS)
            : null;
        return $this;
    }

    public function addCount(string $unitKey, int $value): static
    {
        $this->counts ??= new ToolCallOutcomeCounts();
        if ($this->counts->count() < self::MAX_COUNTS && ToolCallOutcomeText::normalizeKey($unitKey) !== null) {
            $toolCallOutcomeCount = ToolCallOutcomeCount::of($unitKey, $value);
            $this->counts->add($toolCallOutcomeCount);
        }
        return $this;
    }

    public function addIssue(?string $subjectKey, ?string $subjectLabel, string $reasonCode, string $severity = ToolCallOutcomeIssue::SEVERITY_WARNING): static
    {
        $this->issues ??= new ToolCallOutcomeIssues();
        if ($this->issues->count() < self::MAX_ISSUES) {
            $toolCallOutcomeIssue = ToolCallOutcomeIssue::of($subjectKey, $subjectLabel, $reasonCode, $severity);
            $this->issues->add($toolCallOutcomeIssue);
        }
        return $this;
    }

    /** @param array<string, string|int|float|null> $parameters */
    public function addNote(string $noteKey, array $parameters = []): static
    {
        $this->notes ??= new ToolCallOutcomeNotes();
        if ($this->notes->count() < self::MAX_NOTES && ToolCallOutcomeText::normalizeKey($noteKey) !== null) {
            $toolCallOutcomeNote = ToolCallOutcomeNote::of($noteKey, $parameters);
            $this->notes->add($toolCallOutcomeNote);
        }
        return $this;
    }

    public function addOrderFact(string $labelKey, ?string $value, bool $isAddress = false): static
    {
        $this->order ??= new ToolCallOutcomeFacts();
        if ($value !== null && trim($value) !== '' && $this->order->count() < self::MAX_ORDER_FACTS && ToolCallOutcomeText::normalizeKey($labelKey) !== null) {
            $toolCallOutcomeFact = ToolCallOutcomeFact::of($labelKey, $value, $isAddress);
            $this->order->add($toolCallOutcomeFact);
        }
        return $this;
    }

    public function addFileReference(ToolCallOutcomeFileReference $toolCallOutcomeFileReference): static
    {
        $this->fileReferences ??= new ToolCallOutcomeFileReferences();
        if ($this->fileReferences->count() >= self::MAX_FILE_REFERENCES) {
            $this->omittedFileReferenceCount++;
            return $this;
        }
        $this->fileReferences->add($toolCallOutcomeFileReference);
        return $this;
    }

    public function addPhase(ToolCallPhase $toolCallPhase): static
    {
        $this->phases ??= new ToolCallPhases();
        if ($this->phases->count() < self::MAX_PHASES) {
            $this->phases->add($toolCallPhase);
        }
        return $this;
    }

    /** The phases a call reported through its context, after those of the result; open ones are ended now */
    public function adoptPhases(?ToolCallPhases $toolCallPhases): static
    {
        foreach ($toolCallPhases?->getElements() ?? [] as $toolCallPhase) {
            $toolCallPhase->end();
            $this->addPhase($toolCallPhase);
        }
        return $this;
    }

    public function isUnsuccessful(): bool
    {
        return in_array($this->status, self::UNSUCCESSFUL_STATUSES, true);
    }

    /** The total of the counts of one unit, 0 when the outcome has none */
    public function findCountOfUnit(string $unitKey): int
    {
        $total = 0;
        foreach ($this->counts?->getElements() ?? [] as $toolCallOutcomeCount) {
            if ($toolCallOutcomeCount->unitKey === $unitKey) {
                $total += $toolCallOutcomeCount->value;
            }
        }
        return $total;
    }

    /** The milliseconds the phases ran in the turn's foreground; null without phases */
    public function findForegroundMs(): ?int
    {
        $foregroundMs = null;
        foreach ($this->phases?->getElements() ?? [] as $toolCallPhase) {
            if ($toolCallPhase->inForeground) {
                $foregroundMs = ($foregroundMs ?? 0) + (int)$toolCallPhase->getDurationMs();
            }
        }
        return $foregroundMs;
    }

    /**
     * Whether the outcome carries a notice worth a reader's look: a warning or an error among its issues, or a result
     * that is partial, empty or failed. An info and a stop (a call that detached) are no notice.
     */
    public function carriesNotice(): bool
    {
        if (in_array($this->status, [self::STATUS_PARTIAL, self::STATUS_NOTHING, self::STATUS_FAILED], true)) {
            return true;
        }
        foreach ($this->issues?->getElements() ?? [] as $toolCallOutcomeIssue) {
            if ($toolCallOutcomeIssue->severity !== ToolCallOutcomeIssue::SEVERITY_INFO) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the call announced a background job: one of its phases is followed by a job when its budget runs out (a
     * page capture). Such a call is a run like a call of a background-job tool, whether it detached or ended in its step.
     */
    public function announcesBackgroundJob(): bool
    {
        foreach ($this->phases?->getElements() ?? [] as $toolCallPhase) {
            if ($toolCallPhase->followedByKey === ToolCallPhase::FOLLOWED_BY_BACKGROUND_JOB) {
                return true;
            }
        }
        return false;
    }

    /**
     * A stored or posted outcome read back into a typed one: an array or object from the `toolCall` column, a
     * Messenger payload or a child process. Null for anything that is no outcome; never throws.
     */
    public static function fromStoredForm(mixed $storedForm): ?static
    {
        if ($storedForm instanceof static) {
            return $storedForm;
        }
        if (!is_array($storedForm) && !is_object($storedForm)) {
            return null;
        }
        $storedObject = is_array($storedForm) ? json_decode((string)json_encode($storedForm)) : $storedForm;
        if (!is_object($storedObject) || !isset($storedObject->actionKey)) {
            return null;
        }
        $toolCallOutcome = new static();
        $toolCallOutcome->setPropertiesFromObject($storedObject, false);
        return $toolCallOutcome;
    }
}
