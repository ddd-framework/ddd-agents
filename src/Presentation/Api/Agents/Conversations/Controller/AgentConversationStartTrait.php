<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Controller;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationDriveScope;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Widgets\AttachedFilesConversationWidget;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStartWithMessagePostResponseDto;
use Throwable;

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
        // the record the new conversation is about: refused before anything is stored (400 malformed, 404 a class
        // the application does not allow or a record the caller cannot read)
        $aIConversationSubject = $requestDto->subject ?? null;
        if ($aIConversationSubject !== null) {
            $this->findReadableSubjectEntityOfConversationRequest($aIConversationSubject);
        }
        // the goals the new conversation starts under: ignored for an account the goals route refuses (never a failed start)
        $runSettings = $this->buildRunSettingsWithStartOptimisationGoals($requestDto, $runSettings);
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
        // the turn of a new conversation usually runs on a worker: the client's run-state reads stamp it again
        $this->stampUIClientOfConversation($responseDto->aiConversation, $requestDto->clientId ?? null, $requestDto->uiState ?? null, true);
        $this->hideParentConversationAndLoadedCapabilitiesOnEmbeddedMessages($responseDto->aiConversation);
        $responseDto->optimisationGoals = $this->findOptimisationGoalNamesOfStartedConversation($responseDto->aiConversation);
        $this->addOptimisationGoalsStateToStartedResponse($responseDto);
        return $responseDto;
    }

    /**
     * The run settings a new conversation starts with, carrying the goals the start names (`optimisationGoals`), so its
     * first model call runs under them. A start never fails because of goals: they are ignored (the conversation runs on
     * the host's default, nothing of them is stored) without goals, with an empty list, or when the access hook of the
     * goals route refuses the account ({@see self::throwForbiddenUnlessOptimisationGoalsChangeAllowed()}; the goals route
     * itself keeps its 403); a value that is no goal is dropped. The response names the goals that apply
     * ({@see self::findOptimisationGoalNamesOfStartedConversation()}).
     */
    protected function buildRunSettingsWithStartOptimisationGoals(AIConversationStartWithMessagePostRequestDto $requestDto, ?RunSettings $runSettings): ?RunSettings
    {
        $requestedGoalNames = $requestDto->optimisationGoals ?? null;
        if ($requestedGoalNames === null || $requestedGoalNames === []) {
            return $runSettings;
        }
        $agentOptimisationGoalsService = $this->findOptimisationGoalsServiceOfStart();
        try {
            $this->throwForbiddenUnlessOptimisationGoalsChangeAllowed($agentOptimisationGoalsService);
        } catch (ForbiddenException) {
            return $runSettings;
        }
        $goalNames = [];
        foreach ($requestedGoalNames as $requestedGoalName) {
            $goalName = is_scalar($requestedGoalName) ? (string)$requestedGoalName : '';
            if (AgentOptimisationGoals::findUnknownGoalNames([$goalName]) === []) {
                $goalNames[] = $goalName;
            }
        }
        if ($goalNames === []) {
            return $runSettings;
        }
        $startRunSettings = $runSettings ?? RunSettings::newInstance();
        $setByAccountId = (int)(AuthService::instance()->getAccount()?->id ?? 0) ?: null;
        $agentOptimisationGoalsService->applyGoalsToRunSettings($startRunSettings, AgentOptimisationGoals::fromList($goalNames), $setByAccountId);
        return $startRunSettings;
    }

    /**
     * The goals the started (or reopened) conversation runs under: its own, else the host's default; empty when the
     * goals cannot be read (a start never fails because of goals).
     *
     * @return string[]
     */
    protected function findOptimisationGoalNamesOfStartedConversation(AIConversation $aiConversation): array
    {
        try {
            return $this->findOptimisationGoalsServiceOfStart()->findGoalsOfConversation($aiConversation)->goals;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The rest of the goals state the goals route answers, on the start's answer, so a client shows the goals of the new
     * conversation without a second read: its own goals, the host's default and whether the caller may change them (the
     * access hook lets it through). Left at their empty values when the goals cannot be read (a start never fails
     * because of goals).
     */
    protected function addOptimisationGoalsStateToStartedResponse(AIConversationStartWithMessagePostResponseDto $responseDto): void
    {
        try {
            $agentOptimisationGoalsService = $this->findOptimisationGoalsServiceOfStart();
            $responseDto->conversationOptimisationGoals = $responseDto->aiConversation->getOwnOptimisationGoals()->goals;
            $responseDto->defaultOptimisationGoals = $agentOptimisationGoalsService->getGoalSettings()->defaultGoals->goals;
            try {
                $this->throwForbiddenUnlessOptimisationGoalsChangeAllowed($agentOptimisationGoalsService);
                $responseDto->mayChangeOptimisationGoals = true;
            } catch (ForbiddenException) {
                $responseDto->mayChangeOptimisationGoals = false;
            }
        } catch (Throwable) {
            $responseDto->conversationOptimisationGoals = [];
            $responseDto->defaultOptimisationGoals = [];
            $responseDto->mayChangeOptimisationGoals = false;
        }
    }

    /** The optimisation goals service of a start — resolved inline (DI rule); a test double replaces it. */
    protected function findOptimisationGoalsServiceOfStart(): AgentOptimisationGoalsService
    {
        /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
        $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
        return $agentOptimisationGoalsService;
    }
}
