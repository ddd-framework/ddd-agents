<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Live;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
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
 * forced; the test checks the ARGUMENTS it passes, never hits. 8 phrasings × 2 runs = 16 calls.
 *
 * Runs only with `AI_MODEL_CALLS_OPENROUTER_API_KEY` in the environment (skipped otherwise); model
 * `FIND_FILES_LIVE_TEST_MODEL` (default `openai/gpt-6-luna`, the agent model of the hosts):
 * `AI_MODEL_CALLS_OPENROUTER_API_KEY=… vendor/bin/phpunit --group live tests/Live/FindFilesSourceSelectionLiveTest.php`
 */
#[Group('live')]
class FindFilesSourceSelectionLiveTest extends TestCase
{
    public const string API_KEY_ENV_NAME = 'AI_MODEL_CALLS_OPENROUTER_API_KEY';

    public const string MODEL_ENV_NAME = 'FIND_FILES_LIVE_TEST_MODEL';

    public const string DEFAULT_MODEL = 'openai/gpt-6-luna';

    public const string CHAT_COMPLETIONS_URL = 'https://openrouter.ai/api/v1/chat/completions';

    public const string GOOGLE_DRIVE_PATH = 'drivespaces/google-drive';

    public const string SALES_SPACE_PATH = 'drivespaces/vertrieb';

    public const int RUNS_PER_CASE = 2;

    /** The places of the conversation as the agent's context shows them */
    public const string CONTEXT_LINES = "Today is 2026-12-14 (Monday).\n"
        . "Mounted drives of this conversation:\n"
        . "- the own drive \"Acme · Team Docs\" (paths without prefix): this conversation's own space\n"
        . "- drivespaces/vertrieb (space Vertrieb)\n"
        . "- drivespaces/marketing (space Marketing)\n"
        . "- drivespaces/google-drive · Google Drive \"Meine Ablage\" · connection Google (connected drive, read-only)";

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
     * Per case: the messages after the system message and the check of the arguments (null = pass, else why not)
     *
     * @return array<string, array{messages: array<int, array<string, mixed>>, check: callable}>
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
                    ['role' => 'system', 'content' => 'This conversation runs in the space Vertrieb (drivespaces/vertrieb).'],
                    ['role' => 'user', 'content' => 'Such hier bei uns im Bereich nach dem Kundenleitfaden.'],
                ],
                'check' => static function (array $arguments) use ($onlyOwn): ?string {
                    $notOwn = $onlyOwn($arguments);
                    if ($notOwn !== null) {
                        return $notOwn;
                    }
                    foreach ((array)($arguments['spaces'] ?? []) as $space) {
                        if (str_contains(strtolower((string)$space), 'vertrieb')) {
                            return null;
                        }
                    }
                    return 'not narrowed to the space Vertrieb: ' . json_encode($arguments['spaces'] ?? null);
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
        $case = static::buildCases()[$caseName];
        $arguments = $this->requestFindFilesArguments($apiKey, $case['messages']);
        $failure = ($case['check'])($arguments);
        self::assertNull($failure, sprintf('%s (run %d): %s — arguments %s', $caseName, $run, (string)$failure, json_encode($arguments, JSON_UNESCAPED_UNICODE)));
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
        $httpClient = new Client(['timeout' => 120]);
        $response = $httpClient->post(static::CHAT_COMPLETIONS_URL, [
            'headers' => ['Authorization' => 'Bearer ' . $apiKey, 'Content-Type' => 'application/json'],
            'json' => [
                'model' => (string)(getenv(static::MODEL_ENV_NAME) ?: static::DEFAULT_MODEL),
                'messages' => [['role' => 'system', 'content' => "You are the agent of a team. You find files with findFiles.\n" . static::CONTEXT_LINES], ...$messages],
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
