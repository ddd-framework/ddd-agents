<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Throwable;

/**
 * One received event that no worker gets: why, which event type, which workspace, and what the dispatch looked for. For
 * the log line of the inbound dispatch ({@see describe()}), the issues log warning and the list of recent drops
 * (`app:agent:connections:inbound-drops`); it carries no message text and no user content.
 *
 * Every drop is kept in the list of recent drops with its {@see $level}: `warning` for a drop that may have cost a
 * person's message ({@see isReportedAsWarning()}; also a WARNING of the issues log), `debug` for the rest (a bot's or
 * the agent's own message, a housekeeping subtype, an event no person writes). The author facts ({@see $hasBotId},
 * {@see $appId}, {@see $hasUser}, {@see $isOwnApp}, {@see $isOwnBotUser}, {@see $subtype}) say who posted it without
 * naming the author.
 */
class AgentConnectionDroppedInbound extends ValueObject
{
    /** @var string The adapter parsed the event as IGNORED (`ignoredReason` says why) */
    public const string REASON_IGNORED = 'IGNORED';
    /** @var string No system connection of the provider belongs to the event's workspace (none, or a foreign team) */
    public const string REASON_NO_SYSTEM_CONNECTION = 'NO_SYSTEM_CONNECTION';
    /** @var string The Socket Mode envelope is of a type the loop does not hand on */
    public const string REASON_ENVELOPE_TYPE_NOT_HANDLED = 'ENVELOPE_TYPE_NOT_HANDLED';

    /** @var string The drop may have cost a person's message: a WARNING of the issues log, kept before debug drops */
    public const string LEVEL_WARNING = 'warning';
    /** @var string Any other drop: kept in the list of recent drops only */
    public const string LEVEL_DEBUG = 'debug';

    /** @var int The longest event type and workspace id a line shows */
    public const int MAXIMUM_NAME_LENGTH = 64;

    /**
     * @var string[] The adapter's reasons whose drop is a WARNING (a person's message may be lost);
     * `BOT_MESSAGE_WITH_PERSON` only in records written by 0.40.1 (the adapter no longer drops such a message)
     */
    public const array REPORTED_IGNORED_REASONS = [
        AgentConnectionInbound::IGNORED_SUBTYPE,
        AgentConnectionInbound::IGNORED_NO_USER,
        AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED,
        AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON,
    ];

    /**
     * @var string[] The message subtypes whose SUBTYPE drop is level `debug` (listed, no warning): housekeeping that carries no new message
     * of a person (an edit or a link unfurl, a deletion, the reply note on a parent, joins and leaves, topic, purpose,
     * name, archive, pins, posting rights, a reminder, an EKM placeholder). Any other subtype the adapter does not read
     * (`me_message`, `file_share` or `thread_broadcast` when not read, a subtype Slack adds later) still warns. Read
     * through `static::` ({@see isUnreportedMessageSubtype()}); a host reports another set through the protected
     * `AgentConnectionInboundDispatchService::isDroppedInboundReportedAsWarning()`.
     */
    public const array UNREPORTED_MESSAGE_SUBTYPES = [
        'message_changed',
        'message_deleted',
        'message_replied',
        'channel_join',
        'channel_leave',
        'group_join',
        'group_leave',
        'channel_topic',
        'channel_purpose',
        'channel_name',
        'channel_archive',
        'channel_unarchive',
        'group_topic',
        'group_purpose',
        'group_name',
        'group_archive',
        'group_unarchive',
        'channel_posting_permissions',
        'pinned_item',
        'unpinned_item',
        'ekm_access_denied',
        'reminder_add',
    ];

    /** @var string[] The event types whose every other drop is a WARNING too (unless a bot or the agent wrote them) */
    public const array REPORTED_EVENT_TYPES = ['message', 'app_mention'];

    public string $provider = '';
    /** @var string REASON_* */
    public string $reason = '';
    /** @var string|null REASON_IGNORED: the adapter's reason (`AgentConnectionInbound::IGNORED_*`) */
    public ?string $ignoredReason = null;
    /** @var string The provider's event type (`app_mention`, `message:message_changed`, `block_actions`) */
    public string $eventType = '';
    /** @var string|null The workspace the event names (Slack team id) */
    public ?string $externalAccountId = null;
    /** @var string|null The app the delivery was sent to (Slack `api_app_id`) */
    public ?string $providerAppId = null;
    /** @var string|null How the event arrived: `EVENTS_API` (the HTTPS route) or `SOCKET_MODE`; null when the caller did not say */
    public ?string $inboundMode = null;
    /** @var string|null The inbound mode the configuration of the provider names (`inboundMode` of the adapter) */
    public ?string $configuredInboundMode = null;
    /** @var string|null The stage the connections are matched against (`AgentConnectionsConfiguration::getCurrentStage()`) */
    public ?string $stage = null;
    /** @var string|null The stage of Core's stage files in this process (`Config::getStage()`); differs when the process reads another variable */
    public ?string $configStage = null;
    /** @var string[] The keys the system connection was looked up by (`provider=SLACK`, `environment=prod`, …); empty for an IGNORED event */
    public array $lookupKeys = [];
    /** @var string[] NO_SYSTEM_CONNECTION: the workspaces of the system connections of this stage and provider (none = no such connection) */
    public array $candidateExternalAccountIds = [];
    /** @var bool A bot or the agent itself wrote the event ({@see AgentConnectionInbound::$isAuthoredByBotOrAgent}) */
    public bool $isAuthoredByBotOrAgent = false;
    /** @var string|null LEVEL_*: set by the dispatch; null = derived from {@see isReportedAsWarning()} when kept */
    public ?string $level = null;
    /** @var bool The event carries a `bot_id` (posted through an app) */
    public bool $hasBotId = false;
    /** @var string|null The app the event was posted through (Slack `app_id`); compare with {@see $providerAppId} */
    public ?string $appId = null;
    /** @var bool The event names a user as its author (the id itself is never kept) */
    public bool $hasUser = false;
    /** @var bool The event was posted through the app the delivery was sent to (the agent's app) */
    public bool $isOwnApp = false;
    /** @var bool The event's user is the agent's own bot user (`authorizations` of the delivery) */
    public bool $isOwnBotUser = false;
    /** @var string|null The provider's subtype of the event as sent (`bot_message`, `message_changed`), also when the adapter dropped it for another reason */
    public ?string $subtype = null;
    /** @var DateTime|null When the dispatch dropped it */
    public ?DateTime $droppedAt = null;

    public static function ofInbound(string $provider, string $reason, AgentConnectionInbound $inbound): static
    {
        $agentConnectionDroppedInbound = new static();
        $agentConnectionDroppedInbound->provider = $provider;
        $agentConnectionDroppedInbound->reason = $reason;
        $agentConnectionDroppedInbound->ignoredReason = $reason === static::REASON_IGNORED ? $inbound->ignoredReason : null;
        $agentConnectionDroppedInbound->eventType = $inbound->providerEventType;
        $agentConnectionDroppedInbound->externalAccountId = $inbound->externalAccountId;
        $agentConnectionDroppedInbound->providerAppId = $inbound->providerAppId;
        $agentConnectionDroppedInbound->isAuthoredByBotOrAgent = $inbound->isAuthoredByBotOrAgent;
        $agentConnectionDroppedInbound->hasBotId = $inbound->hasBotId;
        $agentConnectionDroppedInbound->appId = $inbound->authorAppId;
        $agentConnectionDroppedInbound->hasUser = $inbound->externalUserId !== null;
        $agentConnectionDroppedInbound->isOwnApp = $inbound->authorAppId !== null && $inbound->authorAppId === $inbound->providerAppId;
        $agentConnectionDroppedInbound->isOwnBotUser = $inbound->externalUserId !== null && $inbound->agentUserId !== null
            && $inbound->externalUserId === $inbound->agentUserId;
        $agentConnectionDroppedInbound->subtype = $inbound->providerEventSubtype;
        $agentConnectionDroppedInbound->droppedAt = new DateTime();
        return $agentConnectionDroppedInbound;
    }

    /** The object itself: two equal drops of one delivery are two drops, and the order counts */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }

    /** The level of the drop: {@see $level} when set, else derived from {@see isReportedAsWarning()} */
    public function getLevel(): string
    {
        if ($this->level === static::LEVEL_WARNING || $this->level === static::LEVEL_DEBUG) {
            return $this->level;
        }
        return $this->isReportedAsWarning() ? static::LEVEL_WARNING : static::LEVEL_DEBUG;
    }

    /** The provider's event type without its subtype (`message` of `message:message_changed`) */
    public function getBaseEventType(): string
    {
        return explode(':', $this->eventType, 2)[0];
    }

    /** The subtype the event type carries (`message_changed` of `message:message_changed`), else null */
    public function getEventSubtype(): ?string
    {
        $eventTypeParts = explode(':', $this->eventType, 2);
        return isset($eventTypeParts[1]) && $eventTypeParts[1] !== '' ? $eventTypeParts[1] : null;
    }

    /** Whether the event's subtype is housekeeping that carries no new message of a person ({@see UNREPORTED_MESSAGE_SUBTYPES}) */
    public function isUnreportedMessageSubtype(): bool
    {
        $eventSubtype = $this->getEventSubtype();
        return $eventSubtype !== null && in_array($eventSubtype, static::UNREPORTED_MESSAGE_SUBTYPES, true);
    }

    /**
     * Whether the drop may have cost a person's message, so it is a WARNING: always for a record of 0.40.1 with the
     * reason `BOT_MESSAGE_WITH_PERSON` (since 0.40.2 such a message is read, never dropped); never for a bot's or the
     * agent's own message, nor for a
     * SUBTYPE drop of a housekeeping subtype ({@see isUnreportedMessageSubtype()}); always for NO_SYSTEM_CONNECTION and
     * for the adapter's reasons {@see REPORTED_IGNORED_REASONS}; else for a `message` or `app_mention` event.
     */
    public function isReportedAsWarning(): bool
    {
        if ($this->ignoredReason === AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON) {
            return true;
        }
        if ($this->isAuthoredByBotOrAgent || $this->ignoredReason === AgentConnectionInbound::IGNORED_BOT_MESSAGE) {
            return false;
        }
        if ($this->reason === static::REASON_NO_SYSTEM_CONNECTION) {
            return true;
        }
        if ($this->reason === static::REASON_IGNORED && $this->ignoredReason === AgentConnectionInbound::IGNORED_SUBTYPE
            && $this->isUnreportedMessageSubtype()) {
            return false;
        }
        if ($this->reason === static::REASON_IGNORED && in_array($this->ignoredReason, static::REPORTED_IGNORED_REASONS, true)) {
            return true;
        }
        return in_array($this->getBaseEventType(), static::REPORTED_EVENT_TYPES, true);
    }

    /**
     * What tells two drops apart for the issues log's error group and its rate limit: reason, adapter reason and
     * workspace (never an id of the moment), so one cause in one workspace is one group. A `BOT_MESSAGE_WITH_PERSON`
     * drop (a record of 0.40.1 only) adds the app it was posted through ({@see $appId}, `none` without one): one chatty app is one group and never
     * hides the warning of another app.
     */
    public function buildIssuesGroupKey(): string
    {
        $groupKeyParts = [
            static::toLogName($this->provider),
            $this->reason,
            static::toLogName((string)$this->ignoredReason),
            static::toLogName((string)$this->externalAccountId),
        ];
        if ($this->ignoredReason === AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON) {
            $groupKeyParts[] = 'app=' . ($this->appId !== null && static::toLogName($this->appId) !== '' ? static::toLogName($this->appId) : 'none');
        }
        return implode('|', $groupKeyParts);
    }

    /**
     * The drop as a storage and wire document (the list of recent drops, `--format=json`): names and keys only, never
     * text or user content
     *
     * @return array<string, mixed>
     */
    public function toStoredArray(): array
    {
        return [
            'droppedAt' => $this->droppedAt?->format('Y-m-d H:i:s'),
            'level' => $this->getLevel(),
            'provider' => static::toLogName($this->provider),
            'reason' => $this->reason,
            'ignoredReason' => $this->ignoredReason !== null ? static::toLogName($this->ignoredReason) : null,
            'eventType' => static::toLogName($this->getBaseEventType()),
            'eventSubtype' => $this->getEventSubtype() !== null ? static::toLogName((string)$this->getEventSubtype()) : null,
            'externalAccountId' => $this->externalAccountId !== null ? static::toLogName($this->externalAccountId) : null,
            'providerAppId' => $this->providerAppId !== null ? static::toLogName($this->providerAppId) : null,
            'inboundMode' => $this->inboundMode,
            'configuredInboundMode' => $this->configuredInboundMode !== null ? static::toLogName($this->configuredInboundMode) : null,
            'stage' => $this->stage !== null ? static::toLogName($this->stage) : null,
            'configStage' => $this->configStage !== null ? static::toLogName($this->configStage) : null,
            'lookupKeys' => array_values(array_map(static::toLogKey(...), $this->lookupKeys)),
            'candidateExternalAccountIds' => array_values(array_map(static::toLogName(...), $this->candidateExternalAccountIds)),
            'hasBotId' => $this->hasBotId,
            'appId' => $this->appId !== null ? static::toLogName($this->appId) : null,
            'hasUser' => $this->hasUser,
            'isOwnApp' => $this->isOwnApp,
            'isOwnBotUser' => $this->isOwnBotUser,
            'subtype' => $this->subtype !== null ? static::toLogName($this->subtype) : null,
        ];
    }

    /** @param array<string, mixed> $storedDrop a document of {@see toStoredArray()} */
    public static function fromStoredArray(array $storedDrop): static
    {
        $agentConnectionDroppedInbound = new static();
        $agentConnectionDroppedInbound->provider = (string)($storedDrop['provider'] ?? '');
        $agentConnectionDroppedInbound->reason = (string)($storedDrop['reason'] ?? '');
        $agentConnectionDroppedInbound->ignoredReason = static::readStoredString($storedDrop, 'ignoredReason');
        $eventSubtype = static::readStoredString($storedDrop, 'eventSubtype');
        $agentConnectionDroppedInbound->eventType = (string)($storedDrop['eventType'] ?? '') . ($eventSubtype !== null ? ':' . $eventSubtype : '');
        $agentConnectionDroppedInbound->externalAccountId = static::readStoredString($storedDrop, 'externalAccountId');
        $agentConnectionDroppedInbound->providerAppId = static::readStoredString($storedDrop, 'providerAppId');
        $agentConnectionDroppedInbound->inboundMode = static::readStoredString($storedDrop, 'inboundMode');
        $agentConnectionDroppedInbound->configuredInboundMode = static::readStoredString($storedDrop, 'configuredInboundMode');
        $agentConnectionDroppedInbound->stage = static::readStoredString($storedDrop, 'stage');
        $agentConnectionDroppedInbound->configStage = static::readStoredString($storedDrop, 'configStage');
        $agentConnectionDroppedInbound->lookupKeys = array_values(array_map('strval', is_array($storedDrop['lookupKeys'] ?? null) ? $storedDrop['lookupKeys'] : []));
        $agentConnectionDroppedInbound->candidateExternalAccountIds = array_values(array_map('strval', is_array($storedDrop['candidateExternalAccountIds'] ?? null) ? $storedDrop['candidateExternalAccountIds'] : []));
        // a document written before levels existed was a warning: only warnings were kept then
        $storedLevel = static::readStoredString($storedDrop, 'level');
        $agentConnectionDroppedInbound->level = in_array($storedLevel, [static::LEVEL_WARNING, static::LEVEL_DEBUG], true) ? $storedLevel : static::LEVEL_WARNING;
        $agentConnectionDroppedInbound->hasBotId = ($storedDrop['hasBotId'] ?? false) === true;
        $agentConnectionDroppedInbound->appId = static::readStoredString($storedDrop, 'appId');
        $agentConnectionDroppedInbound->hasUser = ($storedDrop['hasUser'] ?? false) === true;
        $agentConnectionDroppedInbound->isOwnApp = ($storedDrop['isOwnApp'] ?? false) === true;
        $agentConnectionDroppedInbound->isOwnBotUser = ($storedDrop['isOwnBotUser'] ?? false) === true;
        $agentConnectionDroppedInbound->subtype = static::readStoredString($storedDrop, 'subtype');
        $droppedAt = static::readStoredString($storedDrop, 'droppedAt');
        if ($droppedAt !== null) {
            try {
                $agentConnectionDroppedInbound->droppedAt = DateTime::fromString($droppedAt);
            } catch (Throwable) {
                $agentConnectionDroppedInbound->droppedAt = null;
            }
        }
        return $agentConnectionDroppedInbound;
    }

    /** @param array<string, mixed> $storedDrop */
    protected static function readStoredString(array $storedDrop, string $key): ?string
    {
        $value = $storedDrop[$key] ?? null;
        return is_scalar($value) && (string)$value !== '' ? (string)$value : null;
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

    /** A lookup key (`environment=prod`, `status!=REVOKED`): like a name, with `=`, `!` and `,` kept */
    protected static function toLogKey(string $lookupKey): string
    {
        return mb_substr((string)preg_replace('/[^A-Za-z0-9_.:\-=!,]/', '', $lookupKey), 0, static::MAXIMUM_NAME_LENGTH * 2);
    }
}
