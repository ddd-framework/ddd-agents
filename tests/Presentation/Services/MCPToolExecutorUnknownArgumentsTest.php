<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceToolArgument;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeNoteMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeReadAndWriteMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\TargetAgentSpaceObservingToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A call whose top-level arguments name none of the tool's arguments but others (`{"parameters": {"path": …}}`) is
 * refused at the executor's dispatch, for every tool, with the arguments the tool takes; the tool does not run on its
 * defaults. A call that names a known argument beside unknown ones, a call without arguments, client meta names
 * (`_meta`) and a tool without arguments run as before.
 */
class MCPToolExecutorUnknownArgumentsTest extends UnitTestCase
{
    protected const int ACCOUNT_ID = 12;

    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        ProbeNoteMCPPackage::forgetRuns();
        ProbeReadAndWriteMCPPackage::forgetRuns();
    }

    protected function tearDown(): void
    {
        ProbeNoteMCPPackage::forgetRuns();
        ProbeReadAndWriteMCPPackage::forgetRuns();
        AgentSpaceToolArgument::resetCurrent();
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $this->accountBeforeTest);
        parent::tearDown();
    }

    public function testAWrappedArgumentObjectIsRefusedWithTheExpectedShapeAndTheToolDoesNotRun(): void
    {
        $executor = $this->createExecutor();

        $response = $executor->callDispatchTool('probeRecordNote', ['parameters' => ['note' => 'x']], [ProbeNoteMCPPackage::class], $this->buildProvenance());

        self::assertTrue($response->isError);
        self::assertSame(
            "Tool 'probeRecordNote' was NOT executed: it has no argument `parameters`. Pass its arguments at the top level, not wrapped in another object: {\"agentSpaceId\": …}. Its arguments: agentSpaceId, note",
            substr((string)$response->content[0]['text'], 0, strlen("Tool 'probeRecordNote' was NOT executed: it has no argument `parameters`. Pass its arguments at the top level, not wrapped in another object: {\"agentSpaceId\": …}. Its arguments: agentSpaceId, note"))
        );
        self::assertSame([], ProbeNoteMCPPackage::$agentSpaceIdsOfRuns, 'the tool did not run on its defaults');
    }

    public function testKnownArgumentsBesideUnknownOnesAMetaNameAndNoArgumentsRunAsBefore(): void
    {
        $executor = $this->createExecutor();

        foreach ([['note' => 'x', 'recursive' => true], ['_meta' => ['trace' => 'a']], []] as $arguments) {
            $response = $executor->callDispatchTool('probeRecordNote', $arguments, [ProbeNoteMCPPackage::class], $this->buildProvenance());
            self::assertFalse($response->isError, json_encode($response->content, JSON_THROW_ON_ERROR));
        }
        self::assertCount(3, ProbeNoteMCPPackage::$agentSpaceIdsOfRuns);
    }

    public function testAToolWithoutArgumentsIsNeverRefusedForArguments(): void
    {
        $executor = $this->createExecutor();

        $response = $executor->callDispatchTool('probeReadNoteUnderWriteLock', ['anything' => 1], [ProbeReadAndWriteMCPPackage::class], $this->buildProvenance());

        self::assertFalse($response->isError, json_encode($response->content, JSON_THROW_ON_ERROR));
        self::assertSame(['probeReadNoteUnderWriteLock'], ProbeReadAndWriteMCPPackage::$toolNamesOfRuns);
    }

    public function testTheArgumentNamesComeFromTheRequestDtoAndTheApplicationsSpaceArgument(): void
    {
        $executor = $this->createExecutor();
        $listFilesNames = $executor->findArgumentNamesOfToolMethod(new ReflectionMethod(AgentFilesMCPPackage::class, 'listFiles'));

        self::assertSame('path', $listFilesNames[0], 'the DTO\'s own properties first: the example names the first one');
        self::assertContains('cursor', $listFilesNames);
        self::assertContains('outputFormat', $listFilesNames, 'the shared parameters of every request DTO are arguments too');

        AgentSpaceToolArgument::replaceCurrent(AgentSpaceToolArgument::fromConfigValue(['name' => 'worldId']));
        self::assertContains('worldId', $executor->findArgumentNamesOfToolMethod(new ReflectionMethod(ProbeNoteMCPPackage::class, 'probeRecordNote')), 'the application\'s name of the space argument is known');
    }

    protected function createExecutor(): TargetAgentSpaceObservingToolExecutor
    {
        $account = new Account();
        $account->id = self::ACCOUNT_ID;
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $account);
        $executor = new TargetAgentSpaceObservingToolExecutor();
        $executor->answersWithStubbedTargetAgentSpace = true;
        return $executor;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        $conversation = new AIConversation();
        $conversation->id = 55;
        $conversation->accountId = self::ACCOUNT_ID;
        $conversation->agentSpace = null;
        return new AgentToolCallProvenance(conversationId: 55, agentSpace: null, conversation: $conversation);
    }
}
