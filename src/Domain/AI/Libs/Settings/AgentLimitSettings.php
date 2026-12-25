<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Settings;

use DDD\Infrastructure\Libs\Config;

/**
 * The host settings that raise or lower a limit of the agent: one key per limit, read per key with
 * `Config::getSetting()` (the application's config file and its stage file, else the package's file under
 * `config/app/AI/`, else the default the caller names). A host's file that leaves a key out keeps the package default,
 * also where the file is otherwise replaced whole.
 *
 * A setting only moves a limit within the bounds the caller names: never below 1 (or the caller's minimum) and never
 * above a fixed ceiling where one exists (the executor's flood guard of pictures per result, the tool picture
 * decoder's limits, the ceiling a web widget renders). The guards of Core's untrusted-input standard (the picture
 * decoder, `SafeXml`, `ArchiveInspector`, `IsolatedProcess`, `ContainedPath`) and the IMAP / MIME protocol caps are
 * no settings. Every key with its default: skill `ddd-module-agents-specialist`, reference `host-limit-settings.md`.
 *
 * A static library, never a service: callers read a limit where they check it (every read is a config lookup).
 */
class AgentLimitSettings
{
    /** @var string Pictures one `viewImages` call shows (default 8, at most the executor's ceiling of 12) */
    public const string VIEW_IMAGES_MAX_PER_CALL = 'AI.fileSources.viewImages.maxPerCall';

    /** viewImages shows more pictures than this as ONE contact sheet unless the call asks for them one by one */
    public const string VIEW_IMAGES_CONTACT_SHEET_ABOVE = 'AI.fileSources.viewImages.contactSheetAbove';

    /** The most pictures one contact sheet of viewImages holds */
    public const string VIEW_IMAGES_MAX_PER_CONTACT_SHEET = 'AI.fileSources.viewImages.maxPerContactSheet';

    /** @var string The long edge of the PNG an SVG is rasterised to for `viewImages` (default 1024) */
    public const string VIEW_IMAGES_SVG_MAX_EDGE_PIXELS = 'AI.fileSources.viewImages.svgMaxEdgePixels';

    /** @var string Files of one `showFiles` card (default 50, at most {@see \DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget::MAX_FILES}) */
    public const string SHOW_FILES_MAX_FILES_PER_CARD = 'AI.drives.showFiles.maxFilesPerCard';

    /** @var string Files and empty folders one `copyFiles` call copies over all its targets (default 200) */
    public const string COPY_FILES_MAX_ITEMS = 'AI.drives.copyFiles.maxItems';

    /** @var string Targets of one `copyFiles` call (`copies`, default 10) */
    public const string COPY_FILES_MAX_TARGETS = 'AI.drives.copyFiles.maxTargets';

    /** @var string Folder levels a `copyFiles` folder expansion walks down (default 12) */
    public const string COPY_FILES_MAX_FOLDER_DEPTH = 'AI.drives.copyFiles.maxFolderDepth';

    /** @var string Files above which a `copyFiles` call hands its copying to a background job (default 5; 0 = never) */
    public const string COPY_FILES_BACKGROUND_ABOVE_ITEMS = 'AI.drives.copyFiles.backgroundAboveItems';

    /** @var string The limit of a `copyFiles` background job in seconds (default 1800, at most `AI.backgroundJobs.maxRunSeconds`) */
    public const string COPY_FILES_BACKGROUND_LIMIT_SECONDS = 'AI.drives.copyFiles.backgroundLimitSeconds';

    /** @var string Files a `copyFiles` background job copies at once, each slice in a process of its own (default 4, 1 … 8) */
    public const string COPY_FILES_PARALLEL_TRANSFERS = 'AI.drives.copyFiles.parallelTransfers';

    /** @var string PDF pages the OCR fallback of `readDocument` reads (default 50, at most `maxExtractedPages`) */
    public const string DOCUMENTS_MAX_OCR_PAGES = 'AI.documents.maxOcrPages';

    /** @var string File extensions read as plain text when the bytes are valid UTF-8 (a list) */
    public const string DOCUMENTS_TEXT_FILE_EXTENSIONS = 'AI.documents.textFileExtensions';

    /** @var string Files of one chat post (`postChatMessage` `files`, default 20) */
    public const string CHAT_POST_MAX_FILES = 'AI.agentConnections.operationLimits.chatPostMaxFiles';

    /** @var string Bytes of all files of one chat post together (default 100 MB) */
    public const string CHAT_POST_MAX_TOTAL_BYTES = 'AI.agentConnections.operationLimits.chatPostMaxTotalBytes';

    /** @var string Bytes of one IMAP message the mail reader fetches (default 10 MB, at most 50 MB) */
    public const string IMAP_MESSAGE_MAX_BYTES = 'AI.agentConnections.operationLimits.imapMessageMaxBytes';

    /** @var string Files of one outgoing mail (`draftMail` / `sendMail` `files` and a forwarded mail's files, default 10) */
    public const string MAIL_MAX_FILES = 'AI.agentConnections.operationLimits.mailMaxFiles';

    /** @var string Bytes of all files of one outgoing mail together, as their sources state them (default 25 MB, Gmail's limit) */
    public const string MAIL_FILES_MAX_BYTES = 'AI.agentConnections.operationLimits.mailFilesMaxBytes';

    /** @var string Sent mails `deriveMailSignature` reads (default 40, 5 … 100) */
    public const string MAIL_SIGNATURE_DERIVATION_MAIL_COUNT = 'AI.agentConnections.operationLimits.mailSignatureDerivationMailCount';

    /** @var string Files of one Slack message that are taken (default 10); every further file is reported, never silent */
    public const string SLACK_MAX_FILES_PER_MESSAGE = 'AI.agentConnections.operationLimits.slackMaxFilesPerMessage';

    /** @var string Top-level messages one `readChatThread` without `threadId` reads of a channel's history (default 30, at most 100) */
    public const string CHAT_CHANNEL_HISTORY_MAX_MESSAGES = 'AI.agentConnections.operationLimits.chatChannelHistoryMaxMessages';

    /** @var string Channel messages before its first message a new top-level chat conversation reads as context (default 8, at most 30; 0 = none) */
    public const string CHAT_CHANNEL_CONTEXT_MESSAGES = 'AI.agentConnections.operationLimits.chatChannelContextMessages';

    /** @var string Characters of that context together (default 4,000, 500 … 20,000); the oldest messages leave first */
    public const string CHAT_CHANNEL_CONTEXT_MAX_CHARACTERS = 'AI.agentConnections.operationLimits.chatChannelContextMaxCharacters';

    /** @var string How far back that context reaches, in minutes (default 1,440 = one day, 5 … 10,080) */
    public const string CHAT_CHANNEL_CONTEXT_MAX_AGE_MINUTES = 'AI.agentConnections.operationLimits.chatChannelContextMaxAgeMinutes';

    /** @var string Files one batch copy into or within a connected drive takes (default 50) */
    public const string CONNECTED_DRIVE_COPY_MAX_PARTS = 'AI.agentConnections.operationLimits.driveCopyMaxParts';

    /** @var string Bytes of one file a connected-drive copy moves by download and upload (default 100 MB) */
    public const string CONNECTED_DRIVE_COPY_MAX_PART_BYTES = 'AI.agentConnections.operationLimits.driveCopyMaxPartBytes';

    /** @var string The roles a drive root may be shared with the agent's identity (a list; never `organizer`) */
    public const string CONNECTED_DRIVE_SHARE_ROLES = 'AI.agentConnections.operationLimits.driveShareRoles';

    /** @var string Days one free-slot search of a calendar walks (default 62) */
    public const string CALENDAR_FREE_SLOTS_MAX_DAYS = 'AI.agentConnections.operationLimits.calendarFreeSlotsMaxDays';

    /** @var string Calendars one agenda reads (default 20, at most {@see \DDD\Domain\AI\Entities\Conversations\Widgets\CalendarAgendaConversationWidget::MAX_CALENDARS}) */
    public const string CALENDAR_AGENDA_MAX_CALENDARS = 'AI.agentConnections.operationLimits.calendarAgendaMaxCalendars';

    /** @var string Active (and pending) schedules per agent space or account (default 20) */
    public const string SCHEDULES_MAX_ACTIVE_PER_AGENT_SPACE = 'AI.agentTasks.schedules.maxActivePerAgentSpace';

    /** @var string Recurring schedules the agent creates per day and agent space (default 5) */
    public const string SCHEDULES_MAX_RECURRING_CREATED_PER_DAY = 'AI.agentTasks.schedules.maxRecurringCreatedPerDay';

    /** @var string Firings per day of a recurring schedule, every account's default (default 4) */
    public const string SCHEDULES_MAX_CRON_FIRINGS_PER_DAY = 'AI.agentTasks.schedules.maxCronFiringsPerDay';

    /** @var string The least seconds between two firings, every account's default (default 0: none) */
    public const string SCHEDULES_MIN_SECONDS_BETWEEN_FIRINGS = 'AI.agentTasks.schedules.minSecondsBetweenFirings';

    /** @var string Whether a scheduled run may administer schedules (default false: refused) */
    public const string SCHEDULES_TOOLS_IN_SCHEDULED_RUNS = 'AI.agentTasks.schedules.scheduleToolsInScheduledRuns';

    /** @var string Levels of a goal tree (default 3) */
    public const string GOALS_MAX_TREE_DEPTH = 'AI.agentGoals.maxTreeDepth';

    /** @var string Filters one `actOnScreen` / `openScreen` call sets (default 6, at most {@see MAX_SCREEN_FILTERS_CEILING}) */
    public const string UI_MAX_SCREEN_FILTERS = 'AI.agentUI.maxScreenFilters';

    /** @var string Characters of a client's answer to a client tool request (default 24,000) */
    public const string UI_CLIENT_TOOL_ANSWER_MAX_CHARACTERS = 'AI.agentUI.clientToolAnswerMaxCharacters';

    /** @var string Bytes of a screen picture a client sends (default 600 KB, at most the tool picture decoder's 5 MB) */
    public const string UI_SCREEN_PICTURE_MAX_BYTES = 'AI.agentUI.screenPictureMaxBytes';

    /** @var string Pixels of a screen picture a client sends (default 4 MP, at most the tool picture decoder's 20 MP) */
    public const string UI_SCREEN_PICTURE_MAX_PIXELS = 'AI.agentUI.screenPictureMaxPixels';

    /** @var string The most hits one web search query may ask for (default 20) */
    public const string WEB_SEARCH_MAX_HITS_PER_QUERY_CEILING = 'AI.webSearch.hits.maxHitsPerQueryCeiling';

    /** @var string Identical failed reads after which a further identical read is refused (default 2) */
    public const string MAX_IDENTICAL_FAILED_READS = 'AI.contextRetention.maxIdenticalFailedReads';

    /** @var string The ceiling of the steps of one turn, over every purpose, delegation and run setting (default 120) */
    public const string MAX_STEPS_PER_TURN_CEILING = 'AI.contextRetention.maxStepsPerTurnCeiling';

    /**
     * @var string The steps of a WORKING turn — a task plan in the turn, or sub-agents it started (default 80, at most
     *      the ceiling {@see MAX_STEPS_PER_TURN_CEILING}): its cost brake stops it, not a count of cheap cached steps
     */
    public const string WORKING_TURN_MAX_STEPS = 'AI.contextRetention.workingTurnMaxSteps';

    /** @var string The cost brake of a working turn without its own cap, in USD, its sub-agents' spend included (default 4.00) */
    public const string WORKING_TURN_MAX_COST_USD = 'AI.contextRetention.workingTurnMaxCostUsd';

    /**
     * @var string The share of a turn's cost cap from which the model is told once to wrap up and report (default
     *      0.8; a value outside 0 … 1, exclusive, switches the note off). The closing step at the cap stays either way.
     */
    public const string TURN_COST_RESERVE_SHARE = 'AI.contextRetention.turnCostReserveShare';

    /**
     * @var string The factor on the newest measured step's cost in the estimate of the next step that decides the cost
     *      closing step (default 1.5; below 1 counts as 1). The whole context counts again only when the prompt cache
     *      may have expired or a picture step cut is due.
     */
    public const string TURN_COST_STEP_ESTIMATE_MARGIN = 'AI.contextRetention.turnCostStepEstimateMargin';

    /** @var int The most filters a screen call takes whatever the setting says: what the web client applies */
    public const int MAX_SCREEN_FILTERS_CEILING = 20;

    /**
     * The integer setting at `$settingPath`, else `$default`; bounded to `$minimum` … `$maximum` (a value of the wrong
     * type counts as not set).
     */
    public static function readInt(string $settingPath, int $default, int $minimum = 1, ?int $maximum = null): int
    {
        $settingValue = static::readSettingValue($settingPath);
        $limit = is_int($settingValue) || (is_string($settingValue) && preg_match('/^-?\d+$/', trim($settingValue)) === 1)
            ? (int)$settingValue
            : $default;
        $limit = max($minimum, $limit);
        return $maximum !== null ? min($maximum, $limit) : $limit;
    }

    /** The number setting at `$settingPath`, else `$default`; at least `$minimum` (a value of the wrong type counts as not set) */
    public static function readFloat(string $settingPath, float $default, float $minimum = 0.0): float
    {
        $settingValue = static::readSettingValue($settingPath);
        $number = is_int($settingValue) || is_float($settingValue) || (is_string($settingValue) && is_numeric(trim($settingValue)))
            ? (float)$settingValue
            : $default;
        return max($minimum, $number);
    }

    /** The boolean setting at `$settingPath`, else `$default` */
    public static function readBool(string $settingPath, bool $default): bool
    {
        $settingValue = static::readSettingValue($settingPath);
        if (is_bool($settingValue)) {
            return $settingValue;
        }
        if (is_string($settingValue) || is_int($settingValue)) {
            return filter_var($settingValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
        }
        return $default;
    }

    /**
     * The list of strings at `$settingPath` (trimmed, without empties and duplicates), else `$default`.
     * With `$allowedValues` only those values stay (a setting narrows, it never adds a value outside them); a list that
     * keeps nothing falls back to `$default`.
     *
     * @param string[] $default
     * @param string[]|null $allowedValues
     * @return string[]
     */
    public static function readStringList(string $settingPath, array $default, ?array $allowedValues = null): array
    {
        $settingValue = static::readSettingValue($settingPath);
        if (!is_array($settingValue)) {
            return $default;
        }
        $values = [];
        foreach ($settingValue as $listEntry) {
            if (!is_string($listEntry) || trim($listEntry) === '') {
                continue;
            }
            $value = trim($listEntry);
            if ($allowedValues !== null && !in_array($value, $allowedValues, true)) {
                continue;
            }
            $values[$value] = $value;
        }
        return $values !== [] ? array_values($values) : $default;
    }

    protected static function readSettingValue(string $settingPath): mixed
    {
        return Config::getSetting($settingPath);
    }
}
