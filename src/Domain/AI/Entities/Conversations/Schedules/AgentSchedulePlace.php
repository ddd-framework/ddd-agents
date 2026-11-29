<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Where a schedule lives, as an admin list shows it: the agent space its runs work in and what the application names
 * that space (its kind, the id of the application's record behind it, its name). The package knows the space id only:
 * the kind is {@see self::KIND_ACCOUNT} for a schedule at account level and {@see self::KIND_SPACE} for one of a
 * space, until the application answers with its own kinds and names.
 *
 * @phpstan-consistent-constructor
 */
class AgentSchedulePlace extends ValueObject
{
    /** @var string A schedule at account level (no space) */
    public const string KIND_ACCOUNT = 'ACCOUNT';

    /** @var string A schedule of an agent space the application has not described */
    public const string KIND_SPACE = 'SPACE';

    /** @var int|null The id of the agent space; null = account level */
    public ?int $agentSpaceId = null;

    /** @var string The kind of the place, as the application names it */
    public string $kind = self::KIND_ACCOUNT;

    /** @var int|null The id of the application's record the space stands for; null = none */
    public ?int $recordId = null;

    /** @var string|null The name of the place; null = the client names it by its kind */
    public ?string $name = null;

    /**
     * A place.
     *
     * @param int|null $agentSpaceId
     * @param string $kind
     * @param int|null $recordId
     * @param string|null $name
     * @return static
     */
    public static function of(?int $agentSpaceId, string $kind, ?int $recordId = null, ?string $name = null): static
    {
        $agentSchedulePlace = new static();
        $agentSchedulePlace->agentSpaceId = $agentSpaceId;
        $agentSchedulePlace->kind = $kind;
        $agentSchedulePlace->recordId = $recordId;
        $agentSchedulePlace->name = $name;
        return $agentSchedulePlace;
    }

    /**
     * The place of a schedule as the package knows it: the account, or the space by its id.
     *
     * @param AIConversationSchedule $schedule
     * @return static
     */
    public static function ofSchedule(AIConversationSchedule $schedule): static
    {
        $agentSpaceId = ($schedule->agentSpaceId ?? null) ?: null;
        return static::of($agentSpaceId, $agentSpaceId === null ? static::KIND_ACCOUNT : static::KIND_SPACE);
    }

    /**
     * Whether the place passes a list filter: no kind = every place; a kind = that kind, and with a record id that
     * record.
     *
     * @param string|null $kind
     * @param int|null $recordId
     * @return bool
     */
    public function matchesFilter(?string $kind, ?int $recordId): bool
    {
        if ($kind === null || $kind === '') {
            return true;
        }
        if ($kind !== $this->kind) {
            return false;
        }
        return $recordId === null || $recordId === $this->recordId;
    }
}
