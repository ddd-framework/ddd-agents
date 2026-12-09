<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;

/**
 * The outcome line of a step on the owner's explicit request (since the permissions release): "Sent through
 * <owner>'s Google account to a.huber@… · 1 attachment". In a conversation others read this line is all they see of
 * the step: no mail text, nothing of the owner's mailbox. The owner reads "your account", everybody else the owner's
 * name (the component compares the viewer with {@see $ownerAccountId}). Written by the connection gate only, after
 * the step ran; never by the model. Read-only.
 */
class ConnectionStepOutcomeConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'ConnectionStepOutcome';

    public const string OWNER_CONTROL = 'none (one outcome line)';

    public const string SUMMARY = 'One line that a step ran through the owner\'s own account on his request: through whose account, to whom, how many files.';

    public const string WHEN_TO_USE = 'Written by the connection gate only, after a step on the owner\'s explicit request ran.';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    public int $connectionId = 0;

    public ?string $connectionName = null;

    /** @var string|null The provider of the account (GOOGLE, MICROSOFT, IMAP, …): the "Google account" of the line */
    public ?string $provider = null;

    public string $capability = '';

    /** @var string The operation that ran (SEND, CREATE, DRAFT) */
    public string $operation = '';

    /** @var int|null The connection's owner, on whose request it ran */
    public ?int $ownerAccountId = null;

    public ?string $ownerLabel = null;

    /** @var string[] Whom it reaches (addresses), at most ten */
    public array $targets = [];

    /** @var int How many files went with it */
    public int $attachmentCount = 0;

    public static function forOperation(AgentConnectionOperation $agentConnectionOperation, ?string $ownerLabel): static
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $outcomeWidget = new static();
        $outcomeWidget->connectionId = (int)$agentConnection->id;
        $outcomeWidget->connectionName = $agentConnection->getLabel();
        $outcomeWidget->provider = $agentConnection->provider ?? null;
        $outcomeWidget->capability = $agentConnectionOperation->capability;
        $outcomeWidget->operation = $agentConnectionOperation->operation;
        $outcomeWidget->ownerAccountId = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? (int)$agentConnection->accountId : null;
        $outcomeWidget->ownerLabel = $ownerLabel;
        $outcomeWidget->targets = array_values(array_slice($agentConnectionOperation->recipients, 0, 10));
        $outcomeWidget->attachmentCount = $agentConnectionOperation->stepArguments->mailDraft?->attachments?->getAttachedFiles()?->count() ?? 0;
        return $outcomeWidget;
    }

    /** The line for the model and the history: what ran, through whose account, to whom */
    public function buildOutcomeLine(): string
    {
        $verb = match ($this->operation) {
            'SEND' => 'Sent',
            'DRAFT' => 'Saved as a draft',
            default => 'Created',
        };
        $line = $verb . ' through ' . ($this->ownerLabel !== null ? $this->ownerLabel . '\'s' : 'the owner\'s') . ' own account "' . (string)$this->connectionName . '"';
        if ($this->targets !== []) {
            $line .= ' to ' . implode(', ', $this->targets);
        }
        if ($this->attachmentCount > 0) {
            $line .= ' · ' . $this->attachmentCount . ($this->attachmentCount === 1 ? ' attachment' : ' attachments');
        }
        return $line . '.';
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'connectionId' => $this->connectionId,
            'connectionName' => $this->connectionName,
            'provider' => $this->provider,
            'capability' => $this->capability,
            'operation' => $this->operation,
            'ownerAccountId' => $this->ownerAccountId,
            'ownerLabel' => $this->ownerLabel,
            'targets' => $this->targets === [] ? null : $this->targets,
            'attachmentCount' => $this->attachmentCount > 0 ? $this->attachmentCount : null,
        ]);
    }
}
