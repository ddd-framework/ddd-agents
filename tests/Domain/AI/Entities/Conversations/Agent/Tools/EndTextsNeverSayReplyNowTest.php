<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The texts the model reads when background work or a picture set ends never read as "reply now": a model ended its
 * turn after a picture set without the PDF the task asked for. They say to go on with the task, and how pictures reach a
 * document (copied into `work/<task>/`, only the finished document in `out/`).
 */
class EndTextsNeverSayReplyNowTest extends UnitTestCase
{
    public function testTheEndTextsSayToGoOnWithTheTask(): void
    {
        $endTexts = [
            WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_TEXT . WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_REST_TEXT . ' ' . WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT,
            AgentImageGenerationMCPPackage::RESULT_NOTE,
            AgentImageGenerationMCPPackage::GALLERY_OF_RESPONSE_NOTE,
        ];
        foreach ($endTexts as $endText) {
            self::assertStringNotContainsString('answer the owner now', $endText);
            self::assertStringNotContainsString('Do not wait: answer', $endText);
            self::assertStringContainsString('Go on with the task', $endText);
        }
        self::assertSame(
            'Do not wait any longer: every result is in the notifications. Go on with the task with them; answer the owner when the task is done or when you need a decision.',
            WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT
        );
    }

    public function testPicturesReachADocumentThroughTheWorkFolder(): void
    {
        self::assertStringContainsString('copyFiles them into work/<task>/ first', AgentImageGenerationMCPPackage::RESULT_NOTE);
        self::assertStringContainsString('only the finished document goes to out/', AgentImageGenerationMCPPackage::GALLERY_OF_RESPONSE_NOTE);
        $copyLine = DelegationRunEndNotification::buildCopyIntoWorkspaceLine('drive/640');
        self::assertStringContainsString('"to": "work/<task>/"', $copyLine);
        self::assertStringNotContainsString('inbox/', $copyLine);
        self::assertStringNotContainsString('"to": "out/', $copyLine);
    }
}
