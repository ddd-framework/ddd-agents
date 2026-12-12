<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Services\Files\AgentFileSinksService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;

/**
 * The image tools' service: no agent space or no file store means a clear refusal before anything is
 * paid, never a silent fallback; a result's file name is the date, the hint or the start of the prompt, the
 * operation's word and its number in a batch; without a sink a file is a refused answer.
 */
class AgentImageGenerationServiceTest extends TestCase
{
    protected function buildService(bool $hasFileSink): AgentImageGenerationService
    {
        $agentFileSinksService = new AgentFileSinksService();
        if ($hasFileSink) {
            $agentFileSinksService->setAgentFileSinks([new RecordingAgentFileSink()]);
        }
        return new class ($agentFileSinksService) extends AgentImageGenerationService {
            public function __construct(protected AgentFileSinksService $fixedAgentFileSinksService)
            {
            }

            protected function getAgentFileSinksService(): AgentFileSinksService
            {
                return $this->fixedAgentFileSinksService;
            }
        };
    }

    public function testWithoutAnAgentSpaceTheToolsRefuseBeforeAnyCall(): void
    {
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->conversationId = 12;
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage(AgentImageGenerationService::NO_AGENT_SPACE_REFUSAL);
        $this->buildService(true)->buildSinkContext($callProvenance);
    }

    public function testWithoutAFileStoreTheToolsRefuse(): void
    {
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->agentSpaceId = 7;
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('No file store is installed here');
        $this->buildService(false)->buildSinkContext($callProvenance);
    }

    public function testAFileWithoutASinkIsARefusedAnswer(): void
    {
        $agentStoredFile = (new AgentFileSinksService())->storeFile(new AgentFileToStore(), new AgentFileSinkContext());
        $this->assertSame(AgentStoredFile::STATE_REFUSED, $agentStoredFile->state);
        $this->assertFalse($agentStoredFile->isWritten());
    }

    public function testTheFileNameIsDateWordsOperationAndNumber(): void
    {
        $service = $this->buildService(true);
        $generated = new AgentGeneratedImageFiles();
        $generated->operation = AIImageOperation::GENERATE;
        $today = date('Y-m-d');
        $this->assertSame(
            $today . ' A cyclist in a yellow rain jacket riding along 2.png',
            $service->buildFileName($generated, 'A cyclist in a yellow rain jacket riding along a wet city street at dusk', null, 2, 'png')
        );
        $edited = new AgentGeneratedImageFiles();
        $edited->operation = AIImageOperation::REMOVE_BACKGROUND;
        $this->assertSame($today . ' Logo Kampagne cut out.png', $service->buildFileName($edited, 'ignored', 'Logo/Kampagne', null, 'png'));
        $this->assertSame($today . ' image cut out.png', $service->buildFileName($edited, '', null, null, 'png'));
    }

    public function testTheSettingsKeepTheirBounds(): void
    {
        $settings = AgentImageGenerationSettings::fromConfig();
        $this->assertNotSame('', $settings->folderName);
        $this->assertGreaterThanOrEqual(0, $settings->scanWaitSeconds);
        $this->assertLessThanOrEqual(60, $settings->scanWaitSeconds);
        $this->assertGreaterThanOrEqual(256, $settings->inputMaxEdgePixels);
        $this->assertLessThanOrEqual(2048, $settings->inputMaxEdgePixels);
    }

    public function testAHostFolderNameKeepsTheOtherDefaults(): void
    {
        Config::overrideSettingForTest(AgentImageGenerationSettings::SETTINGS_PATH . '.folderName', 'Generated pictures/');
        try {
            $settings = AgentImageGenerationSettings::fromConfig();
            $this->assertSame('Generated pictures', $settings->folderName);
            $this->assertTrue($settings->enabled);
            $this->assertSame(30, $settings->scanWaitSeconds);
        } finally {
            Config::resetSettingOverridesForTest();
        }
    }

    public function testTwoRefusalsWithTheSameReasonAreBothKept(): void
    {
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->addStoredFile(AgentStoredFile::refused('the drive refused the file: quota'));
        $agentGeneratedImageFiles->addStoredFile(AgentStoredFile::refused('the drive refused the file: quota'));
        $this->assertSame(2, $agentGeneratedImageFiles->storedFiles->count());
        $this->assertSame([], $agentGeneratedImageFiles->getWrittenReferences());
    }
}
