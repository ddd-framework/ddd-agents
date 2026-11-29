<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One agent space in the control panel's list of spaces: who owns it, how the application names it, and how many
 * conversations were started for it in a period.
 */
class AgentControlPanelSpace extends ValueObject
{
    /** @var int|null The id of the space; null = the row of the conversations at account level (no space) */
    public ?int $agentSpaceId = null;

    /**
     * @var bool True on the one row that sums the conversations started without a space (at account level): it
     * stands for no space, and {@see self::$agentSpaceId}, {@see self::$kind} and the owner are empty on it
     */
    public bool $isAccountLevel = false;

    /** @var string|null The kind of thing the space stands for, as the application names it; null = the application names none */
    public ?string $kind = null;

    /** @var string The label of the space: the application's, else its id */
    public string $label = '';

    /** @var int|null The id of the account that owns the space; null = the application names no owner or the space was not readable */
    public ?int $ownerAccountId = null;

    /** @var string|null How the application names the owner of the space (an account's name, an organisation); null = it names none */
    public ?string $ownerLabel = null;

    /** @var string|null The IANA time zone of the space: the one stored on it, else the one the application answers for it; null = none known */
    public ?string $timezone = null;

    /** @var int Root conversations started for the space in the period */
    public int $conversationCount = 0;

    /** @var DateTime|null When the newest of them was started */
    public ?DateTime $newestConversationAt = null;
}
