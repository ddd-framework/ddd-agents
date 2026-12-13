<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsUntrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\Drives\AgentWorkspacePicturesService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentAdvisorConsultRequestDto;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;

/**
 * The advisor (skill Agent.Advisor): `consultAdvisor` asks a stronger model ONCE, without tools, with the agent's brief
 * and the pictures it names, and returns the answer whole as the result — synchronous, unlike `delegate`, and never
 * cut. For a decision in a complex case and for the final check of produced work (pages, picture sets) on a cheaper
 * model; how often follows the goals' advisor line ({@see AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL}).
 * The work is {@see AgentAdvisorConsultationsService}.
 */
class AgentAdvisorMCPPackage extends MCPPackage
{
    public static ?string $name = 'agent.advisor';

    public static ?string $description = 'Ask a stronger model once, with a brief and pictures, and get its whole answer.';

    /** Offered only while an advisor model is configured (`AI.advisor.modelName` or the STRONG delegation tier). */
    public static function isAvailable(): bool
    {
        /** @var AgentAdvisorConsultationsService $agentAdvisorConsultationsService */
        $agentAdvisorConsultationsService = DDDService::instance()->getService(AgentAdvisorConsultationsService::class);
        return $agentAdvisorConsultationsService->findAdvisorModelName() !== null;
    }

    /** The long edge of a picture the advisor looks at, in pixels (pages with small text stay readable). */
    public const int PICTURE_MAX_EDGE_PIXELS = 1568;

    /** The line that heads every answer. */
    /** The refusal of a consultation whose workspace pictures could not be read just now: the model calls again. */
    public const string WORKSPACE_BUSY_REFUSAL = 'The workspace is busy (a command of this step still holds it): the pictures could not be read just now. Call consultAdvisor again. Nothing was asked.';

    public const string ANSWER_HEAD_LINE = 'The advisor (%s) answers — weigh it, you decide:';

    /**
     * Asks a stronger model ONE question and returns its whole answer: a decision in a complex case, a plan or the
     * prompts for a large job, or the final check of produced work (pass its rendered pages or pictures in `files`).
     * The advisor has no tools and sees only `brief` and `files`: write the brief complete. It costs one call of a
     * stronger model; at most 3 per turn, 1 when the conversation's first goal is cost or speed.
     *
     * @example {"brief": "Final check: a 24-card flashcard PDF, one picture per card, front and back. Is every card complete?", "files": ["drive/out/cards-overview-1.png", "drive/out/cards-overview-2.png"]}
     * @example {"brief": "I must choose between rebuilding the report from the raw export or patching last month's file. Facts: … Which and why?"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolReturnsUntrustedContent('the advisor model\'s answer, which may quote text from the pictures')]
    #[MCPToolExecutionTimeout(180, 'one call of a strong model that may read up to 8 pages (≤ 150 s)')]
    #[MCPToolSummary('Ask a stronger model once (no tools) with a complete brief and up to 8 pictures; its whole answer comes back. For complex decisions and the final check of produced pages or pictures.')]
    public function consultAdvisor(
        AgentAdvisorConsultRequestDto $requestDto,
        AgentAdvisorConsultationsService $agentAdvisorConsultationsService,
        AgentDriveStoresService $agentDriveStoresService,
        AgentFilePicturesService $agentFilePicturesService,
        FileSourcesService $fileSourcesService,
        AgentToolCallProvenance $callProvenance
    ): MCPToolResponse {
        $fileArguments = [];
        foreach ($requestDto->files as $fileArgument) {
            if (is_string($fileArgument) && trim($fileArgument) !== '') {
                $fileArguments[] = trim($fileArgument);
            }
        }
        $conversation = $callProvenance->conversation;
        $agentAdvisorConsultationsService->refuseConsultationOutsideLimitsOfCallingModel($conversation, $requestDto->brief, count($fileArguments), $this->findCallingModelNameOfCall($callProvenance));
        $pictures = [];
        $notShownLines = [];
        foreach ($fileArguments as $fileArgument) {
            try {
                $pictures[] = $this->renderPictureOfFileArgument($fileArgument, $agentDriveStoresService, $agentFilePicturesService, $fileSourcesService, $callProvenance);
            } catch (AgentToolCallRefusedTemporarilyException) {
                // the workspace could not serve the read for a few seconds: nothing is asked, nothing counts
                throw new AgentToolCallRefusedTemporarilyException(self::WORKSPACE_BUSY_REFUSAL);
            } catch (BadRequestException|NotFoundException|ForbiddenException $refusal) {
                $notShownLines[] = $fileArgument . ' NOT shown: ' . $refusal->getMessage();
            }
        }
        if ($fileArguments !== [] && $pictures === []) {
            throw new BadRequestException('None of the pictures could be read, nothing was asked: ' . implode('; ', $notShownLines));
        }
        $agentAdvisorConsultation = $agentAdvisorConsultationsService->consultAdvisor($conversation, $requestDto->brief, $pictures);
        if (!$agentAdvisorConsultation->hasAnswer()) {
            throw new BadRequestException(ucfirst((string)($agentAdvisorConsultation->failureReason ?? 'the advisor did not answer')) . '. Decide yourself and go on, or ask once more with a shorter brief.');
        }
        $mcpToolResponse = MCPToolResponse::success(implode("\n", [
            sprintf(self::ANSWER_HEAD_LINE, $agentAdvisorConsultation->modelName ?? 'stronger model'),
            (string)$agentAdvisorConsultation->answerText,
        ]));
        if ($notShownLines !== []) {
            $mcpToolResponse->setPlatformNoteForModel('The advisor did not see: ' . implode('; ', $notShownLines));
        }
        return $mcpToolResponse;
    }

    /**
     * The model of the step that called `consultAdvisor` (the model stamped on the row that carries the call); null when
     * the call has no such row (a direct call): the conversation's model then decides.
     */
    protected function findCallingModelNameOfCall(AgentToolCallProvenance $callProvenance): ?string
    {
        $callingModelName = $callProvenance->toolCallOriginMessage?->aiModelName ?? null;
        return is_string($callingModelName) && $callingModelName !== '' ? $callingModelName : null;
    }

    /**
     * One named picture rendered for a model, resolved like `viewImages` does: a file reference, else a drive path
     * (a file source's file, or a connected drive's file read through its store). A path of the live workspace — a
     * check render a shell step wrote a moment ago, not saved to the drive yet — is read there
     * ({@see AgentWorkspacePicturesService}, like `viewWorkspaceImages`): first for `work/…` and `/workspace/…`, else
     * when the drive does not hold the path.
     *
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    protected function renderPictureOfFileArgument(
        string $fileArgument,
        AgentDriveStoresService $agentDriveStoresService,
        AgentFilePicturesService $agentFilePicturesService,
        FileSourcesService $fileSourcesService,
        AgentToolCallProvenance $callProvenance
    ): ToolResultImage {
        $fileReference = $fileSourcesService->findFileReference($fileArgument);
        if ($fileReference !== null) {
            return $agentFilePicturesService->renderPictureForModel($fileReference, self::PICTURE_MAX_EDGE_PIXELS);
        }
        /** @var AgentWorkspacePicturesService $agentWorkspacePicturesService */
        $agentWorkspacePicturesService = DDDService::instance()->getService(AgentWorkspacePicturesService::class);
        if (AgentWorkspacePicturesService::namesWorkspaceFileFirst($fileArgument)) {
            $workspacePicture = $agentWorkspacePicturesService->findWorkspacePictureForModel($callProvenance, $fileArgument, self::PICTURE_MAX_EDGE_PIXELS);
            if ($workspacePicture !== null) {
                return $workspacePicture;
            }
        }
        try {
            return $this->renderPictureOfDrivePath($fileArgument, $agentDriveStoresService, $agentFilePicturesService, $fileSourcesService, $callProvenance);
        } catch (NotFoundException|BadRequestException $driveRefusal) {
            $workspacePicture = AgentWorkspacePicturesService::namesWorkspaceFileFirst($fileArgument)
                ? null
                : $agentWorkspacePicturesService->findWorkspacePictureForModel($callProvenance, $fileArgument, self::PICTURE_MAX_EDGE_PIXELS);
            if ($workspacePicture === null) {
                throw $driveRefusal;
            }
            return $workspacePicture;
        }
    }

    /**
     * A picture of a drive path (a file source's file, or a connected drive's file read through its store).
     *
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    protected function renderPictureOfDrivePath(
        string $fileArgument,
        AgentDriveStoresService $agentDriveStoresService,
        AgentFilePicturesService $agentFilePicturesService,
        FileSourcesService $fileSourcesService,
        AgentToolCallProvenance $callProvenance
    ): ToolResultImage {
        $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($callProvenance);
        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $fileArgument, $callProvenance);
        $agentDriveFile = $this->findDriveFileOfPath($agentDrivePath, $agentDriveStoresService, $callProvenance);
        $driveFileReference = $fileSourcesService->findFileReference($agentDriveFile->reference);
        if ($driveFileReference !== null) {
            return $agentFilePicturesService->renderPictureForModel($driveFileReference, self::PICTURE_MAX_EDGE_PIXELS);
        }
        $fileContent = $agentFilePicturesService->readDriveFilePictureContent($callProvenance, $agentDrivePath, $agentDriveFile);
        return $agentFilePicturesService->renderDriveFilePictureForModel($fileContent, self::PICTURE_MAX_EDGE_PIXELS);
    }

    /** @throws NotFoundException */
    protected function findDriveFileOfPath(AgentDrivePath $agentDrivePath, AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance): AgentDriveFile
    {
        $agentDriveFile = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)->findDriveFiles($callProvenance, [$agentDrivePath])->first();
        if ($agentDriveFile === null || $agentDriveFile->isFolder) {
            throw new NotFoundException('no such file. Check the path with listFiles, or name the picture by its reference.');
        }
        return $agentDriveFile;
    }
}
