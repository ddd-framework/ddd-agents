<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Mandates\Constraints\AgentMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One mandate as the owner's settings screen shows it: the stored row, what kind of row it is (the approved order of a
 * scheduled task, a permission of such an order, or a standing mandate of the account), what it allows in plain words,
 * the scheduled task and the connection it is bound to, who granted it how, when it was last used and whether it can
 * be revoked now. Ended rows (revoked, superseded, expired, consumed) are listed too: they are the evidence.
 *
 * @phpstan-consistent-constructor
 */
class AgentMandateListItem extends ValueObject
{
    /** @var string The approved order of a scheduled task (action class SCHEDULED_ORDER) */
    public const string KIND_ORDER = 'ORDER';

    /** @var string A permission of an approved order (bound to a scheduled task, with typed bounds) */
    public const string KIND_PERMISSION = 'PERMISSION';

    /** @var string A standing mandate of the account (granted in the chat, by a purpose or a console installer) */
    public const string KIND_STANDING = 'STANDING';

    /** @var AgentMandate The stored row */
    public AgentMandate $mandate;

    /** @var string ORDER, PERMISSION or STANDING */
    public string $kind = self::KIND_STANDING;

    /** @var string What the action class allows, in plain English (the application's description of its classes) */
    public string $actionClassDescription = '';

    /** @var string|null The bounds of a permission row in plain English (recipients, folder, channels); null = none */
    public ?string $boundsDescription = null;

    /**
     * @var ScheduleOrderPermissionProposal|null The bounds of a permission row in the form a task is proposed with (kind,
     * connection, recipients, folder, channels): typed for a screen that changes the permissions; null for other rows
     */
    public ?ScheduleOrderPermissionProposal $permissionProposal = null;

    /** @var string|null How the grant arose: DIALOGUE_CHECK, OWNER_CLICK or CONSOLE_INSTALL (a row written before the grant source existed reads as DIALOGUE_CHECK) */
    public ?string $grantSource = null;

    /** @var string|null The label of the scheduled task the row is bound to */
    public ?string $scheduleLabel = null;

    /** @var string|null The status of the scheduled task the row is bound to */
    public ?string $scheduleStatus = null;

    /** @var string|null The name of the connection the row is bound to, as its owner named it */
    public ?string $agentConnectionName = null;

    /** @var string|null The provider of the connection the row is bound to */
    public ?string $agentConnectionProvider = null;

    /** @var string|null How the application names the account that granted the row; null = not known */
    public ?string $grantedByAccountLabel = null;

    /** @var string|null How the application names the account the row belongs to; set in the list of every account */
    public ?string $ownerAccountLabel = null;

    /** @var DateTime|null The newest step the row covered; null = never used (or the application records no use of its class) */
    public ?DateTime $lastUsedAt = null;

    /** @var bool Whether the signed-in account may revoke the row now (an ACTIVE row) */
    public bool $canBeRevoked = false;

    /**
     * The list item of a stored mandate.
     *
     * @param AgentMandate $agentMandate
     * @param AIConversationSchedule|null $schedule the scheduled task of a schedule-bound row, when it still exists
     * @param AgentConnection|null $agentConnection the connection the row is bound to, when it still exists
     * @return static
     */
    public static function forMandate(AgentMandate $agentMandate, ?AIConversationSchedule $schedule, ?AgentConnection $agentConnection): static
    {
        $agentMandateListItem = new static();
        $agentMandateListItem->mandate = $agentMandate;
        $agentMandateListItem->kind = static::findKindOfMandate($agentMandate);
        $actionClass = (string)($agentMandate->actionClass ?? '');
        $agentMandateListItem->actionClassDescription = $actionClass !== '' ? $agentMandate::getActionClassDescription($actionClass) : '';
        $constraints = $agentMandate->constraints ?? null;
        $boundsDescription = $constraints instanceof AgentMandateConstraints ? trim($constraints->describeForOwner()) : '';
        $agentMandateListItem->boundsDescription = $boundsDescription !== '' ? $boundsDescription : null;
        $agentMandateListItem->permissionProposal = $constraints instanceof AgentMandateConstraints ? ScheduleOrderPermissionProposal::fromConstraints($constraints) : null;
        $agentMandateListItem->grantSource = $agentMandate->grantSource ?? AgentMandate::GRANT_SOURCE_DIALOGUE_CHECK;
        if ($schedule !== null) {
            $agentMandateListItem->scheduleLabel = $schedule->getOwnerFacingLabel();
            $agentMandateListItem->scheduleStatus = $schedule->status;
        }
        if ($agentConnection !== null) {
            $agentMandateListItem->agentConnectionName = $agentConnection->displayName ?? null;
            $agentMandateListItem->agentConnectionProvider = $agentConnection->provider ?? null;
        }
        $agentMandateListItem->canBeRevoked = $agentMandate->status === AgentMandate::STATUS_ACTIVE;
        return $agentMandateListItem;
    }

    /**
     * The kind of a stored row: the order of a scheduled task, a permission of one, or a standing mandate.
     *
     * @param AgentMandate $agentMandate
     * @return string
     */
    public static function findKindOfMandate(AgentMandate $agentMandate): string
    {
        if (!$agentMandate->isScheduleBound()) {
            return self::KIND_STANDING;
        }
        return $agentMandate->isOrderRow() ? self::KIND_ORDER : self::KIND_PERMISSION;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic((string)($this->mandate->id ?? spl_object_id($this)));
    }
}
