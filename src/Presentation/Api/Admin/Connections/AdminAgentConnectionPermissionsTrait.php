<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChanges;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionLevelName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionSettingsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionApproverPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionCeilingsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChoiceGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChoiceGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionCeilingsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionOwnerRequestPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionChangePreviewGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionChangeRevertPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionChangesGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionChangesGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionExplainGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionExplanationGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionProfileGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPermissionsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPlaceLevelPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPlaceLevelPreviewGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPresetsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPurposePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPurposePreviewGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionPurposesConfirmPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReadBoundaryChoicesGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReadBoundaryChoicesGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReadBoundaryPostRequestDto;
use DDD\Presentation\Base\Dtos\FileResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The permission endpoints of the connections (since the permissions release): the profiles of every connection the account sees (the
 * list and the comparison), one profile, what a connection is for (with its preview), the reset to the preset, the
 * level of one capability in one place (with its preview), who approves, the switch "on your explicit request", the
 * explanation of a cell, the history with its filters, export and revert, the application's ceilings, the presets per
 * purpose, what the agent may read in a place (with its choices) and which connection the agent takes in a space. It is mounted beside
 * {@see AdminAgentConnectionsTrait} in the same controller (it uses that trait's account and rights helpers):
 *
 *     class AdminAgentConnectionsController extends AdminController
 *     {
 *         use AdminAgentConnectionsTrait, AdminAgentConnectionPermissionsTrait;
 *     }
 *
 * Who may read and change is the rule of the connection endpoints: the owner of a personal connection, a manager of
 * system connections for a system connection; a member who reaches a connection through a release reads its profile.
 */
trait AdminAgentConnectionPermissionsTrait
{
    /** The permission profiles of the connections the account sees (the list), or of the named ones (the comparison) */
    #[Get('/connections/permissions')]
    #[Summary('AgentConnections Permissions')]
    public function listAgentConnectionPermissions(AdminAgentConnectionPermissionsGetRequestDto $requestDto): AdminAgentConnectionPermissionsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $responseDto = new AdminAgentConnectionPermissionsGetResponseDto();
        $requestedIds = $requestDto->connectionIds !== null && trim($requestDto->connectionIds) !== ''
            ? array_values(array_filter(array_map('intval', explode(',', $requestDto->connectionIds)), static fn(int $agentConnectionId): bool => $agentConnectionId > 0))
            : null;
        foreach ($this->findPermissionConnectionsOfAccount($account)->getElements() as $agentConnection) {
            if ($requestedIds !== null && !in_array((int)$agentConnection->id, $requestedIds, true)) {
                continue;
            }
            $profile = $this->buildPermissionProfile($agentConnection, $account);
            $responseDto->profiles[] = $profile;
            $responseDto->cappedCapabilities = array_values(array_unique([...$responseDto->cappedCapabilities, ...$profile->cappedCapabilities]));
        }
        $responseDto->mayManageSystemConnections = $this->mayManageSystemConnections($account);
        $responseDto->levelNames = AgentConnectionLevelName::buildAll();
        return $responseDto;
    }

    /** The starting profiles of the purposes (the presets page): levels per capability, places, approver, main rule, the switch */
    #[Get('/connections/presets')]
    #[Summary('AgentConnections Purpose Presets')]
    public function listAgentConnectionPresets(): AdminAgentConnectionPresetsGetResponseDto
    {
        $this->requireConnectionsAccount();
        $responseDto = new AdminAgentConnectionPresetsGetResponseDto();
        $responseDto->presets = $this->getPermissionProfilesServiceOfEndpoints()->buildPresets();
        $responseDto->levelNames = AgentConnectionLevelName::buildAll();
        return $responseDto;
    }

    /**
     * Which connection the agent takes in one agent space: per capability the main connection, the others that may
     * act there, the ones that may not (of the connections the account sees)
     */
    #[Get('/connections/choice')]
    #[Summary('AgentConnections Choice Per Space')]
    public function getAgentConnectionChoice(AdminAgentConnectionChoiceGetRequestDto $requestDto): AdminAgentConnectionChoiceGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $profilesService = $this->getPermissionProfilesServiceOfEndpoints();
        $agentConnections = $this->findPermissionConnectionsOfAccount($account);
        $responseDto = new AdminAgentConnectionChoiceGetResponseDto();
        $responseDto->agentSpaces = $profilesService->findChoiceAgentSpaces($agentConnections);
        $agentSpaceId = $requestDto->ownPlace ? null : ($requestDto->agentSpaceId ?? ($responseDto->agentSpaces[0]->referenceId ?? null));
        if ($agentSpaceId === null && !$requestDto->ownPlace) {
            return $responseDto;
        }
        $mayChangeByConnectionId = [];
        foreach ($agentConnections->getElements() as $agentConnection) {
            $mayChangeByConnectionId[(int)$agentConnection->id] = $this->mayManageConnection($account, $agentConnection);
        }
        $responseDto->choice = $profilesService->buildConnectionChoice($agentSpaceId, $agentConnections, (int)$account->id, $mayChangeByConnectionId);
        return $responseDto;
    }

    /** The permission profile of one connection */
    #[Get('/connections/{connectionId}/profile', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Permission Profile')]
    public function getAgentConnectionPermissionProfile(AdminAgentConnectionGetRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($agentConnection, $account);
        return $responseDto;
    }

    /** What a change of the purpose (or a reset to the preset: the current purpose) would do, line by line */
    #[Get('/connections/{connectionId}/purpose/preview', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Purpose Preview')]
    public function previewAgentConnectionPurpose(AdminAgentConnectionPurposePreviewGetRequestDto $requestDto): AdminAgentConnectionPermissionChangePreviewGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $responseDto = new AdminAgentConnectionPermissionChangePreviewGetResponseDto();
        $responseDto->preview = $this->getPermissionSettingsServiceOfEndpoints()->previewPurposeChange($agentConnection, $requestDto->purpose, (int)$account->id);
        return $responseDto;
    }

    /**
     * Sets what the account is for (PERSONAL, AGENT, TEAM) and takes the preset: every lowering, and the raises the
     * person ticked. The same purpose again resets the profile to its preset.
     */
    #[Post('/connections/{connectionId}/purpose', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Purpose')]
    public function setAgentConnectionPurpose(AdminAgentConnectionPurposePostRequestDto $requestDto): AdminAgentConnectionPermissionChangePreviewGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $acceptedLineKeys = array_values(array_filter($requestDto->acceptedLineKeys, 'is_string'));
        $responseDto = new AdminAgentConnectionPermissionChangePreviewGetResponseDto();
        $responseDto->preview = $this->getPermissionSettingsServiceOfEndpoints()->setPurpose($agentConnection, $requestDto->purpose, (int)$account->id, $acceptedLineKeys, $requestDto->keepReleases);
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /**
     * Confirms what several accounts are for (an account connected before purposes existed): stores the purpose only,
     * never a level, place, approver or main mark. Every row is checked first (manageable, not confirmed yet, a purpose
     * that fits): one refusal stores nothing. Answers the list.
     */
    #[Post('/connections/purposes/confirm')]
    #[Summary('AgentConnections Confirm Purposes')]
    public function confirmAgentConnectionPurposes(AdminAgentConnectionPurposesConfirmPostRequestDto $requestDto): AdminAgentConnectionsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $permissionSettingsService = $this->getPermissionSettingsServiceOfEndpoints();
        $confirmations = [];
        foreach ($requestDto->confirmations->getElements() as $purposeConfirmation) {
            $agentConnection = $this->requireManageableConnection($account, $purposeConfirmation->connectionId);
            $permissionSettingsService->requirePurposeConfirmable($agentConnection, $purposeConfirmation->purpose);
            $confirmations[] = [$agentConnection, $purposeConfirmation->purpose];
        }
        foreach ($confirmations as [$agentConnection, $purpose]) {
            $permissionSettingsService->confirmPurpose($agentConnection, $purpose, (int)$account->id);
        }
        return $this->listAgentConnections(new AdminAgentConnectionsGetRequestDto());
    }

    /** What setting one capability in one place would do: the approvals that lapse, the schedules that stop */
    #[Get('/connections/{connectionId}/placeLevel/preview', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Place Level Preview')]
    public function previewAgentConnectionPlaceLevel(AdminAgentConnectionPlaceLevelPreviewGetRequestDto $requestDto): AdminAgentConnectionPermissionChangePreviewGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $responseDto = new AdminAgentConnectionPermissionChangePreviewGetResponseDto();
        $responseDto->preview = $this->getPermissionSettingsServiceOfEndpoints()->previewPlaceLevel(
            $agentConnection,
            $this->resolvePlaceKey($requestDto->placeKey),
            $requestDto->capability,
            $requestDto->level
        );
        return $responseDto;
    }

    /**
     * Sets one capability in one place: "owner" sets the connection's own level; a space OFF (not released),
     * FOLLOWS_CONNECTION or a level (a personal account at most "… with approval")
     */
    #[Post('/connections/{connectionId}/placeLevel', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Place Level')]
    public function setAgentConnectionPlaceLevel(AdminAgentConnectionPlaceLevelPostRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getPermissionSettingsServiceOfEndpoints()->setPlaceLevel(
            $agentConnection,
            $this->resolvePlaceKey($requestDto->placeKey),
            $requestDto->capability,
            $requestDto->level,
            (int)$account->id
        );
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /**
     * What the agent may read of one capability in one place ("narrow the reading"): the labels, calendars, contact
     * groups, folders or channels; none = everything the level allows. "owner" narrows the connection itself, a space
     * the connection's release there.
     */
    #[Post('/connections/{connectionId}/readBoundary', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Read Boundary')]
    public function setAgentConnectionReadBoundary(AdminAgentConnectionReadBoundaryPostRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getPermissionSettingsServiceOfEndpoints()->setReadBoundary(
            $agentConnection,
            $this->resolvePlaceKey($requestDto->placeKey),
            $requestDto->capability,
            array_values(array_filter($requestDto->values, 'is_string')),
            (int)$account->id
        );
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /** What can be picked to narrow the reading of one capability, with names (asks the provider where it lists them) */
    #[Get('/connections/{connectionId}/readBoundary/choices', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Read Boundary Choices')]
    public function listAgentConnectionReadBoundaryChoices(AdminAgentConnectionReadBoundaryChoicesGetRequestDto $requestDto): AdminAgentConnectionReadBoundaryChoicesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $responseDto = new AdminAgentConnectionReadBoundaryChoicesGetResponseDto();
        $responseDto->choices = $this->getPermissionProfilesServiceOfEndpoints()->findReadBoundaryChoices($agentConnection, $requestDto->capability);
        return $responseDto;
    }

    /** Who approves a step another person asked for: OWNER (the connection's owner) or ASKER (the person who asked) */
    #[Post('/connections/{connectionId}/approver', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Approver')]
    public function setAgentConnectionApprover(AdminAgentConnectionApproverPostRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getPermissionSettingsServiceOfEndpoints()->setApproverRule($agentConnection, $requestDto->approverRule, (int)$account->id);
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /** The switch "on your explicit request" of a personal connection */
    #[Post('/connections/{connectionId}/ownerRequest', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Set Owner Request')]
    public function setAgentConnectionOwnerRequest(AdminAgentConnectionOwnerRequestPostRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $this->getPermissionSettingsServiceOfEndpoints()->setOwnerRequestAllowed($agentConnection, $requestDto->isAllowed, (int)$account->id);
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /** Why the agent may (not) do a step of one capability in one place: the three limits, who changes it, the ways out */
    #[Get('/connections/{connectionId}/explain', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Explain Permission')]
    public function explainAgentConnectionPermission(AdminAgentConnectionPermissionExplainGetRequestDto $requestDto): AdminAgentConnectionPermissionExplanationGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $this->resolvePlaceKey($requestDto->placeKey);
        $responseDto = new AdminAgentConnectionPermissionExplanationGetResponseDto();
        $responseDto->explanation = $this->getPermissionProfilesServiceOfEndpoints()->explain(
            $agentConnection,
            $requestDto->capability,
            $requestDto->placeKey,
            (int)$account->id,
            $requestDto->neededLevel !== null && $requestDto->neededLevel !== '' ? $requestDto->neededLevel : null,
            $this->mayManageConnection($account, $agentConnection)
        );
        return $responseDto;
    }

    /**
     * The history of the permissions: of one connection, or of every connection the account sees with the
     * application's ceilings; newest first, typed from → to, refusals and uses on request included
     */
    #[Get('/connections/permissionChanges')]
    #[Summary('AgentConnections Permission Changes')]
    public function listAgentConnectionPermissionChanges(AdminAgentConnectionPermissionChangesGetRequestDto $requestDto): AdminAgentConnectionPermissionChangesGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $permissionChangeConnections = $this->findPermissionChangeConnections($account, $requestDto);
        $responseDto = new AdminAgentConnectionPermissionChangesGetResponseDto();
        $responseDto->changes = $this->findPermissionChangesOfRequest(
            $requestDto,
            $permissionChangeConnections,
            max(1, min(AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_READ, $requestDto->limit)),
            max(0, $requestDto->offset)
        );
        $responseDto->names = $this->buildPermissionChangeNames($responseDto->changes, $permissionChangeConnections);
        return $responseDto;
    }

    /** The history with the same filters as a CSV file (newest first, at most {@see AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_EXPORT}) */
    #[Get('/connections/permissionChanges/export')]
    #[Summary('AgentConnections Permission Changes Export')]
    public function exportAgentConnectionPermissionChanges(AdminAgentConnectionPermissionChangesGetRequestDto $requestDto): FileResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $permissionChangeConnections = $this->findPermissionChangeConnections($account, $requestDto);
        $permissionChangesService = $this->getPermissionChangesServiceOfEndpoints();
        $allChanges = AgentConnectionPermissionChanges::newInstance();
        for ($offset = 0; $offset < AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_EXPORT; $offset += AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_READ) {
            $pageOfChanges = $this->findPermissionChangesOfRequest($requestDto, $permissionChangeConnections, AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_READ, $offset);
            foreach ($pageOfChanges->getElements() as $permissionChange) {
                $allChanges->add($permissionChange);
            }
            if ($pageOfChanges->count() < AgentConnectionPermissionChangesService::MAXIMUM_ENTRIES_PER_READ) {
                break;
            }
        }
        $labelsByReference = [];
        foreach ($this->buildPermissionChangeNames($allChanges, $permissionChangeConnections) as $permissionName) {
            $prefix = match ($permissionName->kind) {
                AgentConnectionPermissionName::KIND_CONNECTION => 'c',
                AgentConnectionPermissionName::KIND_AGENT_SPACE => 's',
                default => 'a',
            };
            $labelsByReference[$prefix . $permissionName->referenceId] = $permissionName->label;
        }
        $csvText = AgentConnectionPermissionChangesService::buildCsv($permissionChangesService->buildExportRows($allChanges, $labelsByReference));
        $fileName = 'permission-history-' . (new DateTime())->format('Y-m-d') . '.csv';
        return new FileResponseDto($csvText, 200, ['Content-Disposition' => 'attachment; filename="' . $fileName . '"'], 'text/csv; charset=utf-8');
    }

    /** Takes back one entry of the history (a level, a release, a main mark, the approver rule, the switch, the purpose) */
    #[Post('/connections/permissionChanges/{permissionChangeId}/revert', requirements: ['permissionChangeId' => '\d+'])]
    #[Summary('AgentConnection Revert Permission Change')]
    public function revertAgentConnectionPermissionChange(AdminAgentConnectionPermissionChangeRevertPostRequestDto $requestDto): AdminAgentConnectionPermissionProfileGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $permissionChange = $this->getPermissionChangesServiceOfEndpoints()->findIgnoringRights($requestDto->permissionChangeId);
        if (!$permissionChange instanceof AgentConnectionPermissionChange || $permissionChange->agentConnectionId === null) {
            throw new NotFoundException('permission_change_not_found');
        }
        $agentConnection = $this->requireManageableConnection($account, (int)$permissionChange->agentConnectionId);
        $this->getPermissionSettingsServiceOfEndpoints()->revert($permissionChange, $agentConnection, (int)$account->id);
        $responseDto = new AdminAgentConnectionPermissionProfileGetResponseDto();
        $responseDto->profile = $this->buildPermissionProfile($this->reloadConnection($agentConnection), $account);
        return $responseDto;
    }

    /** The application's ceilings per capability and provider, and the connections they cap now (read-only) */
    #[Get('/connections/ceilings')]
    #[Summary('AgentConnections Application Ceilings')]
    public function listAgentConnectionCeilings(AdminAgentConnectionCeilingsGetRequestDto $requestDto): AdminAgentConnectionCeilingsGetResponseDto
    {
        $this->requireConnectionsAccount();
        $responseDto = new AdminAgentConnectionCeilingsGetResponseDto();
        $responseDto->ceilings = $this->getPermissionProfilesServiceOfEndpoints()->buildApplicationCeilings();
        return $responseDto;
    }

    /**
     * The connections whose permissions the account sees: its own, the ones it reaches through a release, and (with
     * the system right) the system connections; without repeats
     */
    protected function findPermissionConnectionsOfAccount(Account $account): AgentConnections
    {
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $visibleConnections = [
            ...$agentConnectionsService->findOfStage((int)$account->id)->getElements(),
            ...$agentConnectionsService->findUsableConnectionsOfAccount((int)$account->id, AgentConnectionReach::acrossMemberSpaces())->getElements(),
        ];
        if ($this->mayManageSystemConnections($account)) {
            $visibleConnections = [...$visibleConnections, ...$agentConnectionsService->findOfStage(null, true)->getElements()];
        }
        $permissionConnections = AgentConnections::newInstance();
        foreach ($visibleConnections as $agentConnection) {
            $permissionConnections->add($agentConnection);
        }
        return $permissionConnections;
    }

    /** The connections a history request reads: the named one (it must be readable), else every one the account sees */
    protected function findPermissionChangeConnections(Account $account, AdminAgentConnectionPermissionChangesGetRequestDto $requestDto): AgentConnections
    {
        if ($requestDto->connectionId !== null) {
            $permissionChangeConnections = AgentConnections::newInstance();
            $readableConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
            $permissionChangeConnections->add($readableConnection);
            return $permissionChangeConnections;
        }
        return $this->findPermissionConnectionsOfAccount($account);
    }

    /** One page of the history with the request's filters (kinds, capability, space, person, time range, refusals) */
    protected function findPermissionChangesOfRequest(AdminAgentConnectionPermissionChangesGetRequestDto $requestDto, AgentConnections $permissionChangeConnections, int $limit, int $offset): AgentConnectionPermissionChanges
    {
        $kinds = $requestDto->kinds !== null && trim($requestDto->kinds) !== ''
            ? array_values(array_intersect(array_map('trim', explode(',', $requestDto->kinds)), AgentConnectionPermissionChange::KINDS))
            : [];
        return $this->getPermissionChangesServiceOfEndpoints()->findChanges(
            array_map('intval', $permissionChangeConnections->getEntityIds()),
            $requestDto->connectionId === null,
            $kinds,
            $requestDto->capability !== null && $requestDto->capability !== '' ? $requestDto->capability : null,
            $requestDto->agentSpaceId,
            $requestDto->accountId,
            !$requestDto->withoutRefusals,
            static::parsePermissionChangeMoment($requestDto->since, 'since', false),
            $limit,
            $offset,
            static::parsePermissionChangeMoment($requestDto->until, 'until', true)
        );
    }

    /**
     * A moment of the history filter: a date (`2030-12-09`: its start; `$isEnd`: the start of the next day, so the
     * day is included) or a time with offset (ISO 8601); null for none; 400 for anything else
     */
    protected static function parsePermissionChangeMoment(?string $value, string $parameterName, bool $isEnd): ?DateTime
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $moment = DateTime::createFromFormat('!Y-m-d', $value);
            if ($moment === false || $moment->format('Y-m-d') !== $value) {
                throw new BadRequestException("$parameterName: a date YYYY-MM-DD or a time with offset (ISO 8601).");
            }
            $dayStart = new DateTime($moment->format('Y-m-d 00:00:00'));
            return $isEnd ? $dayStart->modify('+1 day') : $dayStart;
        }
        $moment = DateTime::createFromFormat(DATE_ATOM, $value) ?: DateTime::createFromFormat('Y-m-d\TH:i:s.vP', $value);
        if ($moment === false) {
            throw new BadRequestException("$parameterName: a date YYYY-MM-DD or a time with offset (ISO 8601).");
        }
        return new DateTime($moment->format(DATE_ATOM));
    }

    protected function buildPermissionProfile(AgentConnection $agentConnection, Account $account): AgentConnectionPermissionProfile
    {
        return $this->getPermissionProfilesServiceOfEndpoints()->buildProfile($agentConnection, (int)$account->id, $this->mayManageConnection($account, $agentConnection));
    }

    /** The space of a place key ("owner" = null); 400 for an unknown key */
    protected function resolvePlaceKey(string $placeKey): ?int
    {
        if ($placeKey === AgentConnectionPermissionProfilesService::PLACE_KEY_OWNER) {
            return null;
        }
        $agentSpaceId = AgentConnectionPermissionProfilesService::findAgentSpaceIdOfPlaceKey($placeKey);
        if ($agentSpaceId === null) {
            throw new BadRequestException('placeKey: "owner" or "space-<id>".');
        }
        return $agentSpaceId;
    }

    /** The connection read again (its releases and settings changed) */
    protected function reloadConnection(AgentConnection $agentConnection): AgentConnection
    {
        $reloadedConnection = $this->getAgentConnectionsServiceOfEndpoints()->findIgnoringRights((int)$agentConnection->id);
        if (!$reloadedConnection instanceof AgentConnection) {
            throw new ForbiddenException('connection_not_found');
        }
        return $reloadedConnection;
    }

    /**
     * The names of the accounts, connections and spaces the entries name
     *
     * @return AgentConnectionPermissionName[]
     */
    protected function buildPermissionChangeNames(AgentConnectionPermissionChanges $permissionChanges, AgentConnections $permissionChangeConnections): array
    {
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $connectionsById = [];
        foreach ($permissionChangeConnections->getElements() as $agentConnection) {
            $connectionsById[(int)$agentConnection->id] = $agentConnection;
        }
        $names = [];
        foreach ($permissionChanges->getElements() as $permissionChange) {
            if ($permissionChange->agentConnectionId !== null && isset($connectionsById[(int)$permissionChange->agentConnectionId])) {
                $names['c' . $permissionChange->agentConnectionId] ??= AgentConnectionPermissionName::of(AgentConnectionPermissionName::KIND_CONNECTION, (int)$permissionChange->agentConnectionId, $connectionsById[(int)$permissionChange->agentConnectionId]->getLabel());
            }
            foreach ([$permissionChange->changedByAccountId, $permissionChange->actingAccountId] as $accountId) {
                if ($accountId !== null) {
                    $names['a' . $accountId] ??= AgentConnectionPermissionName::of(AgentConnectionPermissionName::KIND_ACCOUNT, (int)$accountId, $agentConnectionsService->describeAccount((int)$accountId));
                }
            }
            if ($permissionChange->agentSpaceId !== null) {
                $names['s' . $permissionChange->agentSpaceId] ??= AgentConnectionPermissionName::of(AgentConnectionPermissionName::KIND_AGENT_SPACE, (int)$permissionChange->agentSpaceId, $agentConnectionsService->describeAgentSpace((int)$permissionChange->agentSpaceId));
            }
        }
        return array_values($names);
    }

    protected function getPermissionProfilesServiceOfEndpoints(): AgentConnectionPermissionProfilesService
    {
        /** @var AgentConnectionPermissionProfilesService $profilesService */
        $profilesService = DDDService::instance()->getService(AgentConnectionPermissionProfilesService::class);
        return $profilesService;
    }

    protected function getPermissionSettingsServiceOfEndpoints(): AgentConnectionPermissionSettingsService
    {
        /** @var AgentConnectionPermissionSettingsService $settingsService */
        $settingsService = DDDService::instance()->getService(AgentConnectionPermissionSettingsService::class);
        return $settingsService;
    }

    protected function getPermissionChangesServiceOfEndpoints(): AgentConnectionPermissionChangesService
    {
        /** @var AgentConnectionPermissionChangesService $permissionChangesService */
        $permissionChangesService = DDDService::instance()->getService(AgentConnectionPermissionChangesService::class);
        return $permissionChangesService;
    }
}
