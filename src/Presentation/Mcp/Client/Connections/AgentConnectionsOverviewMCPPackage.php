<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolNotParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsListMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsListRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsShowMcpResponseDto;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionSummaryDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionPermissionProposeMcpResponseDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionPermissionProposeRequestDto;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProposalsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;

/**
 * The overview of the connections (skill `Agent.Connections.Overview`, package id `agent.connections.overview`): which external
 * accounts are connected and usable here, of every provider and both modes, under which name, at which level per
 * capability. The account may hold any number of them.
 */
#[MCPRequiresAccountRights(AgentConnectionsAccountRights::USE_AGENT_CONNECTIONS)]
class AgentConnectionsOverviewMCPPackage extends AgentConnectionsBaseMCPPackage
{
    /** @var string `chatChannels` of a chat connection that releases no channel here */
    public const string CHAT_CHANNELS_NONE_RELEASED = 'none released (an admin adds channels in the connection settings)';

    public static ?string $name = 'agent.connections.overview';

    public static ?string $description = 'The connected external accounts usable here (mailboxes, calendars, contacts, drives, chat): name, provider, identity, levels per capability, status.';

    /**
     * Every connection usable in this conversation: its name (use it as `connection` in the other tools), provider,
     * external identity, mode (the account's own or a system connection of the agent), visibility, status and per
     * capability the level (OFF, READ, DRAFT, WRITE_WITH_APPROVAL, DELETE_WITH_APPROVAL, SEND_WITH_APPROVAL, SEND_BY_RULE) usable HERE;
     * `lowerLevelNote` says why a level is lower here than the connection allows and what helps; `recipients` says whom
     * a send through that connection may reach here ("any address", or "only …"); `chatChannels` names the chat channels
     * usable here as name, id and READ/SEND (use the id as `channelId`). Ask this first when the owner names a mailbox,
     * calendar or drive, or when a tool says several connections exist. Connecting is done by a person in the
     * connection settings, never by a tool.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolParallelSafe('reads the connection list')]
    #[MCPToolSummary('The connections usable here (name, provider, identity, levels per capability, status). Use the name as `connection` in the mail, calendar, contacts, files and chat tools.')]
    public function listConnections(AgentConnectionsListRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionsListMcpResponseDto
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnectionOperationsService = $this->getOperationsService();
        $accountId = $this->findActingAccountId($callProvenance);
        $responseDto = new AgentConnectionsListMcpResponseDto();
        foreach ($this->findUsableConnections($callProvenance)->getElements() as $agentConnection) {
            // the levels as data are for screens: the model reads the text `levels`
            $summaryDto = static::summarize($agentConnection, $agentConnectionsService, $accountId, AgentConnectionReach::ofCall($callProvenance), false);
            // per connection, from the send path's own checks: a FAKE connection and a real one never share one line
            $capabilities = [];
            foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                $capabilities[] = (string)$agentConnectionPermission->capability;
            }
            $summaryDto->recipients = $agentConnectionOperationsService->describeRecipientsOfConnection($agentConnection, $capabilities, $callProvenance, $accountId);
            if (in_array(AgentConnectionPermission::CAPABILITY_CHAT, $capabilities, true)) {
                $summaryDto->chatChannels = $this->describeChatChannelsUsableHere($agentConnection, $callProvenance, $accountId);
            }
            $responseDto->connections[] = $summaryDto;
        }
        return $responseDto;
    }

    /**
     * Shows the owner the connections usable here as a live overview in the chat (ConnectionStatus): each with its
     * status, its level per capability, the default and, where one fails or expired, a reconnect button. Use it when the
     * owner asks to SEE what is connected or why something does not work; use listConnections to read the facts yourself.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolSummary('Shows the owner the connections usable here as a live overview (status, levels, reconnect). For your own reading use listConnections.')]
    #[MCPToolNotParallelSafe(MCPToolNotParallelSafe::CODE_WRITES_CONVERSATION, 'writes the connection status widget')]
    public function showConnections(
        AgentConnectionsListRequestDto $requestDto,
        AgentToolCallProvenance $callProvenance,
        AIConversationMessagesService $aIConversationMessagesService
    ): AgentConnectionsShowMcpResponseDto {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $connectionIds = [];
        foreach ($agentConnectionsService->findListedConnectionsOfAccount($this->findActingAccountId($callProvenance), AgentConnectionReach::ofCall($callProvenance))->getElements() as $agentConnection) {
            $connectionIds[] = (int)$agentConnection->id;
        }
        $responseDto = new AgentConnectionsShowMcpResponseDto();
        if ($connectionIds === []) {
            $responseDto->note = 'Nothing is connected here; nothing was shown. Connecting is done by a person in the connection settings.';
            return $responseDto;
        }
        $connectionStatusWidget = ConnectionStatusConversationWidget::forOverview($connectionIds);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget($callProvenance, $connectionStatusWidget);
        $responseDto->shownConnectionIds = $connectionStatusWidget->connectionIds;
        $responseDto->dictationNote = $connectionStatusWidget->buildDictationNote($conversationWidgetDelivery, 'Name the connections and their state in one or two short sentences.');
        $responseDto->note = $responseDto->dictationNote === null
            ? sprintf('The owner sees %d connection(s) as a live overview in the chat.', count($responseDto->shownConnectionIds))
            : 'The overview was not written into the chat.';
        return $responseDto;
    }

    /**
     * Proposes the smallest permission that lets a refused step run, never changes one itself. Call it after a
     * connection tool refused a step for a missing level or release, with the connection, capability and operation of
     * that step. It names a connection "for the agent" that may do it here first (use that one); else the connection's
     * owner gets the proposal: in the owner's own conversation a button to the setting, otherwise a direct message to
     * the owner. The application's limit is never proposed (nobody raises it here).
     *
     * @example {"connection": "Alex Google", "capability": "MAIL", "operation": "SEND"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolSummary('Proposes the smallest permission that lets a refused step run (to the connection\'s owner); never changes a permission itself.')]
    public function proposeConnectionPermission(AgentConnectionPermissionProposeRequestDto $requestDto, AgentToolCallProvenance $callProvenance): AgentConnectionPermissionProposeMcpResponseDto
    {
        $capability = strtoupper(trim($requestDto->capability));
        $operation = strtoupper(trim($requestDto->operation));
        if (!in_array($capability, AgentConnectionPermission::CAPABILITIES, true)) {
            throw new BadRequestException('capability: MAIL, CALENDAR, CONTACTS, FILES or CHAT.');
        }
        $agentConnection = $this->resolveConnection($callProvenance, $requestDto->connection, $capability);
        $accountId = $this->findActingAccountId($callProvenance);
        $agentConnectionReach = AgentConnectionReach::ofCall($callProvenance);
        $neededLevel = AgentConnectionPermission::levelNeededFor($operation, $operation === 'SEND');
        /** @var AgentConnectionPermissionProposalsService $proposalsService */
        $proposalsService = DDDService::instance()->getService(AgentConnectionPermissionProposalsService::class);
        return $proposalsService->propose($agentConnection, $capability, $neededLevel, $accountId, $agentConnectionReach, $callProvenance);
    }

    /**
     * The chat channels a chat tool accepts here through `$agentConnection`, as name, id and what the CHAT level here
     * allows in them (READ, and SEND from SEND_WITH_APPROVAL up). Behind the same gates as the chat tools: a connection
     * that is not usable (another stage, not connected, paused after provider errors), not reachable here (space,
     * audience) or at CHAT OFF here lists no channel (null).
     */
    protected function describeChatChannelsUsableHere(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, int $accountId): ?string
    {
        // usable: the checks of the gate's requireUsableConnection() (stage, status, a pause after provider errors,
        // the system secret of a system connection)
        if ($agentConnection->status !== AgentConnection::STATUS_CONNECTED
            || !$agentConnection->belongsToStage(AgentConnectionsConfiguration::current()->getCurrentStage())
            || $this->getAgentConnectionsService()->isPausedAfterProviderErrors($agentConnection)
            || $agentConnection->isSystemSecretUnreadable()) {
            return null;
        }
        $chatLevel = $this->getAgentConnectionsService()->getEffectiveLevel($agentConnection, AgentConnectionPermission::CAPABILITY_CHAT, $accountId, AgentConnectionReach::ofCall($callProvenance));
        if (AgentConnectionPermission::rankOfLevel($chatLevel) < AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_READ)) {
            return null;
        }
        $channelIds = $this->findReleasedChatChannelIds($agentConnection, $callProvenance);
        if ($channelIds === null) {
            return null;
        }
        if ($channelIds === []) {
            return static::CHAT_CHANNELS_NONE_RELEASED;
        }
        $channelCapabilities = AgentConnectionPermission::rankOfLevel($chatLevel) >= AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL)
            ? 'READ, SEND'
            : 'READ';
        return static::describeChatChannels($this->findChatChannelNamesById($agentConnection, $channelIds), $channelCapabilities);
    }

    /** @param bool $withCapabilityLevels whether to fill `capabilityLevels` (the screens; the model's list reads `levels`) */
    public static function summarize(AgentConnection $agentConnection, AgentConnectionsService $agentConnectionsService, int $accountId, AgentConnectionReach $agentConnectionReach, bool $withCapabilityLevels = true): AgentConnectionSummaryDto
    {
        $summaryDto = new AgentConnectionSummaryDto();
        $summaryDto->connectionId = (int)$agentConnection->id;
        $summaryDto->name = $agentConnection->getLabel();
        $summaryDto->provider = (string)$agentConnection->provider;
        $summaryDto->externalAddress = $agentConnection->externalAddress;
        $summaryDto->ownership = $agentConnection->ownership;
        $summaryDto->ownerAccountId = $agentConnection->accountId;
        $summaryDto->connectedByAccountId = $agentConnection->connectedByAccountId;
        $summaryDto->visibility = $agentConnectionsService->getVisibility($agentConnection);
        $summaryDto->status = $agentConnection->status;
        $levelParts = [];
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $level = $agentConnectionsService->getEffectiveLevel($agentConnection, (string)$agentConnectionPermission->capability, $accountId, $agentConnectionReach);
            $levelParts[] = $agentConnectionPermission->capability . '=' . $level . ' (' . AgentConnectionPermission::labelOfLevel((string)$agentConnectionPermission->capability, $level) . ')';
        }
        $summaryDto->levels = implode('; ', $levelParts);
        $lowerLevelNotes = [];
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $lowerLevelNote = $agentConnectionsService->explainLowerLevel($agentConnection, (string)$agentConnectionPermission->capability, $accountId, $agentConnectionReach);
            if ($lowerLevelNote !== null) {
                $lowerLevelNotes[] = $lowerLevelNote;
            }
        }
        $summaryDto->lowerLevelNote = $lowerLevelNotes !== [] ? implode(' ', array_values(array_unique($lowerLevelNotes))) : null;
        $summaryDto->capabilityLevels = $withCapabilityLevels ? $agentConnectionsService->buildCapabilityLevels($agentConnection, $accountId, $agentConnectionReach) : null;
        $summaryDto->mainInAgentSpaces = $agentConnectionsService->findMainMarksOfConnection($agentConnection, $agentConnectionReach);
        $summaryDto->scopeBoundaries = $agentConnection->scopeBoundaries ?? null;
        $summaryDto->isDefault = $agentConnectionsService->isOwnerMainOfAnyCapability($agentConnection);
        $summaryDto->lastErrorText = $agentConnection->lastErrorText;
        $summaryDto->lastErrorKind = $agentConnection->getLastErrorKind();
        if ($agentConnection->isAgentOwned() && $agentConnection->status === AgentConnection::STATUS_CONNECTED) {
            // a CONNECTED system connection whose secret is not set here is not usable: say so instead of the stored error
            /** @var AgentConnectionCredentialSetsService $agentConnectionCredentialSetsService */
            $agentConnectionCredentialSetsService = DDDService::instance()->getService(AgentConnectionCredentialSetsService::class);
            $systemSecretUnreadableText = $agentConnectionCredentialSetsService->findSystemSecretUnreadableText($agentConnection);
            if ($systemSecretUnreadableText !== null) {
                $summaryDto->lastErrorText = $systemSecretUnreadableText;
                $summaryDto->lastErrorKind = AgentConnection::LAST_ERROR_KIND_SYSTEM_SECRET_MISSING;
            }
        }
        $summaryDto->lastUsedAt = $agentConnection->lastUsedAt;
        $summaryDto->connectedAt = $agentConnection->changeHistory->createdTime ?? null;
        return $summaryDto;
    }
}
