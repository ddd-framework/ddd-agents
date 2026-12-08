<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Symfony\Commands\Agents\AgentConsoleCommand;
use DDD\Symfony\Commands\Agents\AIConversationBackfillSummariesCommand;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The summary backfill names its scope from the options, lists only on a dry run, summarizes each conversation as its
 * account (inline, with the cost it booked) or dispatches it (`--async`), leaves a title edited by hand alone, and
 * reports a failing conversation without stopping.
 */
class AIConversationBackfillSummariesCommandTest extends UnitTestCase
{
    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBeforeTest);
        parent::tearDown();
    }

    public function testTheCommandKeepsItsNameAndOptions(): void
    {
        $asCommandAttributes = (new ReflectionClass(AIConversationBackfillSummariesCommand::class))->getAttributes(AsCommand::class);
        self::assertSame('app:agent:backfill-conversation-summaries', $asCommandAttributes[0]->newInstance()->name);

        $backfillSummariesCommand = new AIConversationBackfillSummariesCommand();
        self::assertInstanceOf(AgentConsoleCommand::class, $backfillSummariesCommand);
        $commandDefinition = $backfillSummariesCommand->getDefinition();
        foreach (['agentSpaceId', 'accountId', 'conversationIds', 'limit', 'force-full-rebuild', 'async', 'dry-run', 'ignore-budget'] as $optionName) {
            self::assertTrue($commandDefinition->hasOption($optionName), "--{$optionName}");
        }
        self::assertSame((string)AIConversationSummaryBackfillScope::DEFAULT_LIMIT, $commandDefinition->getOption('limit')->getDefault());
        self::assertFalse($commandDefinition->getOption('dry-run')->acceptValue());
        self::assertFalse($commandDefinition->getOption('async')->acceptValue());
        self::assertFalse($commandDefinition->getOption('force-full-rebuild')->acceptValue());
    }

    public function testTheOptionsNameTheScope(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();

        (new CommandTester($probeCommand))->execute([
            '--agentSpaceId' => '12', '--accountId' => '7', '--conversationIds' => '101, 102,,103', '--limit' => '0', '--force-full-rebuild' => true, '--dry-run' => true,
        ]);

        self::assertCount(1, $probeCommand->askedScopes);
        $askedScope = $probeCommand->askedScopes[0];
        self::assertSame(12, $askedScope->agentSpaceId);
        self::assertSame(7, $askedScope->accountId);
        self::assertSame([101, 102, 103], $askedScope->conversationIds);
        self::assertSame(0, $askedScope->limit);
        self::assertTrue($askedScope->includeConversationsWithSummary);
    }

    public function testWithoutOptionsTheScopeIsEveryConversationWithoutASummaryUpToTheDefaultLimit(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();

        (new CommandTester($probeCommand))->execute(['--dry-run' => true]);

        $askedScope = $probeCommand->askedScopes[0];
        self::assertNull($askedScope->agentSpaceId);
        self::assertNull($askedScope->accountId);
        self::assertSame([], $askedScope->conversationIds);
        self::assertSame(AIConversationSummaryBackfillScope::DEFAULT_LIMIT, $askedScope->limit);
        self::assertFalse($askedScope->includeConversationsWithSummary);
    }

    public function testAnIdThatIsNoPositiveNumberIsRefused(): void
    {
        $this->expectException(InvalidOptionException::class);
        (new CommandTester(new AIConversationBackfillSummariesProbeCommand()))->execute(['--conversationIds' => '5,abc']);
    }

    public function testADryRunListsTheIdsAndTheCountAndSummarizesNothing(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $probeCommand->scriptedConversationIds = [30, 20, 10];
        $this->scriptConversations($probeCommand, [30 => 5, 20 => 6, 10 => 5]);

        $commandTester = new CommandTester($probeCommand);
        self::assertSame(Command::SUCCESS, $commandTester->execute(['--dry-run' => true, '--async' => true]));

        $display = self::readDisplayInOneLine($commandTester);
        self::assertStringContainsString('[dry run] 3 conversation(s) without a summary', $display);
        self::assertStringContainsString('ids: 30, 20, 10', $display);
        self::assertStringContainsString('dry run: 3 conversation(s) would be dispatched; nothing written.', $display);
        self::assertSame([], $probeCommand->recordedSummaryRequests);
    }

    public function testEachConversationIsSummarizedInlineAsItsAccountAndTheCostIsPrinted(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $probeCommand->scriptedConversationIds = [30, 20];
        $this->scriptConversations($probeCommand, [30 => 5, 20 => 6]);

        $commandTester = new CommandTester($probeCommand);
        self::assertSame(Command::SUCCESS, $commandTester->execute([]));

        self::assertSame(['inline:30@5', 'inline:20@6'], $probeCommand->recordedSummaryRequests);
        self::assertStringContainsString('2 conversation(s): 2 summarized, 0 failed — cost 0.0050 USD.', self::readDisplayInOneLine($commandTester));
    }

    public function testTheAsyncRunDispatchesOneSummaryPerConversationAsItsAccount(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $probeCommand->scriptedConversationIds = [30, 20];
        $this->scriptConversations($probeCommand, [30 => 5, 20 => 6]);

        $commandTester = new CommandTester($probeCommand);
        $commandTester->execute(['--async' => true]);

        self::assertSame(['async:30@5', 'async:20@6'], $probeCommand->recordedSummaryRequests);
        self::assertStringContainsString('2 conversation(s): 2 dispatched, 0 failed — the summarize workers process the queue.', self::readDisplayInOneLine($commandTester));
    }

    public function testATitleEditedByHandIsLeftAloneAlsoOnAFullRebuild(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $probeCommand->scriptedConversationIds = [30, 20];
        $this->scriptConversations($probeCommand, [30 => 5, 20 => 6]);
        $manualSummary = new AIConversationSummary();
        $manualSummary->editTitleManually('My own title');
        $probeCommand->conversationsById[30]->summary = $manualSummary;

        $commandTester = new CommandTester($probeCommand);
        $commandTester->execute(['--force-full-rebuild' => true]);

        self::assertSame(['inline:20@6:full'], $probeCommand->recordedSummaryRequests);
        self::assertSame('My own title', $probeCommand->conversationsById[30]->summary->title);
        self::assertStringContainsString('1 manual title', self::readDisplayInOneLine($commandTester));
    }

    public function testAFailingConversationIsReportedAndTheNextOneIsSummarized(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $probeCommand->scriptedConversationIds = [30, 25, 20, 15];
        $this->scriptConversations($probeCommand, [30 => 5, 20 => 6, 15 => null]);
        $probeCommand->failingConversationIds = [30];

        $commandTester = new CommandTester($probeCommand);
        self::assertSame(Command::SUCCESS, $commandTester->execute([]));

        $display = self::readDisplayInOneLine($commandTester);
        self::assertSame(['inline:20@6'], $probeCommand->recordedSummaryRequests);
        self::assertStringContainsString('conversation 30: ' . AIConversationBackfillSummariesProbeCommand::SUMMARY_FAILURE_MESSAGE, $display);
        self::assertStringContainsString('conversation 25: not found', $display);
        self::assertStringContainsString('conversation 15: no account — skipped', $display);
        self::assertStringContainsString('4 conversation(s): 1 summarized, 3 failed', $display);
    }

    public function testNothingToSummarizeEndsWithoutWork(): void
    {
        $probeCommand = new AIConversationBackfillSummariesProbeCommand();
        $commandTester = new CommandTester($probeCommand);

        self::assertSame(Command::SUCCESS, $commandTester->execute(['--agentSpaceId' => '3']));
        self::assertStringContainsString('No conversation to summarize — space 3, limit 100.', self::readDisplayInOneLine($commandTester));
    }

    /** The console output with its line wraps and the box padding of SymfonyStyle collapsed to single spaces. */
    protected static function readDisplayInOneLine(CommandTester $commandTester): string
    {
        return (string)preg_replace('/\s+/u', ' ', $commandTester->getDisplay());
    }

    /**
     * @param AIConversationBackfillSummariesProbeCommand $probeCommand
     * @param array<int, int|null> $accountIdsByConversationId
     */
    protected function scriptConversations(AIConversationBackfillSummariesProbeCommand $probeCommand, array $accountIdsByConversationId): void
    {
        foreach ($accountIdsByConversationId as $conversationId => $accountId) {
            $conversation = new AIConversation();
            $conversation->id = $conversationId;
            $conversation->accountId = $accountId;
            $account = null;
            if ($accountId !== null) {
                $account = Account::newInstance();
                $account->id = $accountId;
            }
            $conversation->account = $account;
            $probeCommand->conversationsById[$conversationId] = $conversation;
        }
    }
}
