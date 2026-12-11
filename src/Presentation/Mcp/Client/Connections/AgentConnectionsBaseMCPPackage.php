<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStepOutcomeConversationWidget;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPickerConversationWidget;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChoiceRequiredException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionResultMcpResponseDto;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * The common part of the connection tool packages: available while AgentConnections is switched on; every call works
 * for the account of the conversation (else the signed-in account), resolves the connection the call names among the
 * connections that account may use in this space, and goes through {@see AgentConnectionOperationsService} (level,
 * stage guard, limits, approval, audit). A connection is never created by a tool.
 */
abstract class AgentConnectionsBaseMCPPackage extends MCPPackage
{
    /** The capability of the package; empty = all */
    public const string CAPABILITY = '';

    /** @var string Appended to the refusal when the owner sees the connection picker */
    public const string CONNECTION_PICKER_SHOWN = 'The owner sees these connections right now to pick one (ConnectionPicker): ask in one short line which one to use and do not call the tool again until the owner picked or named one; then call it with `connection` = that id.';

    /**
     * @var array<int, int|null> The running call (its provenance object): the connection its `connection` argument named,
     * null when it named none (only the last call is kept); read by {@see createOperation()} for the owner's request
     */
    protected array $namedConnectionIdsOfCalls = [];

    /** @var array<string, AgentConnectionToolOperation|null> Per-process memo of the tools' declarations (code), keyed by `class::tool` */
    protected static array $toolOperationDeclarations = [];

    public static function isAvailable(): bool
    {
        try {
            $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
            if (!$agentConnectionsConfiguration->isEnabled()) {
                return false;
            }
            if (static::CAPABILITY === '') {
                return $agentConnectionsConfiguration->getEnabledProviders() !== [];
            }
            /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
            $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
            foreach ($agentConnectionsConfiguration->getEnabledProviders() as $provider) {
                if ($agentConnectionAdaptersService->getAdapter($provider)->supportsCapability(static::CAPABILITY)) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @throws BadRequestException */
    protected function findActingAccountId(AgentToolCallProvenance $callProvenance): int
    {
        $accountId = $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(AuthService::instance()->getAccount()?->id !== null ? (int)AuthService::instance()->getAccount()->id : null);
        if ($accountId === null) {
            throw new BadRequestException('No account for this call.');
        }
        return $accountId;
    }

    protected function findUsableConnections(AgentToolCallProvenance $callProvenance): AgentConnections
    {
        return $this->getAgentConnectionsService()->findUsableConnectionsOfAccount($this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance));
    }

    /**
     * The connection the call names, else the only one, the space's main one or the default one. When several fit and none is named, the owner
     * of an attended call sees a {@see ConnectionPickerConversationWidget} (once per owner message) and the refusal
     * says so; otherwise the refusal names the choices.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function resolveConnection(AgentToolCallProvenance $callProvenance, ?string $connectionReference, string $capability = ''): AgentConnection
    {
        try {
            // without a reference: the main connection of the conversation's space first, then the per-connection default
            $agentConnection = $this->getAgentConnectionsService()->resolveConnectionForCapability(
                $this->findUsableConnections($callProvenance),
                $capability !== '' ? $capability : static::CAPABILITY,
                $connectionReference,
                AgentConnectionReach::ofCall($callProvenance)->agentSpaceId,
                $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(AuthService::instance()->getAccount()?->id !== null ? (int)AuthService::instance()->getAccount()->id : null),
                AgentConnectionReach::ofCall($callProvenance)
            );
            // the call named this connection: a creating or sending step of it may run on its owner's request
            // (AgentConnectionOperation::$isConnectionNamedByCall; the gate checks owner, purpose and switch)
            $this->namedConnectionIdsOfCalls = [spl_object_id($callProvenance) => $connectionReference !== null && trim($connectionReference) !== '' ? (int)$agentConnection->id : null];
            return $agentConnection;
        } catch (AgentConnectionChoiceRequiredException $choiceRequired) {
            if ($this->showConnectionPicker($callProvenance, $choiceRequired)) {
                throw new AgentConnectionRefusedException(
                    rtrim($choiceRequired->getMessage(), '.') . '. ' . static::CONNECTION_PICKER_SHOWN,
                    previous: $choiceRequired
                );
            }
            throw $choiceRequired;
        }
    }

    /**
     * Shows the owner the connections a call could run through ({@see ConnectionPickerConversationWidget}): each with
     * its level for the capability; the ones that cannot do the step (level below the tool's declared level, not
     * connected) greyed. Only in an attended call, only when at least two can do the step; true when the picker is there.
     */
    protected function showConnectionPicker(AgentToolCallProvenance $callProvenance, AgentConnectionChoiceRequiredException $choiceRequired): bool
    {
        $operationsService = $this->getOperationsService();
        if ($choiceRequired->candidateConnections === null || $operationsService->isCallUnattended($callProvenance)) {
            return false;
        }
        try {
            $agentConnectionsService = $this->getAgentConnectionsService();
            $actingAccountId = $this->findActingAccountId($callProvenance);
            $agentConnectionReach = AgentConnectionReach::ofCall($callProvenance);
            $neededLevel = $this->findDeclaredNeededLevel((string)$callProvenance->toolName);
            $connectionPickerWidget = ConnectionPickerConversationWidget::forCapability($choiceRequired->capability, $neededLevel);
            foreach ($choiceRequired->candidateConnections->getElements() as $agentConnection) {
                $effectiveLevel = $agentConnectionsService->getEffectiveLevel($agentConnection, $choiceRequired->capability, $actingAccountId, $agentConnectionReach);
                $isUsableForStep = $agentConnection->status === AgentConnection::STATUS_CONNECTED
                    && AgentConnectionPermission::rankOfLevel($effectiveLevel) >= AgentConnectionPermission::rankOfLevel($neededLevel ?? AgentConnectionPermission::LEVEL_READ);
                $connectionPickerWidget->addOption($agentConnection, $effectiveLevel, $isUsableForStep, $agentConnectionsService->isOwnerMainOfCapability($agentConnection, $choiceRequired->capability));
            }
            if (!$connectionPickerWidget->hasChoice()) {
                return false;
            }
            return $operationsService->appendWidgetOncePerOwnerMessage(
                $callProvenance,
                $connectionPickerWidget,
                ['capability' => $connectionPickerWidget->capability]
            );
        } catch (AgentRunClaimLostException $runClaimLost) {
            throw $runClaimLost;
        } catch (Throwable) {
            return false;
        }
    }

    /** The level a tool's #[AgentConnectionToolOperation] declares, or null for a tool without a declaration. */
    protected function findDeclaredNeededLevel(string $toolName): ?string
    {
        return $this->findToolOperationDeclaration($toolName)?->getNeededLevel();
    }

    /** The #[AgentConnectionToolOperation] of a tool of this package, or null for a tool without a declaration */
    protected function findToolOperationDeclaration(string $toolName): ?AgentConnectionToolOperation
    {
        if ($toolName === '' || !method_exists($this, $toolName)) {
            return null;
        }
        $declarationKey = static::class . '::' . $toolName;
        if (!array_key_exists($declarationKey, self::$toolOperationDeclarations)) {
            self::$toolOperationDeclarations[$declarationKey] = AgentConnectionToolOperation::findOnToolMethod(new ReflectionMethod($this, $toolName));
        }
        return self::$toolOperationDeclarations[$declarationKey];
    }

    /**
     * The space check before a boundary of the release: where the acting account has no access to the connection in
     * this call's reach, a channel, calendar or contacts boundary would refuse with "not released" although the reason
     * is the space (a conversation others read: the owner gets `ContinueInPersonalSpace`) or the level (the owner gets
     * `ExtendConnectionPermission`). This runs those gates first, with the operation the calling tool declares
     * (`#[AgentConnectionToolOperation]`, READ without one); it returns only when they pass.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireConnectionGatesBeforeBoundary(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $capability = ''): void
    {
        $toolName = (string)($callProvenance->toolName ?? '');
        $operation = $this->findToolOperationDeclaration($toolName)?->operation ?? AgentConnectionAction::OPERATION_READ;
        $agentConnectionOperation = AgentConnectionOperation::create(
            $agentConnection,
            $capability !== '' ? $capability : static::CAPABILITY,
            $operation,
            $toolName,
            $this->findActingAccountId($callProvenance),
            $callProvenance
        );
        // the same reach as the step itself: a connection the call named may be used on its owner's request
        $this->markConnectionNamedByCall($agentConnectionOperation, $agentConnection, $callProvenance);
        $this->getOperationsService()->requireConnectionUsableHere($agentConnectionOperation, AgentConnectionPermission::levelNeededFor($operation, false));
    }

    protected function createOperation(AgentConnection $agentConnection, string $operation, string $toolName, AgentToolCallProvenance $callProvenance, string $capability = ''): AgentConnectionOperation
    {
        $capability = $capability !== '' ? $capability : static::CAPABILITY;
        $this->requireOperationWithinToolDeclaration($toolName, $capability, $operation);
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, $capability, $operation, $toolName, $this->findActingAccountId($callProvenance), $callProvenance);
        $this->markConnectionNamedByCall($agentConnectionOperation, $agentConnection, $callProvenance);
        return $agentConnectionOperation;
    }

    /** Whether the call named this connection ({@see resolveConnection()}): only then may its owner's request apply */
    protected function markConnectionNamedByCall(AgentConnectionOperation $agentConnectionOperation, AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance): void
    {
        $namedConnectionId = $this->namedConnectionIdsOfCalls[spl_object_id($callProvenance)] ?? null;
        $agentConnectionOperation->isConnectionNamedByCall = $namedConnectionId !== null && isset($agentConnection->id) && $namedConnectionId === (int)$agentConnection->id;
    }

    /**
     * The step must agree with the tool's #[AgentConnectionToolOperation]: the same capability, and an operation that
     * needs no more than the declared one ({@see AgentConnectionPermission::levelNeededFor()} without people reached;
     * the people a call reaches may raise it at run time). The offer hides a tool by its declaration
     * ({@see \DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions::withoutToolsAboveCapabilityLevelCeilings()}) and the
     * runtime check refuses by the step: a step above its declaration would be offered under a ceiling and always refused,
     * so it is a programming error, thrown before anything runs. A tool without a declaration is not checked.
     *
     * @throws LogicException
     */
    protected function requireOperationWithinToolDeclaration(string $toolName, string $capability, string $operation): void
    {
        $declarationKey = static::class . '::' . $toolName;
        if (!array_key_exists($declarationKey, self::$toolOperationDeclarations)) {
            self::$toolOperationDeclarations[$declarationKey] = method_exists($this, $toolName)
                ? AgentConnectionToolOperation::findOnToolMethod(new ReflectionMethod($this, $toolName))
                : null;
        }
        $agentConnectionToolOperation = self::$toolOperationDeclarations[$declarationKey];
        if ($agentConnectionToolOperation === null) {
            return;
        }
        $declaredCapability = $agentConnectionToolOperation->resolveCapability(new ReflectionClass($this));
        $neededLevel = AgentConnectionPermission::levelNeededFor($operation, false);
        if ($declaredCapability !== $capability
            || AgentConnectionPermission::rankOfLevel($neededLevel) > AgentConnectionPermission::rankOfLevel($agentConnectionToolOperation->getNeededLevel())) {
            throw new LogicException(sprintf(
                'The tool %s declares %s at %s (#[AgentConnectionToolOperation]) but runs a %s step on %s (needs %s): correct the declaration.',
                $declarationKey,
                (string)$declaredCapability,
                $agentConnectionToolOperation->getNeededLevel(),
                $operation,
                $capability,
                $neededLevel
            ));
        }
    }

    /**
     * @template T of AgentConnectionAdapter
     * @param class-string<T> $capabilityInterface
     * @return T
     * @throws AgentConnectionRefusedException
     */
    /**
     * The allowed values of one boundary kind (LABEL, CALENDAR, CHANNEL, FOLDER) for the acting account's reach:
     * null = no limit, [] = nothing allowed (fail closed). Without access here the connection gates run first
     * ({@see requireConnectionGatesBeforeBoundary()}), so a shared space refuses with its own reason.
     *
     * @return string[]|null
     */
    protected function findAllowedBoundaryValues(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $boundaryKind): ?array
    {
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnection, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance));
        if ($agentConnectionAccess === null) {
            // no access here: the space and level gates refuse first, with their reason and button
            $this->requireConnectionGatesBeforeBoundary($agentConnection, $callProvenance);
            return [];
        }
        return $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, $boundaryKind);
    }

    /**
     * The chat channel ids a call of the acting account may use through `$agentConnection` here: the CHANNEL boundary
     * of its reach, or (no boundary) the channels configured as addresses of the connection. Null when the account has
     * no access to the connection here (the space and level gates decide; nothing is listed). Throws nothing: the
     * listing of `listConnections` and the chat tools read the same set.
     *
     * @return string[]|null
     */
    protected function findReleasedChatChannelIds(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance): ?array
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnectionAccess = $agentConnectionsService->getAccessOfAccount($agentConnection, $this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance));
        if ($agentConnectionAccess === null) {
            return null;
        }
        return $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_CHANNEL)
            ?? $agentConnectionsService->findConfiguredAddressesOfConnection($agentConnection);
    }

    /**
     * The display name of each channel id (the name a person gave the channel in the connection settings, an address
     * of the connection), in the order of `$channelIds`; '' where none is known. Names only describe the given ids: a
     * name never adds a channel. A name usually comes from the workspace (foreign text): its control, text-direction and
     * invisible characters are written visibly ({@see UnsafeNameCharacters::escapeUnsafeNameCharacters()}) before the
     * model or a consent card reads it.
     *
     * @param string[] $channelIds
     * @return array<string, string> channel id => display name
     */
    protected function findChatChannelNamesById(AgentConnection $agentConnection, array $channelIds): array
    {
        $displayNamesByAddress = [];
        foreach ($this->getAgentConnectionsService()->findAddressesOfConnection($agentConnection)->getElements() as $agentConnectionAddress) {
            $displayName = UnsafeNameCharacters::escapeUnsafeNameCharacters(trim((string)$agentConnectionAddress->displayName));
            if ($displayName !== '' && !isset($displayNamesByAddress[(string)$agentConnectionAddress->externalAddress])) {
                $displayNamesByAddress[(string)$agentConnectionAddress->externalAddress] = $displayName;
            }
        }
        $namesById = [];
        foreach ($channelIds as $channelId) {
            $namesById[(string)$channelId] = $displayNamesByAddress[(string)$channelId] ?? '';
        }
        return $namesById;
    }

    /**
     * How a person reads a channel on a card: `#<name>`, escaped with {@see UnsafeNameCharacters}. The name is the
     * released address's display name, else (Slack) the workspace's
     * ({@see AgentConnectionSlackWorkspaceService::findChannelName()}: cached, no wait under a rate limit); the id when
     * no name is known.
     */
    protected function findChannelLabel(AgentConnection $agentConnection, string $channelId): string
    {
        $displayName = $this->findChatChannelNamesById($agentConnection, [$channelId])[$channelId] ?? '';
        if ($displayName === '' && $agentConnection->provider === AgentConnection::PROVIDER_SLACK) {
            $displayName = UnsafeNameCharacters::escapeUnsafeNameCharacters(trim((string)$this->findWorkspaceChannelName($agentConnection, $channelId)));
        }
        $displayName = ltrim($displayName, '#');
        return $displayName !== '' ? '#' . $displayName : $channelId;
    }

    /** The workspace's name of a channel (Slack), unescaped; null when none is known */
    protected function findWorkspaceChannelName(AgentConnection $agentConnection, string $channelId): ?string
    {
        try {
            /** @var AgentConnectionSlackWorkspaceService $agentConnectionSlackWorkspaceService */
            $agentConnectionSlackWorkspaceService = DDDService::instance()->getService(AgentConnectionSlackWorkspaceService::class);
            return $agentConnectionSlackWorkspaceService->findChannelName($agentConnection, $channelId);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * `"Sales" = C-SALES, C-OTHER` — channels as name and id; with `$capabilities` (`READ, SEND`) behind each
     *
     * @param array<string, string> $namesById channel id => display name ('' = none known)
     */
    protected static function describeChatChannels(array $namesById, string $capabilities = ''): string
    {
        $channelParts = [];
        foreach ($namesById as $channelId => $displayName) {
            $channelParts[] = ($displayName !== '' ? '"' . $displayName . '" = ' : '') . $channelId . ($capabilities !== '' ? ' (' . $capabilities . ')' : '');
        }
        return implode(', ', $channelParts);
    }

    /** Refuses a value outside the boundary of the acting account's reach (fail closed) */
    protected function requireWithinBoundary(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $boundaryKind, string $value): void
    {
        $allowedValues = $this->findAllowedBoundaryValues($agentConnection, $callProvenance, $boundaryKind);
        if ($allowedValues !== null && !in_array($value, $allowedValues, true)) {
            throw new AgentConnectionRefusedException("\"$value\" is outside what \"{$agentConnection->getLabel()}\" is released for ($boundaryKind: " . ($allowedValues === [] ? 'nothing' : implode(', ', $allowedValues)) . ').');
        }
    }

    protected function getCapabilityAdapter(AgentConnection $agentConnection, string $capabilityInterface): object
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $agentConnectionAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        if (!$agentConnectionAdapter instanceof $capabilityInterface) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" cannot do this.");
        }
        return $agentConnectionAdapter;
    }

    /**
     * @var string The line every outward step's answer carries (`%1$s` the address or name the step went out from):
     *     the person always learns which account the agent used (since the permissions release)
     */
    public const string ACCOUNT_USED_NOTE = 'Name the account in your answer in a few words: it went out from %1$s.';

    /** @var string Added when the account is not the person's own: they may want it from their own address */
    public const string ACCOUNT_NOT_OWN_NOTE = ' It is not the person\'s own account: add that it can come from their own address if they say so.';

    /**
     * @var string The note of a step on the owner's explicit request (`%1$s` the outcome line): only the outcome is shown
     *     in a conversation others read
     */
    public const string OWNER_REQUEST_OUTCOME_NOTE = 'Done on the owner\'s explicit request: %1$s The others here see only this outcome line. Answer with exactly this outcome in one short line, in the owner\'s language; never quote the content and never read anything of this account here.';

    /**
     * The platform note line that names the account an outward step went out from ("the agent always says it"): its
     * address, else its name; for a connection that is not the acting person's own, the hint that it can come from
     * their own address.
     */
    protected function addAccountUsedNote(AgentConnectionResultMcpResponseDto $responseDto, AgentConnectionOperation $agentConnectionOperation): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if ($agentConnectionOperation->accessKind === AgentConnectionAccess::KIND_OWNER_REQUEST) {
            return;
        }
        $sentFrom = trim((string)($agentConnectionOperation->stepArguments->mailDraft?->fromAddress ?? $agentConnection->externalAddress ?? ''));
        $sentFromLabel = $sentFrom !== '' ? $sentFrom . ' ("' . $agentConnection->getLabel() . '")' : '"' . $agentConnection->getLabel() . '"';
        $isOwnAccount = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null
            && (int)$agentConnection->accountId === (int)$agentConnectionOperation->actingAccountId;
        $responseDto->addPlatformNoteLine(sprintf(static::ACCOUNT_USED_NOTE, $sentFromLabel) . ($isOwnAccount ? '' : static::ACCOUNT_NOT_OWN_NOTE));
    }

    /**
     * The outcome note of a step on the owner's explicit request, or null for any other step: the outcome line (whose
     * account, to whom, how many files) is all the answer says ({@see OWNER_REQUEST_OUTCOME_NOTE}).
     */
    protected function buildOwnerRequestOutcomeNote(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        if ($agentConnectionOperation->accessKind !== AgentConnectionAccess::KIND_OWNER_REQUEST) {
            return null;
        }
        $agentConnection = $agentConnectionOperation->agentConnection;
        $ownerLabel = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? $this->getAgentConnectionsService()->describeAccount((int)$agentConnection->accountId) : null;
        return sprintf(static::OWNER_REQUEST_OUTCOME_NOTE, ConnectionStepOutcomeConversationWidget::forOperation($agentConnectionOperation, $ownerLabel)->buildOutcomeLine());
    }

    protected function newResponse(AgentConnection $agentConnection): AgentConnectionResultMcpResponseDto
    {
        $responseDto = new AgentConnectionResultMcpResponseDto();
        $responseDto->connection = $agentConnection->getLabel();
        $responseDto->connectionId = (int)$agentConnection->id;
        return $responseDto;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        /** @var AgentConnectionOperationsService $agentConnectionOperationsService */
        $agentConnectionOperationsService = DDDService::instance()->getService(AgentConnectionOperationsService::class);
        return $agentConnectionOperationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
