<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;

/**
 * "Berechtigung · Hier nicht freigegeben" (since the permissions release): a step through a connection was refused
 * here for a permission reason (the connection is not released to the place, the release caps the capability, a
 * personal account is capped in a space). Written by the connection gate only, never by the model, from the explainer
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService::explain()}): the connection, the
 * place, the chain of the three limits (the connection's level, the release of the place, the application's ceiling;
 * each "enough" or "stops"), the connection "for the agent" that may act there, and the ways out:
 * - "once through my own account" ({@see $offersOwnerRequest}) only for the connection's owner (the acting account of
 *   the refused step owns the personal connection, its switch "on your explicit request" is on, the step creates or
 *   sends something new). The component shows it only to {@see $ownerAccountId}; its click posts the owner's own
 *   message, which is the request ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperation::isOwnerRequestCandidate()});
 * - "from the agent's account" when a connection "for the agent" may act there ({@see $agentConnection}): the click
 *   posts the person's message naming that connection;
 * - "view the permission": the deep link into the profile at the row that stops ({@see $permissionLink}).
 *
 * In a chat thread (Slack) the row is not shown to anyone: the thread gets the same facts as a message with buttons
 * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionChatPermissionCardsService}), keyed by {@see $cardToken};
 * with {@see KIND_OWNER_REQUEST_OFFER} only the owner gets an ephemeral offer.
 */
class ConnectionPermissionRefusalConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'ConnectionPermissionRefusal';

    public const string SUMMARY = 'Why a step through a connection was refused here: the three limits (connection, release, application), the agent\'s own account that may act there, and the ways out.';

    public const string WHEN_TO_USE = 'Written by the connection gate only, when a step is refused for a permission reason in a place others share.';

    public const string OWNER_CONTROL = 'buttons (once through the owner\'s own account — the owner only; through the agent\'s account; view the permission)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var string The refusal with its chain and ways out */
    public const string KIND_REFUSAL = 'REFUSAL';

    /** @var string Only the offer to the owner: no connection may act here, the owner may ask for the one step himself */
    public const string KIND_OWNER_REQUEST_OFFER = 'OWNER_REQUEST_OFFER';

    /** @var string REFUSAL or OWNER_REQUEST_OFFER */
    public string $kind = self::KIND_REFUSAL;

    /** @var string A random key of this refusal (32 hex): the buttons of its chat card carry it, never an id */
    public string $cardToken = '';

    /** @var int The refused connection */
    public int $connectionId = 0;

    /** @var string|null The connection's name as its owner knows it */
    public ?string $connectionName = null;

    /** @var string|null The connection's address (the mailbox) */
    public ?string $connectionAddress = null;

    /** @var string|null The connection's provider (GOOGLE, IMAP, …) */
    public ?string $provider = null;

    /** @var string The capability of the step (MAIL, CALENDAR, CONTACTS, FILES, CHAT) */
    public string $capability = '';

    /** @var string|null The step's operation (SEND, CREATE, DRAFT, READ, …) */
    public ?string $operation = null;

    /** @var string|null The level the step needs */
    public ?string $neededLevel = null;

    /** @var string|null The level that holds here now */
    public ?string $effectiveLevel = null;

    /** @var string|null The place's key in the profile (`space-<id>`) */
    public ?string $placeKey = null;

    /** @var int|null The agent space of the place */
    public ?int $placeAgentSpaceId = null;

    /** @var string|null The place as people know it (the space's name) */
    public ?string $placeLabel = null;

    /** @var array[] The three limits in the gate's order, each `{kind, level, isEnough, reasonKind?, detail?}` */
    public array $limits = [];

    /** @var string|null The limit that stops (CONNECTION_LEVEL, RELEASE, APPLICATION_CEILING) */
    public ?string $stoppingLimitKind = null;

    /** @var int|null The connection's owner (a personal connection); null for a system connection */
    public ?int $ownerAccountId = null;

    /** @var string|null The owner as people know them */
    public ?string $ownerLabel = null;

    /** @var int|null The account whose step was refused (who asked) */
    public ?int $askerAccountId = null;

    /** @var bool The owner may ask for this one step himself ("once through my own account"); shown to the owner only */
    public bool $offersOwnerRequest = false;

    /** @var array|null The connection "for the agent" that may act there: `{connectionId, name, address?}` */
    public ?array $agentConnection = null;

    /** @var string|null The level a release to the place would need (the smallest that is enough), for "ask the owner" */
    public ?string $releaseLevel = null;

    /** @var string|null The deep link into the connection's profile at the row that stops */
    public ?string $permissionLink = null;

    /**
     * The refusal from the explainer's facts. `$offersOwnerRequest` is decided by the gate (owner, switch, operation);
     * the connection "for the agent" and the release level are read from the explanation's ways out.
     */
    public static function fromExplanation(
        AgentConnectionPermissionExplanation $explanation,
        AgentConnection $agentConnection,
        ?string $operation,
        int $askerAccountId,
        bool $offersOwnerRequest,
        ?string $ownerLabel,
        ?string $permissionLink
    ): static {
        $refusalWidget = new static();
        $refusalWidget->cardToken = bin2hex(random_bytes(16));
        $refusalWidget->connectionId = $explanation->agentConnectionId;
        $refusalWidget->connectionName = $explanation->connectionLabel !== '' ? $explanation->connectionLabel : $agentConnection->getLabel();
        $refusalWidget->connectionAddress = $agentConnection->externalAddress ?? null;
        $refusalWidget->provider = $agentConnection->provider ?? null;
        $refusalWidget->capability = $explanation->capability;
        $refusalWidget->operation = $operation;
        $refusalWidget->neededLevel = $explanation->neededLevel;
        $refusalWidget->effectiveLevel = $explanation->effectiveLevel;
        $refusalWidget->placeKey = $explanation->placeKey;
        $refusalWidget->placeAgentSpaceId = $explanation->agentSpaceId;
        $refusalWidget->placeLabel = $explanation->placeLabel;
        foreach ($explanation->limits->getElements() as $permissionLimit) {
            $refusalWidget->limits[] = static::withoutNullWidgetFields([
                'kind' => $permissionLimit->kind,
                'level' => $permissionLimit->level,
                'isEnough' => $permissionLimit->isEnough,
                'reasonKind' => $permissionLimit->reasonKind,
                'detail' => $permissionLimit->detail,
            ]);
        }
        $refusalWidget->stoppingLimitKind = $explanation->stoppingLimitKind;
        $refusalWidget->ownerAccountId = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? (int)$agentConnection->accountId : null;
        $refusalWidget->ownerLabel = $refusalWidget->ownerAccountId !== null ? ($ownerLabel ?? $explanation->changeableByLabel) : null;
        $refusalWidget->askerAccountId = $askerAccountId;
        $refusalWidget->offersOwnerRequest = $offersOwnerRequest && $refusalWidget->ownerAccountId === $askerAccountId;
        foreach ($explanation->waysOut->getElements() as $wayOut) {
            if ($wayOut->kind === AgentConnectionPermissionWayOut::KIND_USE_AGENT_CONNECTION && $wayOut->agentConnectionId !== null && $refusalWidget->agentConnection === null) {
                $refusalWidget->agentConnection = static::withoutNullWidgetFields([
                    'connectionId' => $wayOut->agentConnectionId,
                    'name' => $wayOut->connectionLabel,
                    'address' => $wayOut->connectionAddress,
                ]);
            }
            if (($wayOut->kind === AgentConnectionPermissionWayOut::KIND_RELEASE || $wayOut->kind === AgentConnectionPermissionWayOut::KIND_ASK_OWNER) && $wayOut->level !== null) {
                $refusalWidget->releaseLevel = $wayOut->level;
            }
        }
        $refusalWidget->releaseLevel ??= $explanation->neededLevel;
        $refusalWidget->permissionLink = $permissionLink;
        return $refusalWidget;
    }

    /** Turns the refusal into the owner-only offer (no connection may act here; the owner may ask for the step himself) */
    public function asOwnerRequestOffer(): static
    {
        $this->kind = self::KIND_OWNER_REQUEST_OFFER;
        return $this;
    }

    /** Whether the refusal was the acting owner's own step (the person who asked owns the connection) */
    public function isAskedByOwner(): bool
    {
        return $this->ownerAccountId !== null && $this->askerAccountId === $this->ownerAccountId;
    }

    /**
     * Whether the refused step sends something (a mail, a chat post): only then do the ways out say "send it"; every
     * other step (a calendar entry, a contact, a file, a draft) is worded neutrally ("do it")
     */
    public function isSendStep(): bool
    {
        return $this->operation === AgentConnectionAction::OPERATION_SEND;
    }

    /** The connection "for the agent" that may act there, or null */
    public function findAgentConnectionId(): ?int
    {
        $agentConnectionId = $this->agentConnection['connectionId'] ?? null;
        return is_int($agentConnectionId) && $agentConnectionId > 0 ? $agentConnectionId : null;
    }

    /** The name of the connection "for the agent" that may act there, or null */
    public function findAgentConnectionName(): ?string
    {
        $agentConnectionName = $this->agentConnection['name'] ?? null;
        return is_string($agentConnectionName) && $agentConnectionName !== '' ? $agentConnectionName : null;
    }

    /** The release level the stopping limit allows now (the release row of the chain), or OFF */
    public function findReleaseLevelBefore(): string
    {
        foreach ($this->limits as $limit) {
            if (($limit['kind'] ?? null) === AgentConnectionPermissionLimit::KIND_RELEASE) {
                return (string)($limit['level'] ?? 'OFF');
            }
        }
        return 'OFF';
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'kind' => $this->kind,
            'cardToken' => $this->cardToken,
            'connectionId' => $this->connectionId,
            'connectionName' => $this->connectionName,
            'connectionAddress' => $this->connectionAddress,
            'provider' => $this->provider,
            'capability' => $this->capability,
            'operation' => $this->operation,
            'neededLevel' => $this->neededLevel,
            'effectiveLevel' => $this->effectiveLevel,
            'placeKey' => $this->placeKey,
            'placeAgentSpaceId' => $this->placeAgentSpaceId,
            'placeLabel' => $this->placeLabel,
            'limits' => $this->limits === [] ? null : $this->limits,
            'stoppingLimitKind' => $this->stoppingLimitKind,
            'ownerAccountId' => $this->ownerAccountId,
            'ownerLabel' => $this->ownerLabel,
            'askerAccountId' => $this->askerAccountId,
            'offersOwnerRequest' => $this->offersOwnerRequest,
            'agentConnection' => $this->agentConnection,
            'releaseLevel' => $this->releaseLevel,
            'permissionLink' => $this->permissionLink,
        ]);
    }
}
