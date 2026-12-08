<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\Documents\AgentDocumentSettings;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\IsolatedProcess;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

/**
 * Installation check `documentTools`: the drive's document tools ({@see AgentFilesMCPPackage}) are bound and the
 * document reading is on (`AI.documents.enabled`), but a program they start is not on the PATH: poppler's `pdftotext`
 * and `pdfinfo` (every PDF), `pdftoppm` (page images, OCR) and `tesseract` (OCR, when `ocrEnabled`). A PDF read then
 * fails at runtime. WARNING per missing program.
 */
class AgentDocumentToolsInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'documentTools';

    /** @var string[] The poppler programs every PDF read starts */
    public const array PDF_TEXT_PROGRAMS = ['pdftotext', 'pdfinfo'];

    /** @var string The poppler program that renders a page (page images and OCR) */
    public const string PDF_PAGE_RENDER_PROGRAM = 'pdftoppm';

    /** @var string The OCR program */
    public const string OCR_PROGRAM = 'tesseract';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        if (!$this->areDocumentToolsBound()) {
            return $agentInstallationFindings;
        }
        $documentSettings = $this->getDocumentSettings();
        if (!$documentSettings->enabled) {
            return $agentInstallationFindings;
        }
        $requiredPrograms = static::PDF_TEXT_PROGRAMS;
        if ($documentSettings->pageImagesEnabled || $documentSettings->ocrEnabled) {
            $requiredPrograms[] = static::PDF_PAGE_RENDER_PROGRAM;
        }
        if ($documentSettings->ocrEnabled) {
            $requiredPrograms[] = static::OCR_PROGRAM;
        }
        foreach ($requiredPrograms as $requiredProgram) {
            if (!$this->isProgramOnPath($requiredProgram)) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    $requiredProgram,
                    "The document tools are bound, but '$requiredProgram' is not on the PATH: reading a PDF fails.",
                    $requiredProgram === static::OCR_PROGRAM
                        ? 'Install tesseract in the image of the workers, or set ocrEnabled to false in config/app/AI/documents.php.'
                        : 'Install poppler-utils in the image of the workers, or set enabled to false in config/app/AI/documents.php.'
                );
            }
        }
        if ($documentSettings->ocrEnabled && $documentSettings->ocrLanguages !== [] && $this->isProgramOnPath(static::OCR_PROGRAM)) {
            $installedOcrLanguages = $this->findInstalledOcrLanguages();
            foreach ($installedOcrLanguages === null ? [] : array_diff($documentSettings->ocrLanguages, $installedOcrLanguages) as $missingOcrLanguage) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    static::OCR_PROGRAM . ':' . $missingOcrLanguage,
                    "ocrLanguages names '$missingOcrLanguage', but tesseract has no such language: every OCR page of a scanned PDF reads empty.",
                    "Install the language pack (tesseract-ocr-$missingOcrLanguage) in the image of the workers, or remove it from ocrLanguages in config/app/AI/documents.php."
                );
            }
        }
        return $agentInstallationFindings;
    }

    /** The document settings the check judges (overridable for a test) */
    protected function getDocumentSettings(): AgentDocumentSettings
    {
        /** @var AgentDocumentTextExtractionService $agentDocumentTextExtractionService */
        $agentDocumentTextExtractionService = DDDService::instance()->getService(AgentDocumentTextExtractionService::class);
        return $agentDocumentTextExtractionService->getSettings();
    }

    /**
     * The languages tesseract has installed (`tesseract --list-langs`); null when the list cannot be read, so nothing is
     * reported then (overridable for a test)
     *
     * @return string[]|null
     */
    protected function findInstalledOcrLanguages(): ?array
    {
        $workingDirectory = IsolatedProcess::createWorkingDirectory('agent-ocr-languages');
        try {
            $listProcess = IsolatedProcess::create(static::OCR_PROGRAM, ['--list-langs'], $workingDirectory, 10);
            $listProcess->run();
            if (!$listProcess->isSuccessful()) {
                return null;
            }
            $installedOcrLanguages = [];
            foreach (preg_split('/\R/', $listProcess->getOutput() . "\n" . $listProcess->getErrorOutput()) ?: [] as $outputLine) {
                $outputLine = trim($outputLine);
                if (preg_match('/^[a-z]{3}(_[a-z_]+)?$/', $outputLine) === 1) {
                    $installedOcrLanguages[] = $outputLine;
                }
            }
            return $installedOcrLanguages;
        } catch (Throwable) {
            return null;
        } finally {
            @rmdir($workingDirectory);
        }
    }

    /** Whether a skill of the effective binding binds the drive's document tools (the class or a subclass of it) */
    protected function areDocumentToolsBound(): bool
    {
        foreach (AISkill::getInstallationPackageClassesBySkillName() as $packageClasses) {
            foreach ($packageClasses as $packageClass) {
                if (is_a($packageClass, AgentFilesMCPPackage::class, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Whether `$programName` is an executable on the PATH (overridable for a test) */
    protected function isProgramOnPath(string $programName): bool
    {
        return (new ExecutableFinder())->find($programName) !== null;
    }
}
