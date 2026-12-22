<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;

/**
 * How one account reaches one connection in one space: as its owner (mode 1), or through a release to a space it
 * works in. Carries the cap on the level and the boundaries that hold for this reach; the boundaries of the
 * connection itself always hold as well.
 */
#[Exclude]
class AgentConnectionAccess
{
    public const string KIND_OWNER = 'OWNER';
    public const string KIND_RELEASE = 'RELEASE';
    /** A chat conversation (Slack) reaching the connection it runs on: only the CHAT capability, never more */
    public const string KIND_ORIGIN_CHAT = 'ORIGIN_CHAT';
    /**
     * The owner of a personal connection asked in a conversation others read for ONE creating or sending step with it
     * ("schick das mit meinem Account"): no release, nothing that outlives the step. Only {@see $ownerRequestCapability}
     * at the connection's own level (capped by the application), and only the operations of
     * {@see OWNER_REQUEST_OPERATIONS}. Since 0.47.0.
     */
    public const string KIND_OWNER_REQUEST = 'OWNER_REQUEST';

    /** @var string[] The operations an owner's request admits: create or send something new, never a read */
    public const array OWNER_REQUEST_OPERATIONS = [AgentConnectionAction::OPERATION_DRAFT, AgentConnectionAction::OPERATION_SEND, AgentConnectionAction::OPERATION_CREATE];

    public string $kind = self::KIND_OWNER;
    public ?AgentConnectionRelease $agentConnectionRelease = null;

    /** @var string|null {@see KIND_OWNER_REQUEST}: the capability of the one step */
    public ?string $ownerRequestCapability = null;

    /** @var string|null {@see KIND_OWNER_REQUEST}: the operation of the one step */
    public ?string $ownerRequestOperation = null;

    public static function asOwner(): static
    {
        return new static();
    }

    public static function throughRelease(AgentConnectionRelease $agentConnectionRelease): static
    {
        $agentConnectionAccess = new static();
        $agentConnectionAccess->kind = self::KIND_RELEASE;
        $agentConnectionAccess->agentConnectionRelease = $agentConnectionRelease;
        return $agentConnectionAccess;
    }

    public static function asOriginChat(): static
    {
        $agentConnectionAccess = new static();
        $agentConnectionAccess->kind = self::KIND_ORIGIN_CHAT;
        return $agentConnectionAccess;
    }

    /** The owner's explicit request for one step of `$capability` and `$operation` with a personal connection */
    public static function asOwnerRequest(string $capability, string $operation): static
    {
        $agentConnectionAccess = new static();
        $agentConnectionAccess->kind = self::KIND_OWNER_REQUEST;
        $agentConnectionAccess->ownerRequestCapability = $capability;
        $agentConnectionAccess->ownerRequestOperation = $operation;
        return $agentConnectionAccess;
    }

    /** Whether the access admits `$operation`: an owner's request only its one creating or sending operation */
    public function admitsOperation(string $operation): bool
    {
        return $this->kind !== self::KIND_OWNER_REQUEST
            || (in_array($operation, self::OWNER_REQUEST_OPERATIONS, true) && $operation === $this->ownerRequestOperation);
    }

    /**
     * The ceiling of a capability for this reach: none for the owner, the release's per-capability ceiling for a
     * release, and for the conversation's own chat connection only CHAT (every other capability OFF)
     */
    public function getCeiling(string $capability): string
    {
        if ($this->kind === self::KIND_OWNER_REQUEST) {
            return $capability === $this->ownerRequestCapability ? AgentConnectionPermission::LEVEL_SEND_BY_RULE : AgentConnectionPermission::LEVEL_OFF;
        }
        if ($this->kind === self::KIND_ORIGIN_CHAT) {
            return $capability === AgentConnectionPermission::CAPABILITY_CHAT ? AgentConnectionPermission::LEVEL_SEND_BY_RULE : AgentConnectionPermission::LEVEL_OFF;
        }
        return $this->agentConnectionRelease === null ? AgentConnectionPermission::LEVEL_SEND_BY_RULE : $this->agentConnectionRelease->getCeilingOfCapability($capability);
    }

    /**
     * The allowed values of one boundary kind for this reach: the connection's own and the release's, both hold (an
     * empty list on one side is no limit there). Null = no limit at all. A side with a boundary that cannot be read
     * allows nothing (fail closed). Folders: a drive root restricted to other agent spaces is left out
     * ({@see getWithheldDriveRootItemIds()}).
     *
     * @return string[]|null
     */
    public function getAllowedBoundaryValues(AgentConnection $agentConnection, string $kind): ?array
    {
        if (($agentConnection->scopeBoundaries ?? null)?->hasUnreadableBoundary()
            || ($this->agentConnectionRelease?->scopeBoundaries ?? null)?->hasUnreadableBoundary()) {
            return [];
        }
        $rulesOfConnection = $this->getDriveRuleValues($kind, $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE));
        $rulesOfRelease = $this->getDriveRuleValues($kind, $this->agentConnectionRelease?->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE) ?? []);
        $ofConnection = $this->withExpandedDriveRules($agentConnection, $agentConnection->getScopeBoundaryValues($kind), $rulesOfConnection);
        $ofRelease = $this->withExpandedDriveRules($agentConnection, $this->agentConnectionRelease?->getScopeBoundaryValues($kind) ?? [], $rulesOfRelease);
        // A side limits when it names item ids or a rule; a rule that resolves to nothing still limits (fail closed)
        $isConnectionLimited = $ofConnection !== [] || $rulesOfConnection !== [];
        $isReleaseLimited = $ofRelease !== [] || $rulesOfRelease !== [];
        if (!$isConnectionLimited && !$isReleaseLimited) {
            return null;
        }
        if (!$isConnectionLimited) {
            return $this->withoutWithheldDriveRoots($agentConnection, $kind, $ofRelease);
        }
        if (!$isReleaseLimited) {
            return $this->withoutWithheldDriveRoots($agentConnection, $kind, $ofConnection);
        }
        return $this->withoutWithheldDriveRoots($agentConnection, $kind, array_values(array_intersect($ofConnection, $ofRelease)));
    }

    /**
     * The drive roots this reach may not use: through a release to a space, every root of the connection that is
     * restricted to other agent spaces ({@see AgentConnectionScopeBoundary::KIND_FOLDER_AGENT_SPACE}). The owner's own
     * reach withholds none. A connection without restricted roots withholds none (its roots follow its releases).
     *
     * @return string[]
     */
    public function getWithheldDriveRootItemIds(AgentConnection $agentConnection): array
    {
        if ($this->agentConnectionRelease === null) {
            return [];
        }
        return ($agentConnection->scopeBoundaries ?? null)?->getDriveRootIdsWithheldFromAgentSpace($this->agentConnectionRelease->agentSpaceId) ?? [];
    }

    /**
     * The drive rule values that apply to a boundary kind: rules stand for folders only.
     *
     * @param string[] $ruleValues
     * @return string[]
     */
    protected function getDriveRuleValues(string $kind, array $ruleValues): array
    {
        return $kind === AgentConnectionScopeBoundary::KIND_FOLDER ? $ruleValues : [];
    }

    /**
     * The item ids plus what the drive rules stand for now (every shared drive the account sees, and for the whole
     * account the id of My Drive), resolved by {@see AgentConnectionDriveRootRulesService::resolveRuleItemIds()}.
     * Callers only ever see item ids, never a rule value. A rule that cannot be resolved adds nothing (fail closed).
     *
     * @param string[] $itemIds
     * @param string[] $ruleValues
     * @return string[]
     */
    protected function withExpandedDriveRules(AgentConnection $agentConnection, array $itemIds, array $ruleValues): array
    {
        if ($ruleValues === []) {
            return $itemIds;
        }
        /** @var AgentConnectionDriveRootRulesService $rootRulesService */
        $rootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        return array_values(array_unique([...$itemIds, ...$rootRulesService->resolveRuleItemIds($agentConnection, $ruleValues)]));
    }

    /**
     * @param string[] $allowedValues
     * @return string[] the folder values without the withheld drive roots; any other kind unchanged
     */
    protected function withoutWithheldDriveRoots(AgentConnection $agentConnection, string $kind, array $allowedValues): array
    {
        if ($kind !== AgentConnectionScopeBoundary::KIND_FOLDER) {
            return $allowedValues;
        }
        $withheldItemIds = $this->getWithheldDriveRootItemIds($agentConnection);
        return $withheldItemIds === [] ? $allowedValues : array_values(array_diff($allowedValues, $withheldItemIds));
    }

    /** A fingerprint of what this reach may see, for cache keys (connection + boundaries + level) */
    public function fingerprint(AgentConnection $agentConnection): string
    {
        $fingerprintParts = [
            $agentConnection->id, ($agentConnection->scopeBoundaries ?? null)?->fingerprintText(), $this->kind,
            $this->agentConnectionRelease?->id, ($this->agentConnectionRelease?->scopeBoundaries ?? null)?->fingerprintText(),
            ($this->agentConnectionRelease?->capabilityCeilings ?? null)?->fingerprintText(),
        ];
        // an owner's request names its one step (the other kinds keep the key of before)
        if ($this->kind === self::KIND_OWNER_REQUEST) {
            $fingerprintParts[] = $this->ownerRequestCapability . ':' . $this->ownerRequestOperation;
        }
        // a projection of a release to every space of an account has no id of its own: its row and its space name it
        if ($this->agentConnectionRelease?->isProjection()) {
            $fingerprintParts[] = 'projection:' . $this->agentConnectionRelease->projectedFromReleaseId . ':' . $this->agentConnectionRelease->agentSpaceId;
        }
        return hash('sha256', implode('|', $fingerprintParts));
    }
}
