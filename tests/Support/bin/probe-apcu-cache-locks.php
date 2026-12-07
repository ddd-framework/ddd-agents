<?php

declare(strict_types=1);

/**
 * Run by {@see \DDD\Tests\Agents\Domain\AI\Connections\AgentConnectionLockCacheTest} in a PHP process of its own, with
 * the APCu setting under test (`php -d apc.enable_cli=0 …`): Core's APCu cache and the probes of the lock and counter
 * cache service, answered as JSON. Argument: the Composer autoload file.
 */

use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Infrastructure\Cache\Apc;

require $argv[1];

$apcCache = new Apc([]);
$agentConnectionLockCacheService = new AgentConnectionLockCacheService();
$lockToken = null;
$lockFailure = null;
try {
    // Core before 3.61 answers null (read as "held"); from 3.61 it throws CacheCapabilityUnavailableException
    $lockToken = $apcCache->acquireLock('agentConnectionProbeTest.lock', 5);
} catch (Throwable $throwable) {
    $lockFailure = $throwable;
}
$incrementFailure = null;
try {
    $apcCache->increment('agentConnectionProbeTest.counter', 1, 5);
} catch (Throwable $throwable) {
    $incrementFailure = $throwable::class;
}
echo json_encode([
    'apcuEnabled' => apcu_enabled(),
    'lockToken' => $lockToken,
    'lockFailureIsRuntimeException' => $lockFailure === null ? null : $lockFailure instanceof RuntimeException,
    'incrementFailure' => $incrementFailure,
    'canCacheHoldLocks' => $agentConnectionLockCacheService->canCacheHoldLocks($apcCache),
    'canCacheCount' => $agentConnectionLockCacheService->canCacheCount($apcCache),
]);
