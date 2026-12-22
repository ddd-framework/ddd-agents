<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Conversations\Entitlements\AIConversationEntitlementsService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsAccountRights;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Symfony\Component\HttpFoundation\Cookie;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionImapCredentials;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionShareTarget;
use DDD\Domain\AI\Entities\Connections\AgentConnectionOAuthStart;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelShortfalls;
use DDD\Domain\AI\Entities\Connections\AgentConnectionOAuthCompletion;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLink;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoice;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoices;
use DDD\Domain\AI\Entities\Connections\AgentConnectionChannelsOverview;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\OAuthAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionApprovalRequestsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAccountLinkPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAccountLinkRemovePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAddressChoicesGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAddressPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAddressRemovePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionApprovalAnswerPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionApprovalsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionApprovalsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionActionsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionActionsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionImapPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionMainPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOAuthCallbackGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOAuthStartPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOAuthStartPostResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReleasePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionAccountSpacesReleasePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSettingsPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSlackChannelsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSlackPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSlackUsersGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionSlackWorkspaceGetRequestDto;
use DDD\Presentation\Base\Dtos\RedirectResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsOverviewMCPPackage;
use Throwable;

/**
 * The connection endpoints of an admin API: the account's own connections ("my connections"), the connections the
 * agent may use for it, the system connections, the connect flows (OAuth with its callback, IMAP/SMTP, the Slack bot),
 * name and pause, releases, the standard account per place, channels and account links of a system connection (release and
 * take back a channel, link and unlink a chat user, the bot's workspace channels and people of a Slack connection, the
 * host's choices of the channel form), the approval list. An application mounts them with one controller that sets the prefix, the tag and the gates:
 *
 *     #[Route('/agent-connections')]
 *     class AdminAgentConnectionsController extends AdminController
 *     {
 *         use AdminAgentConnectionsTrait;
 *         protected function throwForbiddenUnlessConnectionsAccessAllowed(): void { … }
 *         protected function mayManageSystemConnections(Account $account): bool { … }
 *         protected function findSystemConnectionsAgentSpaceId(Account $account): ?int { … }
 *     }
 *
 * The OAuth callback (`GET /oauth/{provider}/callback`) is reached by the browser coming back from the provider without
 * the API's session: it must be public in the application's firewall; the signed state of the start proves the row
 * and the account. While AgentConnections is switched off every route answers 403 feature_not_available.
 */
trait AdminAgentConnectionsTrait
{
    /** @var string The HttpOnly cookie that binds an OAuth consent to the browser that started it */
    public const string OAUTH_BROWSER_NONCE_COOKIE = 'agentConnectionOAuthNonce';

    /** The connections the signed-in account sees: its own, the ones released to a space it belongs to, and (with the system right) the agent's system connections; plus the providers that can be connected here. */
    #[Get('/connections')]
    #[Summary('AgentConnections List')]
    public function listAgentConnections(AdminAgentConnectionsGetRequestDto $requestDto): AdminAgentConnectionsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $responseDto = new AdminAgentConnectionsGetResponseDto();
        $seenIds = [];
        $visibleConnections = [...$agentConnectionsService->findOfStage((int)$account->id)->getElements(), ...$agentConnectionsService->findUsableConnectionsOfAccount((int)$account->id, AgentConnectionReach::acrossMemberSpaces())->getElements()];
        if ($this->mayManageSystemConnections($account)) {
            $visibleConnections = [...$visibleConnections, ...$agentConnectionsService->findOfStage(null, true)->getElements()];
        }
        foreach ($visibleConnections as $agentConnection) {
            // a sign-in that never completed cannot be resumed (the sweep ends it): never a row of the list
            if (isset($seenIds[$agentConnection->id]) || $agentConnection->status === AgentConnection::STATUS_IN_PROGRESS) {
                continue;
            }
            $seenIds[$agentConnection->id] = true;
            $responseDto->connections[] = AgentConnectionsOverviewMCPPackage::summarize($agentConnection, $agentConnectionsService, (int)$account->id, AgentConnectionReach::acrossMemberSpaces());
            // The channel overview is system management: a space member who only sees the released bot gets none
            if ($this->isSlackSystemConnection($agentConnection) && $this->mayManageSystemConnections($account)) {
                $agentConnectionChannelsOverview = AgentConnectionChannelsOverview::ofAddresses((int)$agentConnection->id, $agentConnectionsService->findAddressesOfConnection($agentConnection));
                $responseDto->channelsOverviews->add($agentConnectionChannelsOverview);
            }
        }
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        foreach (AgentConnectionsConfiguration::current()->getEnabledProviders() as $provider) {
            $adapter = $agentConnectionAdaptersService->getAdapter($provider);
            if ((!$adapter instanceof OAuthAgentConnectionAdapter || $adapter->isConfigured()) && $this->isProviderOffered($provider, $account)) {
                $responseDto->connectableProviders[] = $provider;
            }
        }
        $responseDto->mayManageSystemConnections = $this->mayManageSystemConnections($account);
        $responseDto->shareableAgentSpaceIds = $this->findShareableAgentSpaceIdsForScreen($account);
        return $responseDto;
    }

    /** One connection with its levels, releases, channels, account links, granted scopes and latest audit rows. */
    #[Get('/connections/{connectionId}', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Details')]
    public function getAgentConnection(AdminAgentConnectionGetRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        return $this->buildDetail($agentConnection, $account);
    }

    /** One page of what the agent did with the account (every provider), newest first, with the total */
    #[Get('/connections/{connectionId}/actions', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Actions')]
    public function listAgentConnectionActions(AdminAgentConnectionActionsGetRequestDto $requestDto): AdminAgentConnectionActionsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $actionsService = $this->getActionsServiceOfEndpoints();
        $responseDto = new AdminAgentConnectionActionsGetResponseDto();
        $responseDto->actions = $actionsService->findPageOfConnection((int)$agentConnection->id, min(200, max(1, $requestDto->limit)), max(0, $requestDto->offset));
        $responseDto->totalCount = $actionsService->countOfConnection((int)$agentConnection->id);
        return $responseDto;
    }

    /**
     * Changes the name or the pause state of a connection; every change is audited. Pausing works for every provider
     * (CONNECTED ↔ PAUSED). Sharing is `release` / `placeLevel`, reading limits `readBoundary`, the standard account
     * `main`: since the connections redesign this route carries nothing else.
     */
    #[Post('/connections/{connectionId}/settings', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Update Settings')]
    public function updateAgentConnectionSettings(AdminAgentConnectionSettingsPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $changes = [];
        $changedPropertyNames = [];
        if ($requestDto->displayName !== null) {
            $agentConnection->displayName = mb_substr(trim($requestDto->displayName), 0, 100) ?: null;
            $changes[] = 'name';
            $changedPropertyNames[] = 'displayName';
        }
        if ($requestDto->paused !== null && in_array($agentConnection->status, [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_PAUSED], true)) {
            $agentConnection->status = $requestDto->paused ? AgentConnection::STATUS_PAUSED : AgentConnection::STATUS_CONNECTED;
            $agentConnection->consecutiveErrorCount = 0;
            $changes[] = $requestDto->paused ? 'paused' : 'resumed';
            $changedPropertyNames[] = 'status';
            $changedPropertyNames[] = 'consecutiveErrorCount';
        }
        if ($changes !== []) {
            $agentConnectionsService->persistPropertiesIgnoringRights($agentConnection, ...$changedPropertyNames);
            $this->getActionsServiceOfEndpoints()->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, (int)$account->id, implode(', ', $changes));
        }
        return $this->buildDetail($agentConnection, $account);
    }

    /**
     * A connection whose drive root is the whole account stays its owner's alone: it is released to no space until
     * that root is removed
     *
     * @deprecated since 0.24.0, no route calls it: every share is refused by
     *     {@see AgentConnectionsService::releaseToAgentSpace()} ({@see AgentConnectionsService::requireNoWholeAccountDriveRootForShare()})
     * @throws AgentConnectionRefusedException
     */
    protected function requireNoWholeAccountDriveRoot(AgentConnection $agentConnection): void
    {
        $this->getAgentConnectionsServiceOfEndpoints()->requireNoWholeAccountDriveRootForShare($agentConnection);
    }

    /** Releases a connection to an agent space with optional per-capability ceilings and boundaries. */
    #[Post('/connections/{connectionId}/release', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Release To Space')]
    public function releaseAgentConnection(AdminAgentConnectionReleasePostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        // the service refuses a root that stays with the owner and a FOLDER boundary of the whole My Drive
        $this->getAgentConnectionsServiceOfEndpoints()->releaseToAgentSpace($agentConnection, $requestDto->agentSpaceId, $this->buildReleaseCeilings($requestDto, $agentConnection, $account), (int)$account->id, $requestDto->scopeBoundaries);
        return $this->buildDetail($agentConnection, $account);
    }

    /**
     * Releases a connection to every agent space the signed-in account may share it with, those created later included
     * ("all spaces" beside "certain spaces"): the covered spaces are asked of the application when the release is read.
     * Replaces the connection's active release of this kind; a release to one space keeps its own levels in its space.
     */
    #[Post('/connections/{connectionId}/releaseToAccountSpaces', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Release To Account Spaces')]
    public function releaseAgentConnectionToAccountSpaces(AdminAgentConnectionAccountSpacesReleasePostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getAgentConnectionsServiceOfEndpoints()->releaseToAccountSpaces($agentConnection, $requestDto->capabilityCeilings, (int)$account->id, $requestDto->scopeBoundaries);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Takes back the release of a connection to every agent space of an account; the releases to single spaces stay. */
    #[Post('/connections/{connectionId}/releaseToAccountSpaces/revoke', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Revoke Release To Account Spaces')]
    public function revokeAgentConnectionAccountSpacesRelease(AdminAgentConnectionGetRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getAgentConnectionsServiceOfEndpoints()->revokeAccountSpacesRelease($agentConnection, (int)$account->id);
        return $this->buildDetail($agentConnection, $account);
    }

    /**
     * Makes the connection the main connection of one capability in one agent space it is shared with (`isMain` true),
     * or clears that (false): the connection the agent uses there when the person names none. One per space and
     * capability: setting it clears the former one. Who may: the same as for sharing the connection with that space.
     */
    #[Post('/connections/{connectionId}/main', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Main In Agent Space')]
    public function setAgentConnectionMainInAgentSpace(AdminAgentConnectionMainPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getAgentConnectionsServiceOfEndpoints()->setMainConnectionOfAgentSpace($agentConnection, $requestDto->agentSpaceId, $requestDto->capability, $requestDto->isMain, (int)$account->id);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Disconnects a connection: revokes it at the provider, deletes its secrets and its releases. */
    #[Post('/connections/{connectionId}/disconnect', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Disconnect')]
    public function disconnectAgentConnection(AdminAgentConnectionGetRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getAgentConnectionsServiceOfEndpoints()->disconnect($agentConnection, (int)$account->id);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Starts the OAuth connect of a provider and returns the consent URL the browser opens. */
    #[Post('/oauth/{provider}/start')]
    #[Summary('AgentConnection OAuth Start')]
    public function startAgentConnectionOAuth(AdminAgentConnectionOAuthStartPostRequestDto $requestDto): AdminAgentConnectionOAuthStartPostResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $provider = strtoupper($requestDto->provider);
        $this->requireProviderOffered($provider, $account);
        if ($requestDto->connectionId !== null) {
            return $this->startAgentConnectionReconsent($requestDto, $account);
        }
        $ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentSpaceId = null;
        if (!$requestDto->systemConnection) {
            $this->requireOwnConnectionsRight();
        }
        if ($requestDto->systemConnection) {
            $this->requireSystemRight($account);
            $ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
            $agentSpaceId = $this->findSystemConnectionsAgentSpaceId($account);
        }
        $connectsService = $this->getConnectsServiceOfEndpoints();
        $agentConnectionShareTarget = $this->resolveConnectShareTarget($requestDto, $account);
        $connectLevelRequests = $this->resolveConnectLevelRequests($requestDto, $account);
        $agentConnectionOAuthStart = $connectLevelRequests->count() === 0
            ? $connectsService->startOAuthConnect($provider, $ownership, (int)$account->id, $this->resolveConnectCapabilities($requestDto, $account), $requestDto->displayName, $requestDto->loginHint, $agentSpaceId, $agentConnectionShareTarget->visibility, $agentConnectionShareTarget->targetAgentSpaceId)
            : $connectsService->startOAuthConnectWithLevels($provider, $ownership, (int)$account->id, $this->resolveConnectCapabilities($requestDto, $account), $connectLevelRequests, $requestDto->displayName, $requestDto->loginHint, $agentSpaceId, $agentConnectionShareTarget->visibility, $agentConnectionShareTarget->targetAgentSpaceId);
        return $this->buildOAuthStartResponse($agentConnectionOAuthStart, $connectsService->buildRedirectUri($provider));
    }

    /**
     * Seam: the levels a new OAuth connect sets per capability once the consent completes (the request's
     * `requestedLevels` without `connectionId`; empty = the capabilities the grant covers start at READ). The service
     * asks for their scopes in the one consent and refuses a level above what the application allows. Override to fix
     * or narrow them per account.
     */
    protected function resolveConnectLevelRequests(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, Account $account): AgentConnectionLevelRequests
    {
        return $this->buildLevelRequestsOfRequestDto($requestDto);
    }

    /**
     * Seam: whether this mounted controller offers a provider: the connect buttons of the list (`connectableProviders`),
     * the OAuth start, a reconsent (by the connection's own provider), the IMAP connect and the Slack bot connect.
     * Default: every provider the application configured. A host that mounts the routes for one work context with
     * fewer providers overrides it (e.g. GOOGLE only).
     */
    protected function isProviderOffered(string $provider, Account $account): bool
    {
        return true;
    }

    /** @throws AgentConnectionRefusedException a provider this controller does not offer (400 `provider_not_offered`) */
    protected function requireProviderOffered(string $provider, Account $account): void
    {
        if (!$this->isProviderOffered($provider, $account)) {
            throw new AgentConnectionRefusedException(sprintf('provider_not_offered: %s is not offered here.', $provider));
        }
    }

    /**
     * Seam: where a new OAuth connection is shared once its consent completes. Default: the request's `visibility`
     * and `targetAgentSpaceId` (the service still checks the share: an account's own connection only, a space the
     * account is a member of). Override to fix the target per host (one space per work context), to create the space
     * first, or to refuse the start (throw, e.g. a ConflictException when the context already has a connection).
     */
    protected function resolveConnectShareTarget(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, Account $account): AgentConnectionShareTarget
    {
        return AgentConnectionShareTarget::of($requestDto->visibility, $requestDto->targetAgentSpaceId);
    }

    /** Incremental consent of an existing connection: the levels take effect when the consent completes */
    protected function startAgentConnectionReconsent(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, Account $account): AdminAgentConnectionOAuthStartPostResponseDto
    {
        $agentConnection = $this->requireManageableConnection($account, (int)$requestDto->connectionId);
        // the connection's own provider decides, not the one the request names
        $this->requireProviderOffered((string)$agentConnection->provider, $account);
        $connectsService = $this->getConnectsServiceOfEndpoints();
        $agentConnectionOAuthStart = $connectsService->startOAuthReconsent($agentConnection, (int)$account->id, $this->resolveReconsentLevelRequests($requestDto, $agentConnection, $account), $requestDto->withMailSignaturePermission);
        return $this->buildOAuthStartResponse($agentConnectionOAuthStart, $connectsService->buildRedirectUri((string)$agentConnection->provider));
    }

    /**
     * Seam: the capabilities a new OAuth connect asks the provider for (empty = every capability of the provider).
     * The service drops those the application does not offer ({@see AgentConnectionsService::findHighestAllowedLevel()}).
     * Override to narrow them per account without copying the action.
     *
     * @return string[] AgentConnectionPermission::CAPABILITY_*
     */
    protected function resolveConnectCapabilities(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, Account $account): array
    {
        return array_values(array_map('strval', $requestDto->capabilities));
    }

    /** Seam: the levels an incremental consent asks for; each is checked against what the application allows */
    protected function resolveReconsentLevelRequests(AdminAgentConnectionOAuthStartPostRequestDto $requestDto, AgentConnection $agentConnection, Account $account): AgentConnectionLevelRequests
    {
        return $this->buildLevelRequestsOfRequestDto($requestDto);
    }

    /** The request's `requestedLevels` as level requests (objects or `{capability, level}` maps) */
    protected function buildLevelRequestsOfRequestDto(AdminAgentConnectionOAuthStartPostRequestDto $requestDto): AgentConnectionLevelRequests
    {
        $levelRequests = AgentConnectionLevelRequests::newInstance();
        foreach ($requestDto->requestedLevels as $requestedLevel) {
            $levelRequest = $requestedLevel instanceof AgentConnectionLevelRequest
                ? $requestedLevel
                : AgentConnectionLevelRequest::of((string)(((array)$requestedLevel)['capability'] ?? ''), (string)(((array)$requestedLevel)['level'] ?? ''));
            $levelRequests->add($levelRequest);
        }
        return $levelRequests;
    }

    /**
     * Seam: the ceilings of a release to a space. The service lowers each to what the application allows and refuses
     * a release that leaves every capability OFF (null = nothing released).
     */
    protected function buildReleaseCeilings(AdminAgentConnectionReleasePostRequestDto $requestDto, AgentConnection $agentConnection, Account $account): ?AgentConnectionCapabilityCeilings
    {
        return $requestDto->capabilityCeilings;
    }

    protected function buildOAuthStartResponse(AgentConnectionOAuthStart $agentConnectionOAuthStart, string $redirectUri): AdminAgentConnectionOAuthStartPostResponseDto
    {
        $responseDto = new AdminAgentConnectionOAuthStartPostResponseDto();
        $responseDto->connectionId = (int)$agentConnectionOAuthStart->agentConnection->id;
        $responseDto->authorizationUrl = $agentConnectionOAuthStart->authorizationUrl;
        $responseDto->redirectUri = $redirectUri;
        // binds the consent to this browser: the callback completes only with this cookie
        $responseDto->headers->setCookie(Cookie::create(static::OAUTH_BROWSER_NONCE_COOKIE, $agentConnectionOAuthStart->browserNonce)
            ->withExpires((new DateTime())->modify("+" . AgentConnectionConnectsService::STATE_VALIDITY_SECONDS . " seconds"))
            ->withPath('/')
            ->withSecure(true)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX));
        return $responseDto;
    }

    /**
     * The browser returns here from the provider's consent screen; the answer is a redirect to the settings page with
     * `connected=<id>` or `connectError=<short reason>`. Public in the firewall: the signed state proves the row and
     * the browser nonce cookie proves the browser that started the connect.
     */
    #[Get('/oauth/{provider}/callback')]
    #[Summary('AgentConnection OAuth Callback')]
    public function completeAgentConnectionOAuth(AdminAgentConnectionOAuthCallbackGetRequestDto $requestDto): RedirectResponseDto
    {
        $currentRequest = DDDService::instance()->getRequestService()->getRequestStack()->getCurrentRequest();
        $browserNonce = $currentRequest?->cookies->get(static::OAUTH_BROWSER_NONCE_COOKIE);
        $redirectResponseDto = $this->buildOAuthCallbackRedirect($requestDto, is_string($browserNonce) ? $browserNonce : null);
        $redirectResponseDto->headers->clearCookie(static::OAUTH_BROWSER_NONCE_COOKIE, '/', null, true, true, Cookie::SAMESITE_LAX);
        return $redirectResponseDto;
    }

    protected function buildOAuthCallbackRedirect(AdminAgentConnectionOAuthCallbackGetRequestDto $requestDto, ?string $browserNonce): RedirectResponseDto
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $settingsUrl = $this->buildOAuthCallbackReturnUrl($requestDto);
        if (!$agentConnectionsConfiguration->isEnabled()) {
            return new RedirectResponseDto($settingsUrl . '?connectError=feature_not_available');
        }
        if ($requestDto->error !== null || $requestDto->code === null || $requestDto->state === null) {
            return new RedirectResponseDto($settingsUrl . '?connectError=' . rawurlencode(mb_substr((string)($requestDto->error ?? 'cancelled'), 0, 60)));
        }
        $connectsService = $this->getConnectsServiceOfEndpoints();
        try {
            $agentConnectionOAuthCompletion = $connectsService->completeOAuthConnectWithLevelShortfalls(strtoupper($requestDto->provider), $requestDto->state, $requestDto->code, $browserNonce);
        } catch (AgentConnectionRefusedException $refused) {
            return new RedirectResponseDto($settingsUrl . '?connectError=' . rawurlencode(mb_substr($refused->getMessage(), 0, 200)));
        }
        return new RedirectResponseDto($this->buildOAuthCallbackCompletedUrl($settingsUrl, $agentConnectionOAuthCompletion));
    }

    /**
     * Seam: the return URL of a completed consent: `?connected=<id>`; a reconsent not granted in full keeps answering
     * `?connectError=<the reason>`. Levels not granted in full add `levelShortfalls=<capability>:<requested>:<granted>,…`
     * ({@see AgentConnectionLevelShortfalls::toQueryParameterValue()}), which the host screen names in its own words.
     */
    protected function buildOAuthCallbackCompletedUrl(string $settingsUrl, AgentConnectionOAuthCompletion $agentConnectionOAuthCompletion): string
    {
        $levelShortfallsParameter = $agentConnectionOAuthCompletion->hasLevelShortfalls()
            ? '&' . AgentConnectionLevelShortfalls::QUERY_PARAMETER . '=' . rawurlencode($agentConnectionOAuthCompletion->levelShortfalls->toQueryParameterValue())
            : '';
        if ($agentConnectionOAuthCompletion->isReconsent && $agentConnectionOAuthCompletion->hasLevelShortfalls()) {
            $refusal = $this->getConnectsServiceOfEndpoints()->buildReconsentShortfallsRefusal($agentConnectionOAuthCompletion->levelShortfalls);
            return $settingsUrl . '?connectError=' . rawurlencode(mb_substr($refusal->getMessage(), 0, 200)) . $levelShortfallsParameter;
        }
        return $settingsUrl . '?connected=' . $agentConnectionOAuthCompletion->agentConnection->id . $levelShortfallsParameter;
    }

    /**
     * Seam: where the browser lands after the consent (without the `connected` / `connectError` parameter). Default:
     * the public base URL plus `settingsPagePath`. A host with a page per audience or a return URL per connection
     * overrides this; it must answer a URL of the application (an open redirect is the host's to avoid).
     */
    protected function buildOAuthCallbackReturnUrl(AdminAgentConnectionOAuthCallbackGetRequestDto $requestDto): string
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        return $agentConnectionsConfiguration->getPublicBaseUrl() . $agentConnectionsConfiguration->getSettingsPagePath();
    }

    /** Connects an IMAP/SMTP mailbox after a verified login; the password is stored encrypted. */
    #[Post('/connections/imap')]
    #[Summary('AgentConnection Connect IMAP')]
    public function connectAgentConnectionImap(AdminAgentConnectionImapPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $this->requireProviderOffered(AgentConnection::PROVIDER_IMAP, $account);
        $ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentSpaceId = null;
        if (!$requestDto->systemConnection) {
            $this->requireOwnConnectionsRight();
        }
        if ($requestDto->systemConnection) {
            $this->requireSystemRight($account);
            $ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
            $agentSpaceId = $this->findSystemConnectionsAgentSpaceId($account);
        }
        $agentConnection = $this->getConnectsServiceOfEndpoints()->connectImapMailbox($ownership, (int)$account->id, AgentConnectionImapCredentials::fromValues([
            'imapHost' => $requestDto->imapHost, 'imapPort' => $requestDto->imapPort, 'smtpHost' => $requestDto->smtpHost,
            'smtpPort' => $requestDto->smtpPort, 'username' => $requestDto->username, 'password' => $requestDto->password,
            'fromAddress' => mb_strtolower(trim($requestDto->fromAddress)), 'draftsFolder' => $requestDto->draftsFolder ?? 'Drafts',
        ]), $requestDto->displayName, $agentSpaceId);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Connects the agent's Slack bot as a system connection. */
    #[Post('/system/slack')]
    #[Summary('AgentConnection Connect Slack Bot')]
    public function connectAgentConnectionSlackBot(AdminAgentConnectionSlackPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $this->requireProviderOffered(AgentConnection::PROVIDER_SLACK, $account);
        $this->requireSystemRight($account);
        $agentSpaceId = $this->findSystemConnectionsAgentSpaceId($account);
        if ($agentSpaceId === null) {
            throw new BadRequestException('No space owns the system connections here.');
        }
        $agentConnection = $this->getConnectsServiceOfEndpoints()->connectSlackBot((int)$account->id, $requestDto->displayName, $agentSpaceId);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Adds or changes a channel or address of a system connection (behaviour, posting use, audience, right). */
    #[Post('/connections/{connectionId}/addresses', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Upsert Address')]
    public function upsertAgentConnectionAddress(AdminAgentConnectionAddressPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        // a space for the channel's conversations: only a manager of the connection (checked above) who is a member of it
        $this->getConnectsServiceOfEndpoints()->upsertAddress(
            $agentConnection,
            $requestDto->externalAddress,
            $requestDto->displayName,
            $requestDto->behaviour,
            $requestDto->postingUse,
            $requestDto->audience,
            $requestDto->requiredAccountRight,
            $requestDto->purposeName,
            $requestDto->watchCooldownMinutes,
            $requestDto->answersWithoutMention,
            $requestDto->agentSpaceId,
            (int)$account->id
        );
        unset($agentConnection->addresses);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Links an external chat user to an account of this application. */
    #[Post('/connections/{connectionId}/accountLinks', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Link Account')]
    public function linkAgentConnectionAccount(AdminAgentConnectionAccountLinkPostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if (!$agentConnection->isAgentOwned()) {
            throw new BadRequestException('Account links belong to a system connection.');
        }
        // the linked account drives conversations through the chat: only a member of the connection's space, and
        // never an account the host keeps out of chat links (e.g. a higher-privileged one)
        if ($agentConnection->agentSpaceId === null
            || !$this->getAgentConnectionsServiceOfEndpoints()->isAccountMemberOfAgentSpace($requestDto->accountId, (int)$agentConnection->agentSpaceId)
            || !$this->mayLinkChatUserToAccount($account, $requestDto->accountId)) {
            throw new ForbiddenException('This account cannot be linked to the connection.');
        }
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $agentConnectionInboundService->linkAccount($agentConnection, $requestDto->externalUserId, $requestDto->accountId, AgentConnectionAccountLink::VERIFIED_BY_ADMIN, null);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Takes back the release of a channel of a system chat connection: the agent no longer answers or posts there. */
    #[Post('/connections/{connectionId}/addresses/remove', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Remove Address')]
    public function removeAgentConnectionAddress(AdminAgentConnectionAddressRemovePostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if ($this->getConnectsServiceOfEndpoints()->removeAddress($agentConnection, $requestDto->externalAddress, (int)$account->id) === null) {
            throw new NotFoundException('address_not_found');
        }
        unset($agentConnection->addresses);
        return $this->buildDetail($agentConnection, $account);
    }

    /** Removes the link of an external chat user to an account: the agent answers that user only with its fixed line again. */
    #[Post('/connections/{connectionId}/accountLinks/remove', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Unlink Account')]
    public function unlinkAgentConnectionAccount(AdminAgentConnectionAccountLinkRemovePostRequestDto $requestDto): AdminAgentConnectionGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if (!$agentConnection->isAgentOwned()) {
            throw new BadRequestException('Account links belong to a system connection.');
        }
        if (!$this->mayUnlinkChatUserFromAccount($account, $agentConnection, $requestDto->externalUserId)) {
            throw new ForbiddenException('The chat user may not be unlinked here.');
        }
        if ($this->getInboundServiceOfEndpoints()->unlinkAccount($agentConnection, $requestDto->externalUserId, (int)$account->id) === null) {
            throw new NotFoundException('account_link_not_found');
        }
        return $this->buildDetail($agentConnection, $account);
    }

    /**
     * The channels of the bot's Slack workspace for the channel screens: each with name, private, member count, whether
     * the bot is a member and, when released, its address and last activity. Cached for minutes (`refresh` asks Slack
     * again); without the scopes `channels:read` / `groups:read` only the released channels, with status MISSING_SCOPE.
     */
    #[Get('/connections/{connectionId}/slack/channels', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Slack Channels')]
    public function listAgentConnectionSlackChannels(AdminAgentConnectionSlackWorkspaceGetRequestDto $requestDto): AdminAgentConnectionSlackChannelsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireSlackSystemConnection($account, $requestDto->connectionId);
        $agentConnectionSlackChannelsRead = $this->getSlackWorkspaceServiceOfEndpoints()->readChannels($agentConnection, $requestDto->refresh);
        $responseDto = new AdminAgentConnectionSlackChannelsGetResponseDto();
        $responseDto->channels = $agentConnectionSlackChannelsRead->channels;
        $responseDto->workspaceRead = $agentConnectionSlackChannelsRead->workspaceRead;
        $responseDto->botName = $agentConnectionSlackChannelsRead->botName;
        return $responseDto;
    }

    /**
     * The people of the bot's Slack workspace (no bots, no deleted users) with their link status: the linked account,
     * how it was linked, when it last wrote to the bot. Without the scope `users:read` only the linked people.
     */
    #[Get('/connections/{connectionId}/slack/users', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Slack Users')]
    public function listAgentConnectionSlackUsers(AdminAgentConnectionSlackWorkspaceGetRequestDto $requestDto): AdminAgentConnectionSlackUsersGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireSlackSystemConnection($account, $requestDto->connectionId);
        $agentConnectionSlackUsersRead = $this->getSlackWorkspaceServiceOfEndpoints()->readUsers($agentConnection, $requestDto->refresh);
        $responseDto = new AdminAgentConnectionSlackUsersGetResponseDto();
        $responseDto->users = $agentConnectionSlackUsersRead->users;
        $responseDto->workspaceRead = $agentConnectionSlackUsersRead->workspaceRead;
        return $responseDto;
    }

    /**
     * The host's choices of the channel form and of a link: the rights a channel may require, the purposes a new
     * conversation of a channel may start as, the accounts a chat user may be linked to. The package names none itself.
     */
    #[Get('/connections/{connectionId}/addressChoices', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Address Choices')]
    public function listAgentConnectionAddressChoices(AdminAgentConnectionGetRequestDto $requestDto): AdminAgentConnectionAddressChoicesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $responseDto = new AdminAgentConnectionAddressChoicesGetResponseDto();
        $responseDto->rightChoices = $this->findAddressRightChoices($account, $agentConnection);
        $responseDto->purposeChoices = $this->findAddressPurposeChoices($account, $agentConnection);
        $responseDto->accountChoices = $agentConnection->isAgentOwned() ? $this->findAccountLinkChoices($account, $agentConnection) : new AgentConnectionAddressChoices();
        return $responseDto;
    }

    /**
     * HOST HOOK: the account rights a channel may require (`requiredAccountRight`: only a linked account holding it is
     * answered there). Default none: the form then offers only "every linked admin". A host lists its admin rights:
     * `AgentConnectionAddressChoice::of('manageInvoices', 'Invoices')`.
     */
    protected function findAddressRightChoices(Account $account, AgentConnection $agentConnection): AgentConnectionAddressChoices
    {
        return new AgentConnectionAddressChoices();
    }

    /**
     * HOST HOOK: the purposes a new conversation of a channel may start as (`purposeName`). Default none: the form then
     * offers only "the admin's own chat". A host lists the purposes it has: `AgentConnectionAddressChoice::of('Support.Run', 'Support')`.
     */
    protected function findAddressPurposeChoices(Account $account, AgentConnection $agentConnection): AgentConnectionAddressChoices
    {
        return new AgentConnectionAddressChoices();
    }

    /**
     * HOST HOOK: the accounts the signed-in account may link a chat user to (`value` = the account id). Default the
     * signed-in account alone, the same rule as {@see mayLinkChatUserToAccount()}; a host that allows more lists them
     * here and widens that hook alike. The link route checks membership and the hook again.
     */
    protected function findAccountLinkChoices(Account $account, AgentConnection $agentConnection): AgentConnectionAddressChoices
    {
        $agentConnectionAddressChoices = new AgentConnectionAddressChoices();
        $agentConnectionAddressChoice = AgentConnectionAddressChoice::of((string)(int)$account->id, trim((string)($account->email ?? '')) !== '' ? (string)$account->email : '#' . (int)$account->id);
        $agentConnectionAddressChoices->add($agentConnectionAddressChoice);
        return $agentConnectionAddressChoices;
    }

    /** Whether a connection is the agent's Slack bot (the channel and people screens belong to it) */
    protected function isSlackSystemConnection(AgentConnection $agentConnection): bool
    {
        return $agentConnection->provider === AgentConnection::PROVIDER_SLACK && $agentConnection->isAgentOwned();
    }

    /** A manageable connection that is the agent's Slack bot; 400 for any other */
    protected function requireSlackSystemConnection(Account $account, int $agentConnectionId): AgentConnection
    {
        $agentConnection = $this->requireManageableConnection($account, $agentConnectionId);
        if (!$this->isSlackSystemConnection($agentConnection)) {
            throw new BadRequestException('The workspace screens belong to the agent\'s Slack connection.');
        }
        return $agentConnection;
    }

    /** The approval requests the signed-in account may answer. */
    #[Get('/approvals')]
    #[Summary('AgentConnection Approvals List')]
    public function listAgentConnectionApprovals(AdminAgentConnectionApprovalsGetRequestDto $requestDto): AdminAgentConnectionApprovalsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $responseDto = new AdminAgentConnectionApprovalsGetResponseDto();
        $responseDto->approvalRequests = $this->getApprovalRequestsServiceOfEndpoints()->findAnswerableByAccount((int)$account->id, $requestDto->includeAnswered);
        return $responseDto;
    }

    /** Answers an approval request; an approval runs the stored step after a content check. */
    #[Post('/approvals/{approvalRequestId}/answer', requirements: ['approvalRequestId' => '\d+'])]
    #[Summary('AgentConnection Approval Answer')]
    public function answerAgentConnectionApproval(AdminAgentConnectionApprovalAnswerPostRequestDto $requestDto): AdminAgentConnectionApprovalsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $approvalRequestsService = $this->getApprovalRequestsServiceOfEndpoints();
        $agentConnectionApprovalRequest = $approvalRequestsService->findIgnoringRights($requestDto->approvalRequestId);
        if (!$agentConnectionApprovalRequest instanceof AgentConnectionApprovalRequest) {
            throw new NotFoundException('approval_not_found');
        }
        $approvalRequestsService->answer($agentConnectionApprovalRequest, $requestDto->option, (int)$account->id, AgentConnectionApprovalRequest::ANSWERED_VIA_ADMIN);
        $responseDto = new AdminAgentConnectionApprovalsGetResponseDto();
        $responseDto->approvalRequests = $approvalRequestsService->findAnswerableByAccount((int)$account->id, false);
        return $responseDto;
    }

    protected function buildDetail(AgentConnection $agentConnection, Account $account): AdminAgentConnectionGetResponseDto
    {
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $responseDto = new AdminAgentConnectionGetResponseDto();
        $responseDto->connection = AgentConnectionsOverviewMCPPackage::summarize($agentConnection, $agentConnectionsService, (int)$account->id, AgentConnectionReach::acrossMemberSpaces());
        $responseDto->permissions = AgentConnectionPermissions::newInstance();
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $responseDto->permissions->add($agentConnectionPermission);
        }
        $responseDto->releases = AgentConnectionReleases::newInstance();
        foreach ($agentConnectionsService->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            $responseDto->releases->add($agentConnectionRelease);
        }
        if ($agentConnectionsService->findActiveAccountSpacesReleaseOfConnection($agentConnection) !== null) {
            foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $effectiveRelease) {
                if ($effectiveRelease->isProjection()) {
                    $responseDto->accountSpacesReleaseAgentSpaceIds[] = (int)$effectiveRelease->agentSpaceId;
                }
            }
        }
        // the channel settings (required right, purpose, audience) and the chat user → account links are management data:
        // an account that only reads the connection (a space member through a release) gets neither
        if ($this->mayManageConnection($account, $agentConnection)) {
            $responseDto->addresses = $agentConnectionsService->findAddressesOfConnection($agentConnection);
            $responseDto->accountLinks = $agentConnection->isAgentOwned() ? $agentConnectionsService->findAccountLinksOfConnection($agentConnection) : null;
        }
        $responseDto->actions = $this->getActionsServiceOfEndpoints()->findLatestOfConnection((int)$agentConnection->id, 100);
        $responseDto->grantedScopes = $agentConnection->getGrantedScopeList();
        foreach ($responseDto->permissions->getElements() as $agentConnectionPermission) {
            $capability = (string)$agentConnectionPermission->capability;
            $responseDto->grantedLevels[] = AgentConnectionLevelRequest::of($capability, $agentConnectionsService->findHighestGrantedLevel($agentConnection, $capability));
            $allowedLevelRequest = AgentConnectionLevelRequest::of($capability, $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability));
            $responseDto->allowedLevels->add($allowedLevelRequest);
        }
        return $responseDto;
    }

    /** @deprecated since 0.21.3: the detail reads through {@see AgentConnectionsService::findAddressesOfConnection()} / {@see AgentConnectionsService::findAccountLinksOfConnection()} */
    protected function findRowsOfConnection(DBEntitySet $repository, AgentConnection $agentConnection): mixed
    {
        $alias = $repository::getBaseModelAlias();
        $queryBuilder = $repository::createQueryBuilder(true);
        $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
        return $repository->find($queryBuilder, false);
    }

    /** @throws ForbiddenException */
    protected function requireConnectionsAccount(): Account
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled()) {
            throw new ForbiddenException('feature_not_available');
        }
        $this->throwForbiddenUnlessConnectionsAccessAllowed();
        $account = AuthService::instance()->getAccount();
        if (!$account instanceof Account || !isset($account->id)) {
            throw new ForbiddenException('Sign in first.');
        }
        return $account;
    }

    /** The owner, an account that reaches it through a release, or a manager of system connections may read it */
    protected function requireReadableConnection(Account $account, int $agentConnectionId): AgentConnection
    {
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $agentConnection = $agentConnectionsService->findIgnoringRights($agentConnectionId);
        if (!$agentConnection instanceof AgentConnection
            || !$agentConnection->belongsToStage(AgentConnectionsConfiguration::current()->getCurrentStage())
            || ($agentConnectionsService->getAccessOfAccount($agentConnection, (int)$account->id, AgentConnectionReach::acrossMemberSpaces()) === null
                && !($agentConnection->isAgentOwned() && $this->mayManageSystemConnections($account)))) {
            throw new NotFoundException('connection_not_found');
        }
        return $agentConnection;
    }

    /** The owner of a mode-1 connection (with the right to manage own connections), or a manager of system connections */
    protected function requireManageableConnection(Account $account, int $agentConnectionId): AgentConnection
    {
        $agentConnection = $this->requireReadableConnection($account, $agentConnectionId);
        if (!$agentConnection->isAgentOwned()) {
            $this->requireOwnConnectionsRight();
        }
        $isOwner = !$agentConnection->isAgentOwned() && (int)$agentConnection->accountId === (int)$account->id;
        if (!$isOwner && !($agentConnection->isAgentOwned() && $this->mayManageSystemConnections($account))) {
            throw new ForbiddenException('Only the owner changes this connection.');
        }
        return $agentConnection;
    }

    /**
     * Whether the account may manage the connection, the rule of {@see requireManageableConnection()} without throwing:
     * a system connection with the system right, an own connection with the right to manage own connections
     */
    protected function mayManageConnection(Account $account, AgentConnection $agentConnection): bool
    {
        if ($agentConnection->isAgentOwned()) {
            return $this->mayManageSystemConnections($account);
        }
        return (int)$agentConnection->accountId === (int)$account->id && $this->holdsConnectionsRight(AgentConnectionsAccountRights::MANAGE_OWN_AGENT_CONNECTIONS);
    }

    /** The right to connect and manage the account's own connections ({@see AgentConnectionsAccountRights}) */
    protected function requireOwnConnectionsRight(): void
    {
        if (!$this->holdsConnectionsRight(AgentConnectionsAccountRights::MANAGE_OWN_AGENT_CONNECTIONS)) {
            throw new ForbiddenException('Managing own connections needs the right ' . AgentConnectionsAccountRights::MANAGE_OWN_AGENT_CONNECTIONS . '.');
        }
    }

    /** Whether the signed-in account holds a right of AgentConnections (the application's rights object or mapping) */
    protected function holdsConnectionsRight(string $rightName): bool
    {
        /** @var AIConversationEntitlementsService $aIConversationEntitlementsService */
        $aIConversationEntitlementsService = DDDService::instance()->getService(AIConversationEntitlementsService::class);
        $accountRights = $aIConversationEntitlementsService->findComposedAccountRightsOfCurrentAccount();
        return $accountRights !== null && $accountRights->getMissingRightNames([$rightName]) === [];
    }

    protected function requireSystemRight(Account $account): void
    {
        if (!$this->mayManageSystemConnections($account)) {
            throw new ForbiddenException('Managing the agent\'s system connections needs the system right.');
        }
    }

    /** @return int[] */
    protected function findShareableAgentSpaceIdsForScreen(Account $account): array
    {
        return [];
    }

    /**
     * HOST HOOK: whether `$linkingAccount` may link a chat user to `$targetAccountId` (beyond membership of the
     * connection's space). Default: only to itself; a host allows more (e.g. accounts of equal or lower privilege).
     */
    protected function mayLinkChatUserToAccount(Account $linkingAccount, int $targetAccountId): bool
    {
        return (int)$linkingAccount->id === $targetAccountId;
    }

    /**
     * HOST HOOK: whether `$unlinkingAccount` may remove the link of `$externalUserId` on this connection. Default: yes
     * (whoever manages the system connection may unlink anyone; `mayLinkChatUserToAccount()` is not consulted).
     */
    protected function mayUnlinkChatUserFromAccount(Account $unlinkingAccount, AgentConnection $agentConnection, string $externalUserId): bool
    {
        return true;
    }

    /** HOST HOOK: who may use these endpoints at all */
    protected function throwForbiddenUnlessConnectionsAccessAllowed(): void
    {
    }

    /** HOST HOOK: whether the account manages the agent's system connections; default the right `manageSystemAgentConnections` */
    protected function mayManageSystemConnections(Account $account): bool
    {
        return $this->holdsConnectionsRight(AgentConnectionsAccountRights::MANAGE_SYSTEM_AGENT_CONNECTIONS);
    }

    /** HOST HOOK: the agent space that owns the system connections this account installs */
    protected function findSystemConnectionsAgentSpaceId(Account $account): ?int
    {
        return null;
    }

    protected function getAgentConnectionsServiceOfEndpoints(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getConnectsServiceOfEndpoints(): AgentConnectionConnectsService
    {
        /** @var AgentConnectionConnectsService $agentConnectionConnectsService */
        $agentConnectionConnectsService = DDDService::instance()->getService(AgentConnectionConnectsService::class);
        return $agentConnectionConnectsService;
    }

    protected function getInboundServiceOfEndpoints(): AgentConnectionInboundService
    {
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        return $agentConnectionInboundService;
    }

    protected function getSlackWorkspaceServiceOfEndpoints(): AgentConnectionSlackWorkspaceService
    {
        /** @var AgentConnectionSlackWorkspaceService $agentConnectionSlackWorkspaceService */
        $agentConnectionSlackWorkspaceService = DDDService::instance()->getService(AgentConnectionSlackWorkspaceService::class);
        return $agentConnectionSlackWorkspaceService;
    }

    protected function getActionsServiceOfEndpoints(): AgentConnectionActionsService
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        return $agentConnectionActionsService;
    }

    protected function getApprovalRequestsServiceOfEndpoints(): AgentConnectionApprovalRequestsService
    {
        /** @var AgentConnectionApprovalRequestsService $agentConnectionApprovalRequestsService */
        $agentConnectionApprovalRequestsService = DDDService::instance()->getService(AgentConnectionApprovalRequestsService::class);
        return $agentConnectionApprovalRequestsService;
    }
}
