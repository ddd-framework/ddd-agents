<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveSaveResult;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;

/**
 * The in-memory drive whose save imports a file source reference the way a drive's import does: the source's facts
 * under the caller's rights, the application's flow rule (`$fileFlowPolicyService`) for a copy into the own drive (PERSONAL, own container), then
 * the bytes with the drive's cap. Imported bytes are kept by target path; refusals become refused lines.
 */
class ImportingInMemoryAgentDriveStore extends InMemoryAgentDriveStore
{
    public const int IMPORT_MAX_BYTES = 10_000_000;

    /** @var array<string, string> target path => the bytes imported there */
    public array $importedContentsByPath = [];

    /** @var FileFlowPolicyService The application's flow rule the import asks (a test sets a host's rule here) */
    public FileFlowPolicyService $fileFlowPolicyService;

    public function __construct()
    {
        $this->fileFlowPolicyService = new FileFlowPolicyService();
    }

    public function saveDriveFiles(AgentToolCallProvenance $callProvenance, array $sourcePaths, AgentDriveMount $targetMount, string $targetFolderPath): AgentDriveSaveResult
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        $fileFlowPolicyService = $this->fileFlowPolicyService;
        $agentDriveSaveResult = new AgentDriveSaveResult();
        $agentDriveSaveResult->savedFiles = new AgentDriveFiles();
        foreach ($sourcePaths as $sourcePath) {
            $fileReference = $fileSourcesService->findFileReference((string)$sourcePath->reference);
            if ($fileReference === null) {
                continue;
            }
            try {
                $fileFacts = $fileSourcesService->requireFileFacts($fileReference);
                $fileFlowDecision = $fileFlowPolicyService->decideFileFlow(
                    $fileFacts,
                    FileFlowTarget::forStore(self::STORE_NAME, FileAudience::PERSONAL, 'Own drive', $targetMount->isOwnDrive, $targetFolderPath)
                );
                if (!$fileFlowDecision->isAllowed) {
                    $agentDriveSaveResult->refusedLines[] = $fileReference->toString() . ': ' . $fileFlowDecision->refusalReason;
                    continue;
                }
                $fileContent = $fileSourcesService->readFileContent($fileReference, self::IMPORT_MAX_BYTES);
            } catch (NotFoundException|BadRequestException|ForbiddenException $refusal) {
                $agentDriveSaveResult->refusedLines[] = $fileReference->toString() . ': ' . $refusal->getMessage();
                continue;
            }
            $targetPath = ($targetFolderPath !== '' ? $targetFolderPath . '/' : '') . $fileContent->fileFacts->name;
            $this->savedLines[] = $fileReference->toString() . ' -> ' . $targetPath;
            $this->importedContentsByPath[$targetPath] = $fileContent->getContent();
            $savedFile = $this->buildFile($targetPath, 'drive/' . (100 + count($this->savedLines)));
            $agentDriveSaveResult->savedFiles->add($savedFile);
        }
        return $agentDriveSaveResult;
    }
}
