<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\Constraints;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Exceptions\BadRequestException;

/**
 * The typed bounds of a permission row of an approved order ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandate::$constraints}),
 * stored as JSON with its `objectType`, so a row reads back as the subclass it was written as (the package's three
 * connection classes, or a host's class for its own action classes). Bounds are ids; labels are for display only and
 * never matched. This base class covers nothing: a row whose stored class no longer loads falls back to it and covers
 * nothing (fail closed).
 */
class AgentMandateConstraints extends ValueObject
{
    /** @var string|null The action class a permission row with these bounds carries; null = none (covers nothing). */
    public const ?string ACTION_CLASS = null;

    /**
     * Whether a step lies inside these bounds. The base covers nothing; a subclass decides from ids only.
     *
     * @param AgentMandateStep $agentMandateStep
     * @return bool
     */
    public function covers(AgentMandateStep $agentMandateStep): bool
    {
        return false;
    }

    /**
     * The bounds in a stable form for the draft hash: ids only, keys sorted, lists sorted. Labels are left out.
     *
     * @return array<string, mixed>
     */
    public function toCanonicalArray(): array
    {
        return ['objectType' => static::class];
    }

    /**
     * One line in the owner's terms for the approval and the run's seed (labels where known, ids otherwise).
     *
     * @return string
     */
    public function describeForOwner(): string
    {
        return '';
    }

    /**
     * The connection the bounds name; null when they name none.
     *
     * @return int|null
     */
    public function getAgentConnectionId(): ?int
    {
        return null;
    }

    /**
     * The bounds a permission proposal of kind {@see ScheduleOrderPermissionProposal::KIND_ACTION_CLASS} describes: a
     * host's constraints class of its own action class builds itself from the proposal's `scope` and `scopeRecordId`
     * ({@see AgentMandate::CONSTRAINTS_CLASSES_OF_ACTION_CLASSES} names the class). The base refuses: a class that does
     * not override it cannot be proposed.
     *
     * @param ScheduleOrderPermissionProposal $scheduleOrderPermissionProposal
     * @return static
     * @throws BadRequestException
     */
    public static function fromPermissionProposal(ScheduleOrderPermissionProposal $scheduleOrderPermissionProposal): static
    {
        throw new BadRequestException('The permission ' . ($scheduleOrderPermissionProposal->actionClass ?? '?') . ' cannot be proposed for a scheduled task.');
    }

    /**
     * The proposal these bounds were written from (the way back of {@see fromPermissionProposal()}), for a screen that
     * fills its form from a stored row; null when the class has none. The package's connection classes are read back
     * by {@see ScheduleOrderPermissionProposal::fromConstraints()} itself.
     *
     * @return ScheduleOrderPermissionProposal|null
     */
    public function toPermissionProposal(): ?ScheduleOrderPermissionProposal
    {
        return null;
    }

    /**
     * Sorted, lower-cased, trimmed, unique strings — the canonical form of an id list.
     *
     * @param string[] $values
     * @param bool $lowerCase
     * @return string[]
     */
    public static function normalizeList(array $values, bool $lowerCase = false): array
    {
        $normalized = [];
        foreach ($values as $value) {
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            $normalized[] = $lowerCase ? mb_strtolower($value) : $value;
        }
        $normalized = array_values(array_unique($normalized));
        sort($normalized);
        return $normalized;
    }
}
