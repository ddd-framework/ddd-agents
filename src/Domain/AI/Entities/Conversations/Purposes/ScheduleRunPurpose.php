<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Purposes;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSendsMessageToOwner;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Variants\AIConversationVariant;
use DDD\Domain\AI\Entities\Conversations\Variants\AIConversationVariantDimension;
use DDD\Domain\AI\Entities\Conversations\Variants\AIConversationVariantDimensions;
use DDD\Domain\AI\Entities\Conversations\Variants\AIConversationVariants;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;

/**
 * The `Schedule.Run` purpose: one firing of an {@see AIConversationSchedule} — the unattended run
 * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::spawnRunConversationForClaimedSchedule()}
 * creates for an instant, timed or recurring task. The seed USER message stays the owner's mission (the task text plus
 * the previous run's result line); this purpose carries everything the RUN as such has to know: that it executes and
 * never administers a schedule, how its report reaches the owner, and that the tools which send the owner a message
 * are not its delivery path ({@see getToolNamesBlockedByDeclaration()}).
 *
 * The delivery rules differ by report channel, so the directive carries one `## [reportChannel=…]` section per channel
 * and this class declares the ONE variant dimension that selects it: `reportChannel`, read from the conversation's own
 * snapshot column ({@see AIConversation::$reportChannel}, stamped at spawn, never changed by a later schedule edit).
 * A record fact, decided, never proposed — there is no owner to confirm it.
 */
class ScheduleRunPurpose extends AIConversationPurpose
{
    /** The variant dimension selecting the delivery section of the directive. */
    public const string DIMENSION_REPORT_CHANNEL = 'reportChannel';

    /**
     * @var ScheduleRunOffer|null The schedule offer of the purpose (frontmatter `scheduleOffer`): when the agent picks
     * it for a new task and what such a task gets by default; null = the purpose is chosen only by its name
     */
    public ?ScheduleRunOffer $scheduleOffer = null;

    /**
     * The pre-check of a due occurrence of a RECURRING schedule, asked in code before any conversation exists
     * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::spawnRunConversationForClaimedSchedule()},
     * after the eligibility and the budget pot): false = nothing to do — the occurrence is skipped with
     * `NOTHING_TO_DO`, no conversation, no model call, the claimed iteration is given back. Default: there is work.
     *
     * An application's purpose class (frontmatter `purposeClass`) answers it from its own data — a cheap, indexed
     * query (LIMIT 1), no model call. It runs at every due slot. A check that throws counts as work (the run starts).
     *
     * @param AIConversationSchedule $schedule the schedule of the due occurrence
     * @return bool
     */
    public function hasWorkForRun(AIConversationSchedule $schedule): bool
    {
        return true;
    }

    /**
     * The permissions this run purpose proposes for the approved order of a schedule that runs it, when no other
     * proposal exists: the draft of a schedule that was approved before the orders (a legacy schedule the owner
     * approves now, {@see \DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService::draftOrderOfLegacySchedule()}).
     * A proposal only: the owner sees each row in the approval and nothing counts before the click. Default: the
     * permissions of the schedule offer ({@see proposeScheduleOfferPermissions()}); none without an offer (the runs only
     * report).
     *
     * @param AIConversationSchedule $schedule
     * @return \DDD\Domain\AI\Entities\Mandates\Constraints\AgentMandateConstraints[]
     * @throws \DDD\Infrastructure\Exceptions\BadRequestException for a default permission the application cannot bound
     */
    public function proposeOrderConstraints(AIConversationSchedule $schedule): array
    {
        $agentMandateConstraintsList = [];
        foreach ($this->proposeScheduleOfferPermissions($schedule) as $scheduleOrderPermissionProposal) {
            $agentMandateConstraintsList[] = $scheduleOrderPermissionProposal->toConstraints();
        }
        return $agentMandateConstraintsList;
    }

    /**
     * The permissions the schedule offer proposes for the order of `$schedule` (copies; kind ACTION_CLASS). An
     * application's class narrows them by the schedule (e.g. the records its task names). Default: the offer's
     * `defaultPermissions` as they are; none without an offer.
     *
     * @param AIConversationSchedule $schedule
     * @return ScheduleOrderPermissionProposal[]
     */
    public function proposeScheduleOfferPermissions(AIConversationSchedule $schedule): array
    {
        return $this->scheduleOffer?->copyDefaultPermissions() ?? [];
    }

    /**
     * The task text a new task of the purpose gets ({@see ScheduleRunOffer::$defaultTask}); null = none, the agent's
     * own text. An application's class may fill values of its own into the text.
     *
     * @return string|null
     */
    public function buildScheduleOfferDefaultTask(): ?string
    {
        return $this->scheduleOffer?->defaultTask;
    }

    /**
     * Whether `$schedule` (a task of this purpose) counts for {@see ScheduleRunOffer::$singleActiveSchedule}. Default:
     * every task. An application's class leaves out a task that does not do the purpose's whole work (e.g. a test round
     * on named records), so it may run beside the regular one.
     *
     * @param AIConversationSchedule $schedule
     * @return bool
     */
    public function countsTowardsSingleActiveSchedule(AIConversationSchedule $schedule): bool
    {
        return true;
    }

    /**
     * The owner-facing name of the way the runs of the purpose work: the offer's title, else the purpose name.
     *
     * @return string
     */
    public function getScheduleOfferTitle(): string
    {
        return $this->scheduleOffer?->title ?? (string)$this->name;
    }

    /**
     * A run is over once its report has reached its channel: an EMAIL run when the
     * delivery claim is consumed (`reportDeliveredAt` — a REPORT queued for mail or a NOTHING_TO_REPORT outcome, the
     * owed-reports sweep's late delivery included), a CHAT run when its turn settled (the final answer IS the report
     * in the task list). The loop then closes the conversation (IDLE → COMPLETED): it accepts no further owner input
     * — a question about the report is a new conversation (the mail's "Discuss report" opens one on the report
     * message) — and the scorecard files the run as `completed` instead of `abandoned`.
     */
    public function shouldCloseConversationAfterSettledTurn(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        $reportChannel = isset($conversation->reportChannel) ? strtoupper(trim((string)$conversation->reportChannel)) : '';
        return $reportChannel !== AIConversationSchedule::REPORT_CHANNEL_EMAIL || isset($conversation->reportDeliveredAt);
    }

    /**
     * One delivery path per run: the platform carries the report over the schedule's report channel, so every tool
     * that sends the owner a message itself ({@see MCPToolSendsMessageToOwner}) is blocked for the run and its
     * delegation tree.
     *
     * @return string[]
     */
    public function getToolNamesBlockedByDeclaration(): array
    {
        return MCPToolAttributeCatalog::getToolNamesDeclaringAttribute(MCPToolSendsMessageToOwner::class);
    }

    public function getVariantDimensions(): AIConversationVariantDimensions
    {
        $dimensions = new AIConversationVariantDimensions();
        $reportChannelDimension = AIConversationVariantDimension::of(
            self::DIMENSION_REPORT_CHANNEL,
            [AIConversationSchedule::REPORT_CHANNEL_EMAIL, AIConversationSchedule::REPORT_CHANNEL_CHAT]
        );
        $dimensions->add($reportChannelDimension);
        return $dimensions;
    }

    public function resolveVariants(AIConversation $conversation, ?AIConversationVariants $previous = null, ?array $onlyDimensions = null): AIConversationVariants
    {
        $variants = new AIConversationVariants();
        $reportChannelDimension = $this->getVariantDimensions()->getByName(self::DIMENSION_REPORT_CHANNEL);
        $reportChannel = isset($conversation->reportChannel) ? strtoupper(trim((string)$conversation->reportChannel)) : '';
        $reportChannelVariant = $reportChannelDimension !== null && $reportChannelDimension->allowsValue($reportChannel)
            ? AIConversationVariant::decided(self::DIMENSION_REPORT_CHANNEL, $reportChannel, AIConversationVariant::SOURCE_RECORD)
            : AIConversationVariant::unknown(self::DIMENSION_REPORT_CHANNEL);
        $variants->put($reportChannelVariant);
        return $variants;
    }
}
