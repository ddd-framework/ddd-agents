<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionMethod;

/**
 * The indexed columns `environment` and `evalRun` of a conversation: the predicates read them (the environment falls
 * back to its JSON stamp), every repository write derives them from the documents they copy, and the backfill's
 * statements compare and copy exactly these two marks.
 */
class AIConversationIndexedMarksTest extends IntegrationTestCase
{
    public function testTheEvalRunPredicateReadsTheColumnThenTheJsonMarkOfALegacyRow(): void
    {
        $predicateSql = DBAIConversations::buildNotAnEvalRunPredicate('c');

        self::assertMatchesRegularExpression('/^\(`c`\.`evalRun` = (0|FALSE) AND /i', $predicateSql, 'the column first, for the index');
        self::assertStringContainsString('`c`.`runSettings`', $predicateSql, 'the JSON mark of a row written before the column');
        self::assertStringEndsWith("<> 'true'))", $predicateSql);
    }

    public function testTheEnvironmentPredicateReadsTheColumnBeforeTheStamp(): void
    {
        $productionSql = DBAIConversations::buildEnvironmentPredicate('c', 'prod');
        $workspaceSql = DBAIConversations::buildEnvironmentPredicate('c', 'workspace-a');

        foreach ([$productionSql, $workspaceSql] as $predicateSql) {
            self::assertStringStartsWith('COALESCE(`c`.`environment`, (', $predicateSql, 'the column first');
            self::assertStringContainsString('`c`.`agentWorkingState`', $predicateSql, 'the JSON stamp as the fallback of an unfilled column');
            self::assertStringNotContainsString('workspace-a', $predicateSql, 'the environment is bound');
        }
        self::assertStringEndsWith(', :environment) = :environment', $productionSql, 'production adopts a row without either mark');
        self::assertStringNotContainsString(', :environment)', $workspaceSql, 'another environment never adopts it');
    }

    public function testAPartialWriteOfADocumentAlsoWritesItsColumn(): void
    {
        self::assertSame(['runSettings', 'evalRun'], DBAIConversation::addIndexedMarkPropertyNames(['runSettings']));
        self::assertSame(['agentWorkingState', 'environment'], DBAIConversation::addIndexedMarkPropertyNames(['agentWorkingState']));
        self::assertSame(['runState'], DBAIConversation::addIndexedMarkPropertyNames(['runState']));
        self::assertSame(['runSettings', 'evalRun'], DBAIConversation::addIndexedMarkPropertyNames(['runSettings', 'evalRun']), 'never twice');
    }

    public function testEveryWriteDerivesTheColumnsFromTheDocuments(): void
    {
        $conversation = AIConversation::newInstance();
        $runSettings = new RunSettings();
        $runSettings->evalRun = true;
        $conversation->runSettings = $runSettings;
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->environment = 'workspace-a';
        $conversation->agentWorkingState = $agentWorkingState;

        $this->deriveIndexedMarks($conversation);
        self::assertTrue($conversation->evalRun);
        self::assertSame('workspace-a', $conversation->environment);

        $conversation->runSettings->evalRun = false;
        $conversation->agentWorkingState->environment = 'workspace-b';
        $this->deriveIndexedMarks($conversation);
        self::assertFalse($conversation->evalRun, 'the eval column follows the run settings both ways');
        self::assertSame('workspace-a', $conversation->environment, 'a stored environment column is never overwritten');
    }

    public function testAWriteWithoutTheDocumentsLeavesTheColumnsAsTheyAre(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->evalRun = true;

        $this->deriveIndexedMarks($conversation);
        self::assertTrue($conversation->evalRun, 'no run settings loaded: nothing to derive from');
        self::assertFalse(isset($conversation->environment), 'no stamp: the column stays unset and is not written');
    }

    public function testTheBackfillComparesAndCopiesBothMarks(): void
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        $differSql = (new ReflectionMethod($aIConversationsService, 'buildIndexedMarksDifferFromDocumentsSql'))->invoke($aIConversationsService);
        $evalRunSql = (new ReflectionMethod($aIConversationsService, 'buildEvalRunOfRunSettingsSql'))->invoke($aIConversationsService);

        self::assertStringContainsString("COALESCE(`environment`, '') <> COALESCE(", $differSql);
        self::assertStringContainsString('`environment`, \'\')', $differSql, 'a row without a stamp keeps its column and is no difference');
        self::assertStringContainsString('`evalRun` <> ' . $evalRunSql, $differSql);
        self::assertStringContainsString('`runSettings`', $evalRunSql);
        self::assertStringContainsString("= 'true' THEN", $evalRunSql);
    }

    protected function deriveIndexedMarks(AIConversation $conversation): void
    {
        $repository = new DBAIConversation();
        (new ReflectionMethod($repository, 'deriveIndexedMarksFromDocuments'))->invoke($repository, $conversation);
    }
}
