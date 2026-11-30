<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What one reader may see of the turn trace of one conversation, decided by the application
 * ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceViewPolicyService::findPolicyForReader()}):
 * the highest detail level the server builds for the reader, the level a read gets that names none, and whether a
 * client shows the switch between the levels at all.
 *
 * The lock sits on the server: every trace read of the reader is built at most at {@see $maxDetailLevel}
 * ({@see self::resolveDetailLevel()}); a client may only ask for a lower level. The client receives the policy with
 * the conversation it opens (`traceViewPolicy` of the conversation read and of the inspection header) and with every
 * trace read, and shows the levels up to the maximum.
 *
 * Levels, lowest first ({@see AgentTraceOptions::DETAIL_LEVELS}): `RESULT` (answers only, no steps), `STEPS`, `DEBUG`.
 * The switch is shown when more than one level is allowed: a maximum of RESULT allows one level only.
 *
 * Build it with {@see self::of()}: the default is lowered to the maximum, the switch flag derived.
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceViewPolicy extends ValueObject
{
    /** @var string The highest level the server builds for the reader: one of {@see AgentTraceOptions::DETAIL_LEVELS} */
    public string $maxDetailLevel = AgentTraceOptions::DETAIL_LEVEL_STEPS;

    /** @var string The level of a read that names none; never above {@see $maxDetailLevel} */
    public string $defaultDetailLevel = AgentTraceOptions::DETAIL_LEVEL_STEPS;

    /** @var bool Whether the client shows the switch between the levels: false when only one level is allowed */
    public bool $isSwitchShown = true;

    /**
     * @param string $maxDetailLevel one of {@see AgentTraceOptions::DETAIL_LEVELS}; an unknown value reads as RESULT
     *     (the lock fails closed)
     * @param string|null $defaultDetailLevel the level of a read that names none, lowered to the maximum; null or an
     *     unknown value = the maximum
     * @return static
     */
    public static function of(string $maxDetailLevel, ?string $defaultDetailLevel = null): static
    {
        $agentTraceViewPolicy = new static();
        $agentTraceViewPolicy->maxDetailLevel = AgentTraceOptions::isKnownDetailLevel($maxDetailLevel) ? $maxDetailLevel : AgentTraceOptions::DETAIL_LEVEL_RESULT;
        $agentTraceViewPolicy->defaultDetailLevel = $defaultDetailLevel !== null && AgentTraceOptions::isKnownDetailLevel($defaultDetailLevel)
            ? AgentTraceOptions::lowerDetailLevel($defaultDetailLevel, $agentTraceViewPolicy->maxDetailLevel)
            : $agentTraceViewPolicy->maxDetailLevel;
        $agentTraceViewPolicy->isSwitchShown = count($agentTraceViewPolicy->getAllowedDetailLevels()) > 1;
        return $agentTraceViewPolicy;
    }

    /** @return string[] The levels the reader may read, lowest first */
    public function getAllowedDetailLevels(): array
    {
        $maxRank = AgentTraceOptions::rankOfDetailLevel($this->maxDetailLevel);
        return array_slice(AgentTraceOptions::DETAIL_LEVELS, 0, max(1, $maxRank + 1));
    }

    /** @return bool Whether the reader may read the DEBUG level (and the reads that exist at that level only) */
    public function allowsDebug(): bool
    {
        return $this->maxDetailLevel === AgentTraceOptions::DETAIL_LEVEL_DEBUG;
    }

    /** @return bool Whether the reader sees the answers only: no step, no file change */
    public function isResultOnly(): bool
    {
        return $this->maxDetailLevel === AgentTraceOptions::DETAIL_LEVEL_RESULT;
    }

    /**
     * The level a read of the reader is built at ({@see AgentTraceOptions::resolveDetailLevel()}): the requested one
     * when it is not above the maximum, else the maximum; a read that names none gets the default.
     *
     * @param string|null $requestedDetailLevel the level the client asks for; null = the default
     * @return string
     */
    public function resolveDetailLevel(?string $requestedDetailLevel): string
    {
        return AgentTraceOptions::resolveDetailLevel($requestedDetailLevel, $this->maxDetailLevel, $this->defaultDetailLevel);
    }
}
