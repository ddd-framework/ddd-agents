<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Evals\AgentEvalImageExpectation;
use DDD\Domain\AI\Entities\Evals\AgentEvalImageFingerprint;
use DDD\Domain\AI\Entities\Evals\AgentEvalImageFingerprints;
use DDD\Domain\AI\Entities\Evals\AgentEvalImagesAfterRunCheck;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * Runs the pictures of a picture check after an evaluation run ({@see AgentEvalImagesAfterRunCheck}) once the
 * harness made its read: reads each stored picture (a file reference through Core's {@see FileSourcesService}, a
 * drive path of the case's workspace through the drive stores), fingerprints it and its references
 * ({@see AgentEvalImageFingerprintsService}) and compares them. The fingerprints of the references are kept for the
 * process (a suite run compares the same references again).
 */
class AgentEvalImageChecksService extends Service
{
    /** @var int The largest picture the check reads (bytes) */
    public const int MAX_PICTURE_BYTES = 20 * 1024 * 1024;

    /** @var array<string, AgentEvalImageFingerprints> The readings of reference pictures, by reference (a per-process cache, never returned) */
    protected array $referenceFingerprints = [];

    /**
     * The failures of the check's pictures over the read's structured result (null without a read); empty when every
     * picture holds.
     *
     * @return string[]
     */
    public function evaluateImages(AgentEvalImagesAfterRunCheck $agentEvalImagesAfterRunCheck, mixed $structuredContent, AgentToolCallProvenance $harnessToolCallProvenance): array
    {
        $failures = [];
        foreach ($agentEvalImagesAfterRunCheck->imageExpectations?->getElements() ?? [] as $agentEvalImageExpectation) {
            $failure = $this->evaluateImage($agentEvalImageExpectation, $structuredContent, $harnessToolCallProvenance);
            if ($failure !== null) {
                $failures[] = $failure;
            }
        }
        return $failures;
    }

    /** The failure of one picture; null when it holds. */
    public function evaluateImage(AgentEvalImageExpectation $agentEvalImageExpectation, mixed $structuredContent, AgentToolCallProvenance $harnessToolCallProvenance): ?string
    {
        $label = $agentEvalImageExpectation->buildLabel();
        $storedFile = $agentEvalImageExpectation->findStoredFile($structuredContent);
        if ($agentEvalImageExpectation->isAbsenceExpected) {
            return $storedFile === '' ? null : $label . ' expected no picture — found ' . $storedFile;
        }
        if ($storedFile === '') {
            return $label . ' expected a picture — none stored';
        }
        if ($agentEvalImageExpectation->referenceFiles === []) {
            return null;
        }
        try {
            $storedBytes = $this->readStoredFileBytes($storedFile, $harnessToolCallProvenance);
            $storedFingerprints = $this->buildFingerprintReadings($storedBytes);
            $storedFingerprint = $storedFingerprints->first();
        } catch (Throwable $throwable) {
            return $label . ' ' . $storedFile . ' could not be read as a picture — ' . $throwable->getMessage();
        }
        $bestSimilarity = -1.0;
        $bestReference = '';
        $referenceFailures = [];
        foreach ($agentEvalImageExpectation->referenceFiles as $referenceFile) {
            try {
                $similarity = $storedFingerprints->findBestSimilarityWith($this->getReferenceFingerprints($referenceFile, $harnessToolCallProvenance));
            } catch (Throwable $throwable) {
                $referenceFailures[] = $referenceFile . ': ' . $throwable->getMessage();
                continue;
            }
            if ($similarity > $bestSimilarity) {
                $bestSimilarity = $similarity;
                $bestReference = $referenceFile;
            }
        }
        if ($bestSimilarity < 0) {
            return $label . ' no reference picture could be read — ' . implode('; ', $referenceFailures);
        }
        if ($bestSimilarity >= $agentEvalImageExpectation->minSimilarity) {
            return null;
        }
        return sprintf(
            '%s %s is not the expected picture — similarity %.2f to %s, at least %.2f needed (stored %s)',
            $label,
            $storedFile,
            $bestSimilarity,
            basename($bestReference),
            $agentEvalImageExpectation->minSimilarity,
            $storedFingerprint->toReportText()
        );
    }

    /** The fingerprint of a reference picture, kept for the process. */
    public function getReferenceFingerprint(string $referenceFile, AgentToolCallProvenance $harnessToolCallProvenance): AgentEvalImageFingerprint
    {
        return $this->getReferenceFingerprints($referenceFile, $harnessToolCallProvenance)->first();
    }

    /** The readings of a reference picture ({@see buildFingerprintReadings()}), kept for the process. */
    public function getReferenceFingerprints(string $referenceFile, AgentToolCallProvenance $harnessToolCallProvenance): AgentEvalImageFingerprints
    {
        if (!isset($this->referenceFingerprints[$referenceFile])) {
            $this->referenceFingerprints[$referenceFile] = $this->buildFingerprintReadings($this->readReferenceFileBytes($referenceFile, $harnessToolCallProvenance));
        }
        return $this->referenceFingerprints[$referenceFile];
    }

    /**
     * The readings of a picture: as read, and for a picture whose ink came from its transparency also laid onto white,
     * so a logo on an opaque fill with transparent surroundings (a round emblem, a small logo padded onto a transparent
     * canvas) compares by its drawing with a reference on an opaque background: its transparency ink is the outline of
     * the fill, not the drawing.
     *
     * @throws BadRequestException when the bytes are no picture
     */
    public function buildFingerprintReadings(string $bytes): AgentEvalImageFingerprints
    {
        $agentEvalImageFingerprintsService = $this->getAgentEvalImageFingerprintsService();
        $agentEvalImageFingerprints = new AgentEvalImageFingerprints();
        $fingerprintAsRead = $agentEvalImageFingerprintsService->fingerprintBytes($bytes);
        $agentEvalImageFingerprints->add($fingerprintAsRead);
        if ($fingerprintAsRead->isInkFromTransparency) {
            $fingerprintOnWhite = $agentEvalImageFingerprintsService->fingerprintBytes($bytes, true);
            $agentEvalImageFingerprints->add($fingerprintOnWhite);
        }
        return $agentEvalImageFingerprints;
    }

    /**
     * The bytes of a reference: a file of the application (relative to its project directory, or absolute inside
     * it), else a file reference or drive path read like a stored picture.
     */
    public function readReferenceFileBytes(string $referenceFile, AgentToolCallProvenance $harnessToolCallProvenance): string
    {
        $projectDirectory = rtrim(DDDService::instance()->getRootDir(), '/');
        $projectPath = str_starts_with($referenceFile, '/') ? $referenceFile : $projectDirectory . '/' . $referenceFile;
        $realProjectPath = realpath($projectPath);
        if ($realProjectPath !== false && is_file($realProjectPath) && str_starts_with($realProjectPath, (realpath($projectDirectory) ?: $projectDirectory) . '/')) {
            return (string)file_get_contents($realProjectPath);
        }
        return $this->readStoredFileBytes($referenceFile, $harnessToolCallProvenance);
    }

    /**
     * The bytes of a stored picture: a file reference (`<source>/<id>` of a registered file source) through the file
     * sources, else a drive path of the case's workspace through the drive stores.
     */
    public function readStoredFileBytes(string $storedFile, AgentToolCallProvenance $harnessToolCallProvenance): string
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        $fileReference = FileReference::tryFromString($storedFile);
        if ($fileReference !== null && $fileSourcesService->hasFileSource($fileReference->sourceName)) {
            return $fileSourcesService->readFileContent($fileReference, static::MAX_PICTURE_BYTES)->getContent();
        }
        // a drive path: its stable reference through the drive stores, then the bytes through the file sources
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($harnessToolCallProvenance);
        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $storedFile, $harnessToolCallProvenance);
        $agentDriveFile = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)
            ->findDriveFiles($harnessToolCallProvenance, [$agentDrivePath])
            ->first();
        $driveFileReference = $agentDriveFile !== null && !$agentDriveFile->isFolder ? FileReference::tryFromString($agentDriveFile->reference) : null;
        if ($driveFileReference === null || !$fileSourcesService->hasFileSource($driveFileReference->sourceName)) {
            throw new NotFoundException(sprintf('%s is no readable file of the drive', $storedFile));
        }
        return $fileSourcesService->readFileContent($driveFileReference, static::MAX_PICTURE_BYTES)->getContent();
    }

    protected function getAgentEvalImageFingerprintsService(): AgentEvalImageFingerprintsService
    {
        /** @var AgentEvalImageFingerprintsService $agentEvalImageFingerprintsService */
        $agentEvalImageFingerprintsService = DDDService::instance()->getService(AgentEvalImageFingerprintsService::class);
        return $agentEvalImageFingerprintsService;
    }
}
