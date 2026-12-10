<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One phase of a tool call ("captures the page", "downloads images"): its key of the tool's package, when it started
 * and ended (`Y-m-d H:i:s.v`, UTC), the budget the tool gave it, whether it ran in the turn's foreground and what follows
 * it when the budget runs out (`backgroundJob`). A tool reports phases through its call context
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::startPhase()}); the running one is held
 * for the live strip, the finished ones land in {@see ToolCallOutcome::$phases}.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallPhase extends ValueObject
{
    public string $phaseKey = '';

    public ?string $startedAt = null;

    public ?string $endedAt = null;

    public ?int $budgetSeconds = null;

    public bool $inForeground = true;

    /** What follows a phase when its budget runs out: the rest of the call goes on as a background job */
    public const string FOLLOWED_BY_BACKGROUND_JOB = 'backgroundJob';

    /** The key of what follows when the budget runs out (`backgroundJob`); null when nothing does */
    public ?string $followedByKey = null;

    public static function start(string $phaseKey, ?int $budgetSeconds = null, bool $inForeground = true, ?string $followedByKey = null, ?float $startedAtMicrotime = null): static
    {
        $toolCallPhase = new static();
        $toolCallPhase->phaseKey = (string)ToolCallOutcomeText::normalizeKey($phaseKey);
        $toolCallPhase->startedAt = static::formatMoment($startedAtMicrotime ?? microtime(true));
        $toolCallPhase->budgetSeconds = $budgetSeconds !== null && $budgetSeconds > 0 ? $budgetSeconds : null;
        $toolCallPhase->inForeground = $inForeground;
        $toolCallPhase->followedByKey = ToolCallOutcomeText::normalizeKey($followedByKey);
        return $toolCallPhase;
    }

    public function end(?float $endedAtMicrotime = null): void
    {
        $this->endedAt ??= static::formatMoment($endedAtMicrotime ?? microtime(true));
    }

    /** The milliseconds between start and end (or now for a running phase); null without a start */
    public function getDurationMs(?float $nowMicrotime = null): ?int
    {
        $startedAtMicrotime = static::parseMoment($this->startedAt);
        if ($startedAtMicrotime === null) {
            return null;
        }
        $endedAtMicrotime = static::parseMoment($this->endedAt) ?? ($nowMicrotime ?? microtime(true));
        return max(0, (int)round(($endedAtMicrotime - $startedAtMicrotime) * 1000));
    }

    public static function formatMoment(float $microtime): string
    {
        $dateTime = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $microtime), new \DateTimeZone('UTC'));
        return $dateTime !== false ? $dateTime->format('Y-m-d H:i:s.v') : gmdate('Y-m-d H:i:s', (int)$microtime) . '.000';
    }

    public static function parseMoment(?string $moment): ?float
    {
        if ($moment === null || $moment === '') {
            return null;
        }
        $dateTime = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', $moment, new \DateTimeZone('UTC'));
        return $dateTime !== false ? (float)$dateTime->format('U.u') : null;
    }
}
