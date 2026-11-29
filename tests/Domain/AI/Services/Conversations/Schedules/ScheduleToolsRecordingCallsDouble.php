<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Client\Agents\AgentTasksMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleDeleteMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleIdRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\TaskScheduleUpdateRequestDto;

/** The agent's schedule tools recording every call instead of changing a schedule. */
class ScheduleToolsRecordingCallsDouble extends AgentTasksMCPPackage
{
    /** @var array<int, array{tool: string, scheduleId: int|null, hasConversation: bool, title?: string|null}> */
    public array $calls = [];

    /** @var array<int, int|string|null> the account that was signed in while each call ran */
    public array $signedInAccountIdsOfCalls = [];

    public function pauseTaskSchedule(
        TaskScheduleIdRequestDto $requestDto,
        AIConversationSchedulesService $aIConversationSchedulesService,
        AgentToolCallProvenance $callProvenance
    ): TaskScheduleUpdateMcpResponseDto {
        $this->signedInAccountIdsOfCalls[] = AuthService::instance()->getAccount()?->id ?? null;
        $this->calls[] = ['tool' => 'pauseTaskSchedule', 'scheduleId' => $requestDto->scheduleId, 'hasConversation' => ($callProvenance->conversationId ?? null) !== null];
        return new TaskScheduleUpdateMcpResponseDto();
    }

    public function resumeTaskSchedule(
        TaskScheduleIdRequestDto $requestDto,
        AIConversationSchedulesService $aIConversationSchedulesService,
        AgentToolCallProvenance $callProvenance
    ): TaskScheduleUpdateMcpResponseDto {
        $this->signedInAccountIdsOfCalls[] = AuthService::instance()->getAccount()?->id ?? null;
        $this->calls[] = ['tool' => 'resumeTaskSchedule', 'scheduleId' => $requestDto->scheduleId, 'hasConversation' => ($callProvenance->conversationId ?? null) !== null];
        return new TaskScheduleUpdateMcpResponseDto();
    }

    public function deleteTaskSchedule(
        TaskScheduleIdRequestDto $requestDto,
        AIConversationSchedulesService $aIConversationSchedulesService,
        AgentToolCallProvenance $callProvenance
    ): TaskScheduleDeleteMcpResponseDto {
        $this->signedInAccountIdsOfCalls[] = AuthService::instance()->getAccount()?->id ?? null;
        $this->calls[] = ['tool' => 'deleteTaskSchedule', 'scheduleId' => $requestDto->scheduleId, 'hasConversation' => ($callProvenance->conversationId ?? null) !== null];
        return TaskScheduleDeleteMcpResponseDto::forActionTaken(AIConversationSchedule::DELETE_ACTION_ARCHIVE);
    }

    public function updateTaskSchedule(
        TaskScheduleUpdateRequestDto $requestDto,
        AIConversationSchedulesService $aIConversationSchedulesService,
        AgentToolCallProvenance $callProvenance
    ): TaskScheduleUpdateMcpResponseDto {
        $this->signedInAccountIdsOfCalls[] = AuthService::instance()->getAccount()?->id ?? null;
        $this->calls[] = [
            'tool' => 'updateTaskSchedule',
            'scheduleId' => $requestDto->scheduleId,
            'hasConversation' => ($callProvenance->conversationId ?? null) !== null,
            'title' => $requestDto->title,
        ];
        return new TaskScheduleUpdateMcpResponseDto();
    }
}
