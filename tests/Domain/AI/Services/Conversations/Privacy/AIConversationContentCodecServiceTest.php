<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;
use PHPUnit\Framework\TestCase;

/** The codec of private conversations: when it encodes, the stored form, the fail-closed JSON rule, the locked state */
class AIConversationContentCodecServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();
        parent::tearDown();
    }

    protected function buildConversation(int $conversationId, bool $isContentPrivate): AIConversation
    {
        $aiConversation = new AIConversation();
        $aiConversation->id = $conversationId;
        $aiConversation->setContentPrivate($isContentPrivate);
        return $aiConversation;
    }

    public function testAnOpenConversationKeepsItsTextsAsTheyAre(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $openConversation = $this->buildConversation(5, false);

        self::assertFalse($openConversation->isContentPrivate());
        self::assertSame('hello', $codec->encodeText($openConversation, 'hello', AIConversationContentFields::MESSAGE_TEXT));
        self::assertSame('{"result":"x"}', $codec->encodeJsonDocument($openConversation, '{"result":"x"}', AIConversationContentFields::MESSAGE_TOOL_CALL));
    }

    public function testAPrivateTextIsStoredEncodedAndReadBack(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(5, true);

        $storedText = $codec->encodeText($privateConversation, 'secret plan', AIConversationContentFields::MESSAGE_TEXT);

        self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $storedText);
        self::assertStringNotContainsString('secret plan', $storedText);
        self::assertSame($storedText, $codec->encodeText($privateConversation, $storedText, AIConversationContentFields::MESSAGE_TEXT), 'never encoded twice');
        self::assertSame('secret plan', $codec->decodeText($privateConversation, $storedText, AIConversationContentFields::MESSAGE_TEXT));
        // read by the prefix: a text written before the switch, and a private text after a switch back
        self::assertSame('old plain', $codec->decodeText($privateConversation, 'old plain', AIConversationContentFields::MESSAGE_TEXT));
        self::assertSame('secret plan', $codec->decodeText($this->buildConversation(5, false), $storedText, AIConversationContentFields::MESSAGE_TEXT));
    }

    public function testAJsonDocumentKeepsOnlyItsControlKeysPlain(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);
        $toolCall = [
            'objectType' => 'ToolCall', 'toolCallId' => 'call_1', 'name' => 'lookUpOrders', 'status' => 'done',
            'result' => 'Order for Ms Example', 'arguments' => ['query' => 'Ms Example', 'skill_names' => ['Orders.Read'], 'limit' => 3],
            'unknownLaterKey' => 'free text', 'finishedAt' => '2026-12-27 10:00:00',
        ];

        $storedJson = $codec->encodeJsonDocument($privateConversation, json_encode($toolCall), AIConversationContentFields::MESSAGE_TOOL_CALL);
        $storedDocument = json_decode($storedJson, true);

        self::assertStringNotContainsString('Ms Example', $storedJson);
        self::assertStringNotContainsString('free text', $storedJson);
        self::assertSame('call_1', $storedDocument['toolCallId']);
        self::assertSame('lookUpOrders', $storedDocument['name']);
        self::assertSame('done', $storedDocument['status']);
        self::assertSame(['Orders.Read'], $storedDocument['arguments']['skill_names']);
        self::assertSame(3, $storedDocument['arguments']['limit']);
        self::assertSame('2026-12-27 10:00:00', $storedDocument['finishedAt']);
        self::assertSame($toolCall, json_decode($codec->decodeJsonDocument($privateConversation, $storedJson, AIConversationContentFields::MESSAGE_TOOL_CALL), true));
    }

    public function testBelowAContentKeyEveryStringIsEncodedWhateverItsKeyIsCalled(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);
        $toolCall = ['name' => 'writeLetter', 'arguments' => [
            'name' => 'Mira', 'state' => 'angry', 'kind' => 'letter', 'lookedAt' => 'the letter', 'recipientId' => 'abc', 'tone' => 'dry',
            'skill_names' => ['Letters.Write'],
        ]];

        $storedDocument = json_decode($codec->encodeJsonDocument($privateConversation, json_encode($toolCall), AIConversationContentFields::MESSAGE_TOOL_CALL), true);

        self::assertSame('writeLetter', $storedDocument['name']);
        foreach (['name', 'state', 'kind', 'lookedAt', 'recipientId', 'tone'] as $argumentKey) {
            self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $storedDocument['arguments'][$argumentKey], $argumentKey);
        }
        self::assertSame(['Letters.Write'], $storedDocument['arguments']['skill_names'], 'a control path below a content key');
    }

    public function testInsideAStructuralKeyTheControlKeysStayPlain(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);
        $delegationResults = ['subAgent' => ['requestedByToolCallId' => 'call_1', 'label' => 'Research the offer', 'runs' => [
            ['status' => 'ended', 'startedAt' => '2026-12-27 01:00:00', 'verdict' => 'The offer is fine'],
        ]]];

        $storedDocument = json_decode($codec->encodeJsonDocument($privateConversation, json_encode($delegationResults), AIConversationContentFields::MESSAGE_DELEGATION_RESULTS), true);

        self::assertSame('call_1', $storedDocument['subAgent']['requestedByToolCallId']);
        self::assertSame('ended', $storedDocument['subAgent']['runs'][0]['status']);
        self::assertSame('2026-12-27 01:00:00', $storedDocument['subAgent']['runs'][0]['startedAt']);
        self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $storedDocument['subAgent']['label']);
        self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $storedDocument['subAgent']['runs'][0]['verdict']);
    }

    public function testATextThatOnlyLooksEncodedIsEncodedAndReadBack(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);
        $typedText = AIConversationContentCodecService::STORED_FORM_PREFIX . 'typed by a person';

        $storedText = $codec->encodeText($privateConversation, $typedText, AIConversationContentFields::MESSAGE_TEXT);

        self::assertNotSame($typedText, $storedText);
        self::assertSame($typedText, $codec->decodeText($privateConversation, $storedText, AIConversationContentFields::MESSAGE_TEXT));
    }

    public function testAPrivateDocumentReadsBackExactlyAsItWasWritten(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);
        $plainJson = '{"name":"lookUp","arguments":{"ratio":1.0,"options":{},"list":[],"none":null,"nested":{"deeper":{}},"count":9007199254740993,"text":"Ms Example"}}';

        $storedJson = $codec->encodeJsonDocument($privateConversation, $plainJson, AIConversationContentFields::MESSAGE_TOOL_CALL);

        self::assertStringNotContainsString('Ms Example', $storedJson);
        self::assertStringContainsString('"ratio":1.0', $storedJson);
        self::assertStringContainsString('"options":{}', $storedJson);
        self::assertSame($plainJson, $codec->decodeJsonDocument($privateConversation, $storedJson, AIConversationContentFields::MESSAGE_TOOL_CALL));
    }

    public function testAPathValueTakesTheRuleOfItsKey(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(7, true);

        self::assertSame('done', $codec->encodeJsonPathValue($privateConversation, 'done', AIConversationContentFields::MESSAGE_TOOL_CALL, 'status'));
        self::assertStringStartsWith(
            AIConversationContentCodecService::STORED_FORM_PREFIX,
            $codec->encodeJsonPathValue($privateConversation, 'the result', AIConversationContentFields::MESSAGE_TOOL_CALL, 'result')
        );
    }

    public function testALockedConversationIsNeitherWrittenNorReadInPlainText(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $privateConversation = $this->buildConversation(9, true);
        $storedText = $codec->encodeText($privateConversation, 'secret', AIConversationContentFields::MESSAGE_TEXT);
        $codec->lockedConversationIds = [9];

        self::assertFalse($codec->isConversationContentUnlocked($privateConversation));
        self::assertTrue($codec->isConversationContentUnlocked($this->buildConversation(10, false)));
        try {
            $codec->encodeText($privateConversation, 'more', AIConversationContentFields::MESSAGE_TEXT);
            self::fail('a locked conversation must not be written');
        } catch (AIConversationContentLockedException $aiConversationContentLockedException) {
            self::assertSame(9, $aiConversationContentLockedException->conversationId);
        }
        $this->expectException(AIConversationContentLockedException::class);
        $codec->decodeText($privateConversation, $storedText, AIConversationContentFields::MESSAGE_TEXT);
    }

    public function testWithoutAnApplicationCodecAPrivateConversationIsLocked(): void
    {
        $codec = new AIConversationContentCodecService();

        self::assertFalse($codec->isConversationContentUnlocked($this->buildConversation(3, true)));
        $this->expectException(AIConversationContentLockedException::class);
        $codec->encodeText($this->buildConversation(3, true), 'text', AIConversationContentFields::MESSAGE_TEXT);
    }

    public function testEveryContentFieldNamesAnExistingModelAndColumn(): void
    {
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            self::assertTrue(class_exists($aiConversationContentField->modelClassName), $aiConversationContentField->name);
            self::assertTrue(property_exists($aiConversationContentField->modelClassName, $aiConversationContentField->columnName), $aiConversationContentField->name);
            if ($aiConversationContentField->conversationIdColumnName !== null) {
                self::assertTrue(property_exists($aiConversationContentField->modelClassName, $aiConversationContentField->conversationIdColumnName), $aiConversationContentField->name);
            }
            self::assertNotSame('', $aiConversationContentField->getTableName());
        }
    }

    public function testAnObjectLoadedBeforeASwitchToPrivateCountsAsPrivate(): void
    {
        $codec = new ReversibleAIConversationContentCodecService();
        $objectLoadedAtTheStartOfTheTurn = $this->buildConversation(31, false);
        $objectTheToolSwitched = $this->buildConversation(31, false);

        $objectTheToolSwitched->setContentPrivate(true);

        self::assertTrue($codec->isConversationContentPrivate($objectLoadedAtTheStartOfTheTurn));
        self::assertStringStartsWith(AIConversationContentCodecService::STORED_FORM_PREFIX, $codec->encodeText($objectLoadedAtTheStartOfTheTurn, 'x', AIConversationContentFields::MESSAGE_TEXT));
        $objectTheToolSwitched->setContentPrivate(false);
        self::assertFalse($codec->isConversationContentPrivate($objectLoadedAtTheStartOfTheTurn));
    }

    public function testADelegatedChildInheritsThePrivateSetting(): void
    {
        self::assertTrue($this->buildConversation(1, true)->isContentPrivate());
        self::assertFalse($this->buildConversation(1, true)->setContentPrivate(false)->isContentPrivate());
    }
}
