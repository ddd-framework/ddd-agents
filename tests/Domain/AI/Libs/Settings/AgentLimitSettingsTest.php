<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Libs\Settings;

use DDD\Domain\AI\Entities\ClientTools\AgentClientToolRequest;
use DDD\Domain\AI\Entities\ClientTools\AgentScreenPicture;
use DDD\Domain\AI\Entities\Conversations\Goals\AgentGoal;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleCreationLimits;
use DDD\Domain\AI\Entities\Conversations\Widgets\CalendarAgendaConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Documents\AgentDocumentSettings;
use DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Services\Connections\Adapters\Imap\ImapClient;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionCalendarFreeSlotsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatPostFilesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\AI\Services\WebSearch\AIWebSearchService;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentUIMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The host settings that raise or lower a limit: the package's config files name every key with the default the code
 * falls back to, the getters read the package defaults (the changed defaults of 0.41.0 included), and a setting moves
 * a limit only within its bounds.
 */
class AgentLimitSettingsTest extends TestCase
{
    protected function tearDown(): void
    {
        ScriptedAgentLimitSettings::$scriptedValuesByPath = [];
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: mixed}> setting path => the default in the package's config file */
    public static function provideSettingDefaults(): array
    {
        return [
            'viewImages per call' => [AgentLimitSettings::VIEW_IMAGES_MAX_PER_CALL, 8],
            'SVG edge' => [AgentLimitSettings::VIEW_IMAGES_SVG_MAX_EDGE_PIXELS, 1024],
            'showFiles per card' => [AgentLimitSettings::SHOW_FILES_MAX_FILES_PER_CARD, 50],
            'copyFiles items' => [AgentLimitSettings::COPY_FILES_MAX_ITEMS, 200],
            'copyFiles targets' => [AgentLimitSettings::COPY_FILES_MAX_TARGETS, 10],
            'copyFiles folder depth' => [AgentLimitSettings::COPY_FILES_MAX_FOLDER_DEPTH, 12],
            'OCR pages' => [AgentLimitSettings::DOCUMENTS_MAX_OCR_PAGES, 50],
            'text file types' => [AgentLimitSettings::DOCUMENTS_TEXT_FILE_EXTENSIONS, AgentDocumentSettings::DEFAULT_TEXT_FILE_EXTENSIONS],
            'chat post files' => [AgentLimitSettings::CHAT_POST_MAX_FILES, 20],
            'chat post bytes' => [AgentLimitSettings::CHAT_POST_MAX_TOTAL_BYTES, 104_857_600],
            'IMAP message bytes' => [AgentLimitSettings::IMAP_MESSAGE_MAX_BYTES, 10_485_760],
            'Slack files per message' => [AgentLimitSettings::SLACK_MAX_FILES_PER_MESSAGE, 10],
            'connected-drive copy parts' => [AgentLimitSettings::CONNECTED_DRIVE_COPY_MAX_PARTS, 50],
            'connected-drive copy bytes' => [AgentLimitSettings::CONNECTED_DRIVE_COPY_MAX_PART_BYTES, 104_857_600],
            'drive share roles' => [AgentLimitSettings::CONNECTED_DRIVE_SHARE_ROLES, AgentConnectionDriveReleasesService::RELEASE_ROLES],
            'free-slot days' => [AgentLimitSettings::CALENDAR_FREE_SLOTS_MAX_DAYS, 62],
            'agenda calendars' => [AgentLimitSettings::CALENDAR_AGENDA_MAX_CALENDARS, 20],
            'active schedules' => [AgentLimitSettings::SCHEDULES_MAX_ACTIVE_PER_AGENT_SPACE, 20],
            'recurring per day' => [AgentLimitSettings::SCHEDULES_MAX_RECURRING_CREATED_PER_DAY, 5],
            'firings per day' => [AgentLimitSettings::SCHEDULES_MAX_CRON_FIRINGS_PER_DAY, 4],
            'gap between firings' => [AgentLimitSettings::SCHEDULES_MIN_SECONDS_BETWEEN_FIRINGS, 0],
            'schedule tools in scheduled runs' => [AgentLimitSettings::SCHEDULES_TOOLS_IN_SCHEDULED_RUNS, false],
            'goal tree depth' => [AgentLimitSettings::GOALS_MAX_TREE_DEPTH, 3],
            'screen filters' => [AgentLimitSettings::UI_MAX_SCREEN_FILTERS, 6],
            'client answer characters' => [AgentLimitSettings::UI_CLIENT_TOOL_ANSWER_MAX_CHARACTERS, 24_000],
            'screen picture bytes' => [AgentLimitSettings::UI_SCREEN_PICTURE_MAX_BYTES, 614_400],
            'screen picture pixels' => [AgentLimitSettings::UI_SCREEN_PICTURE_MAX_PIXELS, 4_000_000],
            'hits per query ceiling' => [AgentLimitSettings::WEB_SEARCH_MAX_HITS_PER_QUERY_CEILING, 20],
            'identical failed reads' => [AgentLimitSettings::MAX_IDENTICAL_FAILED_READS, 2],
            'steps per turn ceiling' => [AgentLimitSettings::MAX_STEPS_PER_TURN_CEILING, 120],
        ];
    }

    #[DataProvider('provideSettingDefaults')]
    public function testThePackagesConfigFileNamesEveryKeyWithItsDefault(string $settingPath, mixed $expectedDefault): void
    {
        self::assertSame($expectedDefault, Config::getSetting($settingPath), $settingPath . ' is in the package\'s config file with its default');
    }

    public function testTheGettersReadThePackageDefaults(): void
    {
        self::assertSame(8, AgentFileSourceSettings::fromConfigNode(Config::get(AgentFileSourceSettings::CONFIG_KEY))->maxViewedImagesPerCall);
        self::assertSame(1024, AgentFileSourceSettings::fromConfigNode(null)->svgMaxEdgePixels);
        self::assertSame(50, DriveFilesConversationWidget::getMaxFilesPerCard());
        $agentFileTransfersService = new AgentFileTransfersService();
        self::assertSame([200, 10, 12], [$agentFileTransfersService->getMaximumInlineParts(), $agentFileTransfersService->getMaximumCopyTargets(), $agentFileTransfersService->getMaximumFolderDepth()]);
        $agentDocumentSettings = AgentDocumentSettings::fromConfigNode(Config::get('AI.documents'));
        self::assertSame(50, $agentDocumentSettings->maxOcrPages);
        self::assertContains('md', $agentDocumentSettings->textFileExtensions);
        $agentConnectionChatPostFilesService = new AgentConnectionChatPostFilesService();
        self::assertSame([20, 104_857_600], [$agentConnectionChatPostFilesService->getMaximumFiles(), $agentConnectionChatPostFilesService->getMaximumTotalBytes()]);
        self::assertSame(10_485_760, (new \ReflectionClass(ImapClient::class))->newInstanceWithoutConstructor()->getMaximumMessageBytes());
        self::assertSame(10, SlackAgentConnectionAdapter::getMaximumFilesPerMessage());
        $agentConnectionDriveStepsService = (new \ReflectionClass(AgentConnectionDriveStepsService::class))->newInstanceWithoutConstructor();
        self::assertSame([50, 104_857_600], [$agentConnectionDriveStepsService->getMaximumCopyParts(), $agentConnectionDriveStepsService->getMaximumDownloadBytes()]);
        self::assertSame(AgentConnectionDriveReleasesService::RELEASE_ROLES, (new \ReflectionClass(AgentConnectionDriveReleasesService::class))->newInstanceWithoutConstructor()->getReleaseRoles());
        self::assertSame(62, (new AgentConnectionCalendarFreeSlotsService())->getMaximumDays());
        self::assertSame(20, AgentConnectionsCalendarMCPPackage::getMaxAgendaCalendars());
        self::assertSame([20, 5, 4, 0, false], [
            AIConversationScheduleCreationLimits::getMaxActiveSchedulesPerAgentSpace(),
            AIConversationScheduleCreationLimits::getMaxRecurringSchedulesCreatedPerDay(),
            AIConversationScheduleCreationLimits::getDefaultMaxCronFiringsPerDay(),
            AIConversationScheduleCreationLimits::getDefaultMinSecondsBetweenFirings(),
            AIConversationScheduleCreationLimits::areScheduleToolsAllowedInScheduledRuns(),
        ]);
        self::assertSame(3, AgentGoal::getMaxTreeDepth());
        self::assertSame(6, AgentUIMCPPackage::getMaxFilters());
        self::assertSame([24_000, 614_400, 4_000_000], [AgentClientToolRequest::getMaxAnswerTextChars(), AgentScreenPicture::getMaxBytes(), AgentScreenPicture::getMaxPixels()]);
        self::assertSame(2, AIConversationToolCallHistory::getMaxIdenticalFailedReads());
        self::assertSame(120, RunSettings::getMaxStepsPerTurnCeiling());
        self::assertSame(20, (new \ReflectionClass(AIWebSearchService::class))->newInstanceWithoutConstructor()->getMaxHitsPerQueryCeiling());
    }

    public function testTheCeilingsStayWithTheirGuards(): void
    {
        self::assertSame(MCPToolExecutorService::MAX_IMAGES_PER_TOOL_CALL_CEILING, AgentFileSourceSettings::MAX_VIEWED_IMAGES_CEILING, 'viewImages never shows more than the executor lets through');
        self::assertSame(12, (new MCPToolExecutorService())->imageBudgetForTool('viewImages', [\DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage::class]), 'the executor keeps every picture viewImages takes');
        self::assertSame(100, DriveFilesConversationWidget::MAX_FILES);
        self::assertSame(50, CalendarAgendaConversationWidget::MAX_CALENDARS);
        self::assertSame(12, AgentFileSourceSettings::fromConfigNode(['viewImages' => ['maxPerCall' => 99]])->maxViewedImagesPerCall);
    }

    public function testTheImapMessageSizeStaysWithinItsCeilingWhateverTheHostSets(): void
    {
        $imapClient = (new \ReflectionClass(ImapClient::class))->newInstanceWithoutConstructor();
        self::assertSame(52_428_800, ImapClient::MAXIMUM_MESSAGE_BYTES_CEILING);
        $hostConfigRootDirectory = sys_get_temp_dir() . '/agent-limit-settings-' . bin2hex(random_bytes(6));
        $applicationRootDirectoriesProperty = new \ReflectionProperty(Config::class, 'appRootDirectories');
        $applicationRootDirectoriesBefore = $applicationRootDirectoriesProperty->getValue();
        try {
            foreach (['1_073_741_824' => ImapClient::MAXIMUM_MESSAGE_BYTES_CEILING, '20_971_520' => 20_971_520, '1_000' => 65_536] as $hostValue => $expectedBytes) {
                $settingDirectory = $hostConfigRootDirectory . '/' . md5((string)$hostValue);
                mkdir($settingDirectory . '/AI', 0700, true);
                file_put_contents($settingDirectory . '/AI/agentConnections.php', "<?php\nreturn ['operationLimits' => ['imapMessageMaxBytes' => " . $hostValue . "]];\n");
                $applicationRootDirectoriesProperty->setValue(null, [$settingDirectory, ...$applicationRootDirectoriesBefore]);
                self::assertSame($expectedBytes, $imapClient->getMaximumMessageBytes(), 'a host value of ' . $hostValue . ' bytes');
            }
        } finally {
            $applicationRootDirectoriesProperty->setValue(null, $applicationRootDirectoriesBefore);
            foreach (glob($hostConfigRootDirectory . '/*/AI/agentConnections.php') ?: [] as $settingFile) {
                unlink($settingFile);
                rmdir(dirname($settingFile));
                rmdir(dirname($settingFile, 2));
            }
            if (is_dir($hostConfigRootDirectory)) {
                rmdir($hostConfigRootDirectory);
            }
        }
        self::assertSame(10_485_760, $imapClient->getMaximumMessageBytes(), 'the package default once the host file is gone');
    }

    public function testAnIntegerSettingIsBoundedAndFallsBackOnAWrongType(): void
    {
        ScriptedAgentLimitSettings::$scriptedValuesByPath = ['a' => 500, 'b' => 0, 'c' => 'seven', 'd' => '15'];
        self::assertSame(100, ScriptedAgentLimitSettings::readInt('a', 8, 1, 100), 'never above the ceiling');
        self::assertSame(1, ScriptedAgentLimitSettings::readInt('b', 8), 'never below the minimum');
        self::assertSame(8, ScriptedAgentLimitSettings::readInt('c', 8), 'a wrong type counts as not set');
        self::assertSame(15, ScriptedAgentLimitSettings::readInt('d', 8), 'a numeric text counts');
        self::assertSame(8, ScriptedAgentLimitSettings::readInt('missing', 8));
    }

    public function testAListSettingNarrowsToTheAllowedValuesOnly(): void
    {
        ScriptedAgentLimitSettings::$scriptedValuesByPath = [
            'roles' => ['reader', 'organizer', ' reader ', 'commenter'],
            'onlyForbidden' => ['organizer', 'owner'],
            'flag' => 'yes',
        ];
        self::assertSame(['reader', 'commenter'], ScriptedAgentLimitSettings::readStringList('roles', ['reader', 'commenter', 'writer'], ['reader', 'commenter', 'writer']));
        self::assertSame(['reader'], ScriptedAgentLimitSettings::readStringList('onlyForbidden', ['reader'], ['reader', 'writer']), 'a list that keeps nothing is the default');
        self::assertTrue(ScriptedAgentLimitSettings::readBool('flag', false));
        self::assertFalse(ScriptedAgentLimitSettings::readBool('missing', false));
    }
}
