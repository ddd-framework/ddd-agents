<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Evals\AgentEvalFixture;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Services\Drives\AgentDriveStore;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * An owner asking "in which folder are the pictures?" got a text line only: the image tools' result now names the
 * results' folder by its reference (read from the own drive), and the platform note and the skills say to show that
 * folder with `showFiles` beside one short line, without a search.
 */
class AgentImageResultsFolderTest extends UnitTestCase
{
    public function testTheFolderLineNamesTheFolderReferenceWhenTheDriveNamedIt(): void
    {
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->folderName = 'AI images';

        self::assertSame('Saved as new files in AI images/ of the drive (kept until someone deletes them):', AgentImageGenerationMCPPackage::buildFolderLine($agentGeneratedImageFiles));

        $agentGeneratedImageFiles->folderReference = 'drive/640';
        self::assertSame('Saved as new files in AI images/ (folder drive/640) of the drive (kept until someone deletes them):', AgentImageGenerationMCPPackage::buildFolderLine($agentGeneratedImageFiles));
        self::assertStringContainsString('showFiles {"paths": ["drive/640"]}', sprintf(AgentImageGenerationMCPPackage::FOLDER_NOTE, 'drive/640'));
    }

    public function testTheFolderReferenceIsReadFromTheOwnDrive(): void
    {
        $agentDriveFolder = new AgentDriveFile();
        $agentDriveFolder->reference = 'drive/640';
        $agentDriveFolder->path = 'AI images';
        $agentDriveFolder->isFolder = true;

        self::assertSame('drive/640', $this->buildService($agentDriveFolder)->findFolderReference('AI images', new AgentToolCallProvenance()));
    }

    public function testAFileInsteadOfAFolderOrNothingFoundGivesNoReference(): void
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->reference = 'drive/641';
        $agentDriveFile->isFolder = false;

        self::assertNull($this->buildService($agentDriveFile)->findFolderReference('AI images', new AgentToolCallProvenance()));
        self::assertNull($this->buildService(null)->findFolderReference('AI images', new AgentToolCallProvenance()));
        self::assertNull($this->buildService(null)->findFolderReference('', new AgentToolCallProvenance()));
    }

    public function testAFailingDriveReadGivesNoReferenceAndNeverFailsTheCall(): void
    {
        self::assertNull($this->buildService(null, new RuntimeException('drive down'))->findFolderReference('AI images', new AgentToolCallProvenance()));
    }

    public function testTheSkillsShowTheFolderBesideOneLine(): void
    {
        $filesSkillText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/Files.md');
        self::assertStringContainsString('**Where files lie, which folder, a folder**', $filesSkillText);
        self::assertStringContainsString('`showFiles` with the folder\'s reference', $filesSkillText);
        self::assertStringContainsString('Never the text line alone', $filesSkillText);

        $imageGenerationSkillText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/ImageGeneration.md');
        self::assertStringContainsString('`showFiles` with the folder reference the result', $imageGenerationSkillText);
    }

    public function testTheEvaluationTemplateAsksTheFolderInTwoPhrasingsAndExpectsTheFolderCard(): void
    {
        $templatePath = dirname(__DIR__, 4) . '/.claude/skills/ddd-module-agents-tools-specialist/templates/files/Agent.Files.json';
        $decodedTemplate = json_decode((string)file_get_contents($templatePath), true, 512, JSON_THROW_ON_ERROR);
        $agentEvalFixture = AgentEvalFixture::fromDecodedFile($templatePath, $decodedTemplate);

        self::assertSame('Agent.Files', $agentEvalFixture->getSkillName());
        $questions = [];
        foreach ($agentEvalFixture->getCases()->getElements() as $agentEvalCase) {
            $questions[] = $agentEvalCase->getFollowUpPrompts() !== [] ? (string)$agentEvalCase->getFollowUpPrompts()[0] : $agentEvalCase->getPrompt();
            self::assertSame('showFiles', $agentEvalCase->getExpect()['tool'] ?? null);
            self::assertSame(DriveFilesConversationWidget::WIDGET_TYPE, $agentEvalCase->getExpect()['emitsToolMessage'] ?? null);
        }
        self::assertSame(['In which folder are the pictures?', 'Where are today\'s AI images?'], $questions);
    }

    protected function buildService(?AgentDriveFile $foundDriveFile, ?RuntimeException $driveFailure = null): AgentImageGenerationService
    {
        $agentDriveStore = $this->createMock(AgentDriveStore::class);
        $agentDriveFiles = new AgentDriveFiles();
        if ($foundDriveFile !== null) {
            $agentDriveFiles->add($foundDriveFile);
        }
        if ($driveFailure !== null) {
            $agentDriveStore->method('findDriveFiles')->willThrowException($driveFailure);
        } else {
            $agentDriveStore->method('findDriveFiles')->willReturn($agentDriveFiles);
        }
        $agentDriveStoresService = new class ($agentDriveStore) extends AgentDriveStoresService {
            public function __construct(protected AgentDriveStore $fixedAgentDriveStore)
            {
            }

            public function findMountsOfCall(AgentToolCallProvenance $callProvenance): AgentDriveMounts
            {
                return new AgentDriveMounts();
            }

            public function resolveDrivePath(AgentDriveMounts $agentDriveMounts, string $argument, ?AgentToolCallProvenance $callProvenance = null): AgentDrivePath
            {
                $agentDrivePath = new AgentDrivePath();
                $agentDrivePath->argument = $argument;
                $agentDrivePath->pathInMount = $argument;
                return $agentDrivePath;
            }

            public function requireDriveStoreOfPath(AgentDrivePath $agentDrivePath): AgentDriveStore
            {
                return $this->fixedAgentDriveStore;
            }
        };
        return new class ($agentDriveStoresService) extends AgentImageGenerationService {
            public function __construct(protected AgentDriveStoresService $fixedAgentDriveStoresService)
            {
            }

            protected function getAgentDriveStoresService(): AgentDriveStoresService
            {
                return $this->fixedAgentDriveStoresService;
            }
        };
    }
}
