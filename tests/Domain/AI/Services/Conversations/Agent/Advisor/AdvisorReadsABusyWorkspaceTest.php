<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\Drives\AgentWorkspacePicturesService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Presentation\Mcp\Client\Agents\AgentAdvisorMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentAdvisorConsultRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * A workspace render read while a command of the same step still holds the workspace (the runner answers its shell
 * busy): the read is tried again for a bounded few seconds; still failing, `consultAdvisor` is refused for now with a
 * text the model acts on — never an internal error, nothing asked, nothing counted.
 */
class AdvisorReadsABusyWorkspaceTest extends IntegrationTestCase
{
    public function testABusyReadIsTriedAgainAndThenAnswers(): void
    {
        $checkRender = $this->picture();
        $busyWorkspace = new BusyWorkspacePictureReaderDouble(new InternalErrorException('409 SHELL_BUSY'), 2, $checkRender);
        $agentWorkspacePicturesService = $this->picturesServiceOver($busyWorkspace);

        self::assertSame($checkRender, $agentWorkspacePicturesService->findWorkspacePictureForModel($this->provenance(), 'work/conversation-7/pdfcheck/page-1.png', 1568));
        self::assertSame(3, $busyWorkspace->reads);
        self::assertSame([AgentWorkspacePicturesService::WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS, AgentWorkspacePicturesService::WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS], $agentWorkspacePicturesService->pausesMilliseconds);
    }

    public function testAReadThatKeepsFailingIsRefusedForNowAndLogged(): void
    {
        $busyWorkspace = new BusyWorkspacePictureReaderDouble(new InternalErrorException('409 SHELL_BUSY'), 99);
        $agentWorkspacePicturesService = $this->picturesServiceOver($busyWorkspace);

        try {
            $agentWorkspacePicturesService->findWorkspacePictureForModel($this->provenance(), 'work/conversation-7/pdfcheck/page-1.png', 1568);
            self::fail('expected a temporary refusal');
        } catch (AgentToolCallRefusedTemporarilyException $temporaryRefusal) {
            self::assertSame(AgentWorkspacePicturesService::WORKSPACE_BUSY_REFUSAL, $temporaryRefusal->getMessage());
        }
        self::assertSame(AgentWorkspacePicturesService::WORKSPACE_BUSY_READ_ATTEMPTS, $busyWorkspace->reads, 'bounded');
        self::assertCount(1, $agentWorkspacePicturesService->loggedFailures);
    }

    public function testARefusalOfTheFileIsNotTriedAgain(): void
    {
        $tooLargePicture = new BusyWorkspacePictureReaderDouble(new BadRequestException('the picture is too large'), 99);
        $agentWorkspacePicturesService = $this->picturesServiceOver($tooLargePicture);

        $this->expectExceptionMessage('the picture is too large');
        try {
            $agentWorkspacePicturesService->findWorkspacePictureForModel($this->provenance(), 'work/big.png', 1568);
        } finally {
            self::assertSame(1, $tooLargePicture->reads);
        }
    }

    public function testConsultAdvisorOnABusyWorkspaceIsRefusedForNowWithoutACall(): void
    {
        $agentWorkspacePicturesService = $this->picturesServiceOver(new BusyWorkspacePictureReaderDouble(new InternalErrorException('409 SHELL_BUSY'), 99));
        $this->replaceService(AgentWorkspacePicturesService::class, $agentWorkspacePicturesService);
        $agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();
        $agentAdvisorConsultRequestDto = new AgentAdvisorConsultRequestDto();
        $agentAdvisorConsultRequestDto->brief = 'Final check: is every page complete?';
        $agentAdvisorConsultRequestDto->files = ['work/conversation-7/pdfcheck/page-1.png'];

        try {
            /** @var AgentAdvisorMCPPackage $agentAdvisorMCPPackage */
            $agentAdvisorMCPPackage = $this->instantiateWithoutConstructor(AgentAdvisorMCPPackage::class);
            $agentAdvisorMCPPackage->consultAdvisor(
                $agentAdvisorConsultRequestDto,
                $agentAdvisorConsultationsService,
                $this->instantiateWithoutConstructor(AgentDriveStoresService::class),
                $this->instantiateWithoutConstructor(AgentFilePicturesService::class),
                $this->fileSourcesWithoutReferences(),
                $this->provenance()
            );
            self::fail('expected a temporary refusal');
        } catch (AgentToolCallRefusedTemporarilyException $temporaryRefusal) {
            self::assertSame(AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL, $temporaryRefusal->getMessage());
            self::assertStringNotContainsString(AgentAdvisorConsultationsService::ANSWERED_CONSULTATION_MARK, $temporaryRefusal->getMessage(), 'not counted against the cap');
        }
        self::assertSame(0, $agentAdvisorConsultationsService->consultAdvisorCalls);
    }

    protected function picturesServiceOver(BusyWorkspacePictureReaderDouble $busyWorkspacePictureReader): AgentWorkspacePicturesServiceWithoutPauseDouble
    {
        $agentWorkspacePicturesService = new AgentWorkspacePicturesServiceWithoutPauseDouble();
        $agentWorkspacePicturesService->setAgentWorkspacePictureReaders([$busyWorkspacePictureReader]);
        return $agentWorkspacePicturesService;
    }

    protected function provenance(): AgentToolCallProvenance
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->conversation = $conversation;
        return $agentToolCallProvenance;
    }

    protected function picture(): ToolResultImage
    {
        /** @var ToolResultImage $toolResultImage */
        $toolResultImage = $this->instantiateWithoutConstructor(ToolResultImage::class);
        return $toolResultImage;
    }

    protected function fileSourcesWithoutReferences(): FileSourcesService
    {
        /** @var FileSourcesWithoutReferencesDouble $fileSourcesService */
        $fileSourcesService = $this->instantiateWithoutConstructor(FileSourcesWithoutReferencesDouble::class);
        return $fileSourcesService;
    }

    /** @param class-string $className */
    protected function instantiateWithoutConstructor(string $className): object
    {
        return (new ReflectionClass($className))->newInstanceWithoutConstructor();
    }
}
