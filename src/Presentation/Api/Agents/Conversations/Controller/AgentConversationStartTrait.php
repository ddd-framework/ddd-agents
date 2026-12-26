<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversationDriveScope;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Widgets\AttachedFilesConversationWidget;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostResponseDto;

/**
 * The start of a conversation with a first message, for an application's conversations controller. It declares NO
 * route: how a start names the space it works for is the application's own (a field of the request, the id of its
 * own entity in the path, one fixed space per account, or none at all), so the application declares the route and
 * hands over the space:
 *
 *     return $this->buildConversationStartedResponse($requestDto, $this->findAgentSpaceOfStartRequest($requestDto), $aiConversationAgentService);
 *
 * Drives ONE agentic turn asynchronously; with an entry-point key a recent conversation of that entry point in the
 * same space (or at account level) is reopened instead (nothing appended, no turn).
 *
 * A start may name the record the conversation is about (`subject`): the new conversation is bound to it before its
 * first turn runs. Which entity classes a client may name is the application's list
 * ({@see AgentConversationControllerHooksTrait::isSubjectEntityClassAllowedForConversationStart()}, default: none).
 */
trait AgentConversationStartTrait
{
    use AgentConversationControllerHooksTrait;

    /**
     * Starts a conversation of the caller with the request's message and an optional invisible start signal, or
     * reopens the recent conversation of the request's entry point.
     *
     * WITH A SPACE the conversation works for `$agentSpace`; WITHOUT one (null) it starts at account level, which is
     * a regular case. This method refuses neither: before anything is stored the application's access gate runs
     * ({@see self::authorizeConversationAccess()}), and the start itself is checked where the conversation is created
     * ({@see AIConversationsService::findConversationToDrive()}) — a space the account may not use is refused there
     * ({@see AgentSpacesService::requireAgentSpaceUsableByAccount()}, HTTP 403), and whether a start without a space
     * is open is the application's decision
     * ({@see AgentSpacesService::requireConversationStartWithoutAgentSpaceAllowed()}; the default allows it).
     *
     * @param AIConversationStartWithMessagePostRequestDto $requestDto
     * @param AgentSpace|null $agentSpace The space the conversation works for ({@see self::findAgentSpaceOfStartRequest()}); null = account level
     * @param AIConversationAgentService $aiConversationAgentService
     * @return AIConversationStartWithMessagePostResponseDto
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \DDD\Infrastructure\Exceptions\NotFoundException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function buildConversationStartedResponse(
        AIConversationStartWithMessagePostRequestDto $requestDto,
        ?AgentSpace $agentSpace,
        AIConversationAgentService $aiConversationAgentService
    ): AIConversationStartWithMessagePostResponseDto {
        $this->authorizeConversationAccess();
        $this->hideAgentForensicsUnlessImpersonating();
        if (($requestDto->signalSource ?? null) !== null) {
            $this->assertSignalSourceIsPostedByTheClient($requestDto->signalSource);
        }
        AttachedFilesConversationWidget::requireAttachedFilesWithinLimit((string)($requestDto->aiConversationMessage->message ?? ''));
        $runSettingsOverride = $this->buildRunSettingsOverride($requestDto); // honoured only in an admin session
        // the debug capture of every model call of the new conversation, when the start asks for it and may
        $runSettings = null;
        if ($this->isRequestSnapshotStoredForStartRequest($requestDto)) {
            $runSettings = RunSettings::newInstance();
            $runSettings->storeRequestSnapshot = true;
        }
        // a private start: the new conversation is private before its first text is stored
        if (($requestDto->isContentPrivate ?? false) === true) {
            $runSettings ??= RunSettings::newInstance();
            $runSettings->requestedContentPrivate = true;
        }
        // the record the new conversation is about: refused before anything is stored (400 malformed, 404 a class
        // the application does not allow or a record the caller cannot read)
        $aIConversationSubject = $requestDto->subject ?? null;
        if ($aIConversationSubject !== null) {
            $this->findReadableSubjectEntityOfConversationRequest($aIConversationSubject);
        }
        // the working context of a personal conversation: checked before anything is stored, held for the conversation
        // the drive creates (a reopened conversation keeps its own)
        $workingContextAgentSpaceId = $this->findWorkingContextAgentSpaceIdOfStartRequest($requestDto, $agentSpace);
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        $heldWorkingContextAgentSpaceIdBefore = $agentWorkingContextsService->holdWorkingContextForNextNewConversation($workingContextAgentSpaceId);
        try {
            $responseDto = $this->driveStartOfConversation($requestDto, $agentSpace, $aiConversationAgentService, $aIConversationSubject, $runSettingsOverride, $runSettings);
        } finally {
            $agentWorkingContextsService->restoreHeldWorkingContext($heldWorkingContextAgentSpaceIdBefore);
        }
        // the turn of a new conversation usually runs on a worker: the client's run-state reads stamp it again; its turn
        // may have started before this statement, so the starter also becomes the initiator of the running turn
        $this->stampUIClientOfConversation($responseDto->aiConversation, $requestDto->clientId ?? null, $requestDto->uiState ?? null, true, true);
        $this->hideParentConversationAndLoadedCapabilitiesOnEmbeddedMessages($responseDto->aiConversation);
        return $responseDto;
    }

    /**
     * The drive of a start: the entry point's reopen-or-start, else a new conversation.
     *
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function driveStartOfConversation(
        AIConversationStartWithMessagePostRequestDto $requestDto,
        ?AgentSpace $agentSpace,
        AIConversationAgentService $aiConversationAgentService,
        ?AIConversationSubject $aIConversationSubject,
        ?RunSettingsOverride $runSettingsOverride,
        ?RunSettings $runSettings
    ): AIConversationStartWithMessagePostResponseDto {
        $responseDto = new AIConversationStartWithMessagePostResponseDto();
        if (($requestDto->entryPointKey ?? null) !== null) {
            $aIConversationEntryPointStart = $aiConversationAgentService->startOrReopenConversationAtEntryPoint(
                $requestDto->entryPointKey,
                $agentSpace,
                $requestDto->aiConversationMessage->message ?? '',
                $requestDto->aiModelName ?? null,
                $requestDto->budgetBypass ?? null,
                $requestDto->signalText ?? null,
                $requestDto->signalSource ?? null,
                $runSettingsOverride,
                $this->readOwnerDeviceFromRequest(),
                $requestDto->clientContext ?? null,
                $runSettings,
                $aIConversationSubject
            );
            $responseDto->aiConversation = $aIConversationEntryPointStart->conversation;
            $responseDto->reopenedExistingConversation = $aIConversationEntryPointStart->reopenedExisting;
            if ($aIConversationEntryPointStart->reopenedExisting) {
                // the lean conversation: the client loads the messages through the keyset messages read
                $responseDto->aiConversation->addPropertiesToHide('messages', 'compactionNodes');
            }
        } else {
            $responseDto->aiConversation = $aiConversationAgentService->driveConversation(
                AIConversationDriveScope::CUSTOMER,
                null,
                $agentSpace,
                $requestDto->aiConversationMessage->message ?? '',
                $requestDto->aiModelName ?? null,
                $requestDto->budgetBypass ?? null,
                startSignalText: $requestDto->signalText ?? null,
                startSignalSource: $requestDto->signalSource ?? null,
                runSettings: $runSettings,
                runSettingsOverride: $runSettingsOverride,
                ownerDevice: $this->readOwnerDeviceFromRequest(),
                clientContext: $requestDto->clientContext ?? null,
                aIConversationSubject: $aIConversationSubject
            );
        }
        return $responseDto;
    }

    /**
     * The working context the start request names, checked for the caller before anything is stored
     * ({@see AgentWorkingContextsService::requireWorkingContextAgentSpaceForConversationSpace()}): only for a start in the
     * caller's personal space; null when the request names none.
     *
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException
     * @throws \DDD\Infrastructure\Exceptions\ConflictException
     * @throws \DDD\Infrastructure\Exceptions\ForbiddenException
     * @throws \DDD\Infrastructure\Exceptions\InternalErrorException
     * @throws \Psr\Cache\InvalidArgumentException
     * @throws \ReflectionException
     */
    protected function findWorkingContextAgentSpaceIdOfStartRequest(AIConversationStartWithMessagePostRequestDto $requestDto, ?AgentSpace $agentSpace): ?int
    {
        $workingContextAgentSpaceId = $requestDto->workingContextAgentSpaceId ?? null;
        if ($workingContextAgentSpaceId === null) {
            return null;
        }
        $authAccount = AuthService::instance()->getAccount();
        if (!$authAccount instanceof Account) {
            throw new ForbiddenException(AgentWorkingContextsService::FEATURE_NOT_AVAILABLE_MESSAGE);
        }
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        $agentWorkingContextsService->requireWorkingContextAgentSpaceForConversationSpace($agentSpace, $authAccount, $workingContextAgentSpaceId);
        return $workingContextAgentSpaceId;
    }
}
