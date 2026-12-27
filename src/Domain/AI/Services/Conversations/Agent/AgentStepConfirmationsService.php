<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Listeners\Conversations\AIConversationTurnStartListener;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;

/**
 * The owner's click on one step. When a tool needs the owner's
 * confirmation in an attended chat, the consent step stores exactly the call — tool, package, arguments, their hash —
 * and the tool writes an {@see OwnerStepConfirmationConversationWidget} into the chat; the call itself changes nothing.
 * The owner's click runs the STORED step once: a compare-and-set moves the row from OPEN to RUNNING, the hash is checked
 * against the stored arguments and the one the click sent, and the tool runs through its own package as a direct call
 * of the owner ({@see AgentToolCallProvenance::forDirectCallWithoutAgent()}, carrying the row's id). The outcome reaches
 * the conversation as a platform signal (`STEP_CONFIRMATION`) and the agent continues. The decision model no longer
 * reads a "yes" from the chat; it stays for the phone line, where no button can be shown.
 *
 * Bundles: a step whose consent request carries a `bundleKey` joins the open step of the same key asked in the same
 * turn (the head) as one more step of ONE card ({@see openForStep()}, at most {@see MAXIMUM_STEPS_PER_BUNDLE}); it
 * writes no widget of its own. The owner reads the list ({@see findStepsOfBundle()}, {@see AgentStepConfirmation::computeBundleHash()}),
 * and the click on the head runs every step of the list ({@see execute()} with the list's hash: a step that joined after
 * the owner read it answers 409) after one all-or-nothing claim ({@see claimAllOpenSteps()}); each step runs through
 * {@see runStoredStep()} with its own outcome; one signal lists all outcomes. A discard of the head discards the list.
 *
 * Steps that end without running while nobody clicks them (EXPIRED: the reaper's sweep, the owner's read of a step past
 * its expiry, or the turn start itself) are told to the agent at the start of the next turn of their conversation
 * ({@see beforeTurnStarts()}, a turn-start listener): one `STEP_CONFIRMATIONS_ENDED` signal that owes no work and wakes
 * nothing, so the model no longer acts only on the step's old result ("waits for the owner's click"). A told step
 * carries {@see EXPIRED_AND_TOLD_TEXT} as its outcome; an EXPIRED row without an outcome (also one written before this
 * notice existed) is told once, when its tool call is in the turn's context.
 *
 * @method AgentStepConfirmation|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentStepConfirmations findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 */
class AgentStepConfirmationsService extends EntitiesService implements AIConversationTurnStartListener
{
    /** @var string The answer to a click on a step of a private conversation whose key is not available now */
    public const string CONVERSATION_LOCKED_TEXT = 'This conversation is locked right now; the step can run once it is unlocked.';

    use AITraceLogTrait;

    public const string DEFAULT_ENTITY_CLASS = AgentStepConfirmation::class;

    /** @var int Characters of a step's result kept on the row and handed to the agent */
    public const int RESULT_EXCERPT_CHARS = 1500;

    public const string SIGNAL_EXECUTED = 'The owner (account %d) clicked "Run" on step #%d (%s). It was carried out exactly as stored. Its result: %s — Continue the task; do not repeat the step.';
    public const string SIGNAL_FAILED = 'The owner (account %d) clicked "Run" on step #%d (%s), but carrying it out failed: %s — Tell the owner briefly; do not retry on your own.';
    public const string SIGNAL_DISCARDED = 'The owner (account %d) DISCARDED step #%d (%s). It was NOT carried out. Continue without it, or ask the owner what to do instead.';
    public const string SIGNAL_CHANGED = 'The owner (account %d) clicked "Run" on step #%d (%s), but the step now reads differently (%s — %s), so it was NOT carried out. Call the tool again with the same arguments: the owner gets the step as it reads now.';

    /**
     * @var string The signals of a step the owner's typed message confirmed (`typedAgreementAlsoConfirms`): the same
     *     placeholders as {@see SIGNAL_EXECUTED}, {@see SIGNAL_FAILED} and {@see SIGNAL_CHANGED}
     */
    public const string SIGNAL_EXECUTED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat. It was carried out exactly as stored. Its result: %s — Continue the task; do not repeat the step.';
    public const string SIGNAL_FAILED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat, but carrying it out failed: %s — Tell the owner briefly; do not retry on your own.';
    public const string SIGNAL_CHANGED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat, but the step now reads differently (%s — %s), so it was NOT carried out. Call the tool again with the same arguments: the owner gets the step as it reads now.';

    /**
     * @var string The signal when the owner's message was not taken as confirming the one waiting step (`%d` = its id,
     *     `%s` = its target line)
     */
    public const string SIGNAL_NOT_CONFIRMED_BY_MESSAGE = 'The owner\'s last message was NOT taken as confirming step #%d (%s): nothing was carried out, and the step still waits for the click on its widget. If the owner asked for a change (another sender, recipient, text, amount, date or status), call the tool again NOW, in this turn, with the changed arguments: the changed step replaces the waiting one and the owner gets it to confirm — an earlier "do not call this tool again in this turn" held only for the turn it was said in. If the owner asked something, answer it. Never say that the step ran.';

    /**
     * @var string The signal when the owner wrote while several steps wait (`%d` = their number, `%s` = one
     *     {@see WAITING_STEP_LINE} each): a message never runs one of them
     */
    public const string SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE = 'The owner\'s last message confirmed none of the %d steps that wait for a click (%s): with more than one step waiting, a message never runs one; each runs only by the click on its widget. Nothing was carried out. Never say that a step ran; tell the owner which steps wait when it helps.';

    /** @var string The line of one waiting step in {@see SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE}: id, tool, target */
    public const string WAITING_STEP_LINE = '#%d %s (%s)';

    /**
     * @var int The longest owner message (characters) read as a typed agreement: an agreement is short; a longer message
     *     (pasted mail or ticket text, a quote) never confirms a step
     */
    public const int MAXIMUM_TYPED_AGREEMENT_CHARACTERS = 300;

    /**
     * Why the owner's typed message was not judged as an agreement to a waiting step: the payload key `skipReason` of
     * the turn event the turn start writes then ({@see recordTypedAgreementSkipped()}: kind `decision`, site
     * `ownerConsent`, action kind {@see OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND}). Written only while a step
     * waits and only for a turn the owner's own message started; the setting off, a turn a signal started and a resumed
     * turn of a message already answered write a trace line instead (the agent trace, `DEV_AI_AGENT_TRACE_ENABLED`;
     * {@see TYPED_AGREEMENT_SKIP_SETTING_OFF}, {@see TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE},
     * {@see TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED}): with the feature off nothing is read. A decision that ran (also one that failed: site off, no live
     * owner, an error) writes its own event with its `failure`.
     */
    public const string TYPED_AGREEMENT_SKIP_SETTING_OFF = 'settingOff';
    public const string TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE = 'notOwnerMessage';
    public const string TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED = 'ownerMessageAlreadyAnswered';
    public const string TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_EMPTY = 'ownerMessageEmpty';
    public const string TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG = 'ownerMessageTooLong';
    public const string TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM = 'ownerMessageWrittenByPlatform';
    public const string TYPED_AGREEMENT_SKIP_VOICE_TRANSCRIPT = 'ownerMessageVoiceTranscript';
    public const string TYPED_AGREEMENT_SKIP_SECURITY_FILTERED = 'ownerMessageSecurityFiltered';
    public const string TYPED_AGREEMENT_SKIP_CONVERSATION_NOT_OPEN = 'conversationNotOpenToTypedAgreement';
    public const string TYPED_AGREEMENT_SKIP_SEVERAL_STEPS = 'severalStepsWait';
    public const string TYPED_AGREEMENT_SKIP_STEP_ROW_NOT_FOUND = 'stepRowNotFound';
    public const string TYPED_AGREEMENT_SKIP_STEP_AFTER_OWNER_MESSAGE = 'stepShownAfterOwnerMessage';
    public const string TYPED_AGREEMENT_SKIP_STEP_CONFIRMABLE_ONLY_BY_CLICK = 'stepConfirmableOnlyByClick';
    public const string TYPED_AGREEMENT_SKIP_STEP_ANSWERED_MEANWHILE = 'stepAnsweredMeanwhile';

    /** @var string The kind of a SIGNAL trace step of a step the owner's typed message confirmed ({@see isSignalTextOfStepConfirmedByMessage()}) */
    public const string TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE = 'step confirmed by message';

    /**
     * @var int|null The owner's message row that confirms the step the running {@see execute()} answers (a typed
     *     agreement, {@see executeConfirmedByTypedAgreement()}); null for a click. Set for that one call only.
     */
    protected ?int $confirmingOwnerMessageIndexOfRunningAnswer = null;

    /**
     * @var int|null The account id of the verified admin whose click the running {@see execute()} answers, while the
     *     admin operates the owner's session ({@see executeClickedByOperatingAdmin()}); null for every other answer. Set
     *     for that one call only; the call of the stored step carries it
     *     ({@see AgentToolCallProvenance::recordOwnerClickByAdmin()}).
     */
    protected ?int $adminAccountIdOfRunningClick = null;

    /** @var int The most steps one bundle holds; one more starts a new bundle (a new card) */
    public const int MAXIMUM_STEPS_PER_BUNDLE = 25;

    /** @var int Characters of each step's result in the signal of a bundle (the row keeps {@see RESULT_EXCERPT_CHARS}) */
    public const int BUNDLE_SIGNAL_RESULT_CHARS = 300;

    public const string SIGNAL_BUNDLE_EXECUTED = 'The owner (account %d) clicked "Run" on step #%d, a list of %d steps. Each step was carried out as stored, in order, with its own outcome: %s — Continue the task; do not repeat a step that ran. Tell the owner briefly about every step that failed or was not carried out; do not retry those on your own.';
    public const string SIGNAL_BUNDLE_DISCARDED = 'The owner (account %d) DISCARDED step #%d, a list of %d steps: %s. None of them was carried out. Continue without them, or ask the owner what to do instead.';

    /** @var string The outcome line of a step that joined a list after the owner read it: it never runs with that click */
    public const string JOINED_AFTER_REVIEW_TEXT = 'It joined the list after the owner read it, so it was NOT carried out; call the tool again for it if it is still needed.';

    /**
     * @var string The outcome of an OPEN step of a list that a newer step for the same tool and target replaced (`%d` =
     *     the newer step's id): it never runs and leaves the list ({@see findStepsOfBundle()})
     */
    public const string REPLACED_IN_BUNDLE_TEXT = 'NOT carried out: replaced in its list by step #%d, a newer step for the same target.';

    /** @var string 409 of a click whose list differs from the one the owner read */
    public const string BUNDLE_CHANGED_TEXT = 'The list of steps changed since it was shown; review it again before running it.';

    /** @var string 409 of a click without the list's hash on a list of several steps (a client that shows one step only) */
    public const string BUNDLE_HASH_MISSING_TEXT = 'This step runs as a list of several steps, and this client did not show the list; update the client to review and run it.';

    /** @var string What the owner and the agent read when carrying out a step failed in our code (the error itself is logged) */
    public const string INTERNAL_FAILURE_TEXT = 'Carrying out the step failed with an internal error; it was reported.';

    /** @var string The outcome of a step whose run stopped without a result (the worker or the request died during it) */
    public const string RUN_INTERRUPTED_TEXT = 'The run of this step stopped without a result; check whether it took effect before running it again.';

    /**
     * @var string The outcome of an EXPIRED step once the agent was told ({@see beforeTurnStarts()}); an EXPIRED row
     *     without an outcome was not told yet
     */
    public const string EXPIRED_AND_TOLD_TEXT = 'NOT carried out: the step expired before the owner clicked it.';

    /**
     * @var string The signal of the steps that no longer wait (`%s` = one line per step): what the model reads at the
     *     start of the next turn instead of only the step's old result
     */
    public const string SIGNAL_STEPS_ENDED = 'These stored steps no longer wait for the owner\'s click, and their widgets can no longer be clicked: %s. Nothing of them was done. Never tell the owner that they wait in the chat or that they cannot be asked again. If the owner still wants one of them, call its tool again with the arguments it needs now: under the current settings it either runs directly or shows a new widget to click.';

    /** @var string The line of one step in {@see SIGNAL_STEPS_ENDED}: id, tool, target, status */
    public const string ENDED_STEP_LINE = '#%d %s (%s): %s';

    /** @var int The most steps one signal of {@see SIGNAL_STEPS_ENDED} names; further ones are told at the next turn */
    public const int MAXIMUM_STEPS_PER_ENDED_SIGNAL = 25;

    /**
     * @var string The note of the waiting steps the model reads with every model call while steps wait
     *     ({@see buildWaitingStepsNote()}; `%s` = one {@see AgentStepConfirmation::WAITING_STEP_SHORT_LINE} per step)
     */
    public const string WAITING_STEPS_NOTE = 'Steps of this conversation that wait for the owner\'s click on their widget (nothing of them ran):' . "\n%s\n"
        . 'To show one of them again (the owner cannot find or click its widget, or asks to see it): show_owner_step with {"step": <number>} — '
        . 'never call its tool again for it, also not with changed arguments. A step runs only on the owner\'s click; you then get its result as a message.';

    /** @var string The suffix of a waiting step that is listed on the card of another step (`%d` = that step's number) */
    public const string WAITING_STEP_IN_LIST_SUFFIX = ' — on the card of step #%d';

    /** @var string The line under the listed steps when more wait (`%d` = how many more) */
    public const string WAITING_STEPS_NOTE_MORE_LINE = "\n" . '… and %d more.';

    /** @var int The most steps {@see WAITING_STEPS_NOTE} lists */
    public const int MAXIMUM_STEPS_PER_WAITING_STEPS_NOTE = 10;

    /**
     * Stores the step of a call that needs the owner's click and writes its widget into the chat. The same step (same
     * hash) still open in the conversation is reused; an older open step of the same tool for the same target (the
     * request's `targetKey`) there is SUPERSEDED (only the newest version of a step can run), unless it belongs to a
     * bundle (its card may list other steps); open steps of the same tool for other targets stay open.
     *
     * A request with a `bundleKey` joins the open head of the same key asked in the same turn (the owner message that
     * started it) while that bundle holds fewer than {@see MAXIMUM_STEPS_PER_BUNDLE} steps: the new row is a member
     * ({@see AgentStepConfirmation::$bundleStepConfirmationId}) and expires with the head. Otherwise the new row heads a
     * new bundle. A call without a turn (no owner message) is not bundled. Inside the list the same rule holds: an OPEN
     * step of the list for the same tool and target is replaced by the new one ({@see replaceOpenStepsOfTheSameTargetInBundle()}).
     *
     * The returned step is the one the caller shows: a member, or a head (also a member that took over the list of the
     * head it replaced).
     *
     * @return AgentStepConfirmation|null null when the call carries no tool call, package or stored conversation
     */
    public function openForStep(AgentToolCallProvenance $callProvenance, AIConversation $conversation, OwnerConsentRequest $request): ?AgentStepConfirmation
    {
        $toolName = $callProvenance->toolName ?? ($request->toolName !== '' ? $request->toolName : null);
        if ($toolName === null || $callProvenance->toolPackageClass === null || !isset($conversation->id)) {
            return null;
        }
        $toolArguments = $callProvenance->toolArguments ?? [];
        $contentHash = AgentStepConfirmation::computeContentHash($toolName, $toolArguments, (int)$conversation->id);
        $openStepConfirmation = $this->findOpenOfConversation((int)$conversation->id, $contentHash);
        if ($openStepConfirmation instanceof AgentStepConfirmation) {
            return $openStepConfirmation;
        }
        $this->supersedeOpenOfTarget((int)$conversation->id, $toolName, AgentStepConfirmation::keyHashForPrivateConversation((int)$conversation->id, mb_substr($request->targetKey, 0, 255)));
        $this->supersedeOpenStepAskedToChangeInThisTurn($callProvenance, (int)$conversation->id, $toolName, $contentHash);
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->accountId = isset($conversation->accountId) ? (int)$conversation->accountId : null;
        $agentStepConfirmation->aiConversationId = (int)$conversation->id;
        $agentStepConfirmation->toolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        $agentStepConfirmation->toolCallMessageIndex = $this->findToolCallMessageIndexOfCall($callProvenance, (int)$conversation->id, $agentStepConfirmation->toolCallId);
        $agentStepConfirmation->toolName = mb_substr($toolName, 0, 120);
        $agentStepConfirmation->toolPackageClass = $callProvenance->toolPackageClass;
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode($toolArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $agentStepConfirmation->contentHash = $contentHash;
        static::applyRequestLines($agentStepConfirmation, $request);
        $agentStepConfirmation->preview = $request->stepPreview;
        // a private conversation stores the keyed hash of the target key, never the key (it may name the target)
        $agentStepConfirmation->targetKey = AgentStepConfirmation::keyHashForPrivateConversation((int)$conversation->id, mb_substr($request->targetKey, 0, 255));
        $agentStepConfirmation->linesHash = AgentStepConfirmation::computeLinesHash($request, (int)$conversation->id);
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+' . max(1, OwnerConsentSettings::current()->stepConfirmationOpenHours) . ' hours');
        if ($request->confirmsInDirectMessage) {
            $agentStepConfirmation->chatCard = AgentStepChatCard::pendingDirectMessage();
        }
        $this->applyBundle($agentStepConfirmation, $callProvenance, $request);
        $this->persist($agentStepConfirmation);
        $this->replaceOpenStepsOfTheSameTargetInBundle($agentStepConfirmation);
        return $agentStepConfirmation;
    }

    /**
     * A new member of a list replaces every OPEN step of the same list for the same tool and target (the target key
     * compared by the database under the column's collation, as {@see supersedeOpenOfTarget()} compares it): the older
     * step is SUPERSEDED with {@see REPLACED_IN_BUNDLE_TEXT} and leaves the list, so the list's hash changes and a click
     * with the hash read before answers 409. A replaced head hands its list to the new step
     * ({@see takeOverListOfReplacedHead()}).
     */
    protected function replaceOpenStepsOfTheSameTargetInBundle(AgentStepConfirmation $newStepConfirmation): void
    {
        if (!$newStepConfirmation->isBundleMember() || !isset($newStepConfirmation->id)) {
            return;
        }
        $headId = (int)$newStepConfirmation->bundleStepConfirmationId;
        $replacedHead = null;
        $openStepsOfTarget = $this->findOpenStepsOfTarget(
            (int)$newStepConfirmation->aiConversationId,
            (string)$newStepConfirmation->toolName,
            (string)$newStepConfirmation->targetKey
        );
        foreach ($openStepsOfTarget->getElements() as $openStepConfirmation) {
            if ((int)$openStepConfirmation->id === (int)$newStepConfirmation->id || ($openStepConfirmation->bundleKey ?? null) === null
                || $openStepConfirmation->getBundleHeadStepConfirmationId() !== $headId
            ) {
                continue;
            }
            if ($openStepConfirmation->isBundleHead()) {
                $replacedHead = $openStepConfirmation;
                continue;
            }
            $this->markReplacedInBundle($openStepConfirmation, $newStepConfirmation);
        }
        if ($replacedHead !== null) {
            $this->takeOverListOfReplacedHead($replacedHead, $newStepConfirmation);
        }
    }

    /** The OPEN step leaves its list for a newer one; false when it was answered meanwhile (it stays as it is) */
    protected function markReplacedInBundle(AgentStepConfirmation $replacedStepConfirmation, AgentStepConfirmation $newStepConfirmation): bool
    {
        if (!$this->claimOpen($replacedStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, null)) {
            return false;
        }
        $this->markOutcome($replacedStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, sprintf(static::REPLACED_IN_BUNDLE_TEXT, (int)$newStepConfirmation->id));
        return true;
    }

    /**
     * The head itself was replaced: the new step becomes the head of the list (its card is written by the caller), keeps
     * the list's expiry, and every OPEN member of the old head moves to it. The old head's card lists only the old head,
     * SUPERSEDED; a click on it answers 409. When the owner answered the old list meanwhile the new step stays a member
     * of it, and the click supersedes it as joined after review.
     */
    protected function takeOverListOfReplacedHead(AgentStepConfirmation $replacedHead, AgentStepConfirmation $newStepConfirmation): void
    {
        if (!$this->markReplacedInBundle($replacedHead, $newStepConfirmation)) {
            return;
        }
        $newStepConfirmation->bundleStepConfirmationId = null;
        $newStepConfirmation->expiresAt = $replacedHead->expiresAt ?? $newStepConfirmation->expiresAt;
        $newStepConfirmation->updatePartialIgnoringRights('bundleStepConfirmationId', 'expiresAt');
        foreach ($this->findOpenStepsOfConversation((int)$newStepConfirmation->aiConversationId)->getElements() as $openStepConfirmation) {
            if (($openStepConfirmation->bundleStepConfirmationId ?? null) === (int)$replacedHead->id) {
                $openStepConfirmation->bundleStepConfirmationId = (int)$newStepConfirmation->id;
                $openStepConfirmation->updatePartialIgnoringRights('bundleStepConfirmationId');
            }
        }
    }

    /** Whether the step left its list for a newer step of the same target ({@see REPLACED_IN_BUNDLE_TEXT}) */
    public static function isReplacedInBundle(AgentStepConfirmation $agentStepConfirmation): bool
    {
        return ($agentStepConfirmation->status ?? null) === AgentStepConfirmation::STATUS_SUPERSEDED
            && str_starts_with((string)($agentStepConfirmation->resultExcerpt ?? ''), strstr(static::REPLACED_IN_BUNDLE_TEXT, '%d', true));
    }

    /**
     * The step's bundle: a member of the open head of the same key and turn that still has room, else the head of a new
     * bundle; no bundle without a key or a turn.
     */
    protected function applyBundle(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void
    {
        $bundleKey = $request->bundleKey;
        $turnKey = static::findTurnKeyOfCall($callProvenance);
        if ($bundleKey === null || $bundleKey === '' || $turnKey === null) {
            return;
        }
        $agentStepConfirmation->bundleKey = $bundleKey;
        $agentStepConfirmation->bundleTurnKey = $turnKey;
        $bundleHead = $this->findOpenBundleHeadToJoin((int)$agentStepConfirmation->aiConversationId, $bundleKey, $turnKey);
        if ($bundleHead === null) {
            return;
        }
        $agentStepConfirmation->bundleStepConfirmationId = (int)$bundleHead->id;
        // the bundle expires as a whole: the member keeps the head's expiry
        $agentStepConfirmation->expiresAt = $bundleHead->expiresAt ?? $agentStepConfirmation->expiresAt;
    }

    /** The turn of a call: the owner message that started it; null without one (no bundle then) */
    public static function findTurnKeyOfCall(AgentToolCallProvenance $callProvenance): ?string
    {
        $sourceUserMessageId = $callProvenance->getSourceUserMessageId();
        return $sourceUserMessageId !== null ? 'message:' . $sourceUserMessageId : null;
    }

    /**
     * The newest open head of `$bundleKey` asked in `$turnKey` whose bundle holds fewer than
     * {@see MAXIMUM_STEPS_PER_BUNDLE} steps; null when none (a new bundle starts).
     */
    protected function findOpenBundleHeadToJoin(int $aiConversationId, string $bundleKey, string $turnKey): ?AgentStepConfirmation
    {
        $openStepConfirmations = $this->findOpenStepsOfConversation($aiConversationId);
        $openStepCountsByHeadId = [];
        foreach ($openStepConfirmations->getElements() as $openStepConfirmation) {
            $headId = $openStepConfirmation->getBundleHeadStepConfirmationId();
            if ($headId !== null && ($openStepConfirmation->bundleKey ?? null) !== null) {
                $openStepCountsByHeadId[$headId] = ($openStepCountsByHeadId[$headId] ?? 0) + 1;
            }
        }
        $bundleHead = null;
        foreach ($openStepConfirmations->getElements() as $openStepConfirmation) {
            if (!$openStepConfirmation->isBundleHead() || $openStepConfirmation->isExpired()
                || $openStepConfirmation->bundleKey !== $bundleKey || ($openStepConfirmation->bundleTurnKey ?? null) !== $turnKey
                || ($openStepCountsByHeadId[(int)$openStepConfirmation->id] ?? 1) >= static::MAXIMUM_STEPS_PER_BUNDLE
            ) {
                continue;
            }
            if ($bundleHead === null || (int)$openStepConfirmation->id > (int)$bundleHead->id) {
                $bundleHead = $openStepConfirmation;
            }
        }
        return $bundleHead;
    }

    /**
     * Whether an owner step of the conversation still waits for its click (OPEN and not expired), read without rights
     * (a platform check of the loop, never shown).
     */
    public function hasOpenStepsOfConversation(int $aiConversationId): bool
    {
        foreach ($this->findOpenStepsOfConversation($aiConversationId)->getElements() as $openStepConfirmation) {
            if ($openStepConfirmation->isOpen()) {
                return true;
            }
        }
        return false;
    }

    /** The OPEN steps of a conversation, read without rights (the service checked the owner) */
    protected function findOpenStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->orderBy("$alias.id", 'ASC');
            $openStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmations instanceof AgentStepConfirmations ? $openStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * The steps of the bundle a step belongs to, in order, the head first: the head and every row that joined it,
     * whatever their state, except a step a newer one of the same target replaced ({@see isReplacedInBundle()}). A
     * step without a bundle is a list of itself (also a replaced step, whose list is gone).
     */
    public function findStepsOfBundle(AgentStepConfirmation $agentStepConfirmation): AgentStepConfirmations
    {
        $bundleSteps = AgentStepConfirmations::newInstance();
        $headId = $agentStepConfirmation->getBundleHeadStepConfirmationId();
        if (($agentStepConfirmation->bundleKey ?? null) === null || $headId === null || !isset($agentStepConfirmation->aiConversationId)) {
            $bundleSteps->add($agentStepConfirmation);
            return $bundleSteps;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            // no lower id bound: a member that moved to the step that replaced its head has a lower id than its head
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', (int)$agentStepConfirmation->aiConversationId)
                ->orderBy("$alias.id", 'ASC');
            $candidateSteps = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $memberSteps = [];
        foreach ($candidateSteps?->getElements() ?? [] as $candidateStep) {
            if (static::isReplacedInBundle($candidateStep)) {
                continue;
            }
            if ((int)$candidateStep->id === $headId) {
                $bundleSteps->add($candidateStep);
            } elseif (($candidateStep->bundleStepConfirmationId ?? null) === $headId) {
                $memberSteps[] = $candidateStep;
            }
        }
        foreach ($memberSteps as $memberStep) {
            $bundleSteps->add($memberStep);
        }
        if ($bundleSteps->count() === 0) {
            $bundleSteps->add($agentStepConfirmation);
        }
        return $bundleSteps;
    }

    /**
     * The step's two lines: the English lines the model and the log read, and their text keys for the owner's screen
     * (null when the tool passed free lines: the screen then shows the English line).
     */
    public static function applyRequestLines(AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): void
    {
        $agentStepConfirmation->targetLine = $request->targetLine;
        $agentStepConfirmation->consequenceLine = $request->consequenceLine;
        $agentStepConfirmation->targetText = $request->targetText;
        $agentStepConfirmation->consequenceText = $request->consequenceText;
    }

    /**
     * Writes the generic step widget into the chat as the tool's row.
     *
     * @return bool whether the widget reached the chat
     * @deprecated since the proposal widgets: the consent step calls {@see showStepInChat()}, which writes the request's
     *     typed proposal when it has one; an override of this method is no longer asked
     */
    public function showInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget(
            $callProvenance,
            OwnerStepConfirmationConversationWidget::forStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash)
        );
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * Writes the step's widget into the chat as the tool's row: the request's typed proposal bound to the stored step
     * (an event to create, a contact change: {@see StepProposalConversationWidget}) when the tool gave one, else the
     * generic {@see OwnerStepConfirmationConversationWidget}. Both run and discard through the same port.
     *
     * @return bool whether the widget reached the chat
     */
    public function showStepInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget($callProvenance, $this->buildStepWidget($agentStepConfirmation, $request));
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * The widget that shows a stored step: a copy of the request's typed proposal bound to the step and its hash, or
     * the generic step confirmation.
     */
    public function buildStepWidget(AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): ConversationWidget
    {
        $stepProposalWidget = $request->getStepProposalWidget();
        if ($stepProposalWidget === null) {
            return OwnerStepConfirmationConversationWidget::forStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash);
        }
        return (clone $stepProposalWidget)->bindToStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash);
    }

    /**
     * The owner's click: runs the stored step once. Refused unless the clicking account owns the conversation, the
     * step is open and not expired, and the hash the click sent matches the stored step. The outcome reaches the chat as
     * a STEP_CONFIRMATION signal that resumes the conversation; with `$resumesConversation = false` the signal is
     * written and the caller drives the next turn itself (the evaluation runner's click).
     *
     * The head of a bundle runs its whole list ({@see executeBundle()}). `$bundleHash` is the hash of the list as the
     * owner read it ({@see AgentStepConfirmation::computeBundleHash()}); the click is refused with 409 when it differs
     * from the list as stored now (a step joined since), and — fail-closed — when a list of several steps is clicked
     * without it (a client that shows one step only: it would run steps the owner never saw). A single step runs
     * without it, as before. A member of a bundle is never clicked on its own (400).
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException|ConflictException
     */
    public function execute(int $aiConversationId, int $stepConfirmationId, string $contentHash, int $clickingAccountId, bool $resumesConversation = true, ?string $bundleHash = null): AgentStepConfirmation
    {
        // a private conversation whose key is not available now runs no step (it would run on its stored form)
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        try {
            $isConversationContentUnlocked = $aiConversationContentCodecService->isConversationContentUnlocked($aiConversationId);
        } catch (Throwable) {
            // the setting could not be read: the step's own hash check still refuses a step read in its stored form
            $isConversationContentUnlocked = true;
        }
        if (!$isConversationContentUnlocked) {
            throw new ConflictException(static::CONVERSATION_LOCKED_TEXT);
        }
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if ($agentStepConfirmation->isBundleMember()) {
            throw new BadRequestException('This step belongs to the list of step #' . $agentStepConfirmation->bundleStepConfirmationId . '; it runs only with that list.');
        }
        if (static::isReplacedInBundle($agentStepConfirmation)) {
            // the owner read a list whose step was replaced since: the list changed
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
        if ($agentStepConfirmation->contentHash !== $contentHash) {
            throw new BadRequestException('This step changed meanwhile; only the step shown in the chat can run.');
        }
        if (!$agentStepConfirmation->isOpen()) {
            throw new ForbiddenException('This step is no longer open (' . $agentStepConfirmation->status . ').');
        }
        $bundleSteps = $agentStepConfirmation->isBundleHead() ? $this->findStepsOfBundle($agentStepConfirmation) : null;
        if ($bundleSteps !== null) {
            $this->requireBundleHashOfClick($bundleSteps, $bundleHash);
            if ($bundleSteps->count() > 1) {
                return $this->executeBundle($agentStepConfirmation, $bundleSteps, $clickingAccountId, $resumesConversation);
            }
        }
        $label = $agentStepConfirmation->targetLine ?? '';
        // one click wins: a conditional UPDATE … WHERE status = OPEN; a double click or a retry changes no row
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_RUNNING, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $this->recordConfirmationChannelOfRunningAnswer($agentStepConfirmation);
        if ($bundleSteps !== null) {
            // a step that joined between the owner's read and the claim never runs with this click
            $this->supersedeStepsJoinedAfterReview($agentStepConfirmation, $bundleSteps);
        }
        $toolArguments = $agentStepConfirmation->getToolArguments();
        if (AgentStepConfirmation::computeContentHash($agentStepConfirmation->toolName ?? '', $toolArguments, isset($agentStepConfirmation->aiConversationId) ? (int)$agentStepConfirmation->aiConversationId : null) !== $agentStepConfirmation->contentHash) {
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, 'the stored step does not match its hash');
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, 'the stored step does not match its hash'), $resumesConversation);
            return $agentStepConfirmation;
        }
        $callProvenance = $this->buildStoredStepProvenance($agentStepConfirmation, $toolArguments);
        try {
            $toolResult = $this->runStoredStep($agentStepConfirmation, $toolArguments, $callProvenance);
        } catch (Throwable $executionFailure) {
            // a failure in our code, not the tool's answer: the owner and the agent read a plain sentence, the error
            // itself goes on to the application's error handling (logged there, the click answers with an error)
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, static::INTERNAL_FAILURE_TEXT);
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, static::INTERNAL_FAILURE_TEXT), $resumesConversation);
            throw $executionFailure;
        }
        $changedStepConsentRequest = $callProvenance->changedStepConsentRequest;
        if ($changedStepConsentRequest !== null) {
            // the tool describes the step differently now (the record changed since the owner saw it): nothing ran,
            // the agent calls the tool again and the owner gets the step as it reads now
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, $changedStepConsentRequest->targetLine . ' — ' . $changedStepConsentRequest->consequenceLine);
            $this->signalConversation($agentStepConfirmation, sprintf(
                $this->findAnswerSignalTemplate(static::SIGNAL_CHANGED),
                $clickingAccountId,
                $agentStepConfirmation->id,
                $label,
                $changedStepConsentRequest->targetLine,
                $changedStepConsentRequest->consequenceLine
            ), $resumesConversation);
            return $agentStepConfirmation;
        }
        if ($toolResult->isError) {
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, $toolResult->content);
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
            return $agentStepConfirmation;
        }
        $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_EXECUTED, $toolResult->content);
        $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_EXECUTED), $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The running answer of {@see execute()} is the owner's typed agreement ({@see executeConfirmedByTypedAgreement()}):
     * right after this call claimed the step, the step records it ({@see AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED}
     * and the owner's message row), so the card shows it as confirmed in the chat. A click records nothing (no channel).
     */
    protected function recordConfirmationChannelOfRunningAnswer(AgentStepConfirmation $agentStepConfirmation): void
    {
        if ($this->confirmingOwnerMessageIndexOfRunningAnswer === null) {
            return;
        }
        $agentStepConfirmation->confirmationChannel = AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED;
        $agentStepConfirmation->confirmingOwnerMessageIndex = $this->confirmingOwnerMessageIndexOfRunningAnswer;
        $agentStepConfirmation->updatePartialIgnoringRights('confirmationChannel', 'confirmingOwnerMessageIndex');
    }

    /** The signal template of the running answer: the click's, or its counterpart for the owner's typed agreement */
    protected function findAnswerSignalTemplate(string $clickSignalTemplate): string
    {
        if ($this->confirmingOwnerMessageIndexOfRunningAnswer === null) {
            return $clickSignalTemplate;
        }
        return match ($clickSignalTemplate) {
            static::SIGNAL_EXECUTED => static::SIGNAL_EXECUTED_BY_MESSAGE,
            static::SIGNAL_FAILED => static::SIGNAL_FAILED_BY_MESSAGE,
            static::SIGNAL_CHANGED => static::SIGNAL_CHANGED_BY_MESSAGE,
            default => $clickSignalTemplate,
        };
    }

    /**
     * Runs a stored step the owner's typed message confirmed, exactly as the owner's click would: {@see execute()} with
     * the step's own hash and its list's hash, as the conversation's owner, without a resume (the turn of that message
     * is starting). The same checks hold (the owner, OPEN and not expired, the hash, the compare-and-set, the lines the
     * tool builds now); the step records {@see AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED} and the message row.
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException|ConflictException
     */
    public function executeConfirmedByTypedAgreement(AgentStepConfirmation $agentStepConfirmation, int $ownerMessageIndex): AgentStepConfirmation
    {
        $this->confirmingOwnerMessageIndexOfRunningAnswer = $ownerMessageIndex;
        try {
            return $this->execute(
                (int)($agentStepConfirmation->aiConversationId ?? 0),
                (int)$agentStepConfirmation->id,
                (string)($agentStepConfirmation->contentHash ?? ''),
                (int)($agentStepConfirmation->accountId ?? 0),
                false,
                AgentStepConfirmation::computeBundleHash($this->findStepsOfBundle($agentStepConfirmation))
            );
        } finally {
            $this->confirmingOwnerMessageIndexOfRunningAnswer = null;
        }
    }

    /**
     * The click of a verified admin who operates the owner's session (an admin login or impersonation of the owner):
     * {@see execute()} with the same checks, and the call of the stored step names the admin, so the tool can tell
     * ({@see AgentToolCallProvenance::isCausedByAdmin()}). `$adminAccountId` is decided by the server from the
     * request's authentication ({@see AgentAdminOperatedOwnerInputService::findAdminAccountIdOperatingCurrentRequest()}),
     * never from a request field.
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException|ConflictException
     */
    public function executeClickedByOperatingAdmin(
        int $adminAccountId,
        int $aiConversationId,
        int $stepConfirmationId,
        string $contentHash,
        int $clickingAccountId,
        ?string $bundleHash = null
    ): AgentStepConfirmation {
        $this->adminAccountIdOfRunningClick = $adminAccountId > 0 ? $adminAccountId : null;
        try {
            return $this->execute($aiConversationId, $stepConfirmationId, $contentHash, $clickingAccountId, bundleHash: $bundleHash);
        } finally {
            $this->adminAccountIdOfRunningClick = null;
        }
    }

    /**
     * The list's hash of a click: required for a list of several steps (fail-closed for a client that shows one step
     * only), checked whenever it is sent.
     *
     * @throws ConflictException
     */
    protected function requireBundleHashOfClick(AgentStepConfirmations $bundleSteps, ?string $bundleHash): void
    {
        if ($bundleHash === null || $bundleHash === '') {
            if ($bundleSteps->count() > 1) {
                throw new ConflictException(static::BUNDLE_HASH_MISSING_TEXT);
            }
            return;
        }
        if (!hash_equals(AgentStepConfirmation::computeBundleHash($bundleSteps), $bundleHash)) {
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
    }

    /**
     * Runs every step of a bundle after one all-or-nothing claim: every step moves from OPEN to RUNNING in one
     * conditional UPDATE, or none does and the click is refused (no partial claim). Each step then runs through
     * {@see runStoredStep()} — its own call, its own record changes and worked records, its own outcome on its row; a
     * step that fails (in the tool or in our code) does not stop the others. One signal lists every outcome.
     *
     * @throws ForbiddenException
     */
    protected function executeBundle(AgentStepConfirmation $bundleHead, AgentStepConfirmations $bundleSteps, int $clickingAccountId, bool $resumesConversation): AgentStepConfirmation
    {
        if (!$this->claimAllOpenSteps($bundleSteps, AgentStepConfirmation::STATUS_RUNNING, $clickingAccountId)) {
            throw new ForbiddenException('This list of steps was answered meanwhile.');
        }
        $outcomeLines = [];
        foreach ($bundleSteps->getElements() as $bundleStep) {
            $this->runClaimedBundleStep($bundleStep);
            $outcomeLines[] = static::buildBundleOutcomeLine($bundleStep);
        }
        foreach ($this->supersedeStepsJoinedAfterReview($bundleHead, $bundleSteps)->getElements() as $lateStep) {
            $outcomeLines[] = static::buildBundleOutcomeLine($lateStep);
        }
        $this->signalConversation($bundleHead, sprintf(
            static::SIGNAL_BUNDLE_EXECUTED,
            $clickingAccountId,
            $bundleHead->id,
            $bundleSteps->count(),
            implode(' · ', $outcomeLines)
        ), $resumesConversation);
        return $bundleHead;
    }

    /** One claimed step of a bundle: run as stored, its outcome on its row; never throws */
    protected function runClaimedBundleStep(AgentStepConfirmation $bundleStep): void
    {
        $toolArguments = $bundleStep->getToolArguments();
        if (AgentStepConfirmation::computeContentHash($bundleStep->toolName ?? '', $toolArguments, isset($bundleStep->aiConversationId) ? (int)$bundleStep->aiConversationId : null) !== $bundleStep->contentHash) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_FAILED, 'the stored step does not match its hash');
            return;
        }
        $callProvenance = $this->buildStoredStepProvenance($bundleStep, $toolArguments);
        try {
            $toolResult = $this->runStoredStep($bundleStep, $toolArguments, $callProvenance);
        } catch (Throwable $executionFailure) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_FAILED, static::INTERNAL_FAILURE_TEXT);
            $this->logBundleStepFailure($bundleStep, $executionFailure);
            return;
        }
        $changedStepConsentRequest = $callProvenance->changedStepConsentRequest;
        if ($changedStepConsentRequest !== null) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, 'NOT carried out: the step now reads differently ('
                . $changedStepConsentRequest->targetLine . ' — ' . $changedStepConsentRequest->consequenceLine . '); call the tool again for it.');
            return;
        }
        $this->markOutcome($bundleStep, $toolResult->isError ? AgentStepConfirmation::STATUS_FAILED : AgentStepConfirmation::STATUS_EXECUTED, $toolResult->content);
    }

    /** A step of a bundle that failed in our code: into the issues log (the other steps go on) */
    protected function logBundleStepFailure(AgentStepConfirmation $bundleStep, Throwable $executionFailure): void
    {
        $context = ['stepConfirmationId' => $bundleStep->id ?? null, 'conversationId' => $bundleStep->aiConversationId ?? null, 'toolName' => $bundleStep->toolName ?? null];
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(new RuntimeException('A step of a confirmed list failed: ' . $executionFailure->getMessage(), 0, $executionFailure), LogLevel::ERROR, $context);
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->error('[StepConfirmation] a step of a confirmed list failed', $context + [
                'reason' => $executionFailure::class . ': ' . mb_substr($executionFailure->getMessage(), 0, 200),
                'issuesLogFailure' => mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        }
    }

    /** The line of one step in the signal of a bundle: id, target, status, the start of its result */
    public static function buildBundleOutcomeLine(AgentStepConfirmation $bundleStep): string
    {
        $resultExcerpt = trim((string)($bundleStep->resultExcerpt ?? ''));
        if (mb_strlen($resultExcerpt) > static::BUNDLE_SIGNAL_RESULT_CHARS) {
            $resultExcerpt = mb_substr($resultExcerpt, 0, static::BUNDLE_SIGNAL_RESULT_CHARS) . '…';
        }
        return '#' . ($bundleStep->id ?? 0) . ' (' . ($bundleStep->targetLine ?? '') . '): ' . $bundleStep->status
            . ($resultExcerpt !== '' ? ' — ' . $resultExcerpt : '');
    }

    /**
     * The steps that joined the bundle after the owner read it and are still open once the list was claimed: they
     * never run with this click; SUPERSEDED with {@see JOINED_AFTER_REVIEW_TEXT}.
     */
    protected function supersedeStepsJoinedAfterReview(AgentStepConfirmation $bundleHead, AgentStepConfirmations $reviewedSteps): AgentStepConfirmations
    {
        $reviewedIds = [];
        foreach ($reviewedSteps->getElements() as $reviewedStep) {
            $reviewedIds[(int)$reviewedStep->id] = true;
        }
        $lateSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findStepsOfBundle($bundleHead)->getElements() as $bundleStep) {
            if (!isset($reviewedIds[(int)$bundleStep->id]) && $bundleStep->status === AgentStepConfirmation::STATUS_OPEN
                && $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, null)
            ) {
                $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, static::JOINED_AFTER_REVIEW_TEXT);
                $lateSteps->add($bundleStep);
            }
        }
        return $lateSteps;
    }

    /**
     * The owner discards the step: it never runs. The head of a bundle discards every open step of its list, with one
     * signal. `$resumesConversation` as for {@see execute()}. A member of a bundle is never discarded on its own (400).
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException
     */
    public function discard(int $aiConversationId, int $stepConfirmationId, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if ($agentStepConfirmation->isBundleMember()) {
            throw new BadRequestException('This step belongs to the list of step #' . $agentStepConfirmation->bundleStepConfirmationId . '; it is discarded only with that list.');
        }
        if (static::isReplacedInBundle($agentStepConfirmation)) {
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_DISCARDED, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $discardedSteps = AgentStepConfirmations::newInstance();
        $discardedSteps->add($agentStepConfirmation);
        if ($agentStepConfirmation->isBundleHead()) {
            foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
                if ((int)$bundleStep->id !== (int)$agentStepConfirmation->id && $bundleStep->status === AgentStepConfirmation::STATUS_OPEN
                    && $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_DISCARDED, $clickingAccountId)
                ) {
                    $discardedSteps->add($bundleStep);
                }
            }
        }
        if ($discardedSteps->count() > 1) {
            $discardedLines = [];
            foreach ($discardedSteps->getElements() as $discardedStep) {
                $discardedLines[] = '#' . $discardedStep->id . ' (' . ($discardedStep->targetLine ?? '') . ')';
            }
            $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_BUNDLE_DISCARDED, $clickingAccountId, $agentStepConfirmation->id, $discardedSteps->count(), implode(' · ', $discardedLines)), $resumesConversation);
            return $agentStepConfirmation;
        }
        $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_DISCARDED, $clickingAccountId, $agentStepConfirmation->id, $agentStepConfirmation->targetLine ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The step as the owner reads it. An expired head expires its whole list.
     *
     * @throws ForbiddenException|NotFoundException
     */
    public function requireStepOfOwner(int $aiConversationId, int $stepConfirmationId, int $accountId): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->findIgnoringRights($stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation || ($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
            throw new NotFoundException('Step not found.');
        }
        $ownerAccountId = $agentStepConfirmation->accountId ?? null;
        if ($ownerAccountId === null || $ownerAccountId !== $accountId) {
            throw new ForbiddenException('Only the owner of the conversation runs its steps.');
        }
        if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()
            && $this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_EXPIRED, null) && $agentStepConfirmation->isBundleHead()
        ) {
            foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
                if ($bundleStep->status === AgentStepConfirmation::STATUS_OPEN) {
                    $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_EXPIRED, null);
                }
            }
        }
        if ($agentStepConfirmation->isRunningPastTimeout()) {
            $this->failInterruptedRun($agentStepConfirmation);
        }
        return $agentStepConfirmation;
    }

    /**
     * The call of the stored step: the owner's direct call (the click is the consent), naming the step, the
     * conversation it was asked in and the model's tool call that asked for it. So the consent step and the mandate
     * gate see that the owner confirmed exactly this call, and what the tool records about the call (an application's
     * handling notes, file changes) belongs to that conversation and that call. The conversation object itself stays
     * unset: no dialogue is read for a yes.
     *
     * @param array<array-key, mixed> $toolArguments
     */
    public function buildStoredStepProvenance(AgentStepConfirmation $agentStepConfirmation, array $toolArguments): AgentToolCallProvenance
    {
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($this->findAgentSpaceOfStep($agentStepConfirmation));
        $callProvenance->toolName = $agentStepConfirmation->toolName ?? null;
        $callProvenance->toolArguments = $toolArguments;
        $callProvenance->stepConfirmationId = (int)$agentStepConfirmation->id;
        $callProvenance->conversationId = $agentStepConfirmation->aiConversationId ?? null;
        // the run the step belongs to (a sub-agent's step belongs to its root) and the owner, without loading the
        // dialogue: the worked records of the click land on the same row as the held try
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        $callProvenance->rootConversationId = $conversation?->rootConversationId ?? ($agentStepConfirmation->aiConversationId ?? null);
        $callProvenance->conversationOwnerAccountId = $agentStepConfirmation->accountId ?? ($conversation?->accountId ?? null);
        $callProvenance->toolCallId = $agentStepConfirmation->toolCallId ?? null;
        // the click of a verified admin operating the owner's session (executeClickedByOperatingAdmin())
        if ($this->adminAccountIdOfRunningClick !== null) {
            $callProvenance->recordOwnerClickByAdmin($this->adminAccountIdOfRunningClick);
        }
        return $callProvenance;
    }

    /**
     * Runs the stored step through its own package with the call of {@see buildStoredStepProvenance()}.
     *
     * @param array<array-key, mixed> $toolArguments
     */
    protected function runStoredStep(AgentStepConfirmation $agentStepConfirmation, array $toolArguments, AgentToolCallProvenance $callProvenance): ToolResult
    {
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        // the click is the owner's consent: the step's records are worked on by the conversation and the call that
        // asked for it (the row held before counts the change now); owned rows are read before the step runs
        $storedToolCall = new ToolCall();
        $storedToolCall->name = $agentStepConfirmation->toolName ?? '';
        $storedToolCall->toolCallId = $agentStepConfirmation->toolCallId ?? '';
        $storedToolCall->arguments = $toolArguments;
        if (($agentStepConfirmation->toolPackageClass ?? '') !== '') {
            $callProvenance->toolPackageClass ??= $agentStepConfirmation->toolPackageClass;
        }
        /** @var AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService */
        $aIConversationWorkedSubjectsService = DDDService::instance()->getService(AIConversationWorkedSubjectsService::class);
        $aIConversationWorkedSubjectsService->readOwningSubjectsBeforeCall($storedToolCall, $callProvenance);
        // the records the step's write statements change (a step that fails after it wrote still binds its records)
        $recordChangeCapture = AgentToolCallRecordChangeCapture::start();
        $toolResult = null;
        try {
            $toolResult = $mCPToolExecutorService->execute(
                $agentStepConfirmation->toolName ?? '',
                $toolArguments,
                [$agentStepConfirmation->toolPackageClass ?? ''],
                ['stepConfirmationId' => $agentStepConfirmation->id, 'conversationId' => $agentStepConfirmation->aiConversationId ?? null],
                $callProvenance
            );
        } finally {
            $storedToolCall->recordChanges = $recordChangeCapture->stop();
            $aIConversationWorkedSubjectsService->recordWorkedSubjectsOfToolCall($storedToolCall, $toolResult, $callProvenance);
        }
        return $toolResult;
    }

    protected function findAgentSpaceOfStep(AgentStepConfirmation $agentStepConfirmation): ?AgentSpace
    {
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        if (!$conversation instanceof AIConversation) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $conversation->agentSpace ?? null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    /**
     * Moves an OPEN step to `$newStatus` with one conditional UPDATE and mirrors it on the entity.
     *
     * @return bool true when this call changed the row
     */
    public function claimOpen(AgentStepConfirmation $agentStepConfirmation, string $newStatus, ?int $answeringAccountId): bool
    {
        $answeredAt = new DateTime();
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
            . ' SET stepConfirmation.status = :newStatus, stepConfirmation.answeredByAccountId = :answeredByAccountId,'
            . ' stepConfirmation.answeredAt = :answeredAt'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'newStatus' => $newStatus, 'answeredByAccountId' => $answeringAccountId, 'answeredAt' => $answeredAt,
            'stepConfirmationId' => (int)$agentStepConfirmation->id, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return false;
        }
        $agentStepConfirmation->status = $newStatus;
        $agentStepConfirmation->answeredByAccountId = $answeringAccountId;
        $agentStepConfirmation->answeredAt = $answeredAt;
        return true;
    }

    /**
     * Moves every step of `$agentStepConfirmations` from OPEN to `$newStatus` in ONE conditional UPDATE inside a
     * transaction: when the UPDATE does not move every one of them (a step was answered, expired or superseded
     * meanwhile) it is rolled back and nothing moved. Mirrors the new state on the entities.
     *
     * @return bool true when this call moved every step
     */
    public function claimAllOpenSteps(AgentStepConfirmations $agentStepConfirmations, string $newStatus, ?int $answeringAccountId): bool
    {
        $stepIds = [];
        foreach ($agentStepConfirmations->getElements() as $agentStepConfirmation) {
            $stepIds[] = (int)$agentStepConfirmation->id;
        }
        if ($stepIds === []) {
            return false;
        }
        $answeredAt = new DateTime();
        $entityManager = EntityManagerFactory::getInstance();
        $connection = $entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $updateQuery = $entityManager->createQuery(
                'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
                . ' SET stepConfirmation.status = :newStatus, stepConfirmation.answeredByAccountId = :answeredByAccountId,'
                . ' stepConfirmation.answeredAt = :answeredAt'
                . ' WHERE stepConfirmation.id IN (:stepConfirmationIds) AND stepConfirmation.status = :openStatus'
            );
            $updateQuery->setParameters([
                'newStatus' => $newStatus, 'answeredByAccountId' => $answeringAccountId, 'answeredAt' => $answeredAt,
                'stepConfirmationIds' => $stepIds, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
            ]);
            if ((int)$updateQuery->execute() !== count(array_unique($stepIds))) {
                $connection->rollBack();
                return false;
            }
            $connection->commit();
        } catch (Throwable $claimFailure) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $claimFailure;
        }
        foreach ($agentStepConfirmations->getElements() as $agentStepConfirmation) {
            $agentStepConfirmation->status = $newStatus;
            $agentStepConfirmation->answeredByAccountId = $answeringAccountId;
            $agentStepConfirmation->answeredAt = $answeredAt;
        }
        return true;
    }

    /**
     * The sweep (the reaper, `app:agent:reap`): OPEN steps past their expiry become EXPIRED, RUNNING steps past
     * {@see AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES} become FAILED. A bundle expires as a whole: its members
     * carry the head's expiry ({@see applyBundle()}).
     *
     * @return int[] The number of expired and of failed steps
     */
    public function sweepSteps(): array
    {
        return [$this->expireOpenSteps(), $this->failInterruptedRuns()];
    }

    /** OPEN steps past their expiry become EXPIRED */
    public function expireOpenSteps(): int
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :expiredStatus'
            . ' WHERE stepConfirmation.status = :openStatus AND stepConfirmation.expiresAt IS NOT NULL AND stepConfirmation.expiresAt < :now'
        );
        $updateQuery->setParameters(['expiredStatus' => AgentStepConfirmation::STATUS_EXPIRED, 'openStatus' => AgentStepConfirmation::STATUS_OPEN, 'now' => new DateTime()]);
        return (int)$updateQuery->execute();
    }

    /**
     * RUNNING steps whose claim is older than the timeout become FAILED: their run stopped without a result. A step of
     * a private conversation gets no outcome text (its excerpt stays empty: no text is written in plain).
     */
    public function failInterruptedRuns(): int
    {
        $runningBefore = (new DateTime())->modify('-' . AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES . ' minutes');
        $failedSteps = 0;
        foreach ([true, false] as $updatesStepsOfOpenConversations) {
            $conversationCondition = DBAIConversations::buildConversationIdIsNotContentPrivateDqlCondition('stepConfirmation.aiConversationId');
            $updateQuery = EntityManagerFactory::getInstance()->createQuery(
                'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
                . ' SET stepConfirmation.status = :failedStatus, stepConfirmation.resultExcerpt = '
                . ($updatesStepsOfOpenConversations ? ':resultExcerpt' : 'NULL')
                . ' WHERE stepConfirmation.status = :runningStatus AND stepConfirmation.answeredAt < :runningBefore'
                . ' AND ' . ($updatesStepsOfOpenConversations ? $conversationCondition : 'NOT ' . $conversationCondition)
            );
            $parameters = [
                'failedStatus' => AgentStepConfirmation::STATUS_FAILED,
                'runningStatus' => AgentStepConfirmation::STATUS_RUNNING,
                'runningBefore' => $runningBefore,
            ];
            if ($updatesStepsOfOpenConversations) {
                $parameters['resultExcerpt'] = static::RUN_INTERRUPTED_TEXT;
            }
            $updateQuery->setParameters($parameters);
            $failedSteps += (int)$updateQuery->execute();
        }
        return $failedSteps;
    }

    /** One RUNNING step past the timeout, as the owner reads it: FAILED with the interruption as its outcome */
    protected function failInterruptedRun(AgentStepConfirmation $agentStepConfirmation): void
    {
        $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, static::RUN_INTERRUPTED_TEXT);
    }

    protected function findOpenOfConversation(int $aiConversationId, string $contentHash): ?AgentStepConfirmation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->andWhere("$alias.contentHash = :contentHash")->setParameter('contentHash', $contentHash)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
            $openStepConfirmation = $repository->find($queryBuilder, false)?->first();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmation instanceof AgentStepConfirmation && !$openStepConfirmation->isExpired() ? $openStepConfirmation : null;
    }

    /**
     * The open steps of the same tool for the same target become SUPERSEDED (a newer version of that step); steps of
     * the same tool for other targets (two tickets closed in one conversation) stay open, and so does a step of a bundle
     * (its card may list other steps; inside the list {@see replaceOpenStepsOfTheSameTargetInBundle()} applies the rule).
     * The target key is compared by the database ({@see findOpenStepsOfTarget()}).
     */
    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
        $supersededIds = [];
        foreach ($this->findOpenStepsOfTarget($aiConversationId, $toolName, $targetKey)->getElements() as $openStepConfirmation) {
            if (($openStepConfirmation->bundleKey ?? null) === null) {
                $supersededIds[] = (int)$openStepConfirmation->id;
            }
        }
        if ($supersededIds === []) {
            return;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :supersededStatus'
            . ' WHERE stepConfirmation.id IN (:stepConfirmationIds) AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'supersededStatus' => AgentStepConfirmation::STATUS_SUPERSEDED, 'stepConfirmationIds' => $supersededIds,
            'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        $updateQuery->execute();
    }

    /**
     * The changed step replaces the step the owner asked to change: when the owner's message of THIS owner turn was judged
     * NOT confirming the one waiting step ({@see SIGNAL_NOT_CONFIRMED_BY_MESSAGE}, a signal row at or after the newest
     * owner turn start of the call's loaded rows) and this call opens a step of the SAME tool with other arguments, that
     * waiting step is SUPERSEDED (compare-and-set on OPEN; never a step of a list). So a step whose target key changes
     * with its arguments (a send whose key is its content hash) does not stay clickable beside the changed one. Without
     * that signal in the loaded rows nothing changes ({@see supersedeOpenOfTarget()} still applies).
     */
    protected function supersedeOpenStepAskedToChangeInThisTurn(
        AgentToolCallProvenance $callProvenance,
        int $aiConversationId,
        string $toolName,
        string $contentHash
    ): void {
        $messages = $callProvenance->conversationMessages;
        $askedStepConfirmationId = $messages instanceof AIConversationMessages ? static::findStepIdAskedToChangeInThisOwnerTurn($messages) : null;
        if ($askedStepConfirmationId === null) {
            return;
        }
        $askedStep = $this->findStepOfConversation($aiConversationId, $askedStepConfirmationId);
        if (!$askedStep instanceof AgentStepConfirmation || !$askedStep->isOpen() || ($askedStep->toolName ?? null) !== mb_substr($toolName, 0, 120)
            || ($askedStep->bundleKey ?? null) !== null || ($askedStep->contentHash ?? null) === $contentHash
        ) {
            return;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :supersededStatus'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'supersededStatus' => AgentStepConfirmation::STATUS_SUPERSEDED, 'stepConfirmationId' => $askedStepConfirmationId,
            'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        $updateQuery->execute();
    }

    /**
     * The waiting step the owner's message of the newest owner turn of `$messages` was judged NOT to confirm (a
     * {@see SIGNAL_NOT_CONFIRMED_BY_MESSAGE} row at or after the turn start): the step a change in this turn is asked for.
     * Null without such a row in the loaded rows. Pure.
     */
    public static function findStepIdAskedToChangeInThisOwnerTurn(AIConversationMessages $messages): ?int
    {
        $ownerTurnStartIndex = $messages->getNewestOwnerTurnStartIndex();
        $notConfirmedSignal = $messages->findNewestSignalOfSources([StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value]);
        if ($ownerTurnStartIndex < 0 || $notConfirmedSignal === null || (int)($notConfirmedSignal->indexInConversation ?? -1) < $ownerTurnStartIndex) {
            return null;
        }
        return static::findStepIdOfNotConfirmedSignalText((string)($notConfirmedSignal->message ?? ''));
    }

    /**
     * The step number a {@see SIGNAL_NOT_CONFIRMED_BY_MESSAGE} text names (the single-step form), null for any other text.
     */
    public static function findStepIdOfNotConfirmedSignalText(string $signalText): ?int
    {
        // read after the apostrophe of "owner's" (the stored signal text is sanitized), from the words that name the step
        $stepNamingWords = strstr(strstr(static::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, 'NOT taken as confirming step #'), '%d', true);
        if ($stepNamingWords === false) {
            return null;
        }
        return preg_match('/' . preg_quote($stepNamingWords, '/') . '(\\d+)\\b/', $signalText, $stepIdMatch) === 1 ? (int)$stepIdMatch[1] : null;
    }

    /**
     * The OPEN steps of a conversation for one tool and target, read without rights. The target key (cut to the
     * column's 255 characters) is compared in SQL, so two keys the column's collation treats as equal (case, accents
     * under a case- and accent-insensitive collation) are the same target, as before bundling.
     */
    protected function findOpenStepsOfTarget(int $aiConversationId, string $toolName, string $targetKey): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.toolName = :toolName")->setParameter('toolName', $toolName)
                ->andWhere("$alias.targetKey = :targetKey")->setParameter('targetKey', mb_substr($targetKey, 0, 255))
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->orderBy("$alias.id", 'ASC');
            $openStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmations instanceof AgentStepConfirmations ? $openStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * One stored step of a conversation as it is stored, for a reader that only looks (an admin's inspection, the
     * transcript of a chat connection): read with the rights lifted, nothing claimed, expired or failed on the way (the
     * owner's read does that). Null when the step does not exist or belongs to another conversation.
     */
    public function findStepOfConversation(int $aiConversationId, int $stepConfirmationId): ?AgentStepConfirmation
    {
        $agentStepConfirmation = $this->findIgnoringRights($stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation || ($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
            return null;
        }
        return $agentStepConfirmation;
    }

    /** @var int How many of a conversation's newest steps a chat transcript reads to join its approval cards */
    public const int MAXIMUM_CHAT_CARD_STEPS = 200;

    /**
     * The newest steps of a conversation ({@see self::MAXIMUM_CHAT_CARD_STEPS}, newest first), read with the rights
     * lifted for a reader that only looks: the chat transcript reads them once and joins every approval card with its
     * step ({@see self::findStepOfChatCard()}).
     */
    public function findNewestStepsOfConversationIgnoringRights(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->orderBy("$alias.id", 'DESC')
                ->setMaxResults(static::MAXIMUM_CHAT_CARD_STEPS);
            $agentStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmations instanceof AgentStepConfirmations ? $agentStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * The step of a conversation whose approval card was posted as `$cardMessageId` on the connection (the chat
     * transcript joins a card row with its step), among `$newestStepsOfConversation` when the caller read them already
     * ({@see self::findNewestStepsOfConversationIgnoringRights()}), else read here; null when none.
     */
    public function findStepOfChatCard(
        int $aiConversationId,
        int $agentConnectionId,
        string $cardMessageId,
        ?AgentStepConfirmations $newestStepsOfConversation = null
    ): ?AgentStepConfirmation {
        if ($cardMessageId === '') {
            return null;
        }
        $newestStepsOfConversation ??= $this->findNewestStepsOfConversationIgnoringRights($aiConversationId);
        foreach ($newestStepsOfConversation->getElements() as $agentStepConfirmation) {
            if (($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
                continue;
            }
            $chatCard = $agentStepConfirmation->chatCard ?? null;
            if ($chatCard !== null && $chatCard->agentConnectionId === $agentConnectionId && $chatCard->messageId === $cardMessageId) {
                return $agentStepConfirmation;
            }
        }
        return null;
    }

    public function findIgnoringRights(int $stepConfirmationId): ?AgentStepConfirmation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentStepConfirmation = $this->find($stepConfirmationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmation instanceof AgentStepConfirmation ? $agentStepConfirmation : null;
    }

    /** The outcome of a run step on its row: the status and the first lines of the result */
    protected function markOutcome(AgentStepConfirmation $agentStepConfirmation, string $outcomeStatus, string $resultText): void
    {
        $agentStepConfirmation->status = $outcomeStatus;
        $agentStepConfirmation->resultExcerpt = mb_substr(trim(static::readResultText($resultText)), 0, static::RESULT_EXCERPT_CHARS);
        $agentStepConfirmation->updatePartialIgnoringRights('status', 'resultExcerpt');
    }

    /**
     * The text of a tool result as the owner reads it: the text items of an MCP response (`{"content":[{"type":"text",
     * "text":…}]}`) joined by blank lines; any other result (a plain text, an exception message) as it is.
     */
    public static function readResultText(string $resultText): string
    {
        $decodedResult = json_decode($resultText, true);
        if (!is_array($decodedResult) || !is_array($decodedResult['content'] ?? null)) {
            return $resultText;
        }
        $textItems = [];
        foreach ($decodedResult['content'] as $contentItem) {
            if (is_array($contentItem) && ($contentItem['type'] ?? null) === 'text' && is_string($contentItem['text'] ?? null)) {
                $textItems[] = $contentItem['text'];
            }
        }
        return $textItems === [] ? $resultText : implode("\n\n", $textItems);
    }

    /** The outcome reaches the conversation as a statement of the platform; the agent continues */
    protected function signalConversation(AgentStepConfirmation $agentStepConfirmation, string $signalText, bool $resumesConversation = true): void
    {
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        if (!$conversation instanceof AIConversation) {
            return;
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal($conversation, $signalText, static::getSignalSource(), resumesConversation: $resumesConversation);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $conversation = $aIConversationsService->find($aiConversationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    public static function getSignalSource(): string
    {
        return AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION;
    }

    /**
     * Whether a signal text of {@see getSignalSource()} is the outcome of a step the owner's typed message confirmed
     * ({@see SIGNAL_EXECUTED_BY_MESSAGE}, {@see SIGNAL_FAILED_BY_MESSAGE}, {@see SIGNAL_CHANGED_BY_MESSAGE}) rather than of
     * a click: the trace names it after the owner's message ({@see TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE}). The
     * signal shares the click's source, so the text tells them apart: its start up to the words after the step's
     * target line (the result that follows may be cut). Pure.
     */
    public static function isSignalTextOfStepConfirmedByMessage(string $signalText): bool
    {
        foreach ([static::SIGNAL_EXECUTED_BY_MESSAGE, static::SIGNAL_FAILED_BY_MESSAGE, static::SIGNAL_CHANGED_BY_MESSAGE] as $signalTemplate) {
            $templatePattern = '';
            $placeholderCount = 0;
            foreach (preg_split('/(%[ds])/', $signalTemplate, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $templatePart) {
                if ($templatePart === '%d' || $templatePart === '%s') {
                    $templatePattern .= $templatePart === '%d' ? '-?\d+' : '.*?';
                    $placeholderCount++;
                    continue;
                }
                $templatePattern .= preg_quote($templatePart, '/');
                if ($placeholderCount >= 3) {
                    // account, step, target line: the words after them tell a typed confirmation from a click
                    break;
                }
            }
            if (preg_match('/^' . $templatePattern . '/su', ltrim($signalText)) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether `$agentStepConfirmation` — the OPEN step {@see openForStep()} returned for this call — was stored by an
     * EARLIER call of the same owner turn with the same tool and arguments: then the call is a repeat, stores nothing and
     * writes no second widget (the first one is still shown and clickable). Not a repeat: a step this call stored, the
     * same tool call retried, and the same step asked again in a later owner turn (its widget is written again there).
     * The turn is read from the step's stored turn key (a step of a bundle), else from the row of the step's tool call
     * (at or after the newest owner turn start): in the loaded rows, else the row stored on the step
     * ({@see AgentStepConfirmation::$toolCallMessageIndex}) while the loaded rows hold the newest owner turn start (a
     * compacted conversation loads only the rows above its cover edge), else from the creation times of the step and of
     * the owner message that started this call.
     */
    public function isOpenStepAskedEarlierInTheSameOwnerTurn(
        AgentStepConfirmation $agentStepConfirmation,
        AgentToolCallProvenance $callProvenance,
        ?AIConversationMessages $messages = null
    ): bool {
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        $callToolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        if (!$agentStepConfirmation->isOpen() || $stepToolCallId === null || $stepToolCallId === $callToolCallId) {
            return false;
        }
        $turnKeyOfCall = static::findTurnKeyOfCall($callProvenance);
        if (($agentStepConfirmation->bundleTurnKey ?? null) !== null && $turnKeyOfCall !== null) {
            return $agentStepConfirmation->bundleTurnKey === $turnKeyOfCall;
        }
        $messages ??= $callProvenance->conversationMessages;
        $stepCallMessageIndex = $messages instanceof AIConversationMessages ? static::findMessageIndexOfToolCallId($messages, $stepToolCallId) : null;
        if ($stepCallMessageIndex !== null) {
            return $stepCallMessageIndex >= $messages->getNewestOwnerTurnStartIndex();
        }
        $storedStepCallMessageIndex = $agentStepConfirmation->toolCallMessageIndex ?? null;
        $newestOwnerTurnStartIndex = $messages instanceof AIConversationMessages ? $messages->getNewestOwnerTurnStartIndex() : -1;
        if ($storedStepCallMessageIndex !== null && $newestOwnerTurnStartIndex >= 0) {
            return $storedStepCallMessageIndex >= $newestOwnerTurnStartIndex;
        }
        $stepCreatedTime = $agentStepConfirmation->getCreatedTime();
        $turnStartTime = $callProvenance->sourceUserMessage?->getCreatedTime();
        return $stepCreatedTime !== null && $turnStartTime !== null && $stepCreatedTime >= $turnStartTime;
    }

    /**
     * Whether `$agentStepConfirmation` — the OPEN step {@see openForStep()} returned for this call — was stored, or last
     * shown again, by an EARLIER tool call (another call id): the step waited already when this call asked for it. False
     * for a step this call stored, for the same tool call retried, and when either side has no call id.
     */
    public function isOpenStepOfAnEarlierCall(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance): bool
    {
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        $callToolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        return $agentStepConfirmation->isOpen() && $stepToolCallId !== null && $callToolCallId !== null && $stepToolCallId !== $callToolCallId;
    }

    /**
     * Whether the widget of a waiting step asked in an EARLIER owner turn was already written again in THIS owner turn
     * ({@see showOpenStepAgain()}): for a step of a list, whether any open step of its list was (they share one card).
     * Read from the call id the re-show stored on the step (its row in the loaded rows at or after the newest owner turn
     * start; the row stored on the step while the loaded rows hold that turn start), else from the step's modification time against the owner message that started this call. A repeat of the
     * re-show in the same turn then stores nothing and writes no further widget.
     */
    public function isWaitingStepShownAgainInTheSameOwnerTurn(
        AgentStepConfirmation $agentStepConfirmation,
        AgentToolCallProvenance $callProvenance,
        ?AIConversationMessages $messages = null
    ): bool {
        $messages ??= $callProvenance->conversationMessages;
        $turnStartTime = $callProvenance->sourceUserMessage?->getCreatedTime();
        foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
            if (!$this->isOpenStepOfAnEarlierCall($bundleStep, $callProvenance)) {
                continue;
            }
            $shownCallMessageIndex = $messages instanceof AIConversationMessages
                ? static::findMessageIndexOfToolCallId($messages, (string)$bundleStep->toolCallId)
                : null;
            if ($shownCallMessageIndex === null && $messages instanceof AIConversationMessages && $messages->getNewestOwnerTurnStartIndex() >= 0) {
                // not loaded (a compacted conversation): the row of the newest card stored on the step
                $shownCallMessageIndex = $bundleStep->toolCallMessageIndex ?? null;
            }
            if ($shownCallMessageIndex !== null) {
                if ($shownCallMessageIndex >= $messages->getNewestOwnerTurnStartIndex()) {
                    return true;
                }
                continue;
            }
            $stepModifiedTime = $bundleStep->getModifiedTime();
            if ($stepModifiedTime !== null && $turnStartTime !== null && $stepModifiedTime >= $turnStartTime) {
                return true;
            }
        }
        return false;
    }

    /**
     * Writes the widget of a step that still waits (OPEN, not expired) into the chat again, for a call of a LATER owner
     * turn with the same tool and arguments: the SAME step — same id, same hash, nothing new stored, nothing superseded
     * — so the owner can click it in the newest reply. A single step or the head of a list gets its own widget again
     * ({@see showStepInChat()}); a member of a list gets the card of its head ({@see showBundleHeadInChat()}), which lists
     * it. The step then carries this call's id and the time of the re-show ({@see markShownAgain()}): a repeat in the same
     * turn is recognised, and the typed agreement and the turn start read the newest card. False when nothing was
     * written (the head of the list no longer waits, the widget did not reach the chat).
     */
    public function showOpenStepAgain(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        if ($agentStepConfirmation->isBundleMember()) {
            $bundleHead = $this->findIgnoringRights((int)$agentStepConfirmation->bundleStepConfirmationId);
            if (!$bundleHead instanceof AgentStepConfirmation || !$bundleHead->isOpen() || $bundleHead->isExpired()) {
                return false;
            }
            $isShownInChat = $this->showBundleHeadInChat($callProvenance, $bundleHead);
        } else {
            $isShownInChat = $this->showStepInChat($callProvenance, $agentStepConfirmation, $request);
        }
        if ($isShownInChat) {
            $this->markShownAgain($agentStepConfirmation, $callProvenance);
        }
        return $isShownInChat;
    }

    /**
     * Writes the generic card of the head of a list ({@see OwnerStepConfirmationConversationWidget}, which reads and lists
     * every step of the list) as the tool's row: a member of the list shown again in a later turn.
     *
     * @return bool whether the widget reached the chat
     */
    public function showBundleHeadInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $bundleHead): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget(
            $callProvenance,
            OwnerStepConfirmationConversationWidget::forStep((int)$bundleHead->id, (string)$bundleHead->contentHash)
        );
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * The agent asks to show a waiting step again by its NUMBER (the meta tool `show_owner_step`), without the stored
     * arguments it may no longer have (a compacted conversation): the widget of the SAME step is written into this reply
     * — the generic card {@see OwnerStepConfirmationConversationWidget}, which reads the stored step; for a member of a
     * list the card of its head, which lists it — and the step carries the call that showed it ({@see markShownAgain()}),
     * as when the same call is repeated ({@see showOpenStepAgain()}). Nothing is stored, superseded or run: a click on the
     * card runs the stored step exactly as before.
     *
     * Only a step of THIS conversation (a sub-agent and a conversation that is not stored have none), only while it waits
     * (OPEN, not expired, for a member: its head too), and once per owner turn: a step whose widget already stands in
     * this turn (stored in it, {@see isOpenStepAskedEarlierInTheSameOwnerTurn()}, or shown again in it,
     * {@see isWaitingStepShownAgainInTheSameOwnerTurn()}) is not written twice.
     *
     * @throws AgentRunClaimLostException
     */
    public function showWaitingStepOfConversationAgain(
        AIConversation $conversation,
        int $stepConfirmationId,
        AgentToolCallProvenance $callProvenance
    ): AgentStepShowAgainOutcome {
        if (!isset($conversation->id) || $conversation->isDelegation() || $stepConfirmationId <= 0) {
            return AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, $stepConfirmationId);
        }
        $agentStepConfirmation = $this->findStepOfConversation((int)$conversation->id, $stepConfirmationId);
        if ($agentStepConfirmation === null) {
            return AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, $stepConfirmationId);
        }
        $cardStep = $agentStepConfirmation;
        if ($agentStepConfirmation->isBundleMember()) {
            $cardStep = $this->findStepOfConversation((int)$conversation->id, (int)$agentStepConfirmation->bundleStepConfirmationId);
        }
        if (!$agentStepConfirmation->isOpen() || !$cardStep instanceof AgentStepConfirmation || !$cardStep->isOpen()) {
            return AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS, $stepConfirmationId, $agentStepConfirmation);
        }
        $messages = $callProvenance->conversationMessages;
        $agentStepShowAgainOutcome = AgentStepShowAgainOutcome::forOutcome(AgentStepShowAgainOutcome::OUTCOME_SHOWN, $stepConfirmationId, $agentStepConfirmation);
        $agentStepShowAgainOutcome->cardStepCount = $this->findStepsOfBundle($cardStep)->count();
        if ($this->isOpenStepAskedEarlierInTheSameOwnerTurn($agentStepConfirmation, $callProvenance, $messages)
            || $this->isWaitingStepShownAgainInTheSameOwnerTurn($agentStepConfirmation, $callProvenance, $messages)
        ) {
            $agentStepShowAgainOutcome->outcome = AgentStepShowAgainOutcome::OUTCOME_ALREADY_SHOWN_IN_THIS_TURN;
            return $agentStepShowAgainOutcome;
        }
        if (!$this->showBundleHeadInChat($callProvenance, $cardStep)) {
            $agentStepShowAgainOutcome->outcome = AgentStepShowAgainOutcome::OUTCOME_NOT_SHOWN_HERE;
            return $agentStepShowAgainOutcome;
        }
        $this->markShownAgain($agentStepConfirmation, $callProvenance);
        $this->aiTrace('turn.stepConfirmation.shownAgainByNumber', [
            'conversationId' => $conversation->id,
            'stepConfirmationId' => $stepConfirmationId,
            'cardStepConfirmationId' => (int)$cardStep->id,
        ]);
        return $agentStepShowAgainOutcome;
    }

    /**
     * Before a call of a tool stores a NEW step for the owner's click: the step of the same tool that still waits from
     * an EARLIER owner turn of this conversation and that this call would neither show again (same arguments: the
     * re-show) nor replace (same target outside a list, {@see supersedeOpenOfTarget()}; the step the owner asked to change
     * in this turn, {@see supersedeOpenStepAskedToChangeInThisTurn()}) — the newest such step. The
     * caller then stores nothing and names that step to the model ({@see OwnerConsentsService}): after a compaction the
     * model may no longer have the arguments it stored the step with and calls with slightly different ones, which would
     * put a second card for one action beside the first. Only the FIRST call of the tool in an owner turn is held: a
     * further call of the tool in the same turn (the model repeats the call after the notice, or asks another step of the
     * tool) stores its step as before; that is read from the loaded rows, so without rows that hold the owner turn nothing
     * is held. Null when nothing waits, for a call without a tool, package or stored conversation.
     */
    public function findEarlierWaitingStepOfSameToolToNameFirst(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        ?AIConversationMessages $messages = null
    ): ?AgentStepConfirmation {
        $toolName = $callProvenance->toolName ?? ($request->toolName !== '' ? $request->toolName : null);
        if ($toolName === null || $callProvenance->toolPackageClass === null || !isset($conversation->id) || $conversation->isDelegation()) {
            return null;
        }
        $messages ??= $callProvenance->conversationMessages;
        // the repeat that stores the step is told apart by the turn's rows: without them nothing is held
        if (!$messages instanceof AIConversationMessages || $messages->getNewestOwnerTurnStartIndex() < 0
            || $this->hasEarlierCallOfToolInTheSameOwnerTurn($toolName, $callProvenance, $messages)
        ) {
            return null;
        }
        $aiConversationId = (int)$conversation->id;
        $contentHash = AgentStepConfirmation::computeContentHash($toolName, $callProvenance->toolArguments ?? [], $aiConversationId);
        if ($this->findOpenOfConversation($aiConversationId, $contentHash) !== null) {
            return null;
        }
        $replacedStepIds = [];
        foreach ($this->findOpenStepsOfTarget($aiConversationId, $toolName, AgentStepConfirmation::keyHashForPrivateConversation($aiConversationId, mb_substr($request->targetKey, 0, 255)))->getElements() as $openStepOfTarget) {
            if (($openStepOfTarget->bundleKey ?? null) === null) {
                $replacedStepIds[] = (int)$openStepOfTarget->id;
            }
        }
        // the step the owner asked to change in this turn: the changed call replaces it, it holds nothing
        $stepIdAskedToChange = static::findStepIdAskedToChangeInThisOwnerTurn($messages);
        if ($stepIdAskedToChange !== null) {
            $replacedStepIds[] = $stepIdAskedToChange;
        }
        $callToolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        $earlierWaitingStep = null;
        foreach ($this->findOpenStepsOfConversation($aiConversationId)->getElements() as $openStepConfirmation) {
            if (($openStepConfirmation->toolName ?? null) !== $toolName || !$openStepConfirmation->isOpen()
                || in_array((int)$openStepConfirmation->id, $replacedStepIds, true)
                || ($callToolCallId !== null && ($openStepConfirmation->toolCallId ?? null) === $callToolCallId)
                || $this->isOpenStepAskedEarlierInTheSameOwnerTurn($openStepConfirmation, $callProvenance, $messages)
            ) {
                continue;
            }
            if ($earlierWaitingStep === null || (int)$openStepConfirmation->id > (int)$earlierWaitingStep->id) {
                $earlierWaitingStep = $openStepConfirmation;
            }
        }
        return $earlierWaitingStep;
    }

    /**
     * Whether the loaded rows hold a call of `$toolName` in the newest owner turn other than this call: the model then
     * already read what waits for this tool (or stored a step of it in this turn). False when the rows hold no owner turn.
     */
    protected function hasEarlierCallOfToolInTheSameOwnerTurn(string $toolName, AgentToolCallProvenance $callProvenance, AIConversationMessages $messages): bool
    {
        $newestOwnerTurnStartIndex = $messages->getNewestOwnerTurnStartIndex();
        if ($newestOwnerTurnStartIndex < 0) {
            return false;
        }
        $callToolCallId = $callProvenance->toolCallId;
        foreach ($messages->getElements() as $message) {
            $toolCall = $message->toolCall ?? null;
            if (!$toolCall instanceof ToolCall || !isset($message->indexInConversation) || (int)$message->indexInConversation < $newestOwnerTurnStartIndex) {
                continue;
            }
            if (($toolCall->name ?? null) === $toolName && ($toolCall->toolCallId ?? null) !== $callToolCallId) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the conversation has ever stored a step for the owner's click (any state): it opens the follow-up
     * `show_owner_step` ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps::GROUP_OWNER_STEPS}).
     * One read on the index of `aiConversationId`.
     */
    public function hasStepsOfConversation(int $aiConversationId): bool
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("$alias.id")
                ->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->setMaxResults(1);
            return $queryBuilder->getQuery()->getScalarResult() !== [];
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The note of the steps that wait for the owner's click in a conversation ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput::$waitingOwnerStepsNote}):
     * one line per OPEN, unexpired step ({@see AgentStepConfirmation::buildWaitingStepShortLine()}, a member of a list
     * names its list), at most {@see MAXIMUM_STEPS_PER_WAITING_STEPS_NOTE}, and how to show one again by its number.
     * Null when nothing waits. The lines carry the stored arguments in short, so the model knows which steps wait even
     * when it no longer sees the calls that stored them (a compacted conversation).
     */
    public function buildWaitingStepsNote(int $aiConversationId): ?string
    {
        $waitingStepLines = [];
        $waitingStepCount = 0;
        foreach ($this->findOpenStepsOfConversation($aiConversationId)->getElements() as $openStepConfirmation) {
            if (!$openStepConfirmation->isOpen()) {
                continue;
            }
            $waitingStepCount++;
            if (count($waitingStepLines) >= static::MAXIMUM_STEPS_PER_WAITING_STEPS_NOTE) {
                continue;
            }
            $waitingStepLines[] = $openStepConfirmation->buildWaitingStepShortLine()
                . ($openStepConfirmation->isBundleMember() ? sprintf(static::WAITING_STEP_IN_LIST_SUFFIX, (int)$openStepConfirmation->bundleStepConfirmationId) : '');
        }
        if ($waitingStepLines === []) {
            return null;
        }
        $moreStepsLine = $waitingStepCount > count($waitingStepLines) ? sprintf(static::WAITING_STEPS_NOTE_MORE_LINE, $waitingStepCount - count($waitingStepLines)) : '';
        return sprintf(static::WAITING_STEPS_NOTE, implode("\n", $waitingStepLines) . $moreStepsLine);
    }

    /**
     * Stores on a still OPEN step the call that showed it again, the row of that call (the NEWEST card,
     * {@see AgentStepConfirmation::$toolCallMessageIndex}, side key {@see DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY}
     * of `targetText`; removed when the row is not known yet, so the read by the new call id finds it) and the time
     * (`toolCallId`, `updated`) with one conditional UPDATE, mirrors them on the entity and forgets the row's cached
     * reads. Nothing else of the step changes: its hash, lines, expiry, list and the other side keys stay.
     */
    protected function markShownAgain(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance): void
    {
        if ($callProvenance->toolCallId === null || !isset($agentStepConfirmation->id)) {
            return;
        }
        $shownAgainAt = new DateTime();
        $toolCallId = mb_substr($callProvenance->toolCallId, 0, 120);
        $toolCallMessageIndex = $this->findToolCallMessageIndexOfCall($callProvenance, (int)($agentStepConfirmation->aiConversationId ?? 0), $toolCallId);
        // the slice of a private conversation passes the codec (it holds numbers only: they stay plain)
        $toolCallRowPatch = (string)json_encode($this->contentCodecService()->encodeJsonContent(
            (int)($agentStepConfirmation->aiConversationId ?? 0),
            [DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY => $toolCallMessageIndex !== null ? ['index' => $toolCallMessageIndex] : null],
            AIConversationContentFields::STEP_CONFIRMATION_TARGET_TEXT
        ));
        $targetTextUpdateSql = EntityManagerFactory::getDialect()->jsonUpdate("COALESCE(`targetText`, '{}')")->mergePatch(':toolCallRowPatch')->toSql();
        $updatedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAgentStepConfirmationModel::getTableName() . '`'
            . ' SET `toolCallId` = :toolCallId, `updated` = :shownAgainAt, `targetText` = ' . $targetTextUpdateSql
            . ' WHERE `id` = :stepConfirmationId AND `status` = :openStatus',
            [
                'toolCallId' => $toolCallId, 'shownAgainAt' => $shownAgainAt->format('Y-m-d H:i:s'), 'toolCallRowPatch' => $toolCallRowPatch,
                'stepConfirmationId' => (int)$agentStepConfirmation->id, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
            ]
        );
        if ($updatedRows !== 1) {
            return;
        }
        DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentStepConfirmation::class, (int)$agentStepConfirmation->id);
        $agentStepConfirmation->toolCallId = $toolCallId;
        $agentStepConfirmation->toolCallMessageIndex = $toolCallMessageIndex;
        if (isset($agentStepConfirmation->changeHistory)) {
            $agentStepConfirmation->changeHistory->modifiedTime = $shownAgainAt;
        }
    }

    /** The index of the row that carries the tool call `$toolCallId` in the loaded rows; null when none does */
    protected static function findMessageIndexOfToolCallId(AIConversationMessages $messages, string $toolCallId): ?int
    {
        foreach ($messages->getElements() as $message) {
            $toolCall = $message->toolCall ?? null;
            if ($toolCall instanceof ToolCall && ($toolCall->toolCallId ?? null) === $toolCallId && isset($message->indexInConversation)) {
                return (int)$message->indexInConversation;
            }
        }
        return null;
    }

    /**
     * The row of the tool call a step is stored for, at the time it is stored: in the call's loaded rows, else the
     * assistant row that emitted the call when it carries it, else one read of the stored rows
     * ({@see AIConversationMessagesService::findIndexOfRowCarryingToolCallId()}). Null when none is known yet (the call's
     * row is not stored yet, or the read failed): the step is then resolved when it is read
     * ({@see findToolCallMessageIndexOfStep()}). Never throws: storing the step does not depend on it.
     */
    protected function findToolCallMessageIndexOfCall(AgentToolCallProvenance $callProvenance, int $aiConversationId, ?string $toolCallId): ?int
    {
        if ($toolCallId === null || $toolCallId === '') {
            return null;
        }
        $callMessages = $callProvenance->conversationMessages;
        $loadedIndex = $callMessages instanceof AIConversationMessages ? static::findMessageIndexOfToolCallId($callMessages, $toolCallId) : null;
        if ($loadedIndex !== null) {
            return $loadedIndex;
        }
        $originMessage = $callProvenance->toolCallOriginMessage;
        $originToolCall = $originMessage?->toolCall ?? null;
        if ($originToolCall instanceof ToolCall && ($originToolCall->toolCallId ?? null) === $toolCallId && isset($originMessage->indexInConversation)) {
            return (int)$originMessage->indexInConversation;
        }
        try {
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            return $aIConversationMessagesService->findIndexOfRowCarryingToolCallId($aiConversationId, $toolCallId);
        } catch (Throwable) {
            // resolved when the step is read
            return null;
        }
    }

    /**
     * The row of the step's tool call in its conversation — where its card stands — independent of the rows a turn has
     * loaded: the row stored on the step ({@see AgentStepConfirmation::$toolCallMessageIndex}), else the row in
     * `$messages`, else one bounded read of the stored rows by the step's tool call id (below `$beforeIndex` when given;
     * a step stored before the row was kept on it). A compacted conversation loads only the rows above its cover edge,
     * so a lookup in the loaded rows alone misses a card the owner saw long ago. Null when no row carries the call.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function findToolCallMessageIndexOfStep(AgentStepConfirmation $agentStepConfirmation, ?AIConversationMessages $messages = null, ?int $beforeIndex = null): ?int
    {
        $storedIndex = $agentStepConfirmation->toolCallMessageIndex ?? null;
        if ($storedIndex !== null) {
            return $storedIndex;
        }
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        if ($stepToolCallId === null || $stepToolCallId === '') {
            return null;
        }
        $loadedIndex = $messages instanceof AIConversationMessages ? static::findMessageIndexOfToolCallId($messages, $stepToolCallId) : null;
        if ($loadedIndex !== null) {
            return $loadedIndex;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService->findIndexOfRowCarryingToolCallId((int)($agentStepConfirmation->aiConversationId ?? 0), $stepToolCallId, $beforeIndex);
    }

    /**
     * The turn start of a conversation ({@see AIConversationTurnStartListener}): its OPEN steps past their expiry become
     * EXPIRED, and the EXPIRED steps the agent was not told about yet are told in ONE signal
     * ({@see SIGNAL_STEPS_ENDED}, source `STEP_CONFIRMATIONS_ENDED`, owes no work), so this turn's model reads that the
     * widgets can no longer be clicked and that it may call the tools again. Only steps whose tool call is in the
     * turn's context: in its loaded rows (the model still reads their old result), or below the compaction cover edge
     * (the model reads the cover's summary of them); without loaded rows every untold step. A transient
     * conversation and a sub-agent's conversation have no steps. True when the signal was written.
     */
    public function beforeTurnStarts(AIConversation $conversation): bool
    {
        if (!isset($conversation->id) || $conversation->isDelegation()) {
            return false;
        }
        $toldSteps = $this->claimUntoldExpiredStepsOfConversation($conversation);
        if ($toldSteps->count() > 0) {
            try {
                $this->signalEndedSteps($conversation, $toldSteps);
            } catch (Throwable $signalFailure) {
                // not told after all: the next turn start tells them
                $this->unmarkToldSteps($toldSteps);
                throw $signalFailure;
            }
        }
        return $this->answerOpenStepByTypedAgreementFailingSoftly($conversation) || $toldSteps->count() > 0;
    }

    /**
     * {@see answerOpenStepByTypedAgreement()} for the turn start: a failure in our code is logged and runs nothing (the
     * step keeps waiting for its click); a lost run claim still stops the turn.
     *
     * @throws AgentRunClaimLostException
     */
    protected function answerOpenStepByTypedAgreementFailingSoftly(AIConversation $conversation): bool
    {
        try {
            return $this->answerOpenStepByTypedAgreement($conversation);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $typedAgreementFailure) {
            $this->logTypedAgreementCheckFailure($conversation, $typedAgreementFailure);
            return false;
        }
    }

    /**
     * A typed agreement that could not be checked goes to the issues log (production sees it); the step keeps waiting for
     * its click. When the issues log itself fails, the application log gets the warning.
     */
    protected function logTypedAgreementCheckFailure(AIConversation $conversation, Throwable $typedAgreementFailure): void
    {
        $context = ['conversationId' => $conversation->id ?? null];
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(
                new RuntimeException('[StepConfirmation] the typed agreement could not be checked: ' . $typedAgreementFailure->getMessage(), 0, $typedAgreementFailure),
                LogLevel::WARNING,
                $context
            );
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->warning('[StepConfirmation] the typed agreement could not be checked', $context + [
                'reason' => $typedAgreementFailure::class . ': ' . mb_substr($typedAgreementFailure->getMessage(), 0, 200),
                'issuesLogFailure' => mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        }
    }

    /**
     * The owner's typed agreement (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`, default off): at the
     * start of the turn of the owner's new message, while steps of the conversation wait for their click, the PLATFORM
     * (never the chat model, which has no tool for it) decides whether that message confirms the waiting step.
     *
     * - Only the owner's own typed message that starts this turn counts ({@see findTypedAgreementOwnerRow()}); only in an
     *   attended chat the owner writes in ({@see isConversationOpenToTypedAgreement()}).
     * - Exactly ONE step waits: when it can be confirmed by a message ({@see isStepConfirmableByTypedAgreement()}: shown
     *   before the message, a list of one step, not a click-only step) the owner-consent decision judges the message
     *   ({@see OwnerConsentsService::decideTypedAgreementToStoredStep()}); above its threshold the stored step runs exactly
     *   as the click runs it ({@see executeConfirmedByTypedAgreement()}), below it nothing runs and the model is told
     *   ({@see SIGNAL_NOT_CONFIRMED_BY_MESSAGE}).
     * - Two or more steps wait: nothing runs, the model is told ({@see SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE}).
     * - The step's card is found by the row stored on the step, else by one read of its tool call's row
     *   ({@see findToolCallMessageIndexOfStep()}), never only in the loaded rows: a compacted conversation loads only the
     *   rows above its cover edge.
     * - While a step waits, every exit before the decision records its reason as a turn event
     *   ({@see recordTypedAgreementSkipped()}, `skipReason`); the decision records its own event.
     *
     * True when a row was written into the conversation (the step's outcome or the notice).
     *
     * @throws AgentRunClaimLostException
     */
    public function answerOpenStepByTypedAgreement(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return false;
        }
        if (!OwnerConsentSettings::current()->typedAgreementAlsoConfirms) {
            // the feature is off: no read, no event (a trace line on a run with the agent trace switched on)
            $this->aiTrace('stepConfirmation.typedAgreement.skipped', ['conversationId' => (int)$conversation->id, 'skipReason' => static::TYPED_AGREEMENT_SKIP_SETTING_OFF]);
            return false;
        }
        $ownerRowRejection = static::findTypedAgreementOwnerRowRejection($conversation);
        if (in_array($ownerRowRejection, [static::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE, static::TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED], true)) {
            // no new message of the owner starts this turn: nothing to judge, nothing to record
            $this->aiTrace('stepConfirmation.typedAgreement.skipped', ['conversationId' => (int)$conversation->id, 'skipReason' => $ownerRowRejection]);
            return false;
        }
        $waitingSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findOpenStepsOfConversation((int)$conversation->id)->getElements() as $openStepConfirmation) {
            if ($openStepConfirmation->isOpen()) {
                $waitingSteps->add($openStepConfirmation);
            }
        }
        if ($waitingSteps->count() === 0) {
            return false;
        }
        $messages = $conversation->messages ?? null;
        $ownerMessageIndex = $messages instanceof AIConversationMessages ? $messages->getNewestInitiatorMessageIndex() : null;
        if ($ownerRowRejection !== null) {
            $this->recordTypedAgreementSkipped($conversation, $ownerRowRejection, $waitingSteps, $ownerMessageIndex);
            return false;
        }
        $ownerRow = static::findTypedAgreementOwnerRow($conversation);
        if ($ownerRow === null) {
            return false;
        }
        $ownerMessageIndex = (int)$ownerRow->indexInConversation;
        if (!$this->isConversationOpenToTypedAgreement($conversation)) {
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_CONVERSATION_NOT_OPEN, $waitingSteps, $ownerMessageIndex);
            return false;
        }
        if ($waitingSteps->count() > 1) {
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_SEVERAL_STEPS, $waitingSteps, $ownerMessageIndex);
            $this->signalStepsNotConfirmedByMessage($conversation, $waitingSteps);
            return true;
        }
        $waitingStep = $waitingSteps->first();
        // independent of the loaded rows: a compacted conversation no longer loads the row of a card shown long ago
        $stepMessageIndex = $this->findToolCallMessageIndexOfStep($waitingStep, $messages instanceof AIConversationMessages ? $messages : null, $ownerMessageIndex);
        if ($stepMessageIndex === null) {
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_STEP_ROW_NOT_FOUND, $waitingSteps, $ownerMessageIndex);
            return false;
        }
        if ($stepMessageIndex >= $ownerMessageIndex) {
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_STEP_AFTER_OWNER_MESSAGE, $waitingSteps, $ownerMessageIndex, $stepMessageIndex);
            return false;
        }
        if (!$this->isStepConfirmableByTypedAgreement($waitingStep)) {
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_STEP_CONFIRMABLE_ONLY_BY_CLICK, $waitingSteps, $ownerMessageIndex, $stepMessageIndex);
            return false;
        }
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        $ownerConsentVerdict = $ownerConsentsService->decideTypedAgreementToStoredStep($conversation, $waitingStep, $stepMessageIndex, $ownerMessageIndex);
        if (!$ownerConsentVerdict->consented) {
            $this->signalStepsNotConfirmedByMessage($conversation, $waitingSteps);
            return true;
        }
        try {
            $this->executeConfirmedByTypedAgreement($waitingStep, $ownerMessageIndex);
        } catch (ForbiddenException|ConflictException|BadRequestException|NotFoundException) {
            // answered meanwhile (a click, the expiry): that answer wrote its own outcome
            $this->recordTypedAgreementSkipped($conversation, static::TYPED_AGREEMENT_SKIP_STEP_ANSWERED_MEANWHILE, $waitingSteps, $ownerMessageIndex, $stepMessageIndex);
            return false;
        }
        return true;
    }

    /**
     * Records why the owner's typed message was not judged although steps wait: one turn event (kind `decision`, site
     * `ownerConsent`, action kind {@see OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND}, payload `skipReason`, one of
     * the `TYPED_AGREEMENT_SKIP_*` constants), idempotent per turn and owner message, read by the trace's decisions and
     * the decision statistics ("Skip reasons"). Telemetry only: never fails the turn, except a lost run claim.
     *
     * @throws AgentRunClaimLostException
     */
    protected function recordTypedAgreementSkipped(
        AIConversation $conversation,
        string $skipReason,
        AgentStepConfirmations $waitingSteps,
        ?int $ownerMessageIndex,
        ?int $stepMessageIndex = null
    ): void {
        $waitingStep = $waitingSteps->count() === 1 ? $waitingSteps->first() : null;
        $this->aiTrace('stepConfirmation.typedAgreement.skipped', [
            'conversationId' => (int)$conversation->id, 'skipReason' => $skipReason, 'stepConfirmationId' => $waitingStep->id ?? null,
        ]);
        try {
            $messages = $conversation->messages ?? null;
            $event = AIConversationTurnEvent::newInstance();
            $event->aiConversationId = (int)$conversation->id;
            $event->initiatorMessageIndex = $messages instanceof AIConversationMessages ? $messages->getNewestInitiatorMessageIndex() : null;
            $event->evaluationMessageIndex = $ownerMessageIndex;
            $event->kind = AIConversationTurnEvent::KIND_DECISION;
            $event->site = AgentDecisionModelSettings::SITE_OWNER_CONSENT;
            // one event per reason and owner message: a resumed turn start of the same message writes no twin
            $event->subject = mb_substr(OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND . ' skipped: ' . $skipReason, 0, 180);
            $event->evalRun = isset($conversation->runSettings) ? ($conversation->runSettings->evalRun ?? null) : null;
            $event->setPayloadArray([
                'decidedBy' => 'skipped',
                'applied' => false,
                'consented' => false,
                'actionKind' => OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND,
                'skipReason' => $skipReason,
                'waitingSteps' => $waitingSteps->count(),
                'stepConfirmationId' => $waitingStep !== null ? (int)$waitingStep->id : null,
                'toolName' => $waitingStep->toolName ?? null,
                'targetLine' => $waitingStep !== null ? mb_substr((string)($waitingStep->targetLine ?? ''), 0, 200) : null,
                'stepMessageIndex' => $stepMessageIndex,
                'ownerMessageIndex' => $ownerMessageIndex,
            ]);
            /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
            $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
            $aIConversationTurnEventsService->recordEvent($event, isset($conversation->runToken) ? $conversation->runToken : null);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable) {
            // telemetry only
        }
    }

    /**
     * The owner's message a typed agreement may come from: the row that starts this turn (the conversation's newest turn
     * initiator) when it is the owner's own TEXT — not a signal, a delegation's task, a row the platform wrote in the
     * owner's name, a phone transcript or a row the injection screen filtered — non-empty, at most
     * {@see MAXIMUM_TYPED_AGREEMENT_CHARACTERS} long, and not answered yet (no row of the agent after it: a resumed turn
     * never reads the same message twice). Null otherwise ({@see findTypedAgreementOwnerRowRejection()} names why). Pure.
     */
    public static function findTypedAgreementOwnerRow(AIConversation $conversation): ?AIConversationMessage
    {
        if (static::findTypedAgreementOwnerRowRejection($conversation) !== null) {
            return null;
        }
        $initiatorIndex = $conversation->messages->getNewestInitiatorMessageIndex();
        foreach ($conversation->messages->getElements() as $row) {
            if (isset($row->indexInConversation) && (int)$row->indexInConversation === (int)$initiatorIndex) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Why the row that starts this turn is no owner message a typed agreement may come from
     * ({@see findTypedAgreementOwnerRow()}): one of the `TYPED_AGREEMENT_SKIP_*` constants of the owner's message
     * ({@see TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE} when no own text of the owner starts the turn,
     * {@see TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED} for a resumed turn), null when it is one. Pure.
     */
    public static function findTypedAgreementOwnerRowRejection(AIConversation $conversation): ?string
    {
        $messages = $conversation->messages ?? null;
        if (!$messages instanceof AIConversationMessages || $messages->count() === 0) {
            return static::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE;
        }
        $initiatorIndex = $messages->getNewestInitiatorMessageIndex();
        if ($initiatorIndex === null) {
            return static::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE;
        }
        $ownerRow = null;
        foreach ($messages->getRowsSortedByIndex() as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex === null) {
                continue;
            }
            if ((int)$rowIndex === (int)$initiatorIndex) {
                $ownerRow = $row;
            } elseif ($ownerRow !== null && (int)$rowIndex > (int)$initiatorIndex && ($row->messageType ?? null) !== AIConversationMessage::MESSAGE_SIGNAL) {
                // the agent already answered this message (a resumed or repeated turn start)
                return static::TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED;
            }
        }
        if ($ownerRow === null || !$ownerRow->isOwnerText()) {
            return static::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE;
        }
        $ownerText = trim((string)($ownerRow->message ?? ''));
        if ($ownerText === '') {
            return static::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_EMPTY;
        }
        if (mb_strlen($ownerText) > static::MAXIMUM_TYPED_AGREEMENT_CHARACTERS) {
            return static::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG;
        }
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState !== null) {
            if (in_array((int)$initiatorIndex, $agentWorkingState->platformWrittenOwnerMessageIndexes, true)) {
                return static::TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM;
            }
            if (in_array((int)$initiatorIndex, $agentWorkingState->voiceTranscriptOwnerMessageIndexes, true)) {
                return static::TYPED_AGREEMENT_SKIP_VOICE_TRANSCRIPT;
            }
            if ($agentWorkingState->isOwnerMessageSecurityFiltered((int)$initiatorIndex)) {
                return static::TYPED_AGREEMENT_SKIP_SECURITY_FILTERED;
            }
        }
        return null;
    }

    /**
     * Hook: whether the owner's typed message may confirm a stored step in this conversation. Default: the root
     * conversation of a live owner's chat (a dialog, not a phone call or a run without the owner), not a purpose that
     * writes the owner's text itself, the owner not on the phone line, and not a conversation that answers in a chat
     * thread of a connection (there the approval card and its strict text answer decide, and other people write).
     */
    protected function isConversationOpenToTypedAgreement(AIConversation $conversation): bool
    {
        if ($conversation->isDelegation() || !$conversation->isUserPresentRun()
            || ($conversation->initiatorType ?? null) === AIConversation::INITIATOR_TYPE_PHONE_CALL
            || $conversation->findPurpose()?->usesSynthesizedOwnerText === true
        ) {
            return false;
        }
        $messages = $conversation->messages ?? null;
        if ($messages instanceof AIConversationMessages && $conversation->isOwnerOnThePhoneLine($messages->getElements())) {
            return false;
        }
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return !$agentConnectionChatStepCardsService->isConversationAnsweredInChatThread((int)$conversation->id);
    }

    /**
     * Hook: whether a typed message may confirm this waiting step. Never a step only the click on its card confirms (a
     * card in a chat thread or a direct message: {@see AgentStepConfirmation::$chatCard}, the request's
     * `confirmsInDirectMessage`), never a member of a list or the head of a list of several steps (one message, one step).
     */
    protected function isStepConfirmableByTypedAgreement(AgentStepConfirmation $agentStepConfirmation): bool
    {
        if (($agentStepConfirmation->chatCard ?? null) !== null || $agentStepConfirmation->isBundleMember()) {
            return false;
        }
        return !$agentStepConfirmation->isBundleHead() || $this->findStepsOfBundle($agentStepConfirmation)->count() === 1;
    }

    /**
     * The row of the step's tool call (where its card stands) without a read: the row stored on the step, else the row
     * in the loaded rows; null when neither knows it. The turn start resolves it with a read as well
     * ({@see findToolCallMessageIndexOfStep()}).
     */
    protected static function findStepMessageIndex(AgentStepConfirmation $agentStepConfirmation, mixed $messages): ?int
    {
        if (($agentStepConfirmation->toolCallMessageIndex ?? null) !== null) {
            return $agentStepConfirmation->toolCallMessageIndex;
        }
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        if (!$messages instanceof AIConversationMessages || $stepToolCallId === null || $stepToolCallId === '') {
            return null;
        }
        return static::findMessageIndexOfToolCallId($messages, $stepToolCallId);
    }

    /**
     * The notice that the owner's message confirmed no waiting step; written into the turn of that message, it wakes
     * nothing ({@see StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE}).
     */
    protected function signalStepsNotConfirmedByMessage(AIConversation $conversation, AgentStepConfirmations $waitingSteps): void
    {
        if ($waitingSteps->count() === 1) {
            $waitingStep = $waitingSteps->first();
            $signalText = sprintf(static::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, (int)$waitingStep->id, $waitingStep->targetLine ?? '');
        } else {
            $stepLines = [];
            foreach ($waitingSteps->getElements() as $waitingStep) {
                $stepLines[] = sprintf(static::WAITING_STEP_LINE, (int)$waitingStep->id, $waitingStep->toolName ?? '', $waitingStep->targetLine ?? '');
            }
            $signalText = sprintf(static::SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE, $waitingSteps->count(), implode(' · ', $stepLines));
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal(
                $conversation,
                $signalText,
                StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value,
                resumesConversation: false
            );
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The steps of the conversation to tell about now: every OPEN step past its expiry is expired first (one
     * compare-and-set each), then every EXPIRED step without an outcome whose tool call is in the turn's context is
     * marked told ({@see EXPIRED_AND_TOLD_TEXT}, a compare-and-set, so two turn starts never tell one step twice), at
     * most {@see MAXIMUM_STEPS_PER_ENDED_SIGNAL}. In the context: the tool call is in the loaded rows, or the
     * conversation is compacted (the rows below its cover edge reach the model as the cover's summary, which may still
     * name the step as waiting) — else such a step was never told and was read again at every turn start.
     */
    protected function claimUntoldExpiredStepsOfConversation(AIConversation $conversation): AgentStepConfirmations
    {
        $toolCallIdsInContext = static::findToolCallIdsOfLoadedMessages($conversation);
        $compactionCoveredUpToIndex = $conversation->getCompactionCoveredUpToIndex();
        $toldSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findOpenOrExpiredStepsOfConversation((int)$conversation->id)->getElements() as $agentStepConfirmation) {
            if ($toldSteps->count() >= static::MAXIMUM_STEPS_PER_ENDED_SIGNAL) {
                break;
            }
            if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()) {
                $this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_EXPIRED, null);
            }
            if ($agentStepConfirmation->status !== AgentStepConfirmation::STATUS_EXPIRED || trim((string)($agentStepConfirmation->resultExcerpt ?? '')) !== ''
                || ($toolCallIdsInContext !== null && !isset($toolCallIdsInContext[(string)($agentStepConfirmation->toolCallId ?? '')])
                    && !static::isStepCallBelowCompactionCoverEdge($agentStepConfirmation, $compactionCoveredUpToIndex))
            ) {
                continue;
            }
            if ($this->markExpiredStepTold($agentStepConfirmation)) {
                $toldSteps->add($agentStepConfirmation);
            }
        }
        return $toldSteps;
    }

    /**
     * Whether the step's tool call lies below the compaction cover edge `$compactionCoveredUpToIndex` (null = not
     * compacted): the model reads it as the cover's summary. A step without its row stored on it counts as below: its
     * call is not in the loaded rows, which hold every row above the edge. Pure.
     */
    protected static function isStepCallBelowCompactionCoverEdge(AgentStepConfirmation $agentStepConfirmation, ?int $compactionCoveredUpToIndex): bool
    {
        if ($compactionCoveredUpToIndex === null) {
            return false;
        }
        $toolCallMessageIndex = $agentStepConfirmation->toolCallMessageIndex ?? null;
        return $toolCallMessageIndex === null || $toolCallMessageIndex <= $compactionCoveredUpToIndex;
    }

    /**
     * The tool call ids of the conversation's loaded rows, as keys; null when no rows are loaded (every untold step is
     * told then).
     *
     * @return array<string, true>|null
     */
    protected static function findToolCallIdsOfLoadedMessages(AIConversation $conversation): ?array
    {
        $messages = $conversation->messages ?? null;
        if (!$messages instanceof AIConversationMessages || $messages->count() === 0) {
            return null;
        }
        $toolCallIds = [];
        foreach ($messages->getElements() as $message) {
            $toolCall = $message->toolCall ?? null;
            if ($toolCall instanceof ToolCall && ($toolCall->toolCallId ?? '') !== '') {
                $toolCallIds[(string)$toolCall->toolCallId] = true;
            }
        }
        return $toolCallIds;
    }

    /**
     * The OPEN steps and the EXPIRED steps not told yet (no outcome) of a conversation, oldest first, read without rights
     * (one indexed read). A told step is never read again, so the read does not grow with the conversation's history.
     */
    protected function findOpenOrExpiredStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status IN (:statuses)")->setParameter('statuses', [AgentStepConfirmation::STATUS_OPEN, AgentStepConfirmation::STATUS_EXPIRED])
                ->andWhere("($alias.status = :openStatus OR $alias.resultExcerpt IS NULL OR $alias.resultExcerpt = :emptyText)")
                ->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)->setParameter('emptyText', '')
                ->orderBy("$alias.id", 'ASC');
            $agentStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmations instanceof AgentStepConfirmations ? $agentStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /** An EXPIRED step without an outcome gets {@see EXPIRED_AND_TOLD_TEXT}; false when another process told it first */
    protected function markExpiredStepTold(AgentStepConfirmation $agentStepConfirmation): bool
    {
        // a private conversation stores the text encoded; a locked one is not told now (the step stays owed)
        try {
            $storedResultExcerpt = $this->contentCodecService()->encodeText(
                (int)($agentStepConfirmation->aiConversationId ?? 0),
                static::EXPIRED_AND_TOLD_TEXT,
                AIConversationContentFields::STEP_CONFIRMATION_RESULT_EXCERPT
            );
        } catch (AIConversationContentLockedException) {
            return false;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.resultExcerpt = :resultExcerpt'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :expiredStatus'
            . ' AND (stepConfirmation.resultExcerpt IS NULL OR stepConfirmation.resultExcerpt = :emptyText)'
        );
        $updateQuery->setParameters([
            'resultExcerpt' => $storedResultExcerpt, 'stepConfirmationId' => (int)$agentStepConfirmation->id,
            'expiredStatus' => AgentStepConfirmation::STATUS_EXPIRED, 'emptyText' => '',
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return false;
        }
        $agentStepConfirmation->resultExcerpt = static::EXPIRED_AND_TOLD_TEXT;
        return true;
    }

    /** The told steps become untold again (the signal could not be written) */
    protected function unmarkToldSteps(AgentStepConfirmations $toldSteps): void
    {
        foreach ($toldSteps->getElements() as $toldStep) {
            $toldStep->resultExcerpt = null;
            $toldStep->updatePartialIgnoringRights('resultExcerpt');
        }
    }

    /** The one signal that tells the agent which steps no longer wait; written into the turn, it wakes nothing */
    protected function signalEndedSteps(AIConversation $conversation, AgentStepConfirmations $endedSteps): void
    {
        $stepLines = [];
        foreach ($endedSteps->getElements() as $endedStep) {
            $stepLines[] = sprintf(static::ENDED_STEP_LINE, (int)$endedStep->id, $endedStep->toolName ?? '', $endedStep->targetLine ?? '', $endedStep->status);
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal(
                $conversation,
                sprintf(static::SIGNAL_STEPS_ENDED, implode(' · ', $stepLines)),
                static::getEndedStepsSignalSource(),
                resumesConversation: false
            );
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The source of the signal of {@see beforeTurnStarts()}: owes no work, never wakes the conversation */
    public static function getEndedStepsSignalSource(): string
    {
        return StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED->value;
    }

    protected function persist(AgentStepConfirmation $agentStepConfirmation): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentStepConfirmation->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function contentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aIConversationContentCodecService;
    }
}
