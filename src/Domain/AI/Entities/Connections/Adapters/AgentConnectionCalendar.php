<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One calendar of a connection.
 */
class AgentConnectionCalendar extends ValueObject
{
    public string $calendarId = '';
    public string $name = '';
    public bool $isPrimary = false;
    public ?string $timeZone = null;
    /** @var string|null owner, writer, reader, freeBusyReader */
    public ?string $accessRole = null;

    /** @var string|null The calendar's colour as the provider shows it (`#rrggbb`); null when it names none */
    public ?string $color = null;

    /** Whether the calendar is the account's own (its primary calendar, or one it owns), not a colleague's or a shared one */
    public function isOwnedByAccount(): bool
    {
        return $this->isPrimary || $this->accessRole === 'owner';
    }

    /** Whether events of the calendar can be listed (a free/busy-only calendar shows busy times only) */
    public function canListEvents(): bool
    {
        return $this->accessRole !== 'freeBusyReader';
    }
}
