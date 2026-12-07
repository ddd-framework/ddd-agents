<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One received event that no worker gets: why, which event type, which workspace. For the log line of the inbound
 * dispatch ({@see describe()}); it carries no message text and no user content.
 */
class AgentConnectionDroppedInbound extends ValueObject
{
    /** @var string The adapter parsed the event as IGNORED (`ignoredReason` says why) */
    public const string REASON_IGNORED = 'IGNORED';
    /** @var string No system connection of the provider belongs to the event's workspace (none, or a foreign team) */
    public const string REASON_NO_SYSTEM_CONNECTION = 'NO_SYSTEM_CONNECTION';
    /** @var string The Socket Mode envelope is of a type the loop does not hand on */
    public const string REASON_ENVELOPE_TYPE_NOT_HANDLED = 'ENVELOPE_TYPE_NOT_HANDLED';

    /** @var int The longest event type and workspace id a line shows */
    public const int MAXIMUM_NAME_LENGTH = 64;

    public string $provider = '';
    /** @var string REASON_* */
    public string $reason = '';
    /** @var string|null REASON_IGNORED: the adapter's reason (`AgentConnectionInbound::IGNORED_*`) */
    public ?string $ignoredReason = null;
    /** @var string The provider's event type (`app_mention`, `message:message_changed`, `block_actions`) */
    public string $eventType = '';
    /** @var string|null The workspace the event names (Slack team id) */
    public ?string $externalAccountId = null;

    public static function ofInbound(string $provider, string $reason, AgentConnectionInbound $inbound): static
    {
        $agentConnectionDroppedInbound = new static();
        $agentConnectionDroppedInbound->provider = $provider;
        $agentConnectionDroppedInbound->reason = $reason;
        $agentConnectionDroppedInbound->ignoredReason = $reason === static::REASON_IGNORED ? $inbound->ignoredReason : null;
        $agentConnectionDroppedInbound->eventType = $inbound->providerEventType;
        $agentConnectionDroppedInbound->externalAccountId = $inbound->externalAccountId;
        return $agentConnectionDroppedInbound;
    }

    /**
     * `Dropped SLACK event message:message_changed: IGNORED (SUBTYPE), workspace T123`. The event type and workspace id
     * come from the provider: kept to letters, digits, `_`, `.`, `:` and `-`, cut at {@see MAXIMUM_NAME_LENGTH}.
     */
    public function describe(): string
    {
        $eventType = static::toLogName($this->eventType);
        $line = 'Dropped ' . static::toLogName($this->provider) . ' event ' . ($eventType !== '' ? $eventType : 'unknown') . ': ' . $this->reason;
        if ($this->ignoredReason !== null && $this->ignoredReason !== '') {
            $line .= ' (' . static::toLogName($this->ignoredReason) . ')';
        }
        $externalAccountId = static::toLogName((string)$this->externalAccountId);
        return $line . ($externalAccountId !== '' ? ', workspace ' . $externalAccountId : ', no workspace');
    }

    protected static function toLogName(string $name): string
    {
        return mb_substr((string)preg_replace('/[^A-Za-z0-9_.:\-]/', '', $name), 0, static::MAXIMUM_NAME_LENGTH);
    }
}
