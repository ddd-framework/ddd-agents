<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\ScheduleOrders;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\Constraints\AgentMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionChatPostMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionFileWriteMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Exceptions\BadRequestException;

/**
 * One permission the agent PROPOSES for a scheduled task (the task tools' `permissions`): what the runs may do without
 * asking once the owner approves. A proposal only: it is stored as a draft row, shown to the owner from that row and
 * counts only after the owner's approval. Ids, never names: a folder by its provider id, a channel by its id.
 */
class ScheduleOrderPermissionProposal extends ValueObject
{
    public const string KIND_MAIL_SEND = 'MAIL_SEND';

    public const string KIND_FILE_WRITE = 'FILE_WRITE';

    public const string KIND_CHAT_POST = 'CHAT_POST';

    /**
     * @var string A permission of an application's own action class ({@see $actionClass}), bounded by the application's
     * constraints class of that class ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandate::CONSTRAINTS_CLASSES_OF_ACTION_CLASSES})
     * from {@see $scope} and {@see $scopeRecordId}; no connection
     */
    public const string KIND_ACTION_CLASS = 'ACTION_CLASS';

    /** @var string|null MAIL_SEND (send mail to the named addresses), FILE_WRITE (create files in one folder), CHAT_POST (post into named channels) or ACTION_CLASS (an action class of the application, e.g. answering support tickets) */
    public ?string $kind = null;

    /** @var string|null ACTION_CLASS: the application's action class (e.g. SUPPORT_REPLY) */
    public ?string $actionClass = null;

    /** @var string|null ACTION_CLASS: the scope the application's bounds take (e.g. OPEN_TICKETS_OF_THE_RUN) */
    public ?string $scope = null;

    /** @var int|null ACTION_CLASS: a record that narrows the scope (e.g. one World), null = none */
    public ?int $scopeRecordId = null;

    /**
     * @var int[] ACTION_CLASS: the records the scope is limited to, none = no such limit (e.g. the tickets of a test
     *     round); the application's bounds read them
     */
    public array $scopeRecordIds = [];

    /** @var int|null The connection the step goes through (listConnections) */
    public ?int $agentConnectionId = null;

    /** @var string[] MAIL_SEND: every address the runs may send to */
    public array $recipientAddresses = [];

    /** @var string|null FILE_WRITE: the provider's id of the folder (from listFiles/findFiles of the connected drive) */
    public ?string $folderExternalId = null;

    /** @var string|null FILE_WRITE: the folder path as the owner reads it, for the approval only */
    public ?string $folderPathLabel = null;

    /** @var bool|null FILE_WRITE: also the folders below it (default false) */
    public ?bool $includesSubfolders = null;

    /** @var bool|null FILE_WRITE: also update files there, not only create (default false) */
    public ?bool $allowsUpdates = null;

    /** @var string[] CHAT_POST: the channel ids */
    public array $channelIds = [];

    /** @var string[] CHAT_POST: the channel names, for the approval only */
    public array $channelLabels = [];

    /**
     * The proposal a permission row's typed bounds were written from (the way back of {@see toConstraints()}): what a
     * screen fills its form with when the owner changes the permissions of a task. Null for bounds of another kind.
     *
     * @param AgentMandateConstraints $constraints
     * @return static|null
     */
    public static function fromConstraints(AgentMandateConstraints $constraints): ?static
    {
        $scheduleOrderPermissionProposal = new static();
        if ($constraints instanceof ConnectionMailSendMandateConstraints) {
            $scheduleOrderPermissionProposal->kind = self::KIND_MAIL_SEND;
            $scheduleOrderPermissionProposal->agentConnectionId = $constraints->agentConnectionId;
            $scheduleOrderPermissionProposal->recipientAddresses = array_values($constraints->recipientAddresses);
            return $scheduleOrderPermissionProposal;
        }
        if ($constraints instanceof ConnectionFileWriteMandateConstraints) {
            $scheduleOrderPermissionProposal->kind = self::KIND_FILE_WRITE;
            $scheduleOrderPermissionProposal->agentConnectionId = $constraints->agentConnectionId;
            $scheduleOrderPermissionProposal->folderExternalId = $constraints->folderExternalId;
            $scheduleOrderPermissionProposal->folderPathLabel = $constraints->folderPathLabel;
            $scheduleOrderPermissionProposal->includesSubfolders = $constraints->includesSubfolders;
            $scheduleOrderPermissionProposal->allowsUpdates = in_array(ConnectionFileWriteMandateConstraints::OPERATION_UPDATE, $constraints->operations, true);
            return $scheduleOrderPermissionProposal;
        }
        if ($constraints instanceof ConnectionChatPostMandateConstraints) {
            $scheduleOrderPermissionProposal->kind = self::KIND_CHAT_POST;
            $scheduleOrderPermissionProposal->agentConnectionId = $constraints->agentConnectionId;
            $scheduleOrderPermissionProposal->channelIds = array_values($constraints->channelIds);
            $scheduleOrderPermissionProposal->channelLabels = array_values($constraints->channelLabels);
            return $scheduleOrderPermissionProposal;
        }
        return $constraints->toPermissionProposal();
    }

    /**
     * The typed bounds of the proposal.
     *
     * @param string[] $internalEmailDomains the team's mail domains (an address outside them is marked as external)
     * @return AgentMandateConstraints
     * @throws BadRequestException when the proposal misses what its kind needs
     */
    public function toConstraints(array $internalEmailDomains = []): AgentMandateConstraints
    {
        if ($this->kind === self::KIND_ACTION_CLASS) {
            return $this->buildActionClassConstraints();
        }
        $agentConnectionId = (int)($this->agentConnectionId ?? 0);
        if ($agentConnectionId <= 0) {
            throw new BadRequestException('A permission of a scheduled task names its connection (agentConnectionId from listConnections).');
        }
        return match ($this->kind) {
            self::KIND_MAIL_SEND => $this->buildMailSendConstraints($agentConnectionId, $internalEmailDomains),
            self::KIND_FILE_WRITE => $this->buildFileWriteConstraints($agentConnectionId),
            self::KIND_CHAT_POST => $this->buildChatPostConstraints($agentConnectionId),
            default => throw new BadRequestException('A permission of a scheduled task is MAIL_SEND, FILE_WRITE, CHAT_POST or ACTION_CLASS.'),
        };
    }

    /**
     * @param string[] $internalEmailDomains
     */
    protected function buildMailSendConstraints(int $agentConnectionId, array $internalEmailDomains): AgentMandateConstraints
    {
        $recipientAddresses = AgentMandateConstraints::normalizeList($this->recipientAddresses, true);
        if ($recipientAddresses === []) {
            throw new BadRequestException('A MAIL_SEND permission names every address the runs may send to (recipientAddresses).');
        }
        $internalEmailDomains = array_map('mb_strtolower', $internalEmailDomains);
        $containsExternalRecipients = false;
        foreach ($recipientAddresses as $recipientAddress) {
            if (!str_contains($recipientAddress, '@')) {
                throw new BadRequestException('"' . $recipientAddress . '" is no mail address.');
            }
            if (!in_array(substr((string)strrchr($recipientAddress, '@'), 1), $internalEmailDomains, true)) {
                $containsExternalRecipients = true;
            }
        }
        return ConnectionMailSendMandateConstraints::create($agentConnectionId, $recipientAddresses, $containsExternalRecipients);
    }

    protected function buildFileWriteConstraints(int $agentConnectionId): AgentMandateConstraints
    {
        $folderExternalId = trim((string)($this->folderExternalId ?? ''));
        if ($folderExternalId === '' || in_array($folderExternalId, ['root', 'my-drive'], true)) {
            throw new BadRequestException('A FILE_WRITE permission names ONE folder by its id (folderExternalId) — never the whole drive.');
        }
        $operations = [ConnectionFileWriteMandateConstraints::OPERATION_CREATE];
        if ($this->allowsUpdates === true) {
            $operations[] = ConnectionFileWriteMandateConstraints::OPERATION_UPDATE;
        }
        return ConnectionFileWriteMandateConstraints::create(
            $agentConnectionId,
            $folderExternalId,
            $operations,
            $this->includesSubfolders === true,
            null,
            $this->folderPathLabel
        );
    }

    /**
     * The bounds of an application's action class: its constraints class builds itself from the proposal.
     *
     * @throws BadRequestException when the application names no constraints class for the action class
     */
    protected function buildActionClassConstraints(): AgentMandateConstraints
    {
        $actionClass = trim((string)($this->actionClass ?? ''));
        $constraintsClass = $actionClass !== '' ? AgentMandate::findConstraintsClassOfActionClass($actionClass) : null;
        if ($constraintsClass === null) {
            throw new BadRequestException('An ACTION_CLASS permission names an action class this application bounds for scheduled tasks (actionClass), not "' . $actionClass . '".');
        }
        return $constraintsClass::fromPermissionProposal($this);
    }

    protected function buildChatPostConstraints(int $agentConnectionId): AgentMandateConstraints
    {
        $channelIds = AgentMandateConstraints::normalizeList($this->channelIds);
        if ($channelIds === []) {
            throw new BadRequestException('A CHAT_POST permission names the channel ids the runs may post into (channelIds).');
        }
        return ConnectionChatPostMandateConstraints::create($agentConnectionId, $channelIds, $this->channelLabels);
    }
}
