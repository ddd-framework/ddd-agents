<?php

declare(strict_types=1);

/**
 * A helper runner of a picture set in a test ({@see \DDD\Tests\Agents\Integration\Conversations\ToolRunSets\ToolRunSetsServiceWithHelperRunners}):
 * what `app:agent:run-tool-run-set` does, on the doubles of the set run (the fake provider, the counting sink, the
 * recording item turn) instead of the container's services. Booted like the PHPUnit run (tests/bootstrap.php).
 *
 * php helper-runner.php <parentConversationId> <producingToolCallId> <itemToolName> --max-held-items=<n>
 *     --result-file=<file> --sink-write-seconds=<seconds> --provider-call-seconds=<seconds> --turn-log=<file>
 *     [--admits-next-queued=1]
 */

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\ToolRunSets\ToolRunSetsServiceWithDoubles;
use DDD\Tests\Agents\Support\AgentsTestKernel;
use DDD\Tests\Agents\Support\PackageKernelDirectories;
use DDD\Tests\Agents\Support\PackageTestAutoloader;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use DDD\Tests\Agents\Support\TestContainerRegistry;

ini_set('memory_limit', '1G');
$packageDirectory = dirname(__DIR__, 5);
require_once $packageDirectory . '/tests/Support/PackageTestAutoloader.php';
PackageTestAutoloader::forPackageDirectory($packageDirectory)->register();
(new PackageTestEnvironment($packageDirectory))->apply();
(new PackageKernelDirectories($packageDirectory))->apply();
$kernel = new AgentsTestKernel((string)($_SERVER['APP_ENV'] ?? 'test'), (bool)($_SERVER['APP_DEBUG'] ?? false));
$kernel->boot();
TestContainerRegistry::set($kernel->getContainer());

$positionalArguments = [];
$optionValues = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $argument, $optionMatch) === 1) {
        $optionValues[$optionMatch[1]] = $optionMatch[2];
    } else {
        $positionalArguments[] = $argument;
    }
}
DDDService::instance()->deactivateEntityRightsRestrictions();
$toolRunSetsServiceWithDoubles = new ToolRunSetsServiceWithDoubles();
$toolRunSetsServiceWithDoubles->setRunAgentImageGenerationService->countingAgentFileSinksService->writeSeconds = (float)($optionValues['sink-write-seconds'] ?? 0.02);
$toolRunSetsServiceWithDoubles->setRunAgentImageGenerationService->fakeProviderImageGenerationService->fakeAdapter->callSeconds = (float)($optionValues['provider-call-seconds'] ?? 0.3);
$toolRunSetsServiceWithDoubles->recordingSetRunAgentService->turnLogFilePath = $optionValues['turn-log'] ?? null;
$toolRunSetsServiceWithDoubles->recordingSetRunAgentService->admitsNextQueuedItemAfterEachEnd = ($optionValues['admits-next-queued'] ?? '') === '1';
$drivenItemCount = $toolRunSetsServiceWithDoubles->runToolRunSetAsHelperRunner(
    new AgentToolRunSet((int)$positionalArguments[0], (string)$positionalArguments[1], (string)$positionalArguments[2]),
    (int)($optionValues['max-held-items'] ?? 1),
    (string)($optionValues['result-file'] ?? '')
);
echo json_encode(['drivenItems' => $drivenItemCount]), "\n";
exit(0);
