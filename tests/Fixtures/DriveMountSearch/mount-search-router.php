<?php

declare(strict_types=1);

// Router of the test server of AgentDriveFindSideBySideTest: answers `{"mount": …, "hitCount": …}` after `sleepMs`
$sleepMilliseconds = max(0, min(10000, (int)($_GET['sleepMs'] ?? 0)));
if ($sleepMilliseconds > 0) {
    usleep($sleepMilliseconds * 1000);
}
header('Content-Type: application/json');
header('X-Seen-Authorization: ' . ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
echo json_encode(['mount' => (string)($_GET['mount'] ?? ''), 'hitCount' => (int)($_GET['hitCount'] ?? 0), 'authorization' => (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '')]);
