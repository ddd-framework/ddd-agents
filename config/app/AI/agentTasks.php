<?php

declare(strict_types=1);

/**
 * The task tools (`Agent.Tasks`, AgentTasksMCPPackage).
 *
 * schedules: the limits schedules are created under, read per key as settings (`Config::getSetting()`): a host file
 * without a key keeps its default.
 * - maxActivePerAgentSpace (20): active and pending schedules per space (or per account without a space).
 * - maxRecurringCreatedPerDay (5): recurring schedules the agent creates per day and space.
 * - maxCronFiringsPerDay (4): how often a recurring schedule fires per day, every account's default; an application
 *   answers another value per account in `AIConversationSchedulesService::findMaxCronFiringsPerDayForAccount()`.
 * - minSecondsBetweenFirings (0 = none): the least time between two firings, every account's default
 *   (`findMinSecondsBetweenFiringsForAccount()` per account).
 * - scheduleToolsInScheduledRuns (false): whether a scheduled run may create, change, pause, resume or delete schedules;
 *   off, it only executes (reads and startBackgroundTask stay).
 *
 * taskListWidgetType: the widget type that shows the task list on screen; the agent writes it with the space's
 * self-hydration key as its only field. null = the package constant AgentTasksMCPPackage::TASK_LIST_WIDGET_TYPE
 * (none by default): getTaskSchedules then names no widget.
 */
return [
    'taskListWidgetType' => null,
    'schedules' => [
        'maxActivePerAgentSpace' => 20,
        'maxRecurringCreatedPerDay' => 5,
        'maxCronFiringsPerDay' => 4,
        'minSecondsBetweenFirings' => 0,
        'scheduleToolsInScheduledRuns' => false,
    ],
];
