<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Under COST as the most important goal a named picture quality above the goals' pick is lowered to it, unless the
 * owner's message of the turn asks for a quality; the result says so in one line.
 */
class AgentImageQualityCostFenceTest extends UnitTestCase
{
    public function testAMediumUnderCostIsLoweredToTheGoalsPick(): void
    {
        $package = $this->buildPackage(['COST', 'QUALITY'], 'low');

        self::assertSame('low', $this->findLoweredQuality($package, 'medium', 'Make flashcards of ten animals'));
        self::assertSame('low', $this->findLoweredQuality($package, 'HIGH', 'Make flashcards of ten animals'));
    }

    public function testTheOwnerAskingForAQualityKeepsTheNamedOne(): void
    {
        $package = $this->buildPackage(['COST'], 'low');

        self::assertNull($this->findLoweredQuality($package, 'high', 'A poster of the team, I will print it'));
        self::assertNull($this->findLoweredQuality($package, 'medium', 'Bitte in guter Qualität'));
        self::assertNull($this->findLoweredQuality($package, 'high', 'for the big screen at the fair'));
    }

    /** @return array<string, array{0: string}> */
    public static function ownerQualityRequestsByLanguage(): array
    {
        return [
            'en' => ['Use the best quality, it goes on a billboard'],
            'de' => ['Bitte HÖCHSTE Auflösung, das wird gedruckt'],
            'fr' => ['Je veux une qualité maximale pour une affiche'],
            'es' => ['En alta resolución, por favor: es para imprimir'],
            'it' => ['Mi serve la massima qualità per la stampa'],
            'nl' => ['Graag in hoge kwaliteit voor een groot scherm'],
            'pt' => ['Preciso de alta qualidade para impressão'],
            'pl' => ['Proszę w wysokiej jakości, do druku'],
            'ro' => ['Vreau calitate înaltă pentru un afiș'],
            'tr' => ['Yüksek çözünürlük lütfen, baskı için'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ownerQualityRequestsByLanguage')]
    public function testAQualityRequestInTheOwnersLanguageKeepsTheNamedQuality(string $ownerText): void
    {
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), 'high', $ownerText), $ownerText);
    }

    public function testAMessageWithoutAQualityWordIsLoweredInEveryLanguage(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        foreach (['Fais-moi trois icônes de vélo', 'Haz tres iconos de bicicleta', 'Tre icone di bicicletta', 'Drie fietsiconen graag', 'Três ícones de bicicleta', 'Trzy ikony roweru', 'Trei pictograme de bicicletă', 'Üç bisiklet simgesi'] as $ownerText) {
            self::assertSame('low', $this->findLoweredQuality($package, 'medium', $ownerText), $ownerText);
        }
    }

    public function testTheFoldingIgnoresCaseAndAccents(): void
    {
        self::assertSame('qualite jakosc calitate kalite qualitat', AgentImageGenerationMCPPackage::foldTextForPictureQualityTerms('QUALITÉ jakość calitate KALİTE Qualität'));
    }

    public function testABareContentWordKeepsNoQuality(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        foreach (['A sharp knife on a very detailed map', 'The highest mountain of the Alps', 'Our best bike, maximum speed', 'Le meilleur vélo de la ville', 'La bici più alta', 'Die beste Torte, hoch gestapelt', 'J\'ai l\'impression que ça manque'] as $ownerText) {
            self::assertSame('low', $this->findLoweredQuality($package, 'medium', $ownerText), $ownerText);
        }
    }

    public function testAToolRunChildUnderCostWithANamedMediumGetsLow(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $package->rootOwnerText = 'Make ten flashcards of farm animals';
        $toolRunChild = $this->buildToolRunChildWithSeed('Background job: run tool generateImages {"prompt":"a cow","quality":"medium"}');

        self::assertSame('low', self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['medium', $this->buildProvenance($toolRunChild)]));
        self::assertSame([500], $package->rootOwnerTextReads, 'the root owner turn, never the seed');
    }

    public function testARootOwnerTurnAskingForPrintKeepsTheQualityInTheChild(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $package->rootOwnerText = 'Ten flashcards, I will print them';
        $toolRunChild = $this->buildToolRunChildWithSeed('Background job: run tool generateImages {"prompt":"a cow","quality":"high"}');

        self::assertNull(self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['high', $this->buildProvenance($toolRunChild)]));
    }

    public function testTheReservationOfACallRunSideBySideEqualsTheExecutedPrice(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceWithFixedPricesDouble();
        $agentToolCallForkJoinService->package = $package;
        $conversation = $this->buildConversation('Make three icons of bicycles');
        $agentToolCallFork = new AgentToolCallFork();
        $agentToolCallFork->turnCostLeftInUSD = 1.0;
        $agentToolCallFork->conversation = $conversation;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_1';
        $toolCall->name = 'generateImages';
        $toolCall->arguments = ['prompt' => 'a bicycle icon', 'quality' => 'medium'];

        self::assertNull($agentToolCallForkJoinService->reserveTurnCostOfToolCall($agentToolCallFork, $toolCall));

        $executedQuality = $package->resolvePictureQualityOfCall('medium', $this->buildProvenance($conversation));
        self::assertSame('low', $executedQuality);
        $executedPrice = AgentToolCallForkJoinServiceWithFixedPricesDouble::PRICES_BY_QUALITY[$executedQuality];
        self::assertEqualsWithDelta(1.0 - $executedPrice, $agentToolCallFork->turnCostLeftInUSD, 1e-9, 'reserved at the executed quality, not the named medium');
        self::assertSame('low', AgentImageGenerationMCPPackage::findLoweredQualityOfCall('medium', $executedQuality));
        self::assertNull(AgentImageGenerationMCPPackage::findLoweredQualityOfCall('LOW', 'low'));
    }

    public function testNothingIsLoweredOutsideTheFence(): void
    {
        self::assertNull($this->findLoweredQuality($this->buildPackage(['SPEED', 'COST'], 'medium'), 'high', 'cards'), 'COST not first');
        self::assertNull($this->findLoweredQuality($this->buildPackage([], null), 'high', 'cards'), 'no goals');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), null, 'cards'), 'no quality named');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), 'low', 'cards'), 'not above');
        self::assertNull($this->findLoweredQuality($this->buildPackage(['COST'], 'low'), 'auto', 'cards'), 'not ranked');
    }

    public function testTheOwnerTextIsTheRowThatOpenedTheTurn(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $conversation = $this->buildConversation('Print-ready flyer please');
        $row = $this->buildRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_AGENT, 'Making it in high quality');
        $conversation->messages->add($row);
        self::assertNull(self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['high', $this->buildProvenance($conversation)]));

        $laterTurn = $this->buildConversation('Print-ready flyer please');
        $row = $this->buildRow(3, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Now three more for the newsletter');
        $laterTurn->messages->add($row);
        self::assertSame('low', self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', ['high', $this->buildProvenance($laterTurn)]));
    }

    public function testThePictureSetRunsEveryItemAtTheLoweredQualityAndSaysSo(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Flat watercolour flashcard';
        $requestDto->items = [['label' => 'lion', 'prompt' => 'a lion cub'], ['label' => 'zebra', 'prompt' => 'a zebra foal']];
        $requestDto->quality = 'medium';

        $mcpToolResponse = $package->generateImageSet($requestDto, $this->buildProvenance($this->buildConversation('Flashcards of animals')));

        $structuredContent = (array)$mcpToolResponse->structuredContent;
        foreach ($structuredContent['delegationTasks'] as $delegationTask) {
            self::assertSame('low', $delegationTask['toolArguments']['quality']);
        }
        $texts = array_column($mcpToolResponse->content, 'text');
        self::assertContains(sprintf(AgentImageGenerationMCPPackage::QUALITY_LOWERED_BY_COST_GOAL_LINE, 'medium', 'low'), $texts);
    }

    public function testAResultWithoutLoweringIsUnchanged(): void
    {
        $package = $this->buildPackage(['COST'], 'low');
        $mcpToolResponse = MCPToolResponse::success('Generated 1 image.');
        self::invokeMethod($package, 'addQualityLoweredLine', [$mcpToolResponse, 'medium', null]);
        self::assertCount(1, $mcpToolResponse->content);
    }

    /** @param string[] $goals */
    protected function buildPackage(array $goals, ?string $goalQuality): AgentImageGenerationMCPPackageWithFixedGoalsDouble
    {
        $package = new AgentImageGenerationMCPPackageWithFixedGoalsDouble();
        $package->goals = $goals;
        $package->goalQuality = $goalQuality;
        return $package;
    }

    protected function findLoweredQuality(AgentImageGenerationMCPPackageWithFixedGoalsDouble $package, ?string $requestedQuality, string $ownerText): ?string
    {
        return self::invokeMethod($package, 'findPictureQualityLoweredByCostGoal', [$requestedQuality, $this->buildProvenance($this->buildConversation($ownerText))]);
    }

    protected function buildConversation(string $ownerText): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $row = $this->buildRow(1, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerText);
        $conversation->messages->add($row);
        return $conversation;
    }

    protected function buildRow(int $indexInConversation, string $role, string $authorType, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $indexInConversation;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->message = $text;
        return $message;
    }

    protected function buildToolRunChildWithSeed(string $seedText): AIConversation
    {
        $toolRunChild = AIConversation::newInstance();
        $toolRunChild->id = 501;
        $toolRunChild->rootConversationId = 500;
        $toolRunChild->delegatedFromMessageId = 77;
        $toolRunChild->purposeName = AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION;
        $toolRunChild->messages = new AIConversationMessages();
        $seedRow = $this->buildRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_AGENT, $seedText);
        $toolRunChild->messages->add($seedRow);
        return $toolRunChild;
    }

    protected function buildProvenance(AIConversation $conversation): AgentToolCallProvenance
    {
        return AgentToolCallProvenance::forEvalHarness(null, $conversation);
    }
}
