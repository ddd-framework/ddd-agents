<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\RunReportTexts;

/**
 * The fixed owner-facing texts of the run report — the pause report, the closing message and the pause footer
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentRunReport}) — and of the terminal replies
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentRunTerminalReport}): each one an English text key with
 * `%name%` placeholders, translated in the turn's reply language
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService}).
 *
 * This folder is a scan directory of the package's `i18n/server-messages.json` (`ddd-server-messages build` picks up
 * every `…MESSAGE…` constant here), so an application's text export lists these keys and its owner's screen
 * translates them. A count-dependent line is ONE key (the singular English); its plural wording (`…_PLURAL_WORDING`,
 * not listed on its own) is the key's MANY value.
 */
class AgentRunReportTexts
{
    /** The stop reasons of the report (`AgentRunReport::STOP_REASON_*` names them) */
    public const string STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS_MESSAGE = 'I kept repeating the same step without making progress — I may be missing information I would need (you can rephrase or narrow the task down).';

    public const string STOP_REASON_COST_BUDGET_USED_UP_MESSAGE = 'I reached the spending limit for one continuous stretch of work — a safety brake, nothing went wrong.';

    public const string STOP_REASON_STEP_BUDGET_USED_UP_MESSAGE = 'I reached the limit for how many steps I may work in one go — a safety brake, nothing went wrong.';

    public const string STOP_REASON_MODEL_GAVE_NO_ANSWER_MESSAGE = 'the AI model gave me no answer, even after I asked it again.';

    public const string STOP_REASON_RUN_ENDED_UNEXPECTEDLY_MESSAGE = 'the run ended unexpectedly.';

    public const string STOP_REASON_NO_PROGRESS_ON_REQUEST_MESSAGE = 'I could not make progress on this request.';

    public const string STOP_REASON_MONTHLY_AI_BUDGET_USED_UP_MESSAGE = 'the monthly AI budget of your plan is used up — it resets at the start of next month.';

    public const string STOP_REASON_AI_SERVICE_ERROR_MESSAGE = 'a technical problem stopped me (the AI service returned an error).';

    /** The first line of the pause report (`%reason%`: the translated stop reason) */
    public const string PAUSED_HERE_WITH_REASON_MESSAGE = 'I paused here: %reason%';

    /** The first words of the pause footer, the translated stop reason follows */
    public const string PAUSED_HERE_MESSAGE = 'I paused here:';

    /** The lead of the saved writes' subjects, the comma-joined subjects follow */
    public const string SAVED_IN_THIS_STRETCH_MESSAGE = 'Saved in this stretch:';

    /** The progress line of the pause report (singular key) */
    public const string PROGRESS_SO_FAR_MESSAGE = 'Progress so far: %done% of %total% step is done.';

    /** The plural wording of {@see PROGRESS_SO_FAR_MESSAGE}; the pause footer uses it as a key of its own */
    public const string PROGRESS_SO_FAR_STEPS_MESSAGE = 'Progress so far: %done% of %total% steps are done.';

    /** The open items named by their titles, more of them than shown (one key, singular and plural alike) */
    public const string NEXT_UP_AND_MORE_MESSAGE = 'Next up: %items% … and %count% more.';

    public const string NEXT_UP_MESSAGE = 'Next up: %items%.';

    public const string BLOCKED_MESSAGE = 'Blocked: %items%.';

    public const string REPLY_CONTINUE_MESSAGE = 'Just reply "continue" and I will pick up exactly where I stopped.';

    /** The first lines of the closing message */
    public const string WAITING_FOR_ANSWER_MESSAGE = 'I am waiting for your answer above.';

    public const string NOTHING_OF_THE_PLAN_DONE_MESSAGE = 'Nothing of the plan could be done.';

    public const string TASK_DONE_AS_FAR_AS_POSSIBLE_MESSAGE = 'The task is done as far as I could take it.';

    public const string TASK_DONE_MESSAGE = 'The task is done.';

    /** The done count of the closing message (singular key) */
    public const string DONE_COUNT_MESSAGE = 'Done: %done% of %total% step.';

    public const string DONE_COUNT_PLURAL_WORDING = 'Done: %done% of %total% steps.';

    /** One blocked or not-applicable item */
    public const string ITEM_LINE_MESSAGE = '%title% — %note%';

    public const string ITEM_LINE_NEEDS_OWNER_ACTION_MESSAGE = '%title% — %note% (needs your action to unblock)';

    public const string ITEM_LINE_WILL_BE_RETRIED_MESSAGE = '%title% — %note% (temporary problem — will be retried)';

    public const string NOTE_NEEDS_OWNER_ACTION_MESSAGE = '%note% (needs your action to unblock)';

    public const string NOTE_WILL_BE_RETRIED_MESSAGE = '%note% (temporary problem — will be retried)';

    public const string NO_REASON_GIVEN_MESSAGE = 'no reason given';

    public const string NOT_APPLICABLE_MESSAGE = 'not applicable';

    /** The reply of a turn whose resumes stalled (`AIConversationAgentService::STALL_GIVE_UP_REPLY`) */
    public const string STALL_GIVE_UP_REPLY_MESSAGE = "I wasn't able to produce a response to that just now. Could you rephrase it or add a little more detail?";

    /**
     * The title of the turn-end card of committed files when more are left than it lists
     * (`AgentTurnDeliverablesService::buildCappedCardTitle()`)
     */
    public const string TURN_END_FILES_CAPPED_TITLE_MESSAGE = '%shown% of %total% files of this reply — the others are in the drive';
}
