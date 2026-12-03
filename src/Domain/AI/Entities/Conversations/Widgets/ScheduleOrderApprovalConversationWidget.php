<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * The approval of a scheduled task's order: written by the task tools after they stored a draft, never by the model
 * ({@see IS_WRITTEN_BY_TOOLS_ONLY}). It carries only the schedule and the draft hash; the frontend reads what it shows
 * from the stored rows (`GET …/schedules/{scheduleId}/draft`) and approves with the hash it was given
 * (`POST …/schedules/{scheduleId}/approve`) — a draft that changed since is refused and shown anew. Buttons: approve,
 * change (the owner says what to change in the chat), discard (the delete of the schedule).
 */
class ScheduleOrderApprovalConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'ScheduleOrderApproval';

    public const string SUMMARY = 'The approval of a scheduled task: what it does, when, and what its runs may do without asking — approve, change or discard.';

    public const string WHEN_TO_USE = 'Written by the task tools only, after a scheduled task was saved or changed; the task runs only once the owner approves it here.';

    public const string OWNER_CONTROL = 'buttons (approve, change, discard)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var int The scheduled task */
    public int $scheduleId = 0;

    /** @var string The hash of the draft the screen shows and the approval sends back */
    public string $draftHash = '';

    public static function forDraft(int $scheduleId, string $draftHash): static
    {
        $scheduleOrderApprovalWidget = new static();
        $scheduleOrderApprovalWidget->scheduleId = $scheduleId;
        $scheduleOrderApprovalWidget->draftHash = $draftHash;
        return $scheduleOrderApprovalWidget;
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'scheduleId' => $this->scheduleId,
            'draftHash' => $this->draftHash,
        ]);
    }
}
