<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * The state of agent connections, read LIVE by the component (the one connection widget that is no snapshot): the
 * block names only the connections, why it was written and for which capability; the component reads name, provider,
 * status, levels per capability, the lower-level note and the last error through the conversation's connection read
 * (`GET …/{aiConversationId}/connections`, `AgentConversationConnectionsTrait`), as the viewer reaches them in the
 * conversation's space.
 *
 * Written by a tool only, never by the model:
 * - by the connection gate where a connection blocks a step (`reason` EXPIRED, GRANT_REVOKED, PAUSED, ERROR, REVOKED), once per owner
 *   message, in place of a refusal text the model rewords: the owner sees the state, "Reconnect" (the host's
 *   `reconnectConnection` hook) and "Settings" (the host's `openConnectionSettings` hook);
 * - by `showConnections` as the overview of every connection usable here (no `reason`).
 *
 * After a reconnect the owner started on this widget the component reads the state again and, once the connection is
 * connected, posts {@see RECONNECTED_SENTENCE} as the owner's widget click: the agent continues the step. The sentence
 * is a stored contract pinned by `connection-status-widget-contract.json`; never reword it.
 */
class ConnectionStatusConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'ConnectionStatus';

    public const string SUMMARY = 'The live state of agent connections — connected, expired, paused, failing or disconnected, with the levels per capability — with reconnect and settings buttons.';

    public const string WHEN_TO_USE = 'Written by a tool only: by the connection gate where a connection blocks a step (expired, paused, failing), and by showConnections as the overview of the connections usable here.';

    public const string OWNER_CONTROL = 'buttons (reconnect, settings)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var string The access ended (a grant without a refresh token, a password change): reconnect */
    public const string REASON_EXPIRED = 'EXPIRED';

    /** @var string The provider refused to renew the grant (`AgentConnection::STATUS_GRANT_REVOKED`): reconnect */
    public const string REASON_GRANT_REVOKED = 'GRANT_REVOKED';

    /** @var string A person paused the connection: nothing is read or written until it is resumed */
    public const string REASON_PAUSED = 'PAUSED';

    /** @var string The provider failed repeatedly (also a connection paused by its provider's errors): the last error is shown */
    public const string REASON_ERROR = 'ERROR';

    /** @var string The connection was disconnected: a reconnect is a new connect */
    public const string REASON_REVOKED = 'REVOKED';

    /** @var string[] */
    public const array REASONS = [self::REASON_EXPIRED, self::REASON_GRANT_REVOKED, self::REASON_PAUSED, self::REASON_ERROR, self::REASON_REVOKED];

    /** @var int The most connections one widget names */
    public const int MAX_CONNECTIONS = 20;

    /**
     * @var string The owner's widget click after a reconnect started on this widget completed (`%d` = the connection's
     *     id). A stored contract (`connection-status-widget-contract.json`).
     */
    public const string RECONNECTED_SENTENCE = 'User reconnected the connection %d on the ConnectionStatus widget.';

    /** @var string The pattern of {@see RECONNECTED_SENTENCE}; group 1 is the connection's id */
    public const string RECONNECTED_SENTENCE_PATTERN = '/^User reconnected the connection (\d+) on the ConnectionStatus widget\.$/';

    /** @var int[] The connections the widget shows, in order */
    public array $connectionIds = [];

    /** @var string|null Why the gate wrote it ({@see REASONS}); null = the overview of the connections usable here */
    public ?string $reason = null;

    /** @var string|null The capability of the blocked step (MAIL, CALENDAR, CONTACTS, FILES, CHAT); null in the overview */
    public ?string $capability = null;

    /** The state of the connection that blocked a step. */
    public static function forBlockedConnection(int $connectionId, string $reason, string $capability): static
    {
        $connectionStatusWidget = new static();
        $connectionStatusWidget->connectionIds = [$connectionId];
        $connectionStatusWidget->reason = in_array($reason, self::REASONS, true) ? $reason : self::REASON_ERROR;
        $connectionStatusWidget->capability = $capability !== '' ? $capability : null;
        return $connectionStatusWidget;
    }

    /**
     * The overview of the given connections (at most {@see MAX_CONNECTIONS}, each once, in order).
     *
     * @param int[] $connectionIds
     */
    public static function forOverview(array $connectionIds): static
    {
        $connectionStatusWidget = new static();
        $connectionStatusWidget->connectionIds = array_slice(array_values(array_unique(array_map('intval', $connectionIds))), 0, self::MAX_CONNECTIONS);
        return $connectionStatusWidget;
    }

    /** The sentence the component posts once a reconnect started on this widget completed. */
    public static function buildReconnectedSentence(int $connectionId): string
    {
        return sprintf(self::RECONNECTED_SENTENCE, $connectionId);
    }

    /** The connection a reconnected sentence names, or null for any other text. */
    public static function readReconnectedConnectionId(string $sentence): ?int
    {
        return preg_match(self::RECONNECTED_SENTENCE_PATTERN, trim($sentence), $sentenceMatch) === 1 ? (int)$sentenceMatch[1] : null;
    }

    /** Whether the widget is the overview (written by `showConnections`) rather than a blocked step's state. */
    public function isOverview(): bool
    {
        return $this->reason === null;
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'connectionIds' => array_values(array_map('intval', $this->connectionIds)),
            'reason' => $this->reason,
            'capability' => $this->capability,
        ]);
    }
}
