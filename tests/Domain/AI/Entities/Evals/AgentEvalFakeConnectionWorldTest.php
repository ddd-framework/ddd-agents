<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalFakeConnectionWorld;
use DDD\Domain\AI\Entities\Evals\AgentEvalScratchFile;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The FAKE connection world of a case: a world file or an inline world, merged onto the configured fixture or
 * replacing it, attachment files read into their bytes; and the `contentFile` of a scratch file.
 */
class AgentEvalFakeConnectionWorldTest extends UnitTestCase
{
    protected string $worldDirectory = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldDirectory = sys_get_temp_dir() . '/agent-eval-world-' . bin2hex(random_bytes(4));
        mkdir($this->worldDirectory . '/attachments', 0777, true);
        file_put_contents($this->worldDirectory . '/attachments/logos.zip', "PK\x03\x04binary");
        file_put_contents($this->worldDirectory . '/mailbox.json', json_encode([
            'mails' => [[
                'messageId' => 'm-partner-1',
                'threadId' => 't-partner-1',
                'subject' => 'Unsere Sponsoren',
                'attachments' => [['attachmentId' => 'a-1', 'mimeType' => 'application/zip', 'contentFile' => 'attachments/logos.zip']],
            ]],
            'users' => ['U2' => ['email' => 'partner@example.org']],
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->worldDirectory . '/attachments/logos.zip');
        @unlink($this->worldDirectory . '/mailbox.json');
        @rmdir($this->worldDirectory . '/attachments');
        @rmdir($this->worldDirectory);
        parent::tearDown();
    }

    public function testAWorldFileIsMergedOntoTheConfiguredFixtureWithItsAttachmentBytes(): void
    {
        $configuredWorld = ['mails' => [['messageId' => 'm-base']], 'users' => ['U1' => ['email' => 'owner@example.org']], 'files' => [['fileId' => 'f-1']]];
        $world = AgentEvalFakeConnectionWorld::fromCaseBlock(['file' => $this->worldDirectory . '/mailbox.json'])->buildWorld($configuredWorld);
        $this->assertSame(['m-base', 'm-partner-1'], array_column($world['mails'], 'messageId'));
        $this->assertSame(['U1', 'U2'], array_keys($world['users']));
        $this->assertSame([['fileId' => 'f-1']], $world['files']);
        $attachment = $world['mails'][1]['attachments'][0];
        $this->assertSame("PK\x03\x04binary", base64_decode($attachment['contentBase64'], true));
        $this->assertSame(10, $attachment['sizeBytes']);
        $this->assertSame('logos.zip', $attachment['fileName']);
        $this->assertArrayNotHasKey('contentFile', $attachment);
    }

    public function testReplaceUsesTheCaseWorldAlone(): void
    {
        $world = AgentEvalFakeConnectionWorld::fromCaseBlock(['mode' => 'replace', 'mails' => [['messageId' => 'm-only']]])
            ->buildWorld(['mails' => [['messageId' => 'm-base']]]);
        $this->assertSame(['mails' => [['messageId' => 'm-only']]], $world);
    }

    public function testAMissingWorldFileOrAttachmentIsRefused(): void
    {
        $this->expectException(BadRequestException::class);
        AgentEvalFakeConnectionWorld::fromCaseBlock(['mails' => [['messageId' => 'm', 'attachments' => [['contentFile' => '/nonexistent/x.zip']]]]])->buildWorld([]);
    }

    public function testACaseReadsItsWorldAndItsArtifactChecks(): void
    {
        $agentEvalCase = AgentEvalCase::fromArray([
            'id' => 'world-case',
            'prompt' => 'p',
            'fakeConnectionWorld' => ['file' => 'x.json'],
            'expect' => ['driveAfterRun' => ['absent' => ['work/**']], 'imagesAfterRun' => ['images' => [['file' => 'out/a.png']]]],
        ]);
        $this->assertSame(['file' => 'x.json'], $agentEvalCase->getFakeConnectionWorld());
        $this->assertSame(['absent' => ['work/**']], $agentEvalCase->getDriveAfterRun());
        $this->assertNotNull($agentEvalCase->getImagesAfterRun());
        $this->assertTrue($agentEvalCase->hasHarnessToolCalls());
    }

    public function testAScratchFileTakesItsBytesFromAContentFile(): void
    {
        $agentEvalScratchFile = AgentEvalScratchFile::fromFixtureEntry(['path' => '/inbox/logos.zip', 'contentFile' => $this->worldDirectory . '/attachments/logos.zip']);
        $this->assertSame('inbox/logos.zip', $agentEvalScratchFile?->path);
        $this->assertSame("PK\x03\x04binary", $agentEvalScratchFile?->content);
        $this->assertNull(AgentEvalScratchFile::fromFixtureEntry(['path' => 'inbox/x', 'contentFile' => '/nonexistent/x']));
    }
}
