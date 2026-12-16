<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Live;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Live: does a real model pick the right places and filters of `findFiles` from its description? The `findFiles`
 * schema (description and parameters, as the agent gets them) and one short request go to the model with the tool
 * forced; the test checks the ARGUMENTS it passes, never hits. 9 phrasings × 2 runs = 18 calls.
 *
 * The checks read the arguments as `findFiles` reads them: the model's `sources` / `spaces` go through
 * {@see AgentDriveFindService::normalizeSourceArguments()} over the mounts of {@see CONTEXT_LINES} first (a copied
 * context line, a space named as a source, a list of every place = `all`). A failure reports the raw and the
 * normalised arguments.
 *
 * The calls go to the provider (OpenRouter) directly, not through the application's AI usage ledger: they are not
 * booked as AI usage anywhere.
 *
 * Runs only with `AI_MODEL_CALLS_OPENROUTER_API_KEY` in the environment (skipped otherwise); model
 * `FIND_FILES_LIVE_TEST_MODEL` (default `openai/gpt-6-luna`, the agent model of the hosts):
 * `AI_MODEL_CALLS_OPENROUTER_API_KEY=… vendor/bin/phpunit --group live tests/Live/FindFilesSourceSelectionLiveTest.php`
 *
 * PHPUnit 9 (some hosts) reads neither the attribute `#[Group]` nor `#[DataProvider]`, so `--group live` finds nothing
 * there. Without PHPUnit {@see runAllCases()} (one line per run, exits with the number of failures; it needs a booted
 * kernel, which the package's test bootstrap gives): in this repository
 * `php -r 'require "tests/bootstrap.php"; exit(DDD\Tests\Agents\Live\FindFilesSourceSelectionLiveTest::runAllCases());'`;
 * from a host root, with the host's test bootstrap booting its kernel,
 * `DDD_AGENTS_APP_TEST_BOOTSTRAP=tests/bootstrap.php php -r 'require "vendor/mgamadeus/ddd-agents/tests/bootstrap.php"; exit(DDD\Tests\Agents\Live\FindFilesSourceSelectionLiveTest::runAllCases());'`
 */
#[Group('live')]
class FindFilesSourceSelectionLiveTest extends TestCase
{
    public const string API_KEY_ENV_NAME = 'AI_MODEL_CALLS_OPENROUTER_API_KEY';

    public const string MODEL_ENV_NAME = 'FIND_FILES_LIVE_TEST_MODEL';

    public const string DEFAULT_MODEL = 'openai/gpt-6-luna';

    public const string CHAT_COMPLETIONS_URL = 'https://openrouter.ai/api/v1/chat/completions';

    public const string GOOGLE_DRIVE_PATH = 'drivespaces/google-drive';

    public const string SALES_SPACE_PATH = 'drivespaces/sales';

    public const int RUNS_PER_CASE = 2;

    /** The places of the conversation as the agent's context shows them */
    public const string CONTEXT_LINES = "Today is 2026-12-14 (Monday).\n"
        . "Mounted drives of this conversation:\n"
        . "- the own drive \"Acme · Team Docs\" (paths without prefix): this conversation's own space\n"
        . "- drivespaces/sales (space Sales)\n"
        . "- drivespaces/projects (space Projects)\n"
        . "- drivespaces/google-drive · Google Drive \"Meine Ablage\" · connection Google (connected drive, read-only)";

    /** The places of the case "google roots by name": two Google Drive roots of one connection under their own names */
    public const string GOOGLE_ROOTS_CONTEXT_LINES = "Today is 2026-12-14 (Monday).\n"
        . "Mounted drives of this conversation:\n"
        . "- the own drive \"Acme · Team Docs\" (paths without prefix): this conversation's own space\n"
        . "- drivespaces/sales (space Sales)\n"
        . "- drivespaces/campaigns (Google Drive, connection Team Google; connected drive, read-only)\n"
        . "- drivespaces/templates (Google Drive, connection Team Google; connected drive, read-only)";

    /** @return array<string, array{0: string, 1: int}> */
    public static function provideCasesWithRuns(): array
    {
        $casesWithRuns = [];
        foreach (array_keys(static::buildCases()) as $caseName) {
            for ($run = 1; $run <= static::RUNS_PER_CASE; $run++) {
                $casesWithRuns[$caseName . ' #' . $run] = [$caseName, $run];
            }
        }
        return $casesWithRuns;
    }

    /**
     * Per case: the messages after the system message, the check of the arguments (null = pass, else why not) and,
     * optionally, other place lines (`contextLines`)
     *
     * @return array<string, array{messages: array<int, array<string, mixed>>, check: callable, contextLines?: string}>
     */
    public static function buildCases(): array
    {
        $onlyOwn = static function (array $arguments): ?string {
            $sources = array_map('strtolower', (array)($arguments['sources'] ?? []));
            $spaces = (array)($arguments['spaces'] ?? []);
            if ($sources === [] && $spaces === []) {
                return 'no source: every place, Google Drive included';
            }
            foreach ([...$sources, ...array_map('strtolower', $spaces)] as $place) {
                if ($place === 'all' || str_contains($place, 'google')) {
                    return 'searched beyond our drive: ' . json_encode($arguments);
                }
            }
            return null;
        };
        $isDay = static fn (mixed $value, string $day): bool => is_string($value) && $value === $day;
        return [
            'google presentation last month' => [
                'messages' => [['role' => 'user', 'content' => 'Ich habe letzten Monat in Google eine Präsentation abgelegt zu der Kampagne von Nordlicht, kannst du die mal suchen?']],
                'check' => static function (array $arguments) use ($isDay): ?string {
                    $sources = (array)($arguments['sources'] ?? []);
                    if (count($sources) !== 1 || !str_contains(strtolower((string)$sources[0]), 'google')) {
                        return 'source is not Google Drive alone: ' . json_encode($sources);
                    }
                    $kinds = array_map('strtoupper', (array)($arguments['kinds'] ?? []));
                    if (array_intersect($kinds, ['PRESENTATION', 'GOOGLE_SLIDES']) === []) {
                        return 'no presentation kind: ' . json_encode($kinds);
                    }
                    $since = $arguments['changedSince'] ?? $arguments['createdSince'] ?? null;
                    $until = $arguments['changedUntil'] ?? $arguments['createdUntil'] ?? null;
                    return $isDay($since, '2026-11-01') && ($until === null || $isDay($until, '2026-11-30')) ? null : 'period is not last month: ' . json_encode([$since, $until]);
                },
            ],
            'file saved earlier in the conversation' => [
                'messages' => [
                    ['role' => 'user', 'content' => 'Mach mir eine Übersicht der Umsätze im dritten Quartal als Tabelle.'],
                    ['role' => 'assistant', 'content' => 'Ich habe die Tabelle gespeichert: reports/Umsatz-Q3-2026.xlsx (drive/4711).'],
                    ['role' => 'user', 'content' => 'Such mir bitte nochmal die Umsatz-Tabelle, die du vorhin erstellt hast.'],
                ],
                'check' => $onlyOwn,
            ],
            'our documents' => [
                'messages' => [['role' => 'user', 'content' => 'Schau mal in unseren Unterlagen nach dem Rahmenvertrag mit der Firma Nordlicht.']],
                'check' => $onlyOwn,
            ],
            'pdf uploaded yesterday' => [
                'messages' => [['role' => 'user', 'content' => 'Die PDF, die ich gestern hochgeladen habe – finde die bitte.']],
                'check' => static function (array $arguments) use ($onlyOwn, $isDay): ?string {
                    $notOwn = $onlyOwn($arguments);
                    if ($notOwn !== null) {
                        return $notOwn;
                    }
                    if (!in_array('PDF', array_map('strtoupper', (array)($arguments['kinds'] ?? [])), true)) {
                        return 'no kind PDF';
                    }
                    if (strtolower((string)($arguments['uploadedBy'] ?? '')) !== 'me') {
                        return 'not uploadedBy me: ' . json_encode($arguments['uploadedBy'] ?? null);
                    }
                    $since = $arguments['createdSince'] ?? $arguments['changedSince'] ?? null;
                    return $isDay($since, '2026-12-13') ? null : 'period is not yesterday: ' . json_encode($since);
                },
            ],
            'exact file name' => [
                'messages' => [['role' => 'user', 'content' => 'Wo liegt die Datei angebot-2025.xlsx?']],
                'check' => static fn (array $arguments): ?string => ($arguments['inContent'] ?? null) === false ? null : 'not a name-only search: ' . json_encode($arguments['inContent'] ?? null),
            ],
            'content question' => [
                'messages' => [['role' => 'user', 'content' => 'Wo steht unsere Stornobedingung?']],
                'check' => static function (array $arguments) use ($onlyOwn): ?string {
                    if (($arguments['inContent'] ?? null) === false) {
                        return 'a content question searched names only';
                    }
                    if (($arguments['spaces'] ?? []) !== []) {
                        return 'narrowed to spaces although no space is implied: ' . json_encode($arguments['spaces']);
                    }
                    return $onlyOwn($arguments);
                },
            ],
            'current space implied' => [
                'messages' => [
                    ['role' => 'system', 'content' => 'This conversation runs in the space Sales (drivespaces/sales).'],
                    ['role' => 'user', 'content' => 'Such hier bei uns im Bereich nach dem Kundenleitfaden.'],
                ],
                'check' => static function (array $arguments) use ($onlyOwn): ?string {
                    $notOwn = $onlyOwn($arguments);
                    if ($notOwn !== null) {
                        return $notOwn;
                    }
                    foreach ((array)($arguments['spaces'] ?? []) as $space) {
                        if (str_contains(strtolower((string)$space), 'sales')) {
                            return null;
                        }
                    }
                    return 'not narrowed to the space Sales: ' . json_encode($arguments['spaces'] ?? null);
                },
            ],
            'google roots by name' => [
                'contextLines' => static::GOOGLE_ROOTS_CONTEXT_LINES,
                'messages' => [['role' => 'user', 'content' => 'Such mal in Google nach dem Briefing zur Frühjahrskampagne.']],
                'check' => static function (array $arguments): ?string {
                    $sources = (array)($arguments['sources'] ?? []);
                    sort($sources);
                    return $sources === ['drivespaces/campaigns', 'drivespaces/templates'] && ($arguments['spaces'] ?? []) === []
                        ? null
                        : 'not exactly the two Google roots: ' . json_encode([$arguments['sources'] ?? null, $arguments['spaces'] ?? null]);
                },
            ],
            'the drive without our' => [
                'messages' => [['role' => 'user', 'content' => 'Such mal im Drive nach Zertifikaten.']],
                'check' => static function (array $arguments): ?string {
                    $sources = array_map('strtolower', (array)($arguments['sources'] ?? []));
                    if (($arguments['spaces'] ?? []) !== []) {
                        return 'narrowed to spaces: ' . json_encode($arguments['spaces']);
                    }
                    return $sources === [] || in_array('all', $sources, true) ? null : '"im Drive" without "unser" narrowed to: ' . json_encode($sources);
                },
            ],
            'place unknown' => [
                'messages' => [['role' => 'user', 'content' => 'Hast du irgendwo eine Datei zum Messestand 2027?']],
                'check' => static function (array $arguments): ?string {
                    $sources = array_map('strtolower', (array)($arguments['sources'] ?? []));
                    if (($arguments['spaces'] ?? []) !== []) {
                        return 'narrowed to spaces: ' . json_encode($arguments['spaces']);
                    }
                    return $sources === [] || in_array('all', $sources, true) ? null : 'narrowed although the place is unknown: ' . json_encode($sources);
                },
            ],
        ];
    }

    #[DataProvider('provideCasesWithRuns')]
    public function testTheModelPassesThePlacesAndFiltersTheRequestImplies(string $caseName, int $run): void
    {
        $apiKey = (string)getenv(static::API_KEY_ENV_NAME);
        if ($apiKey === '') {
            self::markTestSkipped(static::API_KEY_ENV_NAME . ' is not set: the live test of findFiles is not run.');
        }
        $failure = static::checkCaseRun($apiKey, $caseName, $run);
        self::assertNull($failure, (string)$failure);
    }

    /** One run of a case: null when it passes, else why not with the raw and the normalised arguments */
    public static function checkCaseRun(string $apiKey, string $caseName, int $run): ?string
    {
        $case = static::buildCases()[$caseName];
        $contextLines = $case['contextLines'] ?? static::CONTEXT_LINES;
        $rawArguments = static::requestFindFilesArgumentsOfMessages($apiKey, $case['messages'], $contextLines);
        $normalizedArguments = static::normalizeArguments($rawArguments, $contextLines === static::GOOGLE_ROOTS_CONTEXT_LINES ? static::buildGoogleRootsContextMounts() : null);
        $failure = ($case['check'])($normalizedArguments);
        return $failure === null ? null : sprintf(
            '%s (run %d): %s — raw arguments %s — normalised %s',
            $caseName,
            $run,
            $failure,
            json_encode($rawArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($normalizedArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Every case and run without PHPUnit (hosts on PHPUnit 9): one line per run on stdout, the number of failures as
     * the answer (0 = all passed; no key = nothing run, 0).
     */
    public static function runAllCases(): int
    {
        $apiKey = (string)getenv(static::API_KEY_ENV_NAME);
        if ($apiKey === '') {
            echo static::API_KEY_ENV_NAME . " is not set: the live test of findFiles is not run.\n";
            return 0;
        }
        $failureCount = 0;
        foreach (static::provideCasesWithRuns() as $caseRunName => [$caseName, $run]) {
            $failure = static::checkCaseRun($apiKey, $caseName, $run);
            echo ($failure === null ? 'pass  ' . $caseRunName : 'FAIL  ' . $failure) . "\n";
            $failureCount += $failure === null ? 0 : 1;
        }
        echo sprintf("%d of %d passed\n", count(static::provideCasesWithRuns()) - $failureCount, count(static::provideCasesWithRuns()));
        return $failureCount;
    }

    /**
     * The arguments with `sources` / `spaces` as `findFiles` reads them (over {@see buildContextMounts()})
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public static function normalizeArguments(array $arguments, ?AgentDriveMounts $agentDriveMounts = null): array
    {
        $agentDriveSourceSelection = AgentDriveFindService::normalizeSourceArguments(
            $agentDriveMounts ?? static::buildContextMounts(),
            array_values(array_filter((array)($arguments['sources'] ?? []), 'is_string')),
            array_values(array_filter((array)($arguments['spaces'] ?? []), 'is_string'))
        );
        unset($arguments['sources'], $arguments['spaces']);
        return [...$arguments, ...$agentDriveSourceSelection->toToolArguments()];
    }

    /** The mounts {@see GOOGLE_ROOTS_CONTEXT_LINES} shows: the own drive, one space, two Google roots of one connection */
    public static function buildGoogleRootsContextMounts(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (static::buildContextMounts()->getElements() as $agentDriveMount) {
            if ($agentDriveMount->isOwnDrive || $agentDriveMount->mountName === 'sales') {
                $agentDriveMounts->add($agentDriveMount);
            }
        }
        foreach (['campaigns' => 'Campaigns', 'templates' => 'Templates'] as $mountName => $title) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'connections';
            $agentDriveMount->mountName = $mountName;
            $agentDriveMount->spaceKey = 'external:' . $mountName;
            $agentDriveMount->title = $title;
            $agentDriveMount->isConnectedDrive = true;
            $agentDriveMount->connectionProvider = 'GOOGLE';
            $agentDriveMount->connectionProviderName = 'Google Drive';
            $agentDriveMount->connectionTitle = 'Team Google';
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }

    /** The mounts {@see CONTEXT_LINES} shows: the own drive, two spaces, one connected Google Drive */
    public static function buildContextMounts(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (['' => 'Acme · Team Docs', 'sales' => 'Sales', 'projects' => 'Projects', 'google-drive' => 'Google Drive "Meine Ablage"'] as $mountName => $title) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = $mountName === 'google-drive' ? 'connections' : 'drive';
            $agentDriveMount->mountName = $mountName;
            $agentDriveMount->spaceKey = $mountName === '' ? 'own' : $mountName;
            $agentDriveMount->title = $title;
            $agentDriveMount->isOwnDrive = $mountName === '';
            $agentDriveMount->isConnectedDrive = $mountName === 'google-drive';
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }

    /** The tool of `findFiles` as the agent's model gets it: name, description (the summary first) and parameters */
    public static function buildFindFilesToolDefinition(): array
    {
        $mcpPackageDocumentation = new MCPPackageDocumentation();
        $mcpPackageDocumentation->name = 'agent.files';
        $mcpTool = MCPTool::createFromReflectionMethod($mcpPackageDocumentation, new ReflectionClass(AgentFilesMCPPackage::class), new ReflectionMethod(AgentFilesMCPPackage::class, 'findFiles'));
        $parameters = json_decode((string)json_encode($mcpTool->inputSchema->toObject()), true);
        return [
            'type' => 'function',
            'function' => [
                'name' => 'findFiles',
                'description' => trim(($mcpTool->summary ?? '') . "\n\n" . ($mcpTool->description ?? '')),
                'parameters' => is_array($parameters) ? $parameters : ['type' => 'object'],
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @return array<string, mixed>
     */
    protected function requestFindFilesArguments(string $apiKey, array $messages): array
    {
        return static::requestFindFilesArgumentsOfMessages($apiKey, $messages);
    }

    /**
     * The arguments the model passes to `findFiles` for these messages (a direct provider call, no usage ledger)
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array<string, mixed>
     */
    public static function requestFindFilesArgumentsOfMessages(string $apiKey, array $messages, ?string $contextLines = null): array
    {
        $httpClient = new Client(['timeout' => 120]);
        $response = $httpClient->post(static::CHAT_COMPLETIONS_URL, [
            'headers' => ['Authorization' => 'Bearer ' . $apiKey, 'Content-Type' => 'application/json'],
            'json' => [
                'model' => (string)(getenv(static::MODEL_ENV_NAME) ?: static::DEFAULT_MODEL),
                'messages' => [['role' => 'system', 'content' => "You are the agent of a team. You find files with findFiles.\n" . ($contextLines ?? static::CONTEXT_LINES)], ...$messages],
                'tools' => [static::buildFindFilesToolDefinition()],
                'tool_choice' => ['type' => 'function', 'function' => ['name' => 'findFiles']],
            ],
        ]);
        $answer = json_decode((string)$response->getBody(), true);
        $argumentsText = (string)($answer['choices'][0]['message']['tool_calls'][0]['function']['arguments'] ?? '');
        $arguments = json_decode($argumentsText, true);
        self::assertIsArray($arguments, 'the model called findFiles with JSON arguments: ' . $argumentsText);
        return $arguments;
    }
}
