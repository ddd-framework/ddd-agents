<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentReplyLanguageDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentTurnStartDecision;
use DDD\Domain\AI\Services\Conversations\Agent\AgentReplyLanguageDecisionsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Decisions\AgentDecisionCallsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\AIConversationsServiceRecordingSliceWrites;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What applying a reply-language decision leaves behind when the decision model gave no usable answer: the language
 * and its source resolved by recency stand on the working state's slice and on the recorded decision, and a turn
 * whose chain resolved to the conversation's own earlier language is applied as that language while the site is on.
 */
class AgentReplyLanguageDecisionsServiceApplyDecisionTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceService(AIConversationsService::class, new AIConversationsServiceRecordingSliceWrites());
        StaticRegistry::$entityServices = [];
    }

    protected function onTearDown(): void
    {
        StaticRegistry::$entityServices = [];
    }

    public function testAFallbackThatResolvesToTheEarlierLanguageIsAppliedAsThatLanguageWhileTheSiteIsOn(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $this->questionWithEarlierLanguage('de'),
            null,
            AgentReplyLanguageDecision::FALLBACK_TRANSPORT,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            1200,
            'timeout',
            null
        );

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('de', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_ANCHOR, $replyLanguageDecision->source);
        self::assertSame(AgentReplyLanguageDecision::DECIDED_BY_ANCHOR, $replyLanguageDecision->decidedBy);
        self::assertCount(1, $replyLanguageDecisionsService->recordedDecisionRecords);
        $recordedOutcome = $replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome;
        self::assertSame('de', $recordedOutcome['languageCode']);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_ANCHOR, $recordedOutcome['source']);
        self::assertSame('en', $recordedOutcome['configuredLanguageCode']);
        self::assertSame('timeout', $replyLanguageDecisionsService->recordedDecisionRecords[0]->failureReason);
    }

    public function testInShadowModeTheSameFallbackStaysAFallback(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $this->questionWithEarlierLanguage('de'),
            null,
            AgentReplyLanguageDecision::FALLBACK_TRANSPORT,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_SHADOW),
            1200,
            'timeout',
            null
        );

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('de', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::FALLBACK_TRANSPORT, $replyLanguageDecision->decidedBy);
    }

    public function testWithoutAnEarlierLanguageTheConfiguredLanguageIsRecorded(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $this->questionWithEarlierLanguage(null),
            null,
            AgentReplyLanguageDecision::FALLBACK_TRANSPORT,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            null,
            null,
            null
        );

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('en', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $replyLanguageDecision->source);
        self::assertSame(AgentReplyLanguageDecision::FALLBACK_TRANSPORT, $replyLanguageDecision->decidedBy);
        $recordedOutcome = $replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome;
        self::assertSame('en', $recordedOutcome['languageCode']);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $recordedOutcome['source']);
    }

    /**
     * "hey sam" after an English turn — the model answers en 0.95, the anchor is en, the
     * configured language de; the words carry no language, so neither the written answer nor the anchor decides.
     */
    public function testAGreetingWithTheAgentNameFallsToTheConfiguredLanguageNotToTheAnchor(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $this->questionWithWordsAndAnchor('hey sam', 'en', 'de'),
            $this->modelAnswer('hey sam', 'en', 0.95, 'none', 0.91),
            null,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            500,
            null,
            null
        );

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('de', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $replyLanguageDecision->source);
        self::assertSame('en', $replyLanguageDecision->writtenLanguageCode, 'the record keeps what the model answered');
        self::assertTrue($replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome['writtenEvidenceUndetermined']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: float, 3: string, 4: float, 5: string|null, 6: string, 7: string}>
     */
    public static function provideOwnerWordsAndTheReplyLanguage(): array
    {
        // words, written answer, confidence, requested answer, confidence, anchor, configured, expected reply
        return [
            'ok after an English turn' => ['ok', 'en', 0.97, 'none', 0.95, 'en', 'de', 'de'],
            'danke after an English turn' => ['danke', 'de', 0.98, 'none', 0.95, 'en', 'de', 'de'],
            'an emoji after an English turn' => ['👍', 'en', 0.92, 'none', 0.95, 'en', 'de', 'de'],
            'a URL alone after an English turn' => ['https://example.com/rides/123', 'en', 0.93, 'none', 0.95, 'en', 'de', 'de'],
            'the model abstains itself' => ['Fahrten', 'undecidable', 0.96, 'none', 0.95, 'en', 'de', 'de'],
            'an English sentence' => ['thanks a lot for the help', 'en', 0.99, 'none', 0.95, null, 'de', 'en'],
            'a short request' => ['bitte antworte auf Englisch', 'de', 0.97, 'en', 0.98, null, 'de', 'en'],
            'a German sentence in an English conversation' => ['Kannst du mir die Fahrten von gestern zeigen?', 'de', 0.99, 'none', 0.95, 'en', 'en', 'de'],
            'an English sentence in a German conversation' => ['can you show me the rides of yesterday', 'en', 0.99, 'none', 0.95, 'de', 'de', 'en'],
        ];
    }

    #[DataProvider('provideOwnerWordsAndTheReplyLanguage')]
    public function testTheReplyLanguageOfShortAndRealOwnerWords(
        string $ownerWords,
        string $writtenAnswer,
        float $writtenConfidence,
        string $requestedAnswer,
        float $requestedConfidence,
        ?string $anchorLanguageCode,
        string $configuredLanguageCode,
        string $expectedReplyLanguageCode
    ): void {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $this->questionWithWordsAndAnchor($ownerWords, $anchorLanguageCode, $configuredLanguageCode),
            $this->modelAnswer($ownerWords, $writtenAnswer, $writtenConfidence, $requestedAnswer, $requestedConfidence),
            null,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            500,
            null,
            null
        );

        self::assertSame($expectedReplyLanguageCode, $conversation->agentWorkingState->replyLanguageDecision->languageCode, $ownerWords);
    }

    /**
     * Clear German with a Luxembourg URL in the first turn, configured English: the language question reads the words
     * without the URL, and the written answer de 0.89 / lb 0.11 (confidence 0.88, below the floor) decides by its
     * margin instead of falling to English.
     */
    public function testClearGermanWithALuxembourgUrlResolvesToGerman(): void
    {
        $ownerMessage = 'Browser-Test: 1) Speichere die Startseite von https://www.spuerkeess.lu als PDF und schick mir den Link.';
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();
        $replyLanguageQuestion = $this->questionWithWordsAndAnchor(AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion($ownerMessage), null, 'en');
        $replyLanguageQuestion->supportedLanguageCodes = ['de', 'en', 'fr', 'lb'];
        $modelAnswer = $this->modelAnswer($replyLanguageQuestion->ownerWords, 'de', 0.88, 'none', 0.98);
        $modelAnswer->supportedLanguageCodes = ['de', 'en', 'fr', 'lb'];
        $modelAnswer->writtenProbabilities = ['de' => 0.89, 'lb' => 0.11];

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $replyLanguageQuestion,
            $modelAnswer,
            null,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            500,
            null,
            null
        );

        self::assertStringNotContainsString('spuerkeess', $replyLanguageQuestion->ownerWords, 'the URL never reaches the language question');
        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('de', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_WRITTEN, $replyLanguageDecision->source);
        self::assertSame(['de' => 0.89, 'lb' => 0.11], $replyLanguageDecision->writtenProbabilities);
        self::assertTrue($replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome['writtenDecidedByMargin']);
    }

    /** The same turn with a close de/lb split stays no answer: the configured language applies. */
    public function testACloseNeighbourSplitStaysNoAnswer(): void
    {
        $replyLanguageDecisionsService = new AgentReplyLanguageDecisionsServiceRecordingDecisions();
        $conversation = $this->conversation();
        $replyLanguageQuestion = $this->questionWithWordsAndAnchor('Speichere die Startseite als PDF und schick mir den Link', null, 'en');
        $replyLanguageQuestion->supportedLanguageCodes = ['de', 'en', 'fr', 'lb'];
        $modelAnswer = $this->modelAnswer($replyLanguageQuestion->ownerWords, 'de', 0.6, 'none', 0.98);
        $modelAnswer->supportedLanguageCodes = ['de', 'en', 'fr', 'lb'];
        $modelAnswer->writtenProbabilities = ['de' => 0.6, 'lb' => 0.4];

        $replyLanguageDecisionsService->applyDecision(
            $conversation,
            $replyLanguageQuestion,
            $modelAnswer,
            null,
            $this->decisionModelSettingsInMode(AgentDecisionModelSettings::MODE_ON),
            500,
            null,
            null
        );

        $replyLanguageDecision = $conversation->agentWorkingState->replyLanguageDecision;
        self::assertSame('en', $replyLanguageDecision->languageCode);
        self::assertSame(AgentReplyLanguageDecision::SOURCE_CONFIG, $replyLanguageDecision->source);
        self::assertFalse($replyLanguageDecisionsService->recordedDecisionRecords[0]->outcome['writtenDecidedByMargin']);
    }

    protected function questionWithWordsAndAnchor(string $ownerWords, ?string $anchorLanguageCode, string $configuredLanguageCode): AgentReplyLanguageDecisionQuestion
    {
        $replyLanguageQuestion = $this->questionWithEarlierLanguage($anchorLanguageCode);
        $replyLanguageQuestion->ownerWords = $ownerWords;
        $replyLanguageQuestion->configuredLanguageCode = $configuredLanguageCode;
        return $replyLanguageQuestion;
    }

    protected function modelAnswer(string $ownerWords, string $writtenAnswer, float $writtenConfidence, string $requestedAnswer, float $requestedConfidence): ArgusAgentTurnStartDecision
    {
        $argusDecision = new ArgusAgentTurnStartDecision();
        $argusDecision->ownerWordsThisTurn = $ownerWords;
        $argusDecision->supportedLanguageCodes = ['de', 'en', 'es'];
        $argusDecision->writtenLanguageCode = $writtenAnswer;
        $argusDecision->writtenConfidence = $writtenConfidence;
        $argusDecision->requestedLanguageCode = $requestedAnswer;
        $argusDecision->requestedConfidence = $requestedConfidence;
        return $argusDecision;
    }

    protected function conversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 912951;
        return $conversation;
    }

    protected function questionWithEarlierLanguage(?string $earlierLanguageCode): AgentReplyLanguageDecisionQuestion
    {
        $replyLanguageDecision = new AgentReplyLanguageDecision();
        $replyLanguageDecision->ownerMessageIndex = 4;
        $replyLanguageQuestion = new AgentReplyLanguageDecisionQuestion();
        $replyLanguageQuestion->ownerMessageIndex = 4;
        $replyLanguageQuestion->ownerWords = 'Bitte zeig mir die Bewertungen der letzten Woche.';
        $replyLanguageQuestion->configuredLanguageCode = 'en';
        $replyLanguageQuestion->supportedLanguageCodes = ['de', 'en', 'es'];
        $replyLanguageQuestion->anchorLanguageCode = $earlierLanguageCode;
        $replyLanguageQuestion->anchorInstant = $earlierLanguageCode !== null ? new DateTime('2026-10-01 09:00:00') : null;
        $replyLanguageQuestion->replyLanguageDecision = $replyLanguageDecision;
        return $replyLanguageQuestion;
    }

    protected function decisionModelSettingsInMode(string $mode): AgentDecisionModelSettings
    {
        $decisionModelSettings = new AgentDecisionModelSettings();
        $decisionModelSettings->mode = $mode;
        $decisionModelSettings->enabledSites = [strtolower(AgentDecisionModelSettings::SITE_REPLY_LANGUAGE)];
        return $decisionModelSettings;
    }
}

/** The reply-language decisions with a decision log that keeps the records in memory. */
class AgentReplyLanguageDecisionsServiceRecordingDecisions extends AgentReplyLanguageDecisionsService
{
    /** @var AgentDecisionRecord[] */
    public array $recordedDecisionRecords = [];

    protected function decisionCallsService(): AgentDecisionCallsService
    {
        $decisionCallsServiceRecordingDecisions = new AgentDecisionCallsServiceRecordingDecisions();
        $decisionCallsServiceRecordingDecisions->replyLanguageDecisionsService = $this;
        return $decisionCallsServiceRecordingDecisions;
    }
}

/** A decision log that hands every record to the service under test instead of writing it. */
class AgentDecisionCallsServiceRecordingDecisions extends AgentDecisionCallsService
{
    public AgentReplyLanguageDecisionsServiceRecordingDecisions $replyLanguageDecisionsService;

    public function recordDecision(AIConversation $conversation, AgentDecisionRecord $agentDecisionRecord): void
    {
        $this->replyLanguageDecisionsService->recordedDecisionRecords[] = $agentDecisionRecord;
    }
}
