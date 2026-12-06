<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Tests\Agents\Support\UnitTestCase;

/** A case's `writableMounts` reach the tools of its conversation, and only inside its own workspace */
class AgentEvalWritableMountsTest extends UnitTestCase
{
    public function testTheCaseKeyKeepsTrimmedStringsOnly(): void
    {
        self::assertSame([], AgentEvalCase::fromArray([])->getWritableMountNamePatterns());
        self::assertSame([], AgentEvalCase::fromArray(['writableMounts' => 'campaign-*'])->getWritableMountNamePatterns());
        self::assertSame(['campaign-*', 'team'], AgentEvalCase::fromArray(['writableMounts' => [' campaign-* ', 7, '', 'team', 'team']])->getWritableMountNamePatterns());
    }

    public function testAMountMatchesByNameOrSpaceKeyOnlyInTheCaseWorkspace(): void
    {
        $provenance = $this->buildProvenance('eval-copy-r1-abc', ['campaign-*']);
        self::assertTrue($provenance->isMountWritableInEvalWorkspace('Campaign-42'));
        self::assertTrue($provenance->isMountWritableInEvalWorkspace('Sales', 'campaign-42'));
        self::assertFalse($provenance->isMountWritableInEvalWorkspace('library', 'world-7'));

        $outsideCase = $this->buildProvenance(null, ['campaign-*']);
        self::assertSame([], $outsideCase->getWritableMountNamePatterns());
        self::assertFalse($outsideCase->isMountWritableInEvalWorkspace('campaign-42'));
    }

    /** @param string[] $patterns */
    protected function buildProvenance(?string $workspaceKey, array $patterns): AgentToolCallProvenance
    {
        $conversation = AIConversation::newInstance();
        $conversation->runSettings = RunSettings::newInstance();
        $conversation->runSettings->workspaceKey = $workspaceKey;
        $conversation->runSettings->writableMountNamePatterns = $patterns;
        $provenance = new AgentToolCallProvenance();
        $provenance->conversation = $conversation;
        $provenance->workspaceKey = $workspaceKey;
        return $provenance;
    }
}
