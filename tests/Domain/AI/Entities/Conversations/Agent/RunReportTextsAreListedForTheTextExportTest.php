<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRunReport;
use DDD\Domain\AI\Entities\Conversations\Agent\RunReportTexts\AgentRunReportTexts;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The fixed texts of the pause report, the closing message and the terminal replies are `…MESSAGE…` constants of
 * {@see AgentRunReportTexts}, listed in `i18n/server-messages.json`, so an application's text export carries them.
 */
class RunReportTextsAreListedForTheTextExportTest extends UnitTestCase
{
    public function testEveryReportTextIsListedForTheTextExport(): void
    {
        $manifest = json_decode((string)file_get_contents(dirname(__DIR__, 6) . '/i18n/server-messages.json'), true);
        $listedKeys = array_column($manifest['keys'], 'key');
        foreach ((new ReflectionClass(AgentRunReportTexts::class))->getConstants() as $constantName => $text) {
            if (str_ends_with($constantName, '_PLURAL_WORDING')) {
                continue;
            }
            self::assertStringEndsWith('_MESSAGE', $constantName, 'the export registers `…MESSAGE…` constants only');
            self::assertContains($text, $listedKeys, $constantName . ' is missing in i18n/server-messages.json: run `ddd-server-messages build`');
        }
    }

    public function testTheReportTranslatesNoLiteralText(): void
    {
        $reportSource = (string)file_get_contents((new ReflectionClass(AgentRunReport::class))->getFileName());
        self::assertDoesNotMatchRegularExpression('/->translate(?:Plural)?\(\s*[\'"]/', $reportSource, 'a report text is a constant of AgentRunReportTexts');
    }

    public function testTheStopReasonsAndTheStallReplyAreTheListedTexts(): void
    {
        self::assertSame(AgentRunReportTexts::STOP_REASON_STEP_BUDGET_USED_UP_MESSAGE, AgentRunReport::STOP_REASON_STEP_BUDGET_USED_UP);
        self::assertSame(AgentRunReportTexts::STOP_REASON_AI_SERVICE_ERROR_MESSAGE, AgentRunReport::STOP_REASON_AI_SERVICE_ERROR);
        self::assertSame(AgentRunReportTexts::STALL_GIVE_UP_REPLY_MESSAGE, AIConversationAgentService::STALL_GIVE_UP_REPLY);
    }
}
