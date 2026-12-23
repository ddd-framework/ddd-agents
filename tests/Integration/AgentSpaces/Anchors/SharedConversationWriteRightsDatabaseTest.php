<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\ClientTools\AgentClientToolRequestsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentReasoningEffortDecisionsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationAgentSpaceMovePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationBackgroundJobStopPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationClientToolRequestAnswerPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationInjectSignalPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationModelChangePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationPostMessagePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationRetryPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationExecutePostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStopPostRequestDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationTitleUpdateRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithoutReadersOfAllRowsDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use Throwable;

/**
 * The write routes of a conversation against the database, on both engines: a member of the shared audience reads a
 * colleague's conversation of the shared space, but every route that writes into it answers 404 (the answer of a
 * conversation that does not exist) before any model call or side effect; the owner passes each of them.
 */
class SharedConversationWriteRightsDatabaseTest extends DatabaseTestCase
{
    protected const int OWNER_ACCOUNT_ID = 21;

    protected const int MEMBER_ACCOUNT_ID = 22;

    protected const int SHARED_CONVERSATION_ID = 501;

    protected const string ORIGINAL_TITLE = 'The owner\'s title';

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application anchors its spaces on its own entity, with its own read rights: an application of that kind keeps the anchored spaces switched off.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        $this->replaceService(AgentAccountRightsService::class, new AgentAccountRightsServiceWithoutReadersOfAllRowsDouble());
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::OWNER_ACCOUNT_ID, self::MEMBER_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        foreach ([self::OWNER_ACCOUNT_ID, self::MEMBER_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "account$accountId@example.test"]);
        }
        $sharedAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateSharedAgentSpace($this->agentSpaceAnchorsService->getSharedAudienceKey())->id;
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::SHARED_CONVERSATION_ID,
            'accountId' => self::OWNER_ACCOUNT_ID,
            'agentSpaceId' => $sharedAgentSpaceId,
            'summary' => json_encode(['title' => self::ORIGINAL_TITLE]),
        ]);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => self::SHARED_CONVERSATION_ID * 10,
            'aiConversationId' => self::SHARED_CONVERSATION_ID,
            'indexInConversation' => 0,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_USER,
            'message' => 'a question',
            'created' => '2026-12-01 08:00:00',
        ]);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
    }

    public function testAMemberReadsTheSharedConversationButEveryWriteRouteAnswersNotFound(): void
    {
        $this->authenticateAsAccount(self::MEMBER_ACCOUNT_ID);
        $fixtureController = new SharedConversationWritesFixtureController();
        self::assertSame(
            self::SHARED_CONVERSATION_ID,
            (int)$fixtureController->callFindVisibleConversation($this->getAIConversationsService(), self::SHARED_CONVERSATION_ID)->id,
            'the member reads the colleague\'s conversation'
        );

        foreach ($this->buildWriteRouteCalls($fixtureController) as $routeName => $writeRouteCall) {
            $failure = $this->findFailureOfCall($writeRouteCall);
            self::assertInstanceOf(NotFoundException::class, $failure, "$routeName answers 404 to a member");
            self::assertSame($this->getConversationNotFoundMessage(), $failure->getMessage(), "$routeName names no more than a missing conversation");
        }

        $storedConversation = $this->findStoredRow(DBAIConversationModel::getTableName(), self::SHARED_CONVERSATION_ID);
        self::assertNull($storedConversation['deletedAt'], 'not deleted');
        self::assertNull($storedConversation['aiModelNameOverride'], 'no model picked');
        self::assertStringContainsString(self::ORIGINAL_TITLE, (string)$storedConversation['summary'], 'not renamed');
        self::assertSame(1, (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName())
        ), 'nothing posted');
    }

    public function testTheOwnerPassesEveryWriteRoute(): void
    {
        $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $fixtureController = new SharedConversationWritesFixtureController();

        foreach ($this->buildWriteRouteCalls($fixtureController, includeDrivingRoutes: false) as $routeName => $writeRouteCall) {
            $failure = $this->findFailureOfCall($writeRouteCall);
            self::assertFalse(
                $failure instanceof NotFoundException && $failure->getMessage() === $this->getConversationNotFoundMessage(),
                "$routeName finds the owner's conversation"
            );
        }
        $driveTarget = $this->getAIConversationsService()->findConversationToDrive(false, self::SHARED_CONVERSATION_ID, null, null);
        self::assertSame(self::SHARED_CONVERSATION_ID, (int)$driveTarget->existingConversation?->id, 'the owner drives the conversation');

        $titleResponse = $fixtureController->patchTitle($this->buildTitleRequest(), $this->getAIConversationsService());
        self::assertSame('Renamed', $titleResponse->aiConversation->summary?->title);
        $deleteRequest = new AIConversationGetRequestDto();
        $deleteRequest->aiConversationId = self::SHARED_CONVERSATION_ID;
        $fixtureController->delete($deleteRequest, $this->getAIConversationsService());
        self::assertNotNull($this->findStoredRow(DBAIConversationModel::getTableName(), self::SHARED_CONVERSATION_ID)['deletedAt'], 'the owner deletes it');
    }

    public function testTheConversationReadTellsTheMemberThatTheConversationIsReadOnly(): void
    {
        $this->authenticateAsAccount(self::MEMBER_ACCOUNT_ID);
        $responseDto = $this->readSharedConversation();
        self::assertSame(self::SHARED_CONVERSATION_ID, (int)$responseDto->aiConversation->id, 'the member reads the colleague\'s conversation');
        self::assertFalse($responseDto->isWritableByReader, 'the member may not write into it');
    }

    public function testTheConversationReadTellsTheOwnerThatTheConversationIsWritable(): void
    {
        $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        self::assertTrue($this->readSharedConversation()->isWritableByReader, 'the owner writes into it');
    }

    /** The conversation read (`GET /{aiConversationId}`) of the shared conversation, as the authenticated account. */
    protected function readSharedConversation(): AIConversationGetResponseDto
    {
        $requestDto = new AIConversationGetRequestDto();
        $requestDto->aiConversationId = self::SHARED_CONVERSATION_ID;
        return (new SharedConversationWritesFixtureController())->getAIConversation(
            $requestDto,
            $this->getAIConversationsService(),
            $this->getService(AgentReasoningEffortDecisionsService::class)
        );
    }

    /**
     * Every write route of the conversation, by name.
     *
     * @return array<string, callable> route name => the call
     */
    protected function buildWriteRouteCalls(SharedConversationWritesFixtureController $fixtureController, bool $includeDrivingRoutes = true): array
    {
        $aIConversationsService = $this->getAIConversationsService();
        $conversationId = self::SHARED_CONVERSATION_ID;
        $writeRouteCalls = [
            'PATCH title' => fn () => $fixtureController->patchTitle($this->buildTitleRequest(), $aIConversationsService),
            'POST retry' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationRetryPostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                return $fixtureController->retryFailedRun($requestDto, $aIConversationsService);
            },
            'POST stop' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationStopPostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                return $fixtureController->stopAIConversationTurn($requestDto, $aIConversationsService, $this->getService(AIConversationRunClaimsService::class));
            },
            'POST model' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationModelChangePostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->aiModelName = 'VENDOR.NOT_ON_THE_LIST';
                return $fixtureController->changeAIConversationModel($requestDto, $aIConversationsService, $this->getService(AIConversationModelCallsService::class));
            },
            'POST backgroundJobs stop' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationBackgroundJobStopPostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->agentBackgroundJobId = 9;
                return $fixtureController->stopAIConversationBackgroundJob($requestDto, $aIConversationsService, $this->getService(AgentBackgroundJobsService::class));
            },
            'POST clientToolRequests answer' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationClientToolRequestAnswerPostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->requestId = 9;
                $requestDto->clientId = 'client-1';
                $requestDto->outcome = 'DONE';
                return $fixtureController->answerClientToolRequest($requestDto, $this->getService(AgentClientToolRequestsService::class), $aIConversationsService);
            },
            'POST stepConfirmations execute' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationStepConfirmationExecutePostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->stepConfirmationId = 9;
                $requestDto->contentHash = 'hash';
                return $fixtureController->executeStepConfirmation($requestDto, $this->getService(AgentStepConfirmationsService::class), $aIConversationsService);
            },
            'POST stepConfirmations discard' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationStepConfirmationGetRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->stepConfirmationId = 9;
                return $fixtureController->discardStepConfirmation($requestDto, $this->getService(AgentStepConfirmationsService::class), $aIConversationsService);
            },
            'POST moveToAgentSpace' => function () use ($fixtureController, $aIConversationsService, $conversationId) {
                $requestDto = new AIConversationAgentSpaceMovePostRequestDto();
                $requestDto->aiConversationId = $conversationId;
                $requestDto->agentSpaceKey = 'personal';
                return $fixtureController->moveAIConversationToAgentSpace($requestDto, $aIConversationsService);
            },
        ];
        if (!$includeDrivingRoutes) {
            return $writeRouteCalls;
        }
        $writeRouteCalls['POST postMessage'] = function () use ($fixtureController, $conversationId) {
            $requestDto = new AIConversationPostMessagePostRequestDto();
            $requestDto->aiConversationId = $conversationId;
            $requestDto->aiConversationMessage = AIConversationMessage::newInstance();
            $requestDto->aiConversationMessage->message = 'written into a colleague\'s conversation';
            $requestDto->clientId = 'client-1';
            return $fixtureController->postMessage($requestDto, $this->getService(AIConversationAgentService::class));
        };
        $writeRouteCalls['POST injectSignal'] = function () use ($fixtureController, $conversationId) {
            $requestDto = new AIConversationInjectSignalPostRequestDto();
            $requestDto->aiConversationId = $conversationId;
            $requestDto->signalText = 'a widget click';
            return $fixtureController->injectSignal($requestDto, $this->getService(AIConversationTurnSignalsService::class), $this->getAIConversationsService());
        };
        $writeRouteCalls['DELETE'] = function () use ($fixtureController, $conversationId) {
            $requestDto = new AIConversationGetRequestDto();
            $requestDto->aiConversationId = $conversationId;
            return $fixtureController->delete($requestDto, $this->getAIConversationsService());
        };
        return $writeRouteCalls;
    }

    protected function buildTitleRequest(): AIConversationTitleUpdateRequestDto
    {
        $requestDto = new AIConversationTitleUpdateRequestDto();
        $requestDto->aiConversationId = self::SHARED_CONVERSATION_ID;
        $requestDto->title = 'Renamed';
        return $requestDto;
    }

    /** The failure of `$writeRouteCall`, null when it passed */
    protected function findFailureOfCall(callable $writeRouteCall): ?Throwable
    {
        try {
            $writeRouteCall();
        } catch (Throwable $failure) {
            return $failure;
        }
        return null;
    }

    protected function getConversationNotFoundMessage(): string
    {
        return 'AIConversation ' . self::SHARED_CONVERSATION_ID . ' not found.';
    }

    /** Makes the account `$accountId` the authenticated one, without the admin role. */
    protected function authenticateAsAccount(int $accountId): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
        return $account;
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = $this->getService(AIConversationsService::class);
        return $aIConversationsService;
    }

    /**
     * @template T of object
     * @param class-string<T> $serviceClassName
     * @return T
     */
    protected function getService(string $serviceClassName): object
    {
        return DDDService::instance()->getService($serviceClassName);
    }
}
