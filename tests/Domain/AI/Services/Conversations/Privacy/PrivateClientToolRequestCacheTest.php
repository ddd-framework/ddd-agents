<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Privacy;

use DDD\Domain\AI\Entities\ClientTools\AgentClientToolAnswer;
use DDD\Domain\AI\Entities\ClientTools\AgentClientToolRequest;
use DDD\Domain\AI\Services\ClientTools\AgentClientToolRequestsService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Tests\Agents\Domain\AI\Services\ClientTools\SimulatedClientRequestsServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The client tool requests of a private conversation: the shared cache holds the arguments and the answer encoded, the
 * realtime message carries no arguments, the client still receives the request (run-state read) and the waiting tool
 * reads the answer. An open conversation is unchanged.
 */
class PrivateClientToolRequestCacheTest extends IntegrationTestCase
{
    protected const int PRIVATE_CONVERSATION_ID = 71;

    protected const int OPEN_CONVERSATION_ID = 72;

    protected const int ACCOUNT_ID = 3;

    protected const string CLIENT_ID = 'client-aaaa-1111';

    protected function setUp(): void
    {
        parent::setUp();
        $codec = new FixedPrivateConversationsCodecServiceDouble();
        $codec->privateConversationIds = [self::PRIVATE_CONVERSATION_ID];
        $this->replaceService(AIConversationContentCodecService::class, $codec);
    }

    public function testThePrivateRequestAndAnswerAreStoredEncodedAndStillReachTheClientAndTheTool(): void
    {
        [$answer, , $storedValues] = $this->sendRequestAndAnswer(self::PRIVATE_CONVERSATION_ID);

        self::assertSame(AgentClientToolAnswer::KIND_ANSWERED, $answer->kind);
        self::assertSame('Secret screen text', $answer->text, 'the tool reads the decoded answer');
        self::assertSame('{"visible":"Secret detail"}', $answer->detailsJson);
        self::assertStringNotContainsString('Secret query', $storedValues, 'the shared cache holds no plain argument');
        self::assertStringNotContainsString('Secret screen text', $storedValues, 'the shared cache holds no plain answer');
        self::assertStringNotContainsString('Secret detail', $storedValues);
        self::assertStringContainsString('contentPrivate', $storedValues, 'the mailbox message carries no arguments');
    }

    public function testAnOpenRequestIsStoredAsBefore(): void
    {
        [$answer, , $storedValues] = $this->sendRequestAndAnswer(self::OPEN_CONVERSATION_ID);

        self::assertSame('Secret screen text', $answer->text);
        self::assertStringContainsString('Secret query', $storedValues);
        self::assertStringContainsString('Secret screen text', $storedValues);
    }

    /** @return array{0: AgentClientToolAnswer, 1: SimulatedClientRequestsServiceDouble, 2: string} */
    protected function sendRequestAndAnswer(int $conversationId): array
    {
        $requestsService = new SimulatedClientRequestsServiceDouble();
        $requestsService->privateConversationIds = null;
        $requestsService->presenceService->recordClientStatement($conversationId, self::ACCOUNT_ID, self::CLIENT_ID, null);
        $storedValuesSeen = [];
        $requestsService->simulatedClient = static function (SimulatedClientRequestsServiceDouble $requestsService) use ($conversationId, &$storedValuesSeen): void {
            $delivery = $requestsService->findDeliveryForClient($conversationId, self::ACCOUNT_ID, self::CLIENT_ID);
            if ($delivery === null) {
                return;
            }
            if (!str_contains($delivery->argumentsJson, 'Secret query')) {
                throw new \RuntimeException('the client must receive the decoded arguments');
            }
            $requestsService->answerRequest($conversationId, $delivery->id, self::CLIENT_ID, 'OK', 'Secret screen text', '{"visible":"Secret detail"}');
            $storedValuesSeen[] = json_encode($requestsService->sharedCache->valuesByKey);
        };

        $answer = $requestsService->requestAndWait($conversationId, self::ACCOUNT_ID, 'call-1', AgentClientToolRequest::TYPE_READ_SCREEN, ['query' => 'Secret query'], 3);

        self::assertNull($requestsService->clientFailure);
        return [$answer, $requestsService, implode("\n", $storedValuesSeen)];
    }
}
