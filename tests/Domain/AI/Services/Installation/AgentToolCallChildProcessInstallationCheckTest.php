<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Domain\AI\Services\Installation\AgentToolCallChildProcessInstallationCheckService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\AgentToolCallForkJoinServiceInProjectDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The fork-join is on by default, so `app:agent:check-installation` warns instead of staying silent when the console
 * script a child runs is missing or the non-debug container a child boots is not compiled; a host that switched the
 * child processes off on purpose gets no finding.
 */
class AgentToolCallChildProcessInstallationCheckTest extends UnitTestCase
{
    /** @var string[] */
    protected array $createdPaths = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->createdPaths) as $createdPath) {
            is_dir($createdPath) ? @rmdir($createdPath) : @unlink($createdPath);
        }
        parent::tearDown();
    }

    public function testAMissingConsoleScriptIsAWarning(): void
    {
        $projectDirectory = $this->createDirectory();
        $findings = $this->buildCheck($this->buildForkJoinServiceWithThePackageDefault($projectDirectory))->findInstallationFindings();

        self::assertSame(1, $findings->count());
        $finding = $findings->first();
        self::assertSame(AgentInstallationFinding::SEVERITY_WARNING, $finding->severity);
        self::assertSame(AgentToolCallChildProcessInstallationCheckService::CHECK_NAME, $finding->checkName);
        self::assertStringContainsString('bin/console', $finding->message);
        self::assertStringContainsString('run one after another', $finding->message);
    }

    public function testAnExistingConsoleScriptOutsideAKernelIsNoFinding(): void
    {
        $projectDirectory = $this->createDirectory();
        $this->createdPaths[] = $projectDirectory . '/bin';
        mkdir($projectDirectory . '/bin');
        $this->createdPaths[] = $projectDirectory . '/bin/console';
        file_put_contents($projectDirectory . '/bin/console', "<?php\n");

        $findings = $this->buildCheck($this->buildForkJoinServiceWithThePackageDefault($projectDirectory))->findInstallationFindings();

        self::assertSame(0, $findings->count());
    }

    public function testChildProcessesSwitchedOffOnPurposeAreNoFinding(): void
    {
        $agentToolCallForkJoinService = new class (null) extends AgentToolCallForkJoinServiceInProjectDouble {
            public function getChildProcessConsoleScript(): ?string
            {
                return null;
            }
        };

        self::assertSame(0, $this->buildCheck($agentToolCallForkJoinService)->findInstallationFindings()->count());
    }

    public function testTheNonDebugContainerOfADebugContainerClassIsLookedUpBesideIt(): void
    {
        $cacheDirectory = $this->createDirectory();
        self::assertSame(
            $cacheDirectory . '/App_KernelDevContainer.php',
            AgentToolCallChildProcessInstallationCheckService::findMissingNonDebugContainerPathOf($cacheDirectory, 'App_KernelDevDebugContainer')
        );
        $this->createdPaths[] = $cacheDirectory . '/App_KernelDevContainer.php';
        file_put_contents($cacheDirectory . '/App_KernelDevContainer.php', "<?php\n");
        self::assertNull(AgentToolCallChildProcessInstallationCheckService::findMissingNonDebugContainerPathOf($cacheDirectory, 'App_KernelDevDebugContainer'));
        self::assertNull(AgentToolCallChildProcessInstallationCheckService::findMissingNonDebugContainerPathOf($cacheDirectory, 'App_KernelProdContainer'), 'a non-debug process boots its own container');
    }

    /** The fork-join service in the project directory with the package's default script (the suite's kernel switches it off) */
    protected function buildForkJoinServiceWithThePackageDefault(string $projectDirectory): AgentToolCallForkJoinService
    {
        return new class ($projectDirectory) extends AgentToolCallForkJoinServiceInProjectDouble {
            public function getChildProcessConsoleScript(): ?string
            {
                return AgentToolCallForkJoinService::DEFAULT_CONSOLE_SCRIPT;
            }
        };
    }

    protected function buildCheck(AgentToolCallForkJoinService $agentToolCallForkJoinService): AgentToolCallChildProcessInstallationCheckService
    {
        return new class ($agentToolCallForkJoinService) extends AgentToolCallChildProcessInstallationCheckService {
            public function __construct(protected AgentToolCallForkJoinService $forkJoinServiceOfTheTest)
            {
            }

            protected function getAgentToolCallForkJoinService(): AgentToolCallForkJoinService
            {
                return $this->forkJoinServiceOfTheTest;
            }
        };
    }

    protected function createDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/agent-child-process-check-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->createdPaths[] = $directory;
        return $directory;
    }
}
