<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Drives\AgentWorkspacePicturesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A check render of the live workspace (`work/…`, not saved to the drive yet) is read where it is: the readers are
 * asked in turn, the first that holds the path answers; a scratch path is asked there before the drive.
 */
class AgentWorkspacePicturesServiceTest extends UnitTestCase
{
    public function testTheFirstReaderThatHoldsThePathAnswers(): void
    {
        $emptyWorkspace = new WorkspacePictureReaderDouble();
        $sandboxWorkspace = new WorkspacePictureReaderDouble();
        /** @var ToolResultImage $checkRender */
        $checkRender = self::instantiateWithoutConstructor(ToolResultImage::class);
        $sandboxWorkspace->picturesByPath['work/conversation-12/chk-1.png'] = $checkRender;
        $agentWorkspacePicturesService = new AgentWorkspacePicturesService();
        $agentWorkspacePicturesService->setAgentWorkspacePictureReaders([$emptyWorkspace, $sandboxWorkspace]);
        /** @var AgentToolCallProvenance $callProvenance */
        $callProvenance = self::instantiateWithoutConstructor(AgentToolCallProvenance::class);

        self::assertTrue($agentWorkspacePicturesService->hasReaders());
        self::assertSame($checkRender, $agentWorkspacePicturesService->findWorkspacePictureForModel($callProvenance, 'work/conversation-12/chk-1.png', 1568));
        self::assertSame(['work/conversation-12/chk-1.png'], $emptyWorkspace->askedPaths);
        self::assertNull($agentWorkspacePicturesService->findWorkspacePictureForModel($callProvenance, 'work/conversation-12/chk-9.png', 1568));
    }

    public function testScratchPathsAreAskedInTheWorkspaceFirst(): void
    {
        self::assertTrue(AgentWorkspacePicturesService::namesWorkspaceFileFirst('work/conversation-12/chk-1.png'));
        self::assertTrue(AgentWorkspacePicturesService::namesWorkspaceFileFirst('/workspace/work/chk-1.png'));
        self::assertTrue(AgentWorkspacePicturesService::namesWorkspaceFileFirst('drive/work/chk-1.png'));
        self::assertFalse(AgentWorkspacePicturesService::namesWorkspaceFileFirst('drive/out/cards-overview-1.png'));
        self::assertFalse(AgentWorkspacePicturesService::namesWorkspaceFileFirst('drive/812'));
        self::assertFalse((new AgentWorkspacePicturesService())->hasReaders());
    }
}
