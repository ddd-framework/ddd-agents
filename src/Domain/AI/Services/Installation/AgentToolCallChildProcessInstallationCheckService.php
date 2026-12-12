<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Installation;

use DDD\DDDBundle;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * `toolCallChildProcesses`: the parallel-safe tool calls of one model response run side by side in child processes BY
 * DEFAULT (the fork-join, {@see AgentToolCallForkJoinService}); so that "on by default" never fails silently it warns
 * when the console script a child runs does not exist (the default `bin/console` of the kernel project directory, or
 * the script `config/app/AI/agentToolCallChildProcess.php` names: every call then runs one after another), and when the
 * non-debug container a child boots (`--no-debug`) is not compiled in the cache directory (each child compiles it on its
 * first start, or fails where the cache directory is read-only). Switched off on purpose (`consoleScript` null or
 * false): nothing to report.
 */
class AgentToolCallChildProcessInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'toolCallChildProcesses';

    /** @var string The subject of the findings: the config the host changes */
    public const string SUBJECT = 'AI.agentToolCallChildProcess';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        $agentToolCallForkJoinService = $this->getAgentToolCallForkJoinService();
        if ($agentToolCallForkJoinService->isForkingSwitchedOffByConfig()) {
            return $agentInstallationFindings;
        }
        $consoleScript = (string)$agentToolCallForkJoinService->getChildProcessConsoleScript();
        $projectDirectory = $agentToolCallForkJoinService->findProjectDirectory();
        if ($agentToolCallForkJoinService->findChildProcessConsoleScriptPath() === null) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                static::SUBJECT,
                sprintf(
                    'The console script %s of the tool call child processes does not exist in %s: the parallel-safe tool calls of one model response run one after another.',
                    $consoleScript,
                    $projectDirectory ?? 'the project directory (unknown)'
                ),
                'Name the console script in config/app/AI/agentToolCallChildProcess.php (consoleScript, relative to the project directory), or set it to null to run every call inline on purpose.'
            );
            return $agentInstallationFindings;
        }
        $missingContainerPath = $this->findMissingNonDebugContainerPath();
        if ($missingContainerPath !== null) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                static::SUBJECT,
                sprintf(
                    'The non-debug container a tool call child boots (--no-debug) is not compiled (%s): every child compiles it on its first start, or fails where the cache directory is read-only.',
                    $missingContainerPath
                ),
                'Warm it in the build or deploy: bin/console cache:warmup --no-debug (same APP_ENV as the workers).'
            );
        }
        return $agentInstallationFindings;
    }

    /**
     * The path of the non-debug container of this environment when it is missing; null when it exists, when this
     * process runs without debug (its own container is the one), or when the kernel parameters are not readable.
     */
    public function findMissingNonDebugContainerPath(): ?string
    {
        try {
            $container = DDDBundle::getContainer();
            if (!(bool)$container->getParameter('kernel.debug')) {
                return null;
            }
            $cacheDirectory = (string)$container->getParameter('kernel.cache_dir');
            $containerClass = (string)$container->getParameter('kernel.container_class');
        } catch (Throwable) {
            return null;
        }
        return static::findMissingNonDebugContainerPathOf($cacheDirectory, $containerClass);
    }

    /**
     * The non-debug container file of a debug container class (`App_KernelDevDebugContainer` → `App_KernelDevContainer.php`
     * in the same cache directory); null when it exists or the class is no debug container.
     */
    public static function findMissingNonDebugContainerPathOf(string $cacheDirectory, string $debugContainerClass): ?string
    {
        if ($cacheDirectory === '' || !str_ends_with($debugContainerClass, 'DebugContainer')) {
            return null;
        }
        $nonDebugContainerPath = rtrim($cacheDirectory, '/') . '/' . substr($debugContainerClass, 0, -strlen('DebugContainer')) . 'Container.php';
        return is_file($nonDebugContainerPath) ? null : $nonDebugContainerPath;
    }

    protected function getAgentToolCallForkJoinService(): AgentToolCallForkJoinService
    {
        /** @var AgentToolCallForkJoinService $agentToolCallForkJoinService */
        $agentToolCallForkJoinService = DDDService::instance()->getService(AgentToolCallForkJoinService::class);
        return $agentToolCallForkJoinService;
    }
}
