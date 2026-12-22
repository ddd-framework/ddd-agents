<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ExtendConnectionPermissionConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionReleaseApprovalConversationWidget;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionPermissionProposeMcpResponseDto;
use Throwable;

/**
 * The agent's proposal of a permission (tool `proposeConnectionPermission`, since the permissions release): the smallest level that
 * lets a refused step run, for one connection, capability and place. It never changes a permission: a connection "for
 * the agent" that may act there is named first; else the connection's owner decides (in the owner's own conversation
 * a button to the setting, otherwise a direct message through a system chat connection where the owner's chat user is
 * linked). The application's limit is never proposed.
 */
class AgentConnectionPermissionProposalsService
{
    /** @var string The value of the link parameter `cell` that opens the cell's editor instead of its explainer */
    public const string LINK_CELL_EDITOR = 'edit';

    public function propose(
        AgentConnection $agentConnection,
        string $capability,
        string $neededLevel,
        int $actingAccountId,
        AgentConnectionReach $agentConnectionReach,
        ?AgentToolCallProvenance $callProvenance
    ): AgentConnectionPermissionProposeMcpResponseDto {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $responseDto = new AgentConnectionPermissionProposeMcpResponseDto();
        $responseDto->proposedLevel = $neededLevel;
        $responseDto->effectiveLevel = $agentConnectionsService->getEffectiveLevel($agentConnection, $capability, $actingAccountId, $agentConnectionReach);
        if (AgentConnectionPermission::rankOfLevel($responseDto->effectiveLevel) >= AgentConnectionPermission::rankOfLevel($neededLevel)) {
            $responseDto->note = sprintf('"%s" already allows %s at %s here; nothing to propose. Try the step again.', $agentConnection->getLabel(), $capability, $responseDto->effectiveLevel);
            return $responseDto;
        }
        $agentConnectionThatMay = $agentConnectionsService->findAgentConnectionThatMay($agentConnection, $capability, $neededLevel, $actingAccountId, $agentConnectionReach);
        if ($agentConnectionThatMay !== null) {
            $responseDto->proposal = AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_USE_AGENT_CONNECTION;
            $responseDto->agentConnectionId = (int)$agentConnectionThatMay->id;
            $responseDto->note = sprintf('The connection "%s" (id %d, for the agent) may do this here. Propose it to the person in one line and use it with `connection` = %d once they agree; nothing was changed.',
                $agentConnectionThatMay->getLabel(), (int)$agentConnectionThatMay->id, (int)$agentConnectionThatMay->id);
            return $responseDto;
        }
        $placeKey = $agentConnectionReach->agentSpaceId !== null
            ? AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace((int)$agentConnectionReach->agentSpaceId)
            : AgentConnectionPermissionProfilesService::PLACE_KEY_OWNER;
        $isActingOwner = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $actingAccountId;
        $explanation = $this->getProfilesService()->explain($agentConnection, $capability, $placeKey, $actingAccountId, $neededLevel, $isActingOwner);
        if ($explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING) {
            $responseDto->proposal = AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_APPLICATION_CEILING;
            $responseDto->note = sprintf('This application allows %s at most %s; nobody raises that in the settings. Tell the person in one line; nothing was proposed.', $capability, $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability));
            return $responseDto;
        }
        $proposedLevel = $neededLevel;
        foreach ($explanation->waysOut->getElements() as $wayOut) {
            if ($wayOut->kind === AgentConnectionPermissionWayOut::KIND_RELEASE && $wayOut->level !== null) {
                $proposedLevel = $wayOut->level;
            }
        }
        $responseDto->proposedLevel = $proposedLevel;
        if ($isActingOwner && $explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_RELEASE && $agentConnectionReach->agentSpaceId !== null) {
            // the release of the place stops it: the owner approves exactly this release in the chat ("Change the release")
            $releaseWidget = $this->buildReleaseApprovalWidget($agentConnection, $capability, (int)$agentConnectionReach->agentSpaceId, $proposedLevel, $explanation);
            $isShown = $this->getOperationsService()->appendWidgetOncePerOwnerMessage($callProvenance, $releaseWidget, [
                'connectionId' => (int)$agentConnection->id, 'capability' => $capability, 'placeAgentSpaceId' => (int)$agentConnectionReach->agentSpaceId,
            ]);
            $responseDto->proposal = AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_OWNER_BUTTON;
            $responseDto->note = $isShown
                ? sprintf('The owner sees the proposal to release %s of "%s" to this space at %s, with before and after and a release button. Say in one or two lines why it is needed and that it changes what everybody there may have done through this account; nothing was changed yet. When the owner releases it, you are told before your next step.', $capability, $agentConnection->getLabel(), $proposedLevel)
                : sprintf('Tell the owner in one line: %s of "%s" needs a release to this space at %s, set in the connection\'s profile; nothing was changed.', $capability, $agentConnection->getLabel(), $proposedLevel);
            return $responseDto;
        }
        if ($isActingOwner) {
            $extendWidget = ExtendConnectionPermissionConversationWidget::forConnection(
                (int)$agentConnection->id,
                $capability,
                $proposedLevel,
                $agentConnectionsService->getOwnerFacingText('extendPermission.proposal', 'The agent proposes the smallest permission for this step in "%s".', $agentConnection->getLabel())
            )->withLevels($responseDto->effectiveLevel, $agentConnection->getLabel(), true);
            $isShown = $this->getOperationsService()->appendWidgetOncePerOwnerMessage($callProvenance, $extendWidget, ['connectionId' => (int)$agentConnection->id, 'capability' => $capability]);
            $responseDto->proposal = AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_OWNER_BUTTON;
            $responseDto->note = $isShown
                ? sprintf('The owner sees a button to set %s of "%s" to %s here. Point to it in one line; nothing was changed.', $capability, $agentConnection->getLabel(), $proposedLevel)
                : sprintf('Tell the owner in one line: %s of "%s" needs %s here, set in the connection settings; nothing was changed.', $capability, $agentConnection->getLabel(), $proposedLevel);
            return $responseDto;
        }
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
            $responseDto->proposal = AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_OWNER_NOT_REACHABLE;
            $responseDto->note = 'A system connection is changed by an admin in the connection settings. Tell the person in one line; nothing was changed.';
            return $responseDto;
        }
        $isSent = $this->sendProposalToOwner($agentConnection, $capability, $proposedLevel, $placeKey, $actingAccountId, $agentConnectionReach->agentSpaceId);
        $ownerLabel = $agentConnectionsService->describeAccount((int)$agentConnection->accountId);
        $responseDto->proposal = $isSent ? AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_ASKED_OWNER : AgentConnectionPermissionProposeMcpResponseDto::PROPOSAL_OWNER_NOT_REACHABLE;
        $responseDto->note = $isSent
            ? sprintf('%s (the owner of "%s") got the proposal as a direct message. Tell the person in one line that the owner decides; nothing was changed.', $ownerLabel, $agentConnection->getLabel())
            : sprintf('%s (the owner of "%s") has no linked chat user; tell the person in one line to ask the owner; nothing was changed.', $ownerLabel, $agentConnection->getLabel());
        return $responseDto;
    }

    /**
     * The proposal as a direct message to the connection's owner (one line and a link to the cell of the profile),
     * through every usable system chat connection where the owner's chat user is linked; true when one went out
     */
    protected function sendProposalToOwner(AgentConnection $agentConnection, string $capability, string $proposedLevel, string $placeKey, int $actingAccountId, ?int $agentSpaceId): bool
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $placeLabel = $agentSpaceId !== null ? $agentConnectionsService->describeAgentSpace($agentSpaceId) : $agentConnectionsService->getOwnerFacingText('permissions.place.ownerOnly', 'Only me');
        $text = $agentConnectionsService->getOwnerFacingText(
            'permissions.proposal.directMessage',
            '%1$s asks: may the agent use %2$s of "%3$s" in %4$s at "%5$s"? You decide in the connection settings.',
            $agentConnectionsService->describeAccount($actingAccountId),
            $capability,
            $agentConnection->getLabel(),
            $placeLabel,
            AgentConnectionPermission::labelOfLevel($capability, $proposedLevel)
        );
        $isSent = false;
        foreach ($agentConnectionsService->findOfStage(null, true)->getElements() as $chatConnection) {
            if (!$chatConnection->isUsable()) {
                continue;
            }
            $ownerExternalUserId = null;
            foreach ($agentConnectionsService->findAccountLinksOfConnection($chatConnection)->getElements() as $accountLink) {
                if ($accountLink->accountId !== null && (int)$accountLink->accountId === (int)$agentConnection->accountId && $accountLink->verifiedAt !== null
                    && ($accountLink->externalUserId ?? '') !== '') {
                    $ownerExternalUserId = (string)$accountLink->externalUserId;
                }
            }
            if ($ownerExternalUserId === null) {
                continue;
            }
            try {
                $chatAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($chatConnection);
                if (!$chatAdapter instanceof ChatAgentConnectionAdapter) {
                    continue;
                }
                $chatPost = AgentConnectionChatPost::newInstance();
                $chatPost->channelId = $ownerExternalUserId;
                $chatPost->text = $text . "\n" . $this->buildProfileLink($agentConnection, $capability, $placeKey);
                $chatAdapter->postChatMessage($chatPost);
                $isSent = true;
            } catch (Throwable $postFailure) {
                $agentConnectionsService->recordProviderCallFailure($chatConnection, $postFailure, 'permission proposal to the owner');
            }
        }
        return $isSent;
    }

    /**
     * The release proposal for the owner ("Change the release"): the release of the place now and after, who approves a
     * step there (the connection's approver rule), and who works there (the host's line)
     */
    public function buildReleaseApprovalWidget(AgentConnection $agentConnection, string $capability, int $agentSpaceId, string $proposedLevel, AgentConnectionPermissionExplanation $explanation): ConnectionReleaseApprovalConversationWidget
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $levelBefore = AgentConnectionPermission::LEVEL_OFF;
        foreach ($explanation->limits->getElements() as $permissionLimit) {
            if ($permissionLimit->kind === AgentConnectionPermissionLimit::KIND_RELEASE) {
                $levelBefore = $permissionLimit->level;
            }
        }
        $releaseWidget = ConnectionReleaseApprovalConversationWidget::forRelease($agentConnection, $capability, $agentSpaceId, $levelBefore, $proposedLevel);
        $releaseWidget->placeLabel = $explanation->placeLabel ?? $agentConnectionsService->describeAgentSpace($agentSpaceId);
        $releaseWidget->audienceLabel = $agentConnectionsService->describeAgentSpaceMembers($agentSpaceId);
        $releaseWidget->approverRule = $agentConnectionsService->findApproverRuleOfConnection($agentConnection);
        $releaseWidget->approverLabel = $releaseWidget->approverRule === AgentConnection::APPROVER_OWNER && $agentConnection->accountId !== null
            ? $agentConnectionsService->describeAccount((int)$agentConnection->accountId)
            : null;
        return $releaseWidget;
    }

    /**
     * The deep link into the account page's tab "rights" at one capability and place (the path of
     * {@see buildPermissionPagePath()}): `capability` and `place`; with `$opensCellEditor`
     * the cell's editor for a person who may change it (the explanation for anyone else); with `$refusalChangeId` the
     * REFUSED history entry the page names (who, where, when)
     */
    public function buildProfileLink(AgentConnection $agentConnection, string $capability, string $placeKey, bool $opensCellEditor = false, ?int $refusalChangeId = null): string
    {
        $linkParameters = ['capability' => $capability, 'place' => $placeKey];
        if ($opensCellEditor) {
            $linkParameters['cell'] = static::LINK_CELL_EDITOR;
        }
        if ($refusalChangeId !== null) {
            $linkParameters['refusal'] = $refusalChangeId;
        }
        return rtrim(AgentConnectionsConfiguration::current()->getPublicBaseUrl(), '/') . $this->buildPermissionPagePath($agentConnection)
            . '?' . http_build_query($linkParameters);
    }

    /**
     * Seam: the path (below the public base URL, with a leading slash, without query) of the page that shows a
     * connection's permissions, the target of every permission link ({@see buildProfileLink()}: the refusal widget's
     * "view the permission", the Slack cards' buttons, "view in the admin"). Default:
     * `<settingsPagePath>/<connectionId>/rights` ({@see AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS}).
     * A host whose permissions page has another route overrides it at the same path; the link keeps its query
     * (`capability`, `place`, `cell`, `refusal`).
     */
    protected function buildPermissionPagePath(AgentConnection $agentConnection): string
    {
        return rtrim(AgentConnectionsConfiguration::current()->getSettingsPagePath(), '/') . '/' . (int)$agentConnection->id . '/' . rawurlencode(AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getProfilesService(): AgentConnectionPermissionProfilesService
    {
        /** @var AgentConnectionPermissionProfilesService $profilesService */
        $profilesService = DDDService::instance()->getService(AgentConnectionPermissionProfilesService::class);
        return $profilesService;
    }

    protected function getOperationsService(): AgentConnectionOperationsService
    {
        /** @var AgentConnectionOperationsService $operationsService */
        $operationsService = DDDService::instance()->getService(AgentConnectionOperationsService::class);
        return $operationsService;
    }
}
