<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\AgentSpaces\AgentWorkingContextsService;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidgets;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ExtendConnectionPermissionConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailDraftPreviewConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerQuestionConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerTool;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContinueInPersonalSpaceConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPermissionRefusalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStepOutcomeConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrives;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionCell;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionPlaceReadOnlyException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionUnsafeNameException;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarInvitationsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\FilesAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Evals\OutboundRecipients\EvalRunOutboundScope;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDrivePlaceLevel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnUntrustedReadsService;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use Throwable;

/**
 * The ONE gate every step through a connection passes, in this order, before an adapter is called:
 * 1. the connection: this stage's row, CONNECTED (EXPIRED asks for a reconnect, PAUSED says so);
 * 2. the level the acting account has for the capability ({@see AgentConnectionsService::getEffectiveLevel()});
 * 3. for an outward step (send, create, update): the stage guard (outside production only allow-listed recipients,
 *    fail closed), the limits per hour, day and recipient, and the approval:
 *    - the *_WITH_APPROVAL level the operation needs (levelNeededFor), or SEND_BY_RULE towards a recipient outside the team: attended runs ask the
 *      package's consent step (the yes is bound to the exact step); unattended runs create an
 *      {@see AgentConnectionApprovalRequest} with the exact content and its hash, post it to the approval channel,
 *      and stop ({@see AgentConnectionApprovalPendingException}); a person's yes executes exactly that step;
 *    - SEND_BY_RULE towards internal recipients only, or in an attended run towards recipients the owner named
 *      in their own messages of this conversation (never a removal): runs;
 *    - a mail send that waits for the owner's yes shows the exact mail once as a tool-written preview with one send
 *      button ({@see MailDraftPreviewConversationWidget}); that preview is the consent step's evidence, so the owner's
 *      next send order is the one confirmation; a sent mail is shown as a SENT preview.
 * 4. the adapter call; 5. the audit row ({@see AgentConnectionAction}), the refused and failed ones included.
 *
 * In an eval run a write through a REAL provider is refused at the outward call itself — right before the adapter is
 * called, after the owner's confirmation or the rule that covers the step — unless the case allows the tool
 * (`allowExternalWrites`; {@see requireEvalExternalWriteAllowed()}). A FAKE connection writes as in any other run.
 */
class AgentConnectionOperationsService
{
    public const array READ_OPERATIONS = [
        AgentConnectionAction::OPERATION_LIST, AgentConnectionAction::OPERATION_SEARCH, AgentConnectionAction::OPERATION_READ,
        AgentConnectionAction::OPERATION_DRAFT,
    ];

    /**
     * @var string The refusal of a file write into a place set to READ (`%1$s` the place, `%2$s` the connection): what
     *     did not happen and who changes it
     */
    public const string PLACE_READ_ONLY = 'The place "%1$s" of the connection "%2$s" is set to read only: the agent may read there, but not create, change, move or delete anything in it. Nothing was done. Its owner changes the level of the place in the drive settings of the connection.';

    /**
     * @var string The refusal of a person's write into a place set to READ (`%1$s` the place, `%2$s` the connection):
     *     the team works with the place's level, a person included
     */
    public const string PLACE_READ_ONLY_FOR_PERSON = 'The place "%1$s" of the connection "%2$s" is set to read only: its files can be opened, but nothing in it can be uploaded, created, copied into, renamed, moved or deleted. Nothing was done. The owner of the connection changes the level of the place in the drive settings of the connection.';

    public const string APPROVAL_PENDING = 'NOT DONE YET: this step needs a person\'s approval. An approval request #%d was created with the exact content%s. Do not repeat the call: when a person approves, exactly this step is carried out and you are told here. Tell the owner it waits for approval.';

    public const string MAIL_PREVIEW_SHOWN = 'NOT DONE — nothing was sent yet. The exact mail is shown to the owner right now as a preview with one send button (to, subject, body). Write ONE short line that asks whether to send it, in the owner\'s language — do NOT repeat the mail, its recipients or its text, do NOT call askOwner or write any other widget, and do not say the mail needs a confirmation. When the owner then says to send it (the button, or their own words, typos included), call this tool again with the SAME arguments.';

    /** @var string Appended to a refusal when the gate showed the connection's state (ConnectionStatus) to the owner */
    public const string CONNECTION_STATUS_SHOWN = 'The connection\'s state is shown to the owner right now with a reconnect button (ConnectionStatus): tell them in one short line, do not repeat the state and do not call the tool again until the owner says it is connected again.';

    /**
     * @var string The refusal of a write through a real provider in an eval run whose case does not allow the tool
     *      (`%1$s` the tool, `%2$s` the connection); the model goes on as with any eval tool block
     */
    public const string EVAL_EXTERNAL_WRITE_REFUSED = 'Tool \'%1$s\': NOT DONE — nothing was sent or changed. "%2$s" is a real connected account, and this test run does not allow writes to it (allowExternalWrites); ' . RunSettings::EVAL_TOOL_REFUSAL_SENTENCE . '.';

    /**
     * @var string The refusal of a step whose conversation (`%2$d`) the eval check cannot read: whether it belongs to an
     *      eval run is unknown, so nothing is written (`%1$s` the tool)
     */
    public const string EVAL_CHECK_CONVERSATION_UNREADABLE = 'Tool \'%1$s\': NOT DONE — nothing was sent or changed. The conversation #%2$d this step belongs to cannot be read, so it cannot be checked whether the step belongs to a test run.';

    /** @var string The `recipients` line of a connection that reaches any address here ({@see describeRecipientsOfConnection()}) */
    public const string RECIPIENTS_ANY_ADDRESS = 'any address';

    /** @var string The `recipients` line of a real connection in an evaluation harness call */
    public const string RECIPIENTS_NONE_IN_EVAL_HARNESS = 'none (an evaluation run never sends through a real connection)';

    /**
     * @var string The stage guard's refusal (`%1$s` the connection, `%2$s` its allowed recipients, `%3$s` the refused
     *      one): it names the connection, so it never reads as a rule of every connection
     */
    public const string STAGE_RECIPIENT_REFUSED = 'Outside production "%1$s" reaches %2$s; %3$s is not one of them. Nothing was sent. This rule is the connection\'s own (its `recipients` in listConnections); a FAKE connection takes any address.';

    /** @var string The eval outbound guard's refusal of a real connection (`%1$s` the connection, `%2$s` the guard's notice) */
    public const string EVAL_RECIPIENT_REFUSED = '"%1$s" is a real connection: %2$s. A FAKE connection takes any address.';

    public const string MAIL_PREVIEW_NOT_AGREED = 'NOT DONE — nothing was sent. The owner already saw this exact mail as a preview, and their last message was not read as an order to send it. Do NOT ask again, do NOT show the mail again and do NOT call askOwner: answer what the owner wrote. Call this tool again with the SAME arguments only when the owner says to send it.';

    /** @var string Why SEND_BY_RULE asked: a recipient is no address the owner typed in this conversation */
    public const string SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER = 'Why it asks although the level is SEND_BY_RULE: the rule sends without a click only to internal recipients and to addresses the owner typed in their own messages of this conversation, and a recipient of this step was not typed by the owner (it came from a file, a mail, a search or your own text). Once the owner writes the address in a message of their own, the same send goes out without a click.';

    /** @var string Why SEND_BY_RULE asked: the conversation runs in a chat thread */
    public const string SEND_BY_RULE_NOT_COVERED_CHAT_THREAD = 'Why it asks although the level is SEND_BY_RULE: this conversation runs in a chat thread, where an address may come from another person of the channel, so the rule never covers a recipient outside the team there.';

    /** @var string Why SEND_BY_RULE asked: the acting account is not the account of the conversation */
    public const string SEND_BY_RULE_NOT_COVERED_NOT_OWNERS_CONVERSATION = 'Why it asks although the level is SEND_BY_RULE: the step does not come from the account this conversation belongs to, so no message of the conversation is that account\'s order.';

    /** @var string Why SEND_BY_RULE asked: the step has no recipient the rule can check, or posts into a chat */
    public const string SEND_BY_RULE_NOT_COVERED_TARGET = 'Why it asks although the level is SEND_BY_RULE: the rule covers only sends to internal recipients and to addresses the owner typed, and this step has no such recipient.';

    /** @var string Why SEND_BY_RULE asked: nobody is in the conversation */
    public const string SEND_BY_RULE_NOT_COVERED_UNATTENDED = 'Why it waits although the level is SEND_BY_RULE: the run is unattended, and the rule covers a recipient outside the team only while the owner is in the conversation.';

    /** @var string Why SEND_BY_RULE asked: the turn read text written by third parties */
    public const string SEND_BY_RULE_NOT_COVERED_UNTRUSTED_READ = 'Why it asks although the level is SEND_BY_RULE: this turn read text written by third parties (a mail, a page, a file), so every outward step waits for the owner\'s yes; the rule applies again in a turn without such a read.';

    /**
     * Runs a read (list, search, read, draft) after the checks.
     *
     * @template T
     * @param object $providerCall an invokable object ({@see AgentConnectionProviderCall} or a named call class), never a closure
     * @return T
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionProviderException
     */
    public function runRead(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target = ''): mixed
    {
        $this->requireUsableConnection($agentConnectionOperation);
        // private content never lands in a conversation others read (audience rule)
        $this->requireAudienceFits($agentConnectionOperation);
        $this->requireLevel($agentConnectionOperation, $agentConnectionOperation->operation === AgentConnectionAction::OPERATION_DRAFT ? AgentConnectionPermission::LEVEL_DRAFT : AgentConnectionPermission::LEVEL_READ);
        if ($providerCall instanceof AgentConnectionProviderCall && $providerCall->cacheQuery !== null) {
            $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount($agentConnectionOperation->agentConnection, (int)$agentConnectionOperation->actingAccountId, $agentConnectionOperation->getReach());
            /** @var AgentConnectionReadCacheService $agentConnectionReadCacheService */
            $agentConnectionReadCacheService = DDDService::instance()->getService(AgentConnectionReadCacheService::class);
            $providerCall = $agentConnectionReadCacheService->wrap($agentConnectionOperation->agentConnection, $agentConnectionAccess?->fingerprint($agentConnectionOperation->agentConnection) ?? 'none', $providerCall);
        }
        if ($agentConnectionOperation->operation === AgentConnectionAction::OPERATION_DRAFT) {
            // a draft is saved in the provider's mailbox: a write to the account, refused in an eval run like a send
            $this->requireEvalExternalWriteAllowed($agentConnectionOperation);
        }
        return $this->callProvider($agentConnectionOperation, $providerCall, $target);
    }

    /**
     * The gates of a step that come before anything a release limits: the connection is usable, the audience rule
     * ({@see requireAudienceFits()}: in a conversation others read, its owner sees `ContinueInPersonalSpace`) and the
     * level the step needs ({@see requireLevel()}: its owner sees `ExtendConnectionPermission`). A tool that checks a
     * boundary of the release (a channel, a calendar, the contacts scope) before its read or step asks this first where
     * the acting account has no access here, so the refusal names the reason and never "not released"; the read or
     * step itself runs the same gates again.
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireConnectionUsableHere(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): void
    {
        $this->requireUsableConnection($agentConnectionOperation);
        $this->requireAudienceFits($agentConnectionOperation);
        $this->requireLevel($agentConnectionOperation, $neededLevel);
    }

    /**
     * Runs an outward step after the checks, the limits and the approval. The step is described by
     * `$agentConnectionOperation->stepArguments` and executed by {@see executeStep()}, so an approved request runs
     * exactly what was approved.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionApprovalPendingException
     * @throws AgentConnectionProviderException
     */
    public function runOutwardStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->requireUsableConnection($agentConnectionOperation);
        $this->requireNewNamesWithoutUnsafeCharacters($agentConnectionOperation);
        $neededLevel = AgentConnectionPermission::levelNeededFor($agentConnectionOperation->operation, $agentConnectionOperation->recipients !== []);
        $level = $this->requireTeamFolderLevel($agentConnectionOperation, $this->requireLevel($agentConnectionOperation, $neededLevel), $neededLevel);
        // the place of a connected drive the write touches: READ refuses it here (an approved request too: the level may
        // have been lowered since), WRITE_WITH_APPROVAL asks for consent below, SEND_BY_RULE writes without it
        $drivePlaceLevel = $this->findPlaceFilesLevelOfOperation($agentConnectionOperation);
        $this->requirePlaceAllowsWrites($agentConnectionOperation, $drivePlaceLevel);
        $this->requireStageGuard($agentConnectionOperation);
        $this->requireLimits($agentConnectionOperation);
        $target = $this->describeTargets($agentConnectionOperation->recipients);
        $this->addFileTargetLine($agentConnectionOperation);

        if ($agentConnectionOperation->approvedRequestId !== null) {
            return $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target, $agentConnectionOperation->approvedRequestId);
        }
        // the owner's explicit request for one step: always the owner's own yes to exactly this step, never a rule,
        // never an approval of someone else, never unattended
        if ($agentConnectionOperation->accessKind === AgentConnectionAccess::KIND_OWNER_REQUEST) {
            return $this->runOwnerRequestedStep($agentConnectionOperation, $target);
        }
        // the approved order of a managed schedule decides before the level's rule: a covered step runs (the audit names
        // the permission row), an uncovered one always waits for a person — SEND_BY_RULE included, never the account's
        // mandates. A step outside such a run keeps the rules below.
        $scheduleStepDecision = $this->decideScheduleStepOfOperation($agentConnectionOperation);
        if ($scheduleStepDecision->isCovered()) {
            $agentConnectionOperation->coveringMandateId = $scheduleStepDecision->mandateId;
            return $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
        }
        if ($scheduleStepDecision->isNotCovered()) {
            return $this->openApprovalRequestAndWait($agentConnectionOperation, $target);
        }
        // the TEXT answer into the chat thread the conversation runs in: the person asked there, the agent's text answer
        // goes there without a yes as well (a Slack thread has no button for the admin's step card) — never files, and
        // never in a turn that read what third parties wrote ({@see mayPostIntoOwnChatThreadWithoutApproval()})
        if ($this->mayPostIntoOwnChatThreadWithoutApproval($agentConnectionOperation)) {
            return $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
        }
        // a removal (a delete, a merge that deletes its donor) always needs a yes; a rule covers sends and writes towards
        // internal targets only; a turn that read chat messages of other people along needs a yes for every outward step
        // (their text could have asked for it: it never was the owner's order). A place of a connected drive decides its
        // file writes itself: with consent always asks; without consent writes (a delete counts as a write) without a
        // rule while the connection's level is SEND_BY_RULE, but never after an untrusted read of the turn.
        // the levels part is one function, which the drive answers read as well (writesNeedConsent, deletesNeedConsent)
        $placeFilesLevel = $drivePlaceLevel?->filesLevel;
        if (AgentConnectionDrivePlaceLevel::levelsRequireConsentForStep($placeFilesLevel, $level, $agentConnectionOperation->operation)) {
            $needsApproval = true;
        } elseif (AgentConnectionDrivePlaceLevel::placeDecidesWithoutConsentUnder($placeFilesLevel, $level)) {
            $needsApproval = $this->findUntrustedSignalLabelsOfOperation($agentConnectionOperation) !== [];
        } else {
            $needsApproval = $this->findUntrustedSignalLabelsOfOperation($agentConnectionOperation) !== []
                || ($agentConnectionOperation->stepArguments->chatPost?->hasFileRequiringOwnerConsent() ?? false)
                || !$this->isCoveredByRule($agentConnectionOperation);
        }
        if (!$needsApproval) {
            $sendResult = $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
            $this->showMailPreview($agentConnectionOperation, MailDraftPreviewConversationWidget::STATUS_SENT);
            return $sendResult;
        }
        if ($this->isRunUnattended($agentConnectionOperation) || $this->needsConnectionOwnersApproval($agentConnectionOperation)) {
            return $this->openApprovalRequestAndWait($agentConnectionOperation, $target);
        }
        // attended: the owner is in the conversation; the package's consent step reads their yes to exactly this step
        $ownerConsentsService = $this->getOwnerConsentsService();
        $ownerConsentRequest = OwnerConsentRequest::forAction(
            $agentConnectionOperation->toolName,
            strtolower($agentConnectionOperation->operation) . ' through ' . UnsafeNameCharacters::escapeUnsafeNameCharacters($agentConnectionOperation->agentConnection->getLabel()),
            // a file write names its step in the owner's terms (applyFileConsentLines), every other step its approval summary
            $agentConnectionOperation->consentStepLine ?? $agentConnectionOperation->approvalSummary,
            // what follows from the step: a send reaches its recipients (the content itself is the target the owner saw)
            $agentConnectionOperation->recipients !== []
                ? 'It reaches ' . implode(', ', $agentConnectionOperation->recipientLabels !== [] ? $agentConnectionOperation->recipientLabels : $agentConnectionOperation->recipients) . '.'
                : ($agentConnectionOperation->consentConsequenceLine ?? $agentConnectionOperation->approvalContent),
            $agentConnectionOperation->getContentHash()
        );
        // the owner's screen: the tool's typed proposal (an event, a contact change) instead of the generic step widget,
        // and a typed preview beside the two lines (a drive change); both optional
        $ownerConsentRequest->withStepProposalWidget($agentConnectionOperation->stepProposalWidget)->withStepPreview($agentConnectionOperation->stepPreview)
            ->withBundleKey($this->buildFileWriteBundleKey($agentConnectionOperation));
        // evidence for the consent step: the agent's own text that showed exactly this content (never a widget or tool row)
        $ownerConsentRequest->shownContentMessageIndex = $this->findShownContentMessageIndex($agentConnectionOperation);
        $contentWasShown = $ownerConsentRequest->shownContentMessageIndex !== null;
        try {
            $ownerConsentReservation = $ownerConsentsService->requireOwnerConsentForStep($agentConnectionOperation->callProvenance, $ownerConsentRequest);
        } catch (OwnerConsentMissingException $consentMissing) {
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $target, 'waiting for the owner\'s yes');
            throw $this->appendSendByRuleReason(
                $this->buildMailConsentMissing($agentConnectionOperation, $consentMissing, $contentWasShown),
                $level === AgentConnectionPermission::LEVEL_SEND_BY_RULE ? $this->findReasonSendByRuleAsked($agentConnectionOperation) : null
            );
        } catch (Throwable $consentMissing) {
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $target, 'waiting for the owner\'s yes');
            throw $consentMissing;
        }
        $sendResult = $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
        $ownerConsentsService->markConsentUsed($agentConnectionOperation->callProvenance, $ownerConsentReservation);
        $this->showMailPreview($agentConnectionOperation, MailDraftPreviewConversationWidget::STATUS_SENT);
        return $sendResult;
    }

    /**
     * The level of a file write in a team's folder: `$level` lowered to the folder's step for the team of the space
     * ({@see AgentConnectionDrivePlaceLevelsService::findTeamFolderLevelOfOperation()}); refused like a release gap
     * when that step is below `$neededLevel`. Every other step (a read, another capability, the owner's own reach, a
     * release without folder steps) keeps `$level` and reads nothing at the provider.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireTeamFolderLevel(AgentConnectionOperation $agentConnectionOperation, string $level, string $neededLevel): string
    {
        if ($agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES
            || in_array($agentConnectionOperation->operation, static::READ_OPERATIONS, true)
            || $agentConnectionOperation->getReach()->agentSpaceId === null
            || $agentConnectionOperation->accessKind !== AgentConnectionAccess::KIND_RELEASE
        ) {
            return $level;
        }
        $agentConnectionDrivePlaceLevelsService = $this->getDrivePlaceLevelsService();
        if ($agentConnectionDrivePlaceLevelsService->findTeamFolderLevelsOfSpace($agentConnectionOperation->agentConnection, (int)$agentConnectionOperation->getReach()->agentSpaceId) === []) {
            return $level;
        }
        $driveAdapter = $this->findDriveAdapterOfConnection($agentConnectionOperation->agentConnection);
        $teamFolderLevel = $driveAdapter !== null ? $agentConnectionDrivePlaceLevelsService->findTeamFolderLevelOfOperation($agentConnectionOperation, $driveAdapter) : null;
        if ($teamFolderLevel === null) {
            return $level;
        }
        if (AgentConnectionPermission::rankOfLevel($teamFolderLevel) < AgentConnectionPermission::rankOfLevel($neededLevel)) {
            $this->recordPermissionRefusal($agentConnectionOperation, AgentConnectionPermissionCell::LIMIT_RELEASE, $teamFolderLevel, $neededLevel, 'the folder\'s step for this team');
            $this->refuse(
                $agentConnectionOperation,
                AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
                    'In this team the folder allows FILES only at level %s through the connection "%s"; this step needs %s. The connection\'s owner can raise the folder\'s step for the team on the account page (tab folders).',
                    $teamFolderLevel,
                    $agentConnectionOperation->agentConnection->getLabel(),
                    $neededLevel
                ))
            );
        }
        return AgentConnectionPermission::lowerLevel($level, $teamFolderLevel);
    }

    /**
     * The place of a connected drive whose FILES level decides a file write, of the agent and of a person
     * ({@see AgentConnectionDrivePlaceLevelsService::findPlaceFilesLevelOfOperation()}); null for every other step (a
     * read, mail, calendar, contacts, chat), for a connection without a drive adapter, when no place the write touches
     * has a level of its own, and before the DDL of the column.
     *
     * @throws AgentConnectionRefusedException the provider refuses to read the item or its folder
     */
    protected function findPlaceFilesLevelOfOperation(AgentConnectionOperation $agentConnectionOperation): ?AgentConnectionDrivePlaceLevel
    {
        if ($agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES
            || in_array($agentConnectionOperation->operation, static::READ_OPERATIONS, true)
        ) {
            return null;
        }
        $agentConnectionDrivePlaceLevelsService = $this->getDrivePlaceLevelsService();
        // before the DDL of the column, or while no place has a level of its own, every place inherits: no adapter is
        // built and nothing is read at the provider
        if (!$agentConnectionDrivePlaceLevelsService->hasPlaceWithOwnFilesLevel($agentConnectionOperation->agentConnection)) {
            return null;
        }
        $driveAdapter = $this->findDriveAdapterOfConnection($agentConnectionOperation->agentConnection);
        if ($driveAdapter === null) {
            return null;
        }
        return $agentConnectionDrivePlaceLevelsService->findPlaceFilesLevelOfOperation($agentConnectionOperation, $driveAdapter);
    }

    protected function getDrivePlaceLevelsService(): AgentConnectionDrivePlaceLevelsService
    {
        /** @var AgentConnectionDrivePlaceLevelsService $agentConnectionDrivePlaceLevelsService */
        $agentConnectionDrivePlaceLevelsService = DDDService::instance()->getService(AgentConnectionDrivePlaceLevelsService::class);
        return $agentConnectionDrivePlaceLevelsService;
    }

    /**
     * Refuses a person's file write into a place set to READ with 403 ({@see AgentConnectionPlaceReadOnlyException},
     * audited as refused by the guard); nothing for any other place: WRITE_WITH_APPROVAL and SEND_BY_RULE let a person's
     * write through (the person's click is the yes), no level of its own inherits the connection's.
     *
     * @throws AgentConnectionPlaceReadOnlyException
     */
    protected function requirePlaceAllowsPersonWrites(AgentConnectionOperation $agentConnectionOperation, ?AgentConnectionDrivePlaceLevel $drivePlaceLevel): void
    {
        if ($drivePlaceLevel === null || !$drivePlaceLevel->isReadOnly()) {
            return;
        }
        $reason = UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(static::PLACE_READ_ONLY_FOR_PERSON, $drivePlaceLevel->placeName, $agentConnectionOperation->agentConnection->getLabel()));
        $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $this->describeTargets($agentConnectionOperation->recipients), $reason);
        throw AgentConnectionPlaceReadOnlyException::forPlace($reason, $drivePlaceLevel->agentConnectionDriveRootId);
    }

    /**
     * Refuses a file write into a place set to READ (audited as refused by the guard); nothing for any other place
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requirePlaceAllowsWrites(AgentConnectionOperation $agentConnectionOperation, ?AgentConnectionDrivePlaceLevel $drivePlaceLevel): void
    {
        if ($drivePlaceLevel === null || !$drivePlaceLevel->isReadOnly()) {
            return;
        }
        $this->refuse(
            $agentConnectionOperation,
            AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
            UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(static::PLACE_READ_ONLY, $drivePlaceLevel->placeName, $agentConnectionOperation->agentConnection->getLabel()))
        );
    }

    /**
     * Whether a chat post goes into the chat thread its conversation runs in without a yes: only a TEXT post (a post
     * with files keeps its approval), only from the conversation itself (not from a sub-agent, whose task text the
     * model wrote), and only when the turn read nothing third parties wrote — no untrusted tool result of the turn and
     * no chat message of another person read along since the previous owner turn
     * ({@see AgentTurnUntrustedReadsService::findUntrustedReadsOfCall()}).
     */
    public function mayPostIntoOwnChatThreadWithoutApproval(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        if (!$agentConnectionOperation->isAnswerInOwnChatThread || $agentConnectionOperation->operation !== AgentConnectionAction::OPERATION_SEND
            || $callProvenance === null || ($agentConnectionOperation->stepArguments->chatPost?->hasFiles() ?? false)
        ) {
            return false;
        }
        if ($callProvenance->conversationId !== null && $callProvenance->rootConversationId !== null && $callProvenance->conversationId !== $callProvenance->rootConversationId) {
            return false;
        }
        return !$this->getTurnUntrustedReadsService()->hasUntrustedReadInTurnOfCall($callProvenance);
    }

    /** @return string[] the signals with third-party text the operation's turn read along ({@see AgentTurnUntrustedReadsService}) */
    protected function findUntrustedSignalLabelsOfOperation(AgentConnectionOperation $agentConnectionOperation): array
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        return $callProvenance !== null ? $this->getTurnUntrustedReadsService()->findUntrustedSignalLabelsOfCall($callProvenance) : [];
    }

    protected function getTurnUntrustedReadsService(): AgentTurnUntrustedReadsService
    {
        /** @var AgentTurnUntrustedReadsService $agentTurnUntrustedReadsService */
        $agentTurnUntrustedReadsService = DDDService::instance()->getService(AgentTurnUntrustedReadsService::class);
        return $agentTurnUntrustedReadsService;
    }

    /**
     * The bundle key of a write into a connected drive (`drive-write|connection:<id>|<drive>`): the writes of one turn
     * into the same drive join one card; null for every other step (mail, calendar, contacts, a person's step).
     */
    protected function buildFileWriteBundleKey(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        if ($agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES || $agentConnectionOperation->isPersonStep()
            || in_array($agentConnectionOperation->operation, static::READ_OPERATIONS, true) || !isset($agentConnectionOperation->agentConnection->id)
        ) {
            return null;
        }
        return OwnerConsentRequest::buildDriveWriteBundleKey(
            'connection:' . $agentConnectionOperation->agentConnection->id,
            $agentConnectionOperation->fileTargetPlace?->driveName ?? ''
        );
    }

    /**
     * An owner-absent step that needs a person: the approval request with the exact content, the audit row, and the
     * pending answer for the run.
     *
     * @throws AgentConnectionApprovalPendingException always
     */
    protected function openApprovalRequestAndWait(AgentConnectionOperation $agentConnectionOperation, string $target): never
    {
        // an eval run never leaves a request behind for a write its case does not allow: refused before any row is
        // stored (a transient run's request would name no conversation, and a later approval would find no eval run)
        $this->requireEvalExternalWriteAllowed($agentConnectionOperation);
        $this->markStepArgumentsWithEvalRun($agentConnectionOperation);
        $agentConnectionApprovalRequest = $this->getApprovalRequestsService()->openRequest($agentConnectionOperation);
        $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_AWAITING_APPROVAL, $target, null, (int)$agentConnectionApprovalRequest->id);
        $this->showProposalAwaitingApproval($agentConnectionOperation, (int)$agentConnectionApprovalRequest->id);
        $postedWhere = $agentConnectionApprovalRequest->postedExternalReference !== null ? ' and posted to the team\'s approval channel' : ' (shown in the approval list of the admin)';
        throw new AgentConnectionApprovalPendingException(sprintf(static::APPROVAL_PENDING, (int)$agentConnectionApprovalRequest->id, $postedWhere));
    }

    /**
     * The tool's typed proposal of a step that waits for a person's approval (an unattended run): written into the run's
     * conversation bound to the approval request, so whoever reads the run sees exactly what waits. Nothing without a
     * proposal; never a button (the approval is answered where it was posted).
     */
    protected function showProposalAwaitingApproval(AgentConnectionOperation $agentConnectionOperation, int $approvalRequestId): bool
    {
        $stepProposalWidget = $agentConnectionOperation->stepProposalWidget;
        if ($stepProposalWidget === null) {
            return false;
        }
        $boundProposalWidget = (clone $stepProposalWidget)->bindToApprovalRequest($approvalRequestId, $agentConnectionOperation->getContentHash());
        return $this->appendWidgetOncePerOwnerMessage($agentConnectionOperation->callProvenance, $boundProposalWidget, ['approvalRequestId' => $approvalRequestId]);
    }

    /**
     * The schedule gate for a connection step ({@see AgentMandatesService::decideScheduleStep()}): the step's class
     * (mail send, chat post, file create/update — every other step has none and is never covered) and its ids.
     */
    public function decideScheduleStepOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentMandateStepDecision
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        if ($callProvenance === null || $callProvenance->scheduleId === null) {
            return AgentMandateStepDecision::notApplicable('no scheduled run');
        }
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        return $agentMandatesService->decideScheduleStep($callProvenance, $this->buildScheduleStepOfOperation($agentConnectionOperation));
    }

    /**
     * The step as the permission rows of an order read it. A removal (delete, merge, trash) and a move are never
     * covered; a file step names its target folder and the folders above it, read from the drive.
     */
    public function buildScheduleStepOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentMandateStep
    {
        $capability = $agentConnectionOperation->capability;
        $operation = $agentConnectionOperation->operation;
        $stepKind = $agentConnectionOperation->stepArguments->stepKind ?? null;
        $actionClass = match (true) {
            $capability === AgentConnectionPermission::CAPABILITY_MAIL && $operation === AgentConnectionAction::OPERATION_SEND => AgentMandate::ACTION_CONNECTION_MAIL_SEND,
            $capability === AgentConnectionPermission::CAPABILITY_CHAT && $operation === AgentConnectionAction::OPERATION_SEND => AgentMandate::ACTION_CONNECTION_CHAT_POST,
            $capability === AgentConnectionPermission::CAPABILITY_FILES
                && in_array($operation, [AgentConnectionAction::OPERATION_CREATE, AgentConnectionAction::OPERATION_UPDATE], true) => AgentMandate::ACTION_CONNECTION_FILE_WRITE,
            default => null,
        };
        $agentMandateStep = AgentMandateStep::forConnectionStep($actionClass, $agentConnectionOperation->toolName, $operation, (int)$agentConnectionOperation->agentConnection->id);
        $agentMandateStep->isRemoval = in_array($operation, AgentConnectionPermission::REMOVING_OPERATIONS, true)
            || in_array($stepKind, [AgentConnectionDriveStepsService::STEP_TRASH, AgentConnectionDriveStepsService::STEP_MOVE], true);
        if ($actionClass === AgentMandate::ACTION_CONNECTION_MAIL_SEND) {
            $agentMandateStep->recipients = $agentConnectionOperation->recipients;
        }
        if ($actionClass === AgentMandate::ACTION_CONNECTION_CHAT_POST) {
            $chatPost = $agentConnectionOperation->stepArguments->chatPost ?? null;
            $agentMandateStep->channelIds = $chatPost !== null && $chatPost->channelId !== '' ? [$chatPost->channelId] : $agentConnectionOperation->recipients;
        }
        if ($actionClass === AgentMandate::ACTION_CONNECTION_FILE_WRITE) {
            $this->addFolderIdChainToScheduleStep($agentConnectionOperation, $agentMandateStep);
        }
        return $agentMandateStep;
    }

    /**
     * The target folder of a file step and its parents (ids, nearest first) and the drive id, read through the drive
     * adapter. A folder the token cannot read ends the chain (a shorter chain covers less, never more).
     */
    protected function addFolderIdChainToScheduleStep(AgentConnectionOperation $agentConnectionOperation, AgentMandateStep $agentMandateStep): void
    {
        $adapter = $this->findDriveAdapterOfConnection($agentConnectionOperation->agentConnection);
        $stepArguments = $agentConnectionOperation->stepArguments;
        $folderId = $stepArguments->parentFolderId;
        if (!$adapter instanceof DriveAgentConnectionAdapter) {
            if ($folderId !== null && $folderId !== '') {
                $agentMandateStep->folderIdChain = [$folderId];
            }
            return;
        }
        try {
            if (($folderId === null || $folderId === '') && $stepArguments->itemId !== null && $stepArguments->itemId !== '') {
                $driveItem = $adapter->getDriveItem($stepArguments->itemId);
                $folderId = $driveItem->parentIds[0] ?? null;
                $agentMandateStep->driveId = $driveItem->driveId;
            }
            for ($depth = 0; $folderId !== null && $folderId !== '' && $depth < static::MAXIMUM_TARGET_PATH_DEPTH && !in_array($folderId, $agentMandateStep->folderIdChain, true); $depth++) {
                $agentMandateStep->folderIdChain[] = $folderId;
                $folderItem = $adapter->getDriveItem($folderId);
                $agentMandateStep->driveId ??= $folderItem->driveId;
                if (($folderItem->driveId !== null && $folderItem->driveId === $folderItem->itemId) || $folderItem->parentIds === []) {
                    break;
                }
                $folderId = $folderItem->parentIds[0] ?? null;
            }
        } catch (AgentConnectionRefusedException) {
            // a parent the token cannot read: the chain ends there
        }
    }

    /**
     * Runs a write a person triggers in a management screen ({@see AgentConnectionOperation::createForPerson()}), never
     * a tool call: an operation with a call provenance, or one that is no person operation, is refused. Checked are the
     * connection, the level the person's reach has for the capability, the FILES level of the place of a connected
     * drive the write touches (its item and its target folder, the strictest wins: READ refuses with 403
     * {@see AgentConnectionPlaceReadOnlyException}, WRITE_WITH_APPROVAL and SEND_BY_RULE let it through, none inherits;
     * before the DDL of the column nothing is checked) and the stage guard; the person's click is the yes, so there is
     * no consent step and no approval request. The send limits are the agent's: a person's step
     * neither counts against them ({@see AgentConnectionActionsService::countOutwardDoneSince()}) nor is stopped by
     * them. The step runs through {@see executeStep()} and is audited with the acting account and its `person.*` name.
     *
     * @throws AgentConnectionRefusedException
     * @throws AgentConnectionPlaceReadOnlyException the place of the write is set to READ
     * @throws AgentConnectionProviderException
     */
    public function runPersonStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        if ($agentConnectionOperation->callProvenance !== null || !$agentConnectionOperation->isPersonStep()) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, 'Only a person\'s own step in a management screen runs without a confirmation; a tool call never does.');
        }
        $this->requireUsableConnection($agentConnectionOperation);
        $neededLevel = AgentConnectionPermission::levelNeededFor($agentConnectionOperation->operation, $agentConnectionOperation->recipients !== []);
        $this->requireTeamFolderLevel($agentConnectionOperation, $this->requireLevel($agentConnectionOperation, $neededLevel), $neededLevel);
        // the team works with the place's level: a place set to READ refuses a person's write too (an upload, a copy, a
        // rename, a move, a trash), the other levels let it through
        $this->requirePlaceAllowsPersonWrites($agentConnectionOperation, $this->findPlaceFilesLevelOfOperation($agentConnectionOperation));
        $this->requireStageGuard($agentConnectionOperation);
        return $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $this->describeTargets($agentConnectionOperation->recipients));
    }

    /**
     * Executes an outward step from its stored arguments: the one place a send, a create or a post reaches an
     * adapter, for a direct step and for an approved request alike.
     *
     * @throws AgentConnectionRefusedException
     */
    public function executeStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        // the eval block sits at the outward call: every path (owner's yes, a rule, an approved request, a stored step) ends
        // here; executeStep() runs inside callProvider(), which audits the refusal once
        $this->throwUnlessEvalExternalWriteAllowed($agentConnectionOperation);
        // drive and native-document writes (stepKind) run in their own service: roots, revision lock, range compare
        if (AgentConnectionDriveStepsService::isDriveStep($agentConnectionOperation)) {
            return $this->getDriveStepsService()->executeStep($agentConnectionOperation);
        }
        $adapter = $this->getAdaptersService()->getAdapterOfConnection($agentConnectionOperation->agentConnection);
        $stepArguments = $agentConnectionOperation->stepArguments;
        $stepKey = $agentConnectionOperation->capability . ':' . $agentConnectionOperation->operation;
        return match (true) {
            // a mail with files: the bytes read right now from their sources, under the caller's rights (since 0.43.0)
            $stepKey === 'MAIL:SEND' && $adapter instanceof MailAgentConnectionAdapter && $stepArguments->mailDraft !== null
                => $adapter->sendMail(DDDService::instance()->getService(AgentConnectionMailFilesService::class)->attachUploads($stepArguments->mailDraft, $agentConnectionOperation->agentConnection)),
            // set or revert a mail signature (since 0.43.0)
            $stepKey === 'MAIL:UPDATE' && $stepArguments->mailSignatureChange !== null
                => DDDService::instance()->getService(AgentConnectionMailSignatureService::class)->executeChange($agentConnectionOperation),
            $stepKey === 'CALENDAR:CREATE' && $adapter instanceof CalendarAgentConnectionAdapter && $stepArguments->calendarEvent !== null => $adapter->createCalendarEvent($stepArguments->calendarEvent),
            // the answer to an invitation: the account's own attendee entry only
            $stepKey === 'CALENDAR:UPDATE' && $stepArguments->calendarInvitationAnswer !== null
                => $adapter instanceof CalendarInvitationsAgentConnectionAdapter
                    ? $adapter->answerCalendarInvitation($stepArguments->calendarInvitationAnswer)
                    : throw new AgentConnectionRefusedException("The connection \"{$agentConnectionOperation->agentConnection->getLabel()}\" cannot answer invitations."),
            $stepKey === 'CALENDAR:UPDATE' && $adapter instanceof CalendarAgentConnectionAdapter && $stepArguments->calendarEvent !== null => $adapter->updateCalendarEvent($stepArguments->calendarEvent, $stepArguments->fieldNames),
            $stepKey === 'CALENDAR:DELETE' && $adapter instanceof CalendarAgentConnectionAdapter && $stepArguments->calendarEvent !== null => $adapter->cancelCalendarEvent($stepArguments->calendarEvent),
            $stepKey === 'CONTACTS:CREATE' && $adapter instanceof ContactsAgentConnectionAdapter && $stepArguments->contact !== null => $adapter->createContact($stepArguments->contact),
            $stepKey === 'CONTACTS:UPDATE' && $adapter instanceof ContactsAgentConnectionAdapter && $stepArguments->contact !== null => $adapter->updateContact($stepArguments->contact, $stepArguments->fieldNames),
            in_array($stepKey, ['CONTACTS:LINK', 'CONTACTS:UNLINK'], true) && $adapter instanceof ContactsAgentConnectionAdapter => $adapter->changeContactGroupMembers($stepArguments->groupId, $stepArguments->newGroupName, $stepArguments->addContactIds, $stepArguments->removeContactIds),
            $stepKey === 'CONTACTS:MERGE' && $adapter instanceof ContactsAgentConnectionAdapter => DDDService::instance()->getService(AgentConnectionContactMergesService::class)->executeMerge($agentConnectionOperation, $adapter),
            $stepKey === 'CONTACTS:DELETE' && $adapter instanceof ContactsAgentConnectionAdapter => $adapter->deleteContact((string)$stepArguments->contactId),
            $stepKey === 'FILES:CREATE' && $adapter instanceof FilesAgentConnectionAdapter => $adapter->createTextFile((string)$stepArguments->fileName, (string)$stepArguments->fileText, $stepArguments->parentFolderId),
            // a post with files: one message through the provider's file upload, the bytes read right now from their sources
            $stepKey === 'CHAT:SEND' && $stepArguments->chatPost !== null && $stepArguments->chatPost->hasFiles() && $adapter instanceof SlackAgentConnectionAdapter
                => DDDService::instance()->getService(AgentConnectionChatPostFilesService::class)->postWithFiles($adapter, $stepArguments->chatPost, $agentConnectionOperation->agentConnection),
            $stepKey === 'CHAT:SEND' && $stepArguments->chatPost !== null && $stepArguments->chatPost->hasFiles()
                => throw new AgentConnectionRefusedException("The connection \"{$agentConnectionOperation->agentConnection->getLabel()}\" cannot post files."),
            $stepKey === 'CHAT:SEND' && $adapter instanceof ChatAgentConnectionAdapter && $stepArguments->chatPost !== null => $adapter->postChatMessage($stepArguments->chatPost),
            default => throw new AgentConnectionRefusedException("The connection \"{$agentConnectionOperation->agentConnection->getLabel()}\" cannot do $stepKey."),
        };
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireUsableConnection(AgentConnectionOperation $agentConnectionOperation): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        if (!$agentConnection->belongsToStage($agentConnectionsConfiguration->getCurrentStage())) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "The connection \"{$agentConnection->getLabel()}\" was created in another stage and is inert here.");
        }
        if ($agentConnection->status === AgentConnection::STATUS_GRANT_REVOKED) {
            $statusShown = $this->showConnectionStatus($agentConnectionOperation, ConnectionStatusConversationWidget::REASON_GRANT_REVOKED);
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, static::buildGrantRevokedText($agentConnection) . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
        }
        if ($agentConnection->status === AgentConnection::STATUS_EXPIRED) {
            $statusShown = $this->showConnectionStatus($agentConnectionOperation, ConnectionStatusConversationWidget::REASON_EXPIRED);
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "The connection \"{$agentConnection->getLabel()}\" has expired: its owner must connect it again in the connection settings." . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
        }
        if ($this->getAgentConnectionsService()->isPausedAfterProviderErrors($agentConnection)) {
            // paused by the provider's errors, not by a person: the owner sees the last error and resumes in Settings
            $statusShown = $this->showConnectionStatus($agentConnectionOperation, ConnectionStatusConversationWidget::REASON_ERROR);
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, static::buildPausedAfterProviderErrorsText($agentConnection) . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
        }
        if ($agentConnection->status !== AgentConnection::STATUS_CONNECTED) {
            $statusShown = $this->showConnectionStatus($agentConnectionOperation, (string)$agentConnection->status);
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "The connection \"{$agentConnection->getLabel()}\" is {$agentConnection->status} and cannot be used now." . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
        }
        $this->requireReadableSystemSecret($agentConnectionOperation);
    }

    /**
     * A system connection whose secret (an environment variable) has no value in this stage cannot be used: refused
     * before the provider is asked, with the names of the variables (never a value).
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireReadableSystemSecret(AgentConnectionOperation $agentConnectionOperation): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if (!$agentConnection->isAgentOwned()) {
            return;
        }
        /** @var AgentConnectionCredentialSetsService $agentConnectionCredentialSetsService */
        $agentConnectionCredentialSetsService = DDDService::instance()->getService(AgentConnectionCredentialSetsService::class);
        $unreadableText = $agentConnectionCredentialSetsService->findSystemSecretUnreadableText($agentConnection);
        if ($unreadableText !== null) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "The connection \"{$agentConnection->getLabel()}\" cannot be used now. " . $unreadableText);
        }
    }

    /**
     * How the acting account reaches the connection for this step ({@see AgentConnectionsService::getAccessOfAccount()});
     * sets {@see AgentConnectionOperation::$accessKind} for the audit and the rules of the step. Null = no access.
     */
    public function findAccessOfOperation(AgentConnectionOperation $agentConnectionOperation): ?AgentConnectionAccess
    {
        $agentConnectionAccess = $this->getAgentConnectionsService()->getAccessOfAccount(
            $agentConnectionOperation->agentConnection,
            (int)$agentConnectionOperation->actingAccountId,
            $agentConnectionOperation->getReach(),
            $agentConnectionOperation->capability
        );
        $agentConnectionOperation->accessKind = $agentConnectionAccess?->kind;
        $agentConnectionOperation->accessOfOperation = $agentConnectionAccess;
        return $agentConnectionAccess;
    }

    /**
     * Whether a step another person asked for with a personal connection waits for its OWNER's yes (approver rule
     * OWNER, the default of a personal connection): the person who asked cannot confirm it; the owner gets the approval
     * (their approval list, in Slack as a direct message). A connection "for the agent" or a team connection with the
     * rule ASKER keeps the asker's own yes.
     */
    public function needsConnectionOwnersApproval(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null || (int)$agentConnection->accountId === (int)$agentConnectionOperation->actingAccountId) {
            return false;
        }
        return $this->getAgentConnectionsService()->findApproverRuleOfConnection($agentConnection) === AgentConnection::APPROVER_OWNER;
    }

    /**
     * One step on the owner's explicit request ({@see AgentConnectionAccess::KIND_OWNER_REQUEST}): only a draft runs
     * without a click. Every send and every create waits for the owner's confirmation of exactly this step (in a Slack
     * thread as a direct message only the owner sees), whatever the level, SEND_BY_RULE and a rule that covers the
     * step included: the request names the connection, and the model's choice of it is never the owner's yes. The
     * history gets an ON_REQUEST entry (target, how confirmed; never the content). Unattended runs are refused.
     *
     * Since 0.47.0 the confirmation is always the owner's click on the stored step (its card: the step widget of the
     * conversation, in a chat thread others read a direct message), never a typed yes and whatever
     * `byButtonInChat` says. Where no card can reach the owner ({@see findReasonWithoutOwnerClickCard()}) the step is
     * refused up front; a consent that came any other way than the click is refused too.
     */
    protected function runOwnerRequestedStep(AgentConnectionOperation $agentConnectionOperation, string $target): AgentConnectionSendResult
    {
        if ($this->isRunUnattended($agentConnectionOperation)) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                'A step on the owner\'s explicit request runs only while the owner is in the conversation; nothing was done.');
        }
        if ($agentConnectionOperation->operation === AgentConnectionAction::OPERATION_DRAFT) {
            $sendResult = $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
            $this->getPermissionChangesService()->recordOwnerRequestUse($agentConnectionOperation, $target, $this->describePlaceOfOperation($agentConnectionOperation), static::OWNER_REQUEST_DRAFT_WITHOUT_CLICK);
            return $sendResult;
        }
        $reasonWithoutCard = $this->findReasonWithoutOwnerClickCard($agentConnectionOperation);
        if ($reasonWithoutCard !== null) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                'A step on the owner\'s explicit request runs only on the owner\'s click on its card, and ' . $reasonWithoutCard
                . '; nothing was done. A typed yes never counts for it: the owner can ask for it again in a written chat with the agent, or ask for a draft.');
        }
        $ownerConsentsService = $this->getOwnerConsentsService();
        $ownerConsentRequest = OwnerConsentRequest::forAction(
            $agentConnectionOperation->toolName,
            strtolower($agentConnectionOperation->operation) . ' through ' . UnsafeNameCharacters::escapeUnsafeNameCharacters($agentConnectionOperation->agentConnection->getLabel()),
            $agentConnectionOperation->consentStepLine ?? $agentConnectionOperation->approvalSummary,
            $agentConnectionOperation->recipients !== []
                ? 'It reaches ' . implode(', ', $agentConnectionOperation->recipientLabels !== [] ? $agentConnectionOperation->recipientLabels : $agentConnectionOperation->recipients) . '.'
                : ($agentConnectionOperation->consentConsequenceLine ?? $agentConnectionOperation->approvalContent),
            $agentConnectionOperation->getContentHash()
        );
        // the confirmation is the owner's alone: the proposal says so (the others see the waiting line)
        $this->markProposalOnOwnerRequest($agentConnectionOperation, $agentConnectionOperation->stepProposalWidget);
        $ownerConsentRequest->withStepProposalWidget($agentConnectionOperation->stepProposalWidget)->withStepPreview($agentConnectionOperation->stepPreview);
        $ownerConsentRequest->shownContentMessageIndex = $this->findShownContentMessageIndex($agentConnectionOperation);
        // a chat thread others read: the card goes to the owner alone (AgentConnectionChatStepCardsService)
        $ownerConsentRequest->confirmsInDirectMessage = true;
        $contentWasShown = $ownerConsentRequest->shownContentMessageIndex !== null;
        try {
            $ownerConsentReservation = $ownerConsentsService->requireOwnerConsentForStep($agentConnectionOperation->callProvenance, $ownerConsentRequest);
        } catch (OwnerConsentMissingException $consentMissing) {
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $target, 'waiting for the owner\'s yes (on the owner\'s request)');
            throw $this->buildMailConsentMissing($agentConnectionOperation, $consentMissing, $contentWasShown);
        }
        $confirmedHow = $this->findOwnerRequestConfirmation($agentConnectionOperation, $ownerConsentReservation);
        if ($confirmedHow === null) {
            // never reached by the consent service; a consent that is not the click never sends on the owner's request
            $ownerConsentsService->releaseConsent($agentConnectionOperation->callProvenance, $ownerConsentReservation);
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                'A step on the owner\'s explicit request runs only on the owner\'s click on its card; nothing was done.');
        }
        $sendResult = $this->callProvider($agentConnectionOperation, AgentConnectionProviderCall::of($this, 'executeStep', $agentConnectionOperation), $target);
        $ownerConsentsService->markConsentUsed($agentConnectionOperation->callProvenance, $ownerConsentReservation);
        $this->getPermissionChangesService()->recordOwnerRequestUse(
            $agentConnectionOperation,
            $target,
            $this->describePlaceOfOperation($agentConnectionOperation),
            $confirmedHow
        );
        // the conversation others read gets the outcome line only, never the mail itself
        $this->showOwnerRequestOutcome($agentConnectionOperation);
        return $sendResult;
    }

    /** @var string History value of a draft on the owner's request: it runs without a click */
    public const string OWNER_REQUEST_DRAFT_WITHOUT_CLICK = 'DRAFT_NO_CLICK';

    /** @var string History value of a send or create on the owner's request run by the owner's click on its card */
    public const string OWNER_REQUEST_CONFIRMED_BY_CLICK = 'OWNER_CLICK';

    /** @var string History value of a send or create on the owner's request in an evaluation harness step (no owner) */
    public const string OWNER_REQUEST_EVALUATION_HARNESS = 'EVALUATION_HARNESS';

    /**
     * Why the card of a send or create on the owner's request cannot reach the owner here; null when it can (or the call
     * is the owner's click on the stored step, or an evaluation harness step). No card: a conversation that cannot keep
     * the step, the owner on the phone line, a chat thread others read that cannot send the owner a direct message
     * with a button ({@see AgentConnectionChatStepCardsService::findReasonWithoutDirectMessageCard()}). Since 0.47.0.
     */
    protected function findReasonWithoutOwnerClickCard(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        if ($callProvenance === null || $callProvenance->stepConfirmationId !== null || $callProvenance->isEvalHarnessCall) {
            return null;
        }
        $conversation = $callProvenance->conversation;
        if (!$conversation instanceof AIConversation || !isset($conversation->id)) {
            return 'this conversation cannot keep the step for a click';
        }
        $messages = $callProvenance->conversationMessages ?? (isset($conversation->messages) ? $conversation->messages : null);
        if ($messages instanceof AIConversationMessages && $conversation->isOwnerOnThePhoneLine($messages->getElements())) {
            return 'the owner is on the phone line, where no card can be clicked';
        }
        return $this->getChatStepCardsService()->findReasonWithoutDirectMessageCard((int)$conversation->id, (int)$agentConnectionOperation->actingAccountId);
    }

    /**
     * How a send or create on the owner's request was confirmed, for its history entry: the owner's click on the stored
     * step, or an evaluation harness step. Null for any other consent (a decision model's verdict, a mandate): such a
     * step is refused.
     */
    protected function findOwnerRequestConfirmation(AgentConnectionOperation $agentConnectionOperation, OwnerConsentReservation $ownerConsentReservation): ?string
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        if ($callProvenance === null || $ownerConsentReservation->outcome !== OwnerConsentReservation::OUTCOME_UNGATED) {
            return null;
        }
        if ($callProvenance->stepConfirmationId !== null) {
            return static::OWNER_REQUEST_CONFIRMED_BY_CLICK;
        }
        return $callProvenance->isEvalHarnessCall ? static::OWNER_REQUEST_EVALUATION_HARNESS : null;
    }

    protected function getChatStepCardsService(): AgentConnectionChatStepCardsService
    {
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return $agentConnectionChatStepCardsService;
    }

    /**
     * The outcome line of a step on the owner's request ({@see ConnectionStepOutcomeConversationWidget}): through whose
     * account, to whom, how many files; nothing of the content. Once per owner message and connection.
     */
    protected function showOwnerRequestOutcome(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $ownerLabel = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? $this->getAgentConnectionsService()->describeAccount((int)$agentConnection->accountId) : null;
        $outcomeWidget = ConnectionStepOutcomeConversationWidget::forOperation($agentConnectionOperation, $ownerLabel);
        return $this->appendOwnerWidgetOnce($agentConnectionOperation, $outcomeWidget, ['connectionId' => (int)$agentConnection->id, 'operation' => $agentConnectionOperation->operation]);
    }

    /**
     * Marks a typed proposal of a step on the owner's explicit request: only the owner sees it with its buttons, the
     * others the waiting line ({@see StepProposalConversationWidget::markOnOwnerRequest()}). Nothing for any other
     * step or without a proposal.
     */
    protected function markProposalOnOwnerRequest(AgentConnectionOperation $agentConnectionOperation, ?ConversationWidget $proposalWidget): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if (!$proposalWidget instanceof StepProposalConversationWidget || $agentConnectionOperation->accessKind !== AgentConnectionAccess::KIND_OWNER_REQUEST
            || $agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
            return;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        $proposalWidget->markOnOwnerRequest(
            (int)$agentConnection->accountId,
            $agentConnectionsService->describeAccount((int)$agentConnection->accountId),
            $agentSpaceId !== null ? $agentConnectionsService->describeAgentSpace((int)$agentSpaceId) : null
        );
    }

    /**
     * The limit kinds of a gap that lies in the place, not in the connection: the connection is not released there, the
     * release caps the capability, a personal account is capped in a space, or it is "only for me"
     */
    public const array PLACE_LIMIT_KINDS = [
        AgentConnectionPermissionCell::LIMIT_RELEASE, AgentConnectionPermissionCell::LIMIT_NOT_RELEASED,
        AgentConnectionPermissionCell::LIMIT_PERSONAL_IN_SPACE, AgentConnectionPermissionCell::LIMIT_OWNER_ONLY,
    ];

    /** @var string The refusal widget is shown (`%s` what the person sees): the model says the reason in one or two sentences */
    public const string PERMISSION_REFUSAL_SHOWN = 'The reason with the three limits and the ways out is shown below as a widget (%s); tell the person the reason in one or two plain sentences and point to it without quoting its buttons.';

    /** @var string The same in a chat thread: the card with its buttons follows the answer */
    public const string PERMISSION_REFUSAL_CARD_FOLLOWS = 'The reason and the ways out follow your answer in the thread as a card with buttons; answer in one or two plain sentences and do not list the buttons.';

    /** The note for the model after the refusal widget was written */
    protected function buildRefusalShownNote(AgentConnectionOperation $agentConnectionOperation): string
    {
        if (static::isChatConnectionTurn($agentConnectionOperation)) {
            return static::PERMISSION_REFUSAL_CARD_FOLLOWS;
        }
        return sprintf(static::PERMISSION_REFUSAL_SHOWN, $this->isActingAccountTheOwner($agentConnectionOperation)
            ? 'the owner also sees "once through my own account"'
            : 'with the agent\'s own account where one may act there');
    }

    /**
     * Shows why a step through a connection is refused in this place ({@see ConnectionPermissionRefusalConversationWidget}):
     * the explainer's three limits, the connection "for the agent" that may act there, and the ways out; "once through
     * my own account" only for the connection's owner. Once per owner message, connection and capability; also in a
     * chat thread, whose card is posted from the row after the answer. Nothing outside a place (no agent space), in an
     * unattended or parallel call, or where no row is written. For every step of an account that is no chat
     * connection, a read too (a refused read in a conversation others read also keeps the button "continue in your
     * personal space" as one more way out, {@see requireAudienceFits()}). True when the widget is there.
     */
    protected function showPermissionRefusal(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): bool
    {
        if ($agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_CHAT) {
            return false;
        }
        $callProvenance = $agentConnectionOperation->callProvenance;
        $conversationId = $callProvenance?->conversationId ?? $callProvenance?->rootConversationId;
        $agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        if ($callProvenance === null || $conversationId === null || $agentSpaceId === null || $agentConnectionOperation->withholdsOwnerButtons
            || $callProvenance->isInParallelToolCallChild || $this->isRunUnattended($agentConnectionOperation) || !isset($agentConnectionOperation->agentConnection->id)) {
            return false;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        if ($aIConversationMessagesService->findToolRowDeliveryWithoutRow($callProvenance) !== null) {
            return false;
        }
        $refusalWidget = $this->buildPermissionRefusalWidget($agentConnectionOperation, $neededLevel, (int)$agentSpaceId);
        if ($refusalWidget === null) {
            return false;
        }
        $matchingFields = ['connectionId' => (int)$agentConnectionOperation->agentConnection->id, 'capability' => $agentConnectionOperation->capability];
        if ($this->isWidgetShownAfterOwnerMessage($callProvenance, (int)$conversationId, $refusalWidget, $matchingFields)) {
            return true;
        }
        return $aIConversationMessagesService->appendWidget($callProvenance, $refusalWidget)->isWritten();
    }

    /**
     * The refusal of the step in `$agentSpaceId` from the explainer; null when nothing stops there (the gap is not the
     * place's). "Once through my own account" only for the owner of a personal connection with the switch on and a
     * creating or sending step; in a chat thread the owner's own refused step without a connection "for the agent" that
     * may act there becomes the owner-only offer ({@see ConnectionPermissionRefusalConversationWidget::KIND_OWNER_REQUEST_OFFER}).
     */
    public function buildPermissionRefusalWidget(AgentConnectionOperation $agentConnectionOperation, string $neededLevel, int $agentSpaceId): ?ConnectionPermissionRefusalConversationWidget
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionsService = $this->getAgentConnectionsService();
        $isActingOwner = $this->isActingAccountTheOwner($agentConnectionOperation);
        $placeKey = AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace($agentSpaceId);
        $explanation = $this->getPermissionProfilesService()->explain($agentConnection, $agentConnectionOperation->capability, $placeKey, (int)$agentConnectionOperation->actingAccountId, $neededLevel, $isActingOwner);
        if ($explanation->stoppingLimitKind === null) {
            return null;
        }
        $offersOwnerRequest = $isActingOwner && $this->canOwnerRequestRunStep($agentConnectionOperation, $neededLevel);
        $refusalWidget = ConnectionPermissionRefusalConversationWidget::fromExplanation(
            $explanation,
            $agentConnection,
            $agentConnectionOperation->operation,
            (int)$agentConnectionOperation->actingAccountId,
            $offersOwnerRequest,
            !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? $agentConnectionsService->describeAccount((int)$agentConnection->accountId) : null,
            $this->getPermissionProposalsService()->buildProfileLink($agentConnection, $agentConnectionOperation->capability, $placeKey, false, $agentConnectionOperation->refusalChangeId)
        );
        if ($refusalWidget->offersOwnerRequest && $refusalWidget->findAgentConnectionId() === null && static::isChatConnectionTurn($agentConnectionOperation)) {
            $refusalWidget->asOwnerRequestOffer();
        }
        return $refusalWidget;
    }

    protected function getPermissionProfilesService(): AgentConnectionPermissionProfilesService
    {
        /** @var AgentConnectionPermissionProfilesService $permissionProfilesService */
        $permissionProfilesService = DDDService::instance()->getService(AgentConnectionPermissionProfilesService::class);
        return $permissionProfilesService;
    }

    protected function getPermissionProposalsService(): AgentConnectionPermissionProposalsService
    {
        /** @var AgentConnectionPermissionProposalsService $permissionProposalsService */
        $permissionProposalsService = DDDService::instance()->getService(AgentConnectionPermissionProposalsService::class);
        return $permissionProposalsService;
    }

    /** The place of the step in the owner's words (the conversation's audience), for the history */
    protected function describePlaceOfOperation(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        $conversationId = $agentConnectionOperation->getConversationId();
        return $conversationId !== null ? $this->getAgentConnectionsService()->describeConversationAudience($conversationId) : null;
    }

    /** Writes a REFUSED entry of the history (nothing before the DDL; a failure here never hides the refusal) */
    protected function recordPermissionRefusal(AgentConnectionOperation $agentConnectionOperation, string $limitKind, string $effectiveLevel, string $neededLevel, ?string $note): void
    {
        $refusalChange = $this->getPermissionChangesService()->recordRefusal($agentConnectionOperation, $limitKind, $effectiveLevel, $neededLevel, $this->describePlaceOfOperation($agentConnectionOperation), $note);
        $agentConnectionOperation->refusalChangeId = isset($refusalChange?->id) ? (int)$refusalChange->id : $agentConnectionOperation->refusalChangeId;
    }

    /** Which limit stops a step below its level: the connection's own level, the release, or the application's ceiling */
    protected function findLimitKindOfGap(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionOperation->agentConnection;
        $capability = $agentConnectionOperation->capability;
        $configuredLevel = AgentConnectionPermission::LEVEL_OFF;
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $configuredLevel = (string)$agentConnectionPermission->level;
            }
        }
        if (AgentConnectionPermission::rankOfLevel($configuredLevel) < AgentConnectionPermission::rankOfLevel($neededLevel)) {
            return AgentConnectionPermissionCell::LIMIT_SAME;
        }
        if (AgentConnectionPermission::rankOfLevel($agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability)) < AgentConnectionPermission::rankOfLevel($neededLevel)) {
            return AgentConnectionPermissionCell::LIMIT_APPLICATION_CEILING;
        }
        $agentConnectionAccess = $agentConnectionOperation->accessOfOperation;
        if ($agentConnectionAccess?->kind === AgentConnectionAccess::KIND_RELEASE
            && $agentConnectionsService->findPurposeOfConnection($agentConnection) === AgentConnection::PURPOSE_PERSONAL
            && AgentConnectionPermission::rankOfLevel($neededLevel) > AgentConnectionPermission::rankOfLevel(AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE)) {
            return AgentConnectionPermissionCell::LIMIT_PERSONAL_IN_SPACE;
        }
        return $agentConnectionAccess === null ? AgentConnectionPermissionCell::LIMIT_NOT_RELEASED : AgentConnectionPermissionCell::LIMIT_RELEASE;
    }

    /**
     * The ways out a refusal names, for the model: first a connection "for the agent" that may do the step here (the
     * standard way for spaces); then, only for the owner of a personal connection with the switch on and a creating or
     * sending step, the question "shall I send it through your own account?" — which only the owner's own yes in his
     * own words answers (the call then names the connection). Nobody else is offered the owner's path.
     */
    protected function buildWaysOutGuidance(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionOperation->agentConnection;
        $guidance = '';
        $agentConnectionReach = AgentConnectionReach::ofCall($agentConnectionOperation->callProvenance);
        $agentConnectionThatMay = $agentConnectionOperation->callProvenance !== null
            ? $agentConnectionsService->findAgentConnectionThatMay($agentConnection, $agentConnectionOperation->capability, $neededLevel, (int)$agentConnectionOperation->actingAccountId, $agentConnectionReach)
            : null;
        if ($agentConnectionThatMay !== null) {
            $guidance .= sprintf(' The connection "%s" (id %d, for the agent) may do this here: offer to use it instead and call the tool with `connection` = %d once the person agrees.',
                $agentConnectionThatMay->getLabel(), (int)$agentConnectionThatMay->id, (int)$agentConnectionThatMay->id);
        }
        if ($this->isActingAccountTheOwner($agentConnectionOperation) && $this->canOwnerRequestRunStep($agentConnectionOperation, $neededLevel)) {
            $isSendStep = $agentConnectionOperation->operation === AgentConnectionAction::OPERATION_SEND;
            $guidance .= sprintf(' Only because the person asking owns "%1$s": ask the owner in one short line whether to %2$s through his own account ("%3$s"). Only when the owner answers yes in his own message, call the same tool again with `connection` = %4$d; the owner then confirms the exact step himself. Never offer this to anyone else.',
                $agentConnection->getLabel(),
                $isSendStep ? 'send it' : 'do this step',
                $this->buildOwnerRequestOfferQuestion($agentConnectionOperation),
                (int)$agentConnection->id);
        }
        return $guidance;
    }

    /**
     * Whether the owner's explicit request could run the refused step: a creating or sending operation
     * ({@see AgentConnectionAccess::OWNER_REQUEST_OPERATIONS}; never a change, a removal or a read), not already the
     * request, not an unattended run (the gate refuses the request there), the gate's own answer for the request
     * ({@see AgentConnectionsService::mayUseOnOwnerRequest()}: the owner, the switch, and whatever a host narrows there),
     * and the connection's own level and the application's ceiling reach `$neededLevel` — the request skips only the
     * release of the place, so a connection that itself stays below the step (a calendar on "read") is never offered
     * this path.
     */
    protected function canOwnerRequestRunStep(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): bool
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if (!in_array($agentConnectionOperation->operation, AgentConnectionAccess::OWNER_REQUEST_OPERATIONS, true)
            || $agentConnectionOperation->accessKind === AgentConnectionAccess::KIND_OWNER_REQUEST
            || !isset($agentConnection->id) || $this->isRunUnattended($agentConnectionOperation)) {
            return false;
        }
        $ownerRequestReach = AgentConnectionReach::ofCall($agentConnectionOperation->callProvenance)
            ->withOwnerRequest((int)$agentConnection->id, $agentConnectionOperation->capability, $agentConnectionOperation->operation);
        if (!$this->getAgentConnectionsService()->mayUseOnOwnerRequest($agentConnection, $agentConnectionOperation->capability,
            $agentConnectionOperation->operation, $ownerRequestReach, (int)$agentConnectionOperation->actingAccountId)) {
            return false;
        }
        return !in_array($this->findLimitKindOfGap($agentConnectionOperation, $neededLevel),
            [AgentConnectionPermissionCell::LIMIT_SAME, AgentConnectionPermissionCell::LIMIT_APPLICATION_CEILING], true);
    }

    /**
     * The owner's question for the path "through your own account", by the kind of step: a send (a mail, a chat post)
     * keeps "send it" (key `ownerRequest.offer`); every other step is worded neutrally (key `ownerRequest.offerStep`)
     */
    public function buildOwnerRequestOfferQuestion(AgentConnectionOperation $agentConnectionOperation): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        return $agentConnectionOperation->operation === AgentConnectionAction::OPERATION_SEND
            ? $agentConnectionsService->getOwnerFacingText('ownerRequest.offer', 'Shall I send it through your own account?')
            : $agentConnectionsService->getOwnerFacingText('ownerRequest.offerStep', 'Shall I do it through your own account?');
    }

    protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
    {
        /** @var AgentConnectionPermissionChangesService $permissionChangesService */
        $permissionChangesService = DDDService::instance()->getService(AgentConnectionPermissionChangesService::class);
        return $permissionChangesService;
    }

    /**
     * The level the step needs, and the provider's grant for it (incremental consent). For the connection's owner a
     * button to the connection settings is shown when either is missing.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireLevel(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionOperation->agentConnection;
        $actingAccountId = (int)$agentConnectionOperation->actingAccountId;
        $this->requireAudienceFits($agentConnectionOperation);
        $this->findAccessOfOperation($agentConnectionOperation);
        if (!$agentConnectionOperation->isOperationAdmittedByAccess()) {
            $this->recordPermissionRefusal($agentConnectionOperation, AgentConnectionPermissionCell::LIMIT_OWNER_ONLY, AgentConnectionPermission::LEVEL_OFF, $neededLevel, 'only a new item on the owner\'s request');
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                'On the owner\'s explicit request the connection creates or sends only something new (a draft, a mail, an event); it never reads or answers an existing item here. Offer to continue in the owner\'s personal space.');
        }
        $level = $agentConnectionsService->getEffectiveLevel($agentConnection, $agentConnectionOperation->capability, $actingAccountId, $agentConnectionOperation->getReach());
        $connectionLabel = $agentConnection->getLabel();
        if (AgentConnectionPermission::rankOfLevel($level) < AgentConnectionPermission::rankOfLevel($neededLevel)) {
            $limitKind = $this->findLimitKindOfGap($agentConnectionOperation, $neededLevel);
            // a gap of the place (not released, capped there, a personal account in a space): the refusal with its chain
            // and ways out; raising the connection's own level would not help, so no button to the connection settings
            // the history entry first: the refusal's link names it
            $this->recordPermissionRefusal($agentConnectionOperation, $limitKind, $level, $neededLevel, null);
            $refusalShown = in_array($limitKind, static::PLACE_LIMIT_KINDS, true) && $this->showPermissionRefusal($agentConnectionOperation, $neededLevel);
            $offerWritten = !$refusalShown && $this->offerToExtendPermission($agentConnectionOperation, $neededLevel);
            $this->refuse(
                $agentConnectionOperation,
                AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                "The connection \"$connectionLabel\" allows {$agentConnectionOperation->capability} only at level $level here; this step needs $neededLevel. "
                . $this->buildLevelGapGuidance($agentConnectionOperation, $neededLevel, $offerWritten)
                . $this->buildWaysOutGuidance($agentConnectionOperation, $neededLevel)
                . ($refusalShown ? ' ' . $this->buildRefusalShownNote($agentConnectionOperation) : '')
            );
        }
        if ($agentConnectionsService->findMissingScopes($agentConnection, $agentConnectionOperation->capability, $neededLevel) !== []) {
            $this->recordPermissionRefusal($agentConnectionOperation, AgentConnectionPermissionCell::LIMIT_PROVIDER_CONSENT, $level, $neededLevel, null);
            $offerWritten = $this->offerToExtendPermission($agentConnectionOperation, $neededLevel);
            $this->refuse(
                $agentConnectionOperation,
                AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                "The provider has not granted \"$connectionLabel\" the permission this step needs ({$agentConnectionOperation->capability} at $neededLevel); nothing was done. "
                . ($offerWritten
                    ? 'A button that opens the connection settings to extend it is already shown below; tell the owner the permission is missing and point to the button below without quoting its label.'
                    : 'Its owner extends the permission in the connection settings (the provider asks for consent).')
            );
        }
        return $level;
    }

    /**
     * What the refusal of a step below its level says helps. The connection's own level is the answer only when IT is
     * below the step: when it is high enough and only this conversation's reach lowers it (the connection is not
     * released to the space, or the release does not share the capability or caps it, or the application's limit),
     * the reason is {@see AgentConnectionsService::explainLowerLevel()} and raising the connection's level is named as
     * no help. When both hold, both are named.
     */
    protected function buildLevelGapGuidance(AgentConnectionOperation $agentConnectionOperation, string $neededLevel, bool $offerWritten): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionOperation->agentConnection;
        $capability = $agentConnectionOperation->capability;
        $configuredLevel = AgentConnectionPermission::LEVEL_OFF;
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $configuredLevel = (string)$agentConnectionPermission->level;
            }
        }
        $lowerLevelReason = $agentConnectionsService->explainLowerLevel($agentConnection, $capability, (int)$agentConnectionOperation->actingAccountId, $agentConnectionOperation->getReach());
        $buttonLine = $offerWritten
            ? 'A button that opens the connection settings is already shown below; tell the owner the reason and point to the button below without quoting its label.'
            : '';
        if (AgentConnectionPermission::rankOfLevel($configuredLevel) >= AgentConnectionPermission::rankOfLevel($neededLevel) && $lowerLevelReason !== null) {
            return trim($lowerLevelReason . ' ' . $buttonLine);
        }
        $levelLine = $offerWritten
            ? 'A button that opens the connection settings is already shown below; tell the owner the permission is missing and point to the button below without quoting its label.'
            : 'Its owner raises the level in the connection settings.';
        return $lowerLevelReason !== null ? $levelLine . ' Besides: ' . $lowerLevelReason : $levelLine;
    }

    /**
     * Shows the connection's owner a button to the connection settings (extend the level, consent at the provider).
     * Once per owner message and widget type, read from the stored rows; true when the button is there.
     */
    protected function offerToExtendPermission(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): bool
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if (!$this->isActingAccountTheOwner($agentConnectionOperation)) {
            return false;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $extendWidget = ExtendConnectionPermissionConversationWidget::forConnection(
            (int)$agentConnection->id,
            $agentConnectionOperation->capability,
            $neededLevel,
            $agentConnectionsService->getOwnerFacingText('extendPermission.reason', 'The connection "%s" is missing a permission for this step.', $agentConnection->getLabel())
        )->withLevels(
            $agentConnectionsService->getEffectiveLevel($agentConnection, $agentConnectionOperation->capability, (int)$agentConnectionOperation->actingAccountId, $agentConnectionOperation->getReach()),
            $agentConnection->getLabel(),
            AgentConnectionPermission::rankOfLevel($agentConnectionsService->findHighestAllowedLevel($agentConnection, $agentConnectionOperation->capability)) >= AgentConnectionPermission::rankOfLevel($neededLevel)
        );
        return $this->appendOwnerWidgetOnce($agentConnectionOperation, $extendWidget, ['connectionId' => (int)$agentConnection->id, 'capability' => $agentConnectionOperation->capability]);
    }

    protected function isActingAccountTheOwner(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        return $agentConnectionOperation->callProvenance !== null && !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null
            && (int)$agentConnection->accountId === (int)$agentConnectionOperation->actingAccountId;
    }

    /**
     * Writes a widget for the owner once per owner message: a widget of the same type and the same `$matchingFields`
     * stored after that message counts as written (read from the rows, so it holds across processes and worker
     * messages). A turn that came in through a chat connection gets no widget: a chat shows no buttons. A parallel call
     * ({@see AgentToolCallProvenance::$isInParallelToolCallChild}) writes no conversation row: no widget, and the
     * operation notes it ({@see AgentConnectionOperation::$isOwnerButtonWithheldInParallelCall}) only when the same call
     * on its own would write it ({@see wouldWriteWidgetOncePerOwnerMessage()}).
     *
     * @param array<string, int|string> $matchingFields fields that tell two widgets of the type apart
     */
    protected function appendOwnerWidgetOnce(AgentConnectionOperation $agentConnectionOperation, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        if ($agentConnectionOperation->withholdsOwnerButtons) {
            return false;
        }
        $callProvenance = $agentConnectionOperation->callProvenance;
        if ($callProvenance !== null && $callProvenance->isInParallelToolCallChild) {
            // the hint "ask again on its own" only where the same call on its own shows the button
            $agentConnectionOperation->isOwnerButtonWithheldInParallelCall = $this->wouldWriteWidgetOncePerOwnerMessage($callProvenance, $conversationWidget, $matchingFields);
            return false;
        }
        return $this->writeOwnerWidgetOnce($agentConnectionOperation, $conversationWidget, $matchingFields);
    }

    /**
     * The write of {@see appendOwnerWidgetOnce()} once a widget may be written in this call.
     *
     * @param array<string, int|string> $matchingFields fields that tell two widgets of the type apart
     */
    protected function writeOwnerWidgetOnce(AgentConnectionOperation $agentConnectionOperation, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        return $this->appendWidgetOncePerOwnerMessage($agentConnectionOperation->callProvenance, $conversationWidget, $matchingFields);
    }

    /**
     * {@see appendOwnerWidgetOnce()} for a tool call that has no operation yet (the connection picker of a call that
     * names no connection): a widget of the same type and `$matchingFields` stored after the owner's message counts as
     * written; a turn that came in through a chat connection gets no widget, nor does a parallel call
     * ({@see AgentToolCallProvenance::$isInParallelToolCallChild}).
     *
     * @param array<string, int|string|array<int|string>> $matchingFields fields that tell two widgets of the type apart
     */
    public function appendWidgetOncePerOwnerMessage(?AgentToolCallProvenance $callProvenance, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        $conversationId = $callProvenance?->conversationId ?? $callProvenance?->rootConversationId;
        if ($callProvenance === null || $conversationId === null || $callProvenance->isInParallelToolCallChild || static::isChatConnectionCall($callProvenance)) {
            return false;
        }
        if ($this->isWidgetShownAfterOwnerMessage($callProvenance, $conversationId, $conversationWidget, $matchingFields)) {
            return true;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService->appendWidget($callProvenance, $conversationWidget)->isWritten();
    }

    /**
     * The checks of {@see appendWidgetOncePerOwnerMessage()} without writing and without its parallel-call stop: true
     * when the same call on its own would write the widget now (a conversation outside a chat thread, a row the writer
     * would deliver — {@see AIConversationMessagesService::findToolRowDeliveryWithoutRow()} — and no such widget shown
     * after the owner's message yet). Asked by a parallel call to decide its "ask again on its own" hint.
     *
     * @param array<string, int|string|array<int|string>> $matchingFields fields that tell two widgets of the type apart
     */
    public function wouldWriteWidgetOncePerOwnerMessage(?AgentToolCallProvenance $callProvenance, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        $conversationId = $callProvenance?->conversationId ?? $callProvenance?->rootConversationId;
        if ($callProvenance === null || $conversationId === null || static::isChatConnectionCall($callProvenance)) {
            return false;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        if ($aIConversationMessagesService->findToolRowDeliveryWithoutRow($callProvenance) !== null) {
            return false;
        }
        return !$this->isWidgetShownAfterOwnerMessage($callProvenance, $conversationId, $conversationWidget, $matchingFields);
    }

    /**
     * Whether a widget of the same type and `$matchingFields` is stored after the owner's message of the call (read from
     * the rows, so it holds across processes and worker messages).
     *
     * @param array<string, int|string|array<int|string>> $matchingFields fields that tell two widgets of the type apart
     */
    protected function isWidgetShownAfterOwnerMessage(AgentToolCallProvenance $callProvenance, int $conversationId, ConversationWidget $conversationWidget, array $matchingFields): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = AIConversation::getService()->find($conversationId);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $widgetRows = $conversation instanceof AIConversation ? $aIConversationMessagesService->findWidgetAndReactionRows($conversation) : null;
        if ($widgetRows !== null) {
            $ownerMessageIndex = (int)($callProvenance->sourceUserMessage->indexInConversation ?? -1);
            foreach (ShownConversationWidgets::buildFor($widgetRows)->findShownAfterIndex($ownerMessageIndex)->getElements() as $shownConversationWidget) {
                if ($shownConversationWidget->widgetType === $conversationWidget::WIDGET_TYPE && static::shownWidgetMatches($shownConversationWidget, $matchingFields)) {
                    return true;
                }
            }
        }
        return false;
    }


    /**
     * A refused consent of a mail send, in the words that keep it at ONE confirmation: before the mail was shown, the
     * preview is written and the model writes one short line; after it was shown, the model never asks again. Other
     * steps (and a chat thread, which shows no widget) keep the consent step's own text.
     */
    protected function buildMailConsentMissing(AgentConnectionOperation $agentConnectionOperation, OwnerConsentMissingException $consentMissing, bool $contentWasShown): OwnerConsentMissingException
    {
        if ($agentConnectionOperation->stepArguments->mailDraft === null) {
            return $consentMissing;
        }
        // nothing was stored: a step of the same tool from an earlier turn waits; the answer names it, no preview
        if ($agentConnectionOperation->callProvenance?->isWriteHeldForEarlierWaitingStep ?? false) {
            return $consentMissing;
        }
        if ($contentWasShown) {
            return new OwnerConsentMissingException(static::MAIL_PREVIEW_NOT_AGREED, 0, $consentMissing);
        }
        // a step stored for the owner's click whose widget is the tool's own proposal: that proposal is the preview
        if ($agentConnectionOperation->stepProposalWidget !== null && ($agentConnectionOperation->callProvenance?->isWriteAwaitingOwnerClick ?? false)) {
            return $consentMissing;
        }
        if (!$this->showMailPreview($agentConnectionOperation, MailDraftPreviewConversationWidget::STATUS_DRAFT)) {
            return $consentMissing;
        }
        return new OwnerConsentMissingException(static::MAIL_PREVIEW_SHOWN, 0, $consentMissing);
    }

    /**
     * Shows the step's exact mail as a tool-written preview (once per owner message and content): DRAFT with the send
     * button, or SENT. True when the preview is there.
     */
    protected function showMailPreview(AgentConnectionOperation $agentConnectionOperation, string $status): bool
    {
        $mailDraftPreviewWidget = MailDraftPreviewConversationWidget::forOperation($agentConnectionOperation, $status);
        if ($mailDraftPreviewWidget === null) {
            return false;
        }
        $this->markProposalOnOwnerRequest($agentConnectionOperation, $mailDraftPreviewWidget);
        return $this->appendOwnerWidgetOnce($agentConnectionOperation, $mailDraftPreviewWidget, ['contentHash' => $mailDraftPreviewWidget->contentHash, 'status' => $status]);
    }

    /**
     * Why an attended step waits for the owner's yes although the connection's level is SEND_BY_RULE (a line for the
     * model, so it can tell the owner why and what would let the step run), or null when no rule reason applies (a
     * removal, a file of a chat post, a place that asks for consent).
     */
    protected function findReasonSendByRuleAsked(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        if (in_array($agentConnectionOperation->operation, AgentConnectionPermission::REMOVING_OPERATIONS, true)) {
            return null;
        }
        if ($this->findUntrustedSignalLabelsOfOperation($agentConnectionOperation) !== []) {
            return static::SEND_BY_RULE_NOT_COVERED_UNTRUSTED_READ;
        }
        return $this->findReasonSendByRuleDoesNotCover($agentConnectionOperation);
    }

    /** The consent refusal with the SEND_BY_RULE reason appended (unchanged without a reason) */
    protected function appendSendByRuleReason(OwnerConsentMissingException $consentMissing, ?string $sendByRuleReason): OwnerConsentMissingException
    {
        if ($sendByRuleReason === null || str_contains($consentMissing->getMessage(), $sendByRuleReason)) {
            return $consentMissing;
        }
        return new OwnerConsentMissingException($consentMissing->getMessage() . ' ' . $sendByRuleReason, 0, $consentMissing);
    }

    /**
     * Whether SEND_BY_RULE covers the step without asking: every recipient is internal, or — in an attended run outside
     * a chat thread — every recipient is an address the owner wrote in their own messages of this conversation (the
     * owner's order names whom it reaches; a tool result or a mail the agent read never counts).
     * {@see findReasonSendByRuleDoesNotCover()} names why not.
     */
    protected function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->findReasonSendByRuleDoesNotCover($agentConnectionOperation) === null;
    }

    /**
     * Why SEND_BY_RULE does not cover the step (one of the `SEND_BY_RULE_NOT_COVERED_*` lines for the model), or null
     * when it does.
     *
     * A conversation that others of its space READ counts like a private one: only the account a conversation belongs
     * to writes its user TEXT rows (the write routes resolve the conversation with `findWritableConversation()`; a
     * reader's write answers 404), so an address in those rows is the owner's. The step must be the conversation
     * owner's own (acting account = the conversation's account); a chat thread (a channel thread others write in, or a
     * turn that came in through a chat connection) and an unattended run are never covered for an outside recipient.
     */
    protected function findReasonSendByRuleDoesNotCover(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        if ($this->areAllRecipientsInternal($agentConnectionOperation)) {
            return null;
        }
        if ($agentConnectionOperation->recipients === [] || $agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_CHAT) {
            return static::SEND_BY_RULE_NOT_COVERED_TARGET;
        }
        if ($this->isRunUnattended($agentConnectionOperation)) {
            return static::SEND_BY_RULE_NOT_COVERED_UNATTENDED;
        }
        if (!$this->isStepOfConversationOwner($agentConnectionOperation)) {
            return static::SEND_BY_RULE_NOT_COVERED_NOT_OWNERS_CONVERSATION;
        }
        if (static::isChatConnectionTurn($agentConnectionOperation) || $this->isInSharedChatThread($agentConnectionOperation)) {
            return static::SEND_BY_RULE_NOT_COVERED_CHAT_THREAD;
        }
        $ownerNamedAddresses = $this->findAddressesNamedByOwner($agentConnectionOperation);
        foreach ($agentConnectionOperation->recipients as $recipient) {
            if (!in_array(mb_strtolower(trim($recipient)), $ownerNamedAddresses, true)) {
                return static::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER;
            }
        }
        return null;
    }

    /**
     * Whether the step is the conversation owner's: the acting account is the account the conversation belongs to. A
     * call without a conversation is no owner's order; an unknown owner is read as the acting account only through
     * the conversation itself.
     */
    protected function isStepOfConversationOwner(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        if ($callProvenance === null || ($callProvenance->conversation?->id ?? null) === null || $agentConnectionOperation->actingAccountId === null) {
            return false;
        }
        $conversationAccountId = $callProvenance->conversation->accountId ?? $callProvenance->conversationOwnerAccountId;
        return $conversationAccountId !== null && (int)$conversationAccountId === (int)$agentConnectionOperation->actingAccountId;
    }

    /**
     * The mail addresses (lower case) in the owner's own text rows up to the turn's owner message — never a row the
     * platform wrote for the owner, one the injection check blocked, one another account typed
     * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState::$otherAccountWrittenOwnerMessageIndexes}) or
     * one a verified admin typed while operating the owner's session.
     *
     * @return string[]
     */
    public function findAddressesNamedByOwner(AgentConnectionOperation $agentConnectionOperation): array
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        $ownerMessageIndex = $callProvenance?->sourceUserMessage?->indexInConversation ?? null;
        $conversation = $callProvenance?->conversation;
        $messages = $callProvenance?->conversationMessages ?? ($conversation instanceof AIConversation && isset($conversation->messages) ? $conversation->messages : null);
        if ($ownerMessageIndex === null || !$messages instanceof AIConversationMessages) {
            return [];
        }
        $agentWorkingState = $conversation instanceof AIConversation ? $conversation->getAgentWorkingState() : null;
        $conversationAccountId = $conversation instanceof AIConversation && isset($conversation->accountId) ? (int)$conversation->accountId : null;
        $ownerNamedAddresses = [];
        foreach ($messages->getRowsSortedByIndex() as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex === null || $rowIndex > (int)$ownerMessageIndex || !$row->isOwnerText()) {
                continue;
            }
            // a row the platform wrote, one the injection check blocked, one another account typed or another admin
            // typed while operating the session: no address the owner wrote (an admin's own row in their own
            // conversation carries the admin stamp as well and stays the owner's)
            if ($agentWorkingState !== null
                && (in_array($rowIndex, $agentWorkingState->platformWrittenOwnerMessageIndexes, true) || $agentWorkingState->isOwnerMessageSecurityFiltered($rowIndex)
                    || $agentWorkingState->isOwnerMessageWrittenByOtherAccount($rowIndex)
                    || $this->isOwnerRowTypedByAnotherAdmin($agentWorkingState, $row, $conversationAccountId))
            ) {
                continue;
            }
            preg_match_all('/[^\s<>"\'(),;:\[\]]+@[^\s<>"\'(),;:\[\]]+\.[^\s<>"\'(),;:\[\]]+/u', (string)($row->message ?? ''), $addressMatches);
            foreach ($addressMatches[0] as $address) {
                $ownerNamedAddresses[] = mb_strtolower(rtrim($address, '.!?'));
            }
        }
        return array_values(array_unique($ownerNamedAddresses));
    }

    /**
     * Whether a verified admin who is NOT the conversation's account typed the owner row while operating the session
     * (impersonation, the admin's login on the owner's session). An admin's own row in their own conversation is
     * stamped too ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService}) and
     * stays the owner's; an unknown conversation account counts as another.
     */
    protected function isOwnerRowTypedByAnotherAdmin(AgentWorkingState $agentWorkingState, AIConversationMessage $row, ?int $conversationAccountId): bool
    {
        if (!isset($row->id, $row->indexInConversation)) {
            return false;
        }
        $adminAccountId = $agentWorkingState->findAdminAccountIdOfOwnerMessage((int)$row->indexInConversation, (int)$row->id);
        return $adminAccountId !== null && $adminAccountId !== $conversationAccountId;
    }

    /**
     * Whether the conversation of the call is a thread in a chat channel that others read and write in: an address
     * there may come from another person of the channel, so it names no recipient for the rule. A conversation that
     * members of its space only read is no such thread ({@see findReasonSendByRuleDoesNotCover()}).
     */
    protected function isInSharedChatThread(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $conversationId = $agentConnectionOperation->callProvenance?->conversation?->id ?? null;
        if ($conversationId === null) {
            return true;
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService->isSharedChatThread((int)$conversationId);
    }

    /**
     * Whether others read the conversation of the call (a shared chat thread, or a conversation members of its space
     * read). No longer read by the SEND_BY_RULE check, which covers a conversation others only read
     * ({@see findReasonSendByRuleDoesNotCover()}); kept for applications that call or override it.
     */
    protected function isReadByOthers(AgentConnectionOperation $agentConnectionOperation): bool
    {
        $conversationId = $agentConnectionOperation->callProvenance?->conversation?->id ?? null;
        if ($conversationId === null) {
            return true;
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService->isConversationSharedWithOthers((int)$conversationId, $agentConnectionOperation->agentConnection);
    }

    /** A turn whose owner message came in through a chat connection (a chat thread shows no buttons) */
    public static function isChatConnectionTurn(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return static::isChatConnectionCall($agentConnectionOperation->callProvenance);
    }

    /** Whether the call's turn came in through a chat connection (a chat shows no buttons) */
    public static function isChatConnectionCall(?AgentToolCallProvenance $callProvenance): bool
    {
        return ($callProvenance?->sourceUserMessage?->ownerDevice?->kind ?? null) === OwnerDevice::KIND_CHAT_CONNECTION;
    }

    /** @param array<string, int|string|array<int|string>> $matchingFields a list value matches the same list, in order */
    public static function shownWidgetMatches(ShownConversationWidget $shownConversationWidget, array $matchingFields): bool
    {
        $shownFields = $shownConversationWidget->widgetBlock?->getFieldsAsArray() ?? [];
        foreach ($matchingFields as $fieldName => $fieldValue) {
            $shownValue = $shownFields[$fieldName] ?? '';
            if (is_array($fieldValue) || is_array($shownValue)) {
                if (!is_array($fieldValue) || !is_array($shownValue) || array_map('strval', array_values($shownValue)) !== array_map('strval', array_values($fieldValue))) {
                    return false;
                }
                continue;
            }
            if ((string)$shownValue !== (string)$fieldValue) {
                return false;
            }
        }
        return true;
    }

    /**
     * Shows the state of the step's connection where it blocks the step (expired, paused, failing): the live
     * {@see ConnectionStatusConversationWidget} with "Reconnect", once per owner message and connection, in an attended
     * run. True when the widget is there.
     */
    protected function showConnectionStatus(AgentConnectionOperation $agentConnectionOperation, string $reason): bool
    {
        if ($this->isRunUnattended($agentConnectionOperation) || !isset($agentConnectionOperation->agentConnection->id)) {
            return false;
        }
        $connectionStatusWidget = ConnectionStatusConversationWidget::forBlockedConnection((int)$agentConnectionOperation->agentConnection->id, $reason, $agentConnectionOperation->capability);
        return $this->appendWidgetOncePerOwnerMessage(
            $agentConnectionOperation->callProvenance,
            $connectionStatusWidget,
            ['connectionIds' => $connectionStatusWidget->connectionIds, 'reason' => (string)$connectionStatusWidget->reason]
        );
    }

    /**
     * The audience rule: in a conversation others read (a shared chat thread, or a conversation the host says others
     * read) a connection is used only through a release to that conversation's space; the owner's own access does
     * not count there. What it reads would be seen by the conversation's readers.
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireAudienceFits(AgentConnectionOperation $agentConnectionOperation): void
    {
        $conversationId = $agentConnectionOperation->getConversationId();
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionOperation->agentConnection;
        if ($conversationId === null || !$agentConnectionsService->isConversationSharedWithOthers($conversationId, $agentConnection)) {
            return;
        }
        if ($agentConnectionsService->getAccessOfAccount($agentConnection, (int)$agentConnectionOperation->actingAccountId, $agentConnectionOperation->getReach()) !== null) {
            return;
        }
        $connectionLabel = $agentConnection->getLabel();
        $isOwnerOnly = $agentConnectionsService->getVisibility($agentConnection) === AgentConnectionsService::VISIBILITY_OWNER_ONLY;
        $whyNot = $isOwnerOnly
            ? "the connection \"$connectionLabel\" is set to \"only for me\""
            : "the connection \"$connectionLabel\" is not released to this conversation's space";
        $neededLevel = AgentConnectionPermission::levelNeededFor($agentConnectionOperation->operation, $agentConnectionOperation->recipients !== []);
        $this->recordPermissionRefusal($agentConnectionOperation, $isOwnerOnly ? AgentConnectionPermissionCell::LIMIT_OWNER_ONLY : AgentConnectionPermissionCell::LIMIT_NOT_RELEASED, AgentConnectionPermission::LEVEL_OFF, $neededLevel, null);
        $waysOut = $this->buildWaysOutGuidance($agentConnectionOperation, $neededLevel);
        // the refusal with its chain and ways out (in a chat thread posted as a card with buttons after the answer); a
        // read keeps "continue in your personal space" below it as one more way out
        $refusalShown = $this->showPermissionRefusal($agentConnectionOperation, $neededLevel);
        $refusalShownNote = $refusalShown ? ' ' . $this->buildRefusalShownNote($agentConnectionOperation) : '';
        if ($agentConnectionsService->isSharedChatThread($conversationId)) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "This conversation is a shared chat thread that other people read, and $whyNot. Its data is not used here. Tell the owner plainly and offer to continue in a direct message." . $waysOut . $refusalShownNote);
        }
        $audienceDescription = $agentConnectionsService->describeConversationAudience($conversationId);
        if ($refusalShown && in_array($agentConnectionOperation->operation, AgentConnectionAccess::OWNER_REQUEST_OPERATIONS, true)) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                "This conversation is in $audienceDescription, and $whyNot, so it is not used here." . $waysOut . $refusalShownNote);
        }
        $offerWritten = $this->offerToContinueInPersonalSpace($agentConnectionOperation, $connectionLabel, $audienceDescription);
        $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
            "This conversation is in $audienceDescription, and $whyNot, so its data is not used here. "
            . ($offerWritten
                ? 'A button that continues the request in the owner\'s personal space is already shown below; tell the owner this in one or two plain sentences and point to the button below without quoting its label. Do not repeat or guess any of the private data.'
                : 'Tell the owner this in one or two plain sentences and offer to continue in a conversation of the owner\'s personal space.')
            . $waysOut . $refusalShownNote
        );
    }

    /**
     * Shows the owner a button that starts the same request in a new conversation of the owner's personal space (the
     * branch: nothing of the private data enters this conversation). Only for the connection's own owner and only
     * when a tool call of a conversation asked; true when the button is there.
     */
    protected function offerToContinueInPersonalSpace(AgentConnectionOperation $agentConnectionOperation, string $connectionLabel, string $audienceDescription): bool
    {
        if (!$this->isActingAccountTheOwner($agentConnectionOperation)) {
            return false;
        }
        $ownerRequest = (string)($agentConnectionOperation->callProvenance->sourceUserMessage->message ?? '');
        if (trim($ownerRequest) === '') {
            return false;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $continueWidget = ContinueInPersonalSpaceConversationWidget::forRequest(
            $ownerRequest,
            $agentConnectionsService->getOwnerFacingText('continueInPersonalSpace.reason', '"%s" is only for you, and this conversation is in %s.', $connectionLabel, $audienceDescription)
        );
        // "view the permission" beside "continue in your personal space": the profile at the row of this place
        $agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        // an application's own space becomes the working context of the new personal conversation
        $continueWidget->workingContextAgentSpaceId = $this->findWorkingContextAgentSpaceIdToContinueWith($agentSpaceId);
        if ($agentSpaceId !== null) {
            $continueWidget->permissionLink = $this->getPermissionProposalsService()->buildProfileLink(
                $agentConnectionOperation->agentConnection,
                $agentConnectionOperation->capability,
                AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace((int)$agentSpaceId)
            );
        }
        return $this->appendOwnerWidgetOnce($agentConnectionOperation, $continueWidget);
    }

    /**
     * The application's space `$agentSpaceId` the "continue in your personal space" button hands on as the new
     * conversation's working context ({@see AgentWorkingContextsService}); null without working contexts in use, for an
     * anchored space (shared, personal) and without a space. The start checks it again for the owner.
     */
    protected function findWorkingContextAgentSpaceIdToContinueWith(?int $agentSpaceId): ?int
    {
        if ($agentSpaceId === null || $agentSpaceId < 1) {
            return null;
        }
        try {
            /** @var AgentWorkingContextsService $agentWorkingContextsService */
            $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
            /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
            $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
            if (!$agentWorkingContextsService->isWorkingContextFeatureUsable() || $agentSpaceAnchorsService->findAnchorOfAgentSpaceId($agentSpaceId) !== null) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }
        return $agentSpaceId;
    }

    /**
     * The connected drives a drive search of this call leaves out because the gate refuses them here: every connection
     * the acting account reaches that offers FILES (a level above OFF in its settings) and is CONNECTED, but whose
     * FILES level in this call's reach is OFF. Each one runs into the same gates as a read of the connection tools
     * ({@see requireLevel()}, which asks {@see requireAudienceFits()} first): in a conversation others read, a
     * connection without access here is refused by the audience gate (its owner sees `ContinueInPersonalSpace`, a
     * shared chat thread no button); otherwise the level gate refuses (its owner sees `ExtendConnectionPermission`).
     * Anyone but the connection's owner gets the reason only. A parallel call (a fork-join child) writes no button: the
     * drive is named with the reason and "ask again on its own to get the button". When another connected drive is
     * searchable in the same call, no skipped drive gets a button either ({@see AgentConnectionOperation::$withholdsOwnerButtons}):
     * the request is served by that drive, and a button for an unrelated connection would only confuse the owner; the
     * line names the drive and the note says to bring it up only when the asked files lie there. The same holds when the
     * search found files elsewhere (`$isAnswerFoundElsewhere`, e.g. in the own drive): a broad search that skips a
     * connection says so in its result only and writes no card. A connection the request names
     * ({@see isConnectionNamedInRequest()}: the owner's message or the search words name it) is an explicit target: its
     * owner gets the button in every case. Nothing of a drive is read. In an evaluation case's
     * workspace only FAKE connections count (no other drive is mounted there).
     *
     * @param bool $isAnswerFoundElsewhere the search found files in another place
     * @param string $searchWords the search's words and place argument (a connection named there is an explicit target)
     */
    public function findSkippedConnectionDrivesOfCall(AgentToolCallProvenance $callProvenance, bool $isAnswerFoundElsewhere = false, string $searchWords = ''): AgentDriveSkippedConnectionDrives
    {
        $skippedConnectionDrives = new AgentDriveSkippedConnectionDrives();
        $actingAccountId = $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(AuthService::instance()->getAccount()?->id !== null ? (int)AuthService::instance()->getAccount()->id : null);
        if ($actingAccountId === null) {
            return $skippedConnectionDrives;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnectionReach = AgentConnectionReach::ofCall($callProvenance);
        $refusedDriveConnections = [];
        $isAnotherDriveSearched = false;
        foreach ($this->findDriveConnectionCandidatesOfCall($actingAccountId, $agentConnectionReach)->getElements() as $agentConnection) {
            if ($agentConnection->status !== AgentConnection::STATUS_CONNECTED
                || ($callProvenance->workspaceKey !== null && $agentConnection->provider !== AgentConnection::PROVIDER_FAKE)
                || !$agentConnectionsService->offersCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES)) {
                continue;
            }
            if ($agentConnectionsService->getEffectiveLevel($agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $actingAccountId, $agentConnectionReach) !== AgentConnectionPermission::LEVEL_OFF) {
                $isAnotherDriveSearched = true;
                continue;
            }
            $refusedDriveConnections[] = $agentConnection;
        }
        foreach ($refusedDriveConnections as $agentConnection) {
            $agentConnectionOperation = AgentConnectionOperation::create(
                $agentConnection,
                AgentConnectionPermission::CAPABILITY_FILES,
                AgentConnectionAction::OPERATION_SEARCH,
                (string)($callProvenance->toolName ?? 'findFiles'),
                $actingAccountId,
                $callProvenance
            );
            // another connected drive serves this search, or the search found files elsewhere: the request most likely
            // needs those, so the gate refuses this drive without a card for its owner; a connection the request names
            // is an explicit target and keeps its card
            $isConnectionNamed = $this->isConnectionNamedInRequest($agentConnection, $callProvenance, $searchWords);
            $isLeftOutBesideSearchedDrives = $isAnotherDriveSearched && !$isConnectionNamed;
            $isLeftOutBesideFoundFiles = $isAnswerFoundElsewhere && !$isAnotherDriveSearched && !$isConnectionNamed;
            $agentConnectionOperation->withholdsOwnerButtons = $isLeftOutBesideSearchedDrives || $isLeftOutBesideFoundFiles;
            $isRefusedByAudience = $agentConnectionReach->aIConversationId !== null
                && $agentConnectionsService->isConversationSharedWithOthers($agentConnectionReach->aIConversationId, $agentConnection)
                && $agentConnectionsService->getAccessOfAccount($agentConnection, $actingAccountId, $agentConnectionReach) === null;
            try {
                $this->requireLevel($agentConnectionOperation, AgentConnectionPermission::LEVEL_READ);
                continue;
            } catch (AgentConnectionRefusedException $refused) {
                $skippedConnectionDrive = AgentDriveSkippedConnectionDrive::of(
                    (int)$agentConnection->id,
                    $agentConnection->getLabel(),
                    $isRefusedByAudience
                        ? ($agentConnectionsService->getVisibility($agentConnection) === AgentConnectionsService::VISIBILITY_OWNER_ONLY
                            ? 'its connection is "only for me" and others read this conversation'
                            : 'its connection is not released to this conversation\'s space and others read this conversation')
                        : 'FILES is OFF for this connection here',
                    $refused->getMessage(),
                    $agentConnectionOperation->isOwnerButtonWithheldInParallelCall,
                    $isLeftOutBesideSearchedDrives,
                    $isLeftOutBesideFoundFiles
                );
                $skippedConnectionDrives->add($skippedConnectionDrive);
            }
        }
        return $skippedConnectionDrives;
    }

    /**
     * Whether the request names this connection, which makes it the explicit target of a broad search: its display
     * name (also without a trailing part in brackets, `Anna (Google)` → `Anna`) or its address appears in the owner's
     * message or in the search's words, case-insensitive. Names shorter than three characters never count.
     */
    protected function isConnectionNamedInRequest(AgentConnection $agentConnection, AgentToolCallProvenance $callProvenance, string $searchWords): bool
    {
        $requestText = mb_strtolower(trim((string)($callProvenance->sourceUserMessage->message ?? '') . "\n" . $searchWords));
        if (trim($requestText) === '') {
            return false;
        }
        $displayName = trim((string)($agentConnection->displayName ?? ''));
        $connectionNames = [
            $displayName,
            trim((string)preg_replace('/\s*\([^)]*\)\s*$/u', '', $displayName)),
            trim((string)($agentConnection->externalAddress ?? '')),
        ];
        foreach (array_unique($connectionNames) as $connectionName) {
            if (mb_strlen($connectionName) >= 3 && str_contains($requestText, mb_strtolower($connectionName))) {
                return true;
            }
        }
        return false;
    }

    /** The connections a drive search of the acting account may skip ({@see findSkippedConnectionDrivesOfCall()}) */
    protected function findDriveConnectionCandidatesOfCall(int $actingAccountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        return $this->getAgentConnectionsService()->findUsableConnectionsOfAccount($actingAccountId, $agentConnectionReach);
    }

    /** @var int The parents a target line walks up at most */
    public const int MAXIMUM_TARGET_PATH_DEPTH = 12;

    /** @var string The drive a target lies in when it has no shared drive */
    public const string MY_DRIVE_NAME = 'My Drive';

    /**
     * Where a file step writes, from the provider, not from the tool: `Where: account <address> · connection <label> ·
     * drive <shared drive or My Drive> · target <folder path>/<name>`. The folder is the step's parent folder, else the
     * parent of its item; a folder the token cannot read ends the path there. Every name in it is escaped
     * ({@see UnsafeNameCharacters::escapeUnsafeNameCharacters()}): a control, text-direction or invisible character of
     * a name reads `<U+202E>`, a clean line stays byte-identical.
     */
    public function buildFileTargetLine(AgentConnectionOperation $agentConnectionOperation): string
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $fileTargetPlace = $this->resolveFileTargetPlace($agentConnectionOperation);
        $pathNames = $fileTargetPlace->folderNames;
        if ($fileTargetPlace->targetName !== null && $fileTargetPlace->targetName !== '') {
            $pathNames[] = $fileTargetPlace->targetName;
        }
        return UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
            'Where: account %s · connection %s · drive %s · target %s',
            (string)($agentConnection->externalAddress ?? '?'),
            $agentConnection->getLabel(),
            $fileTargetPlace->driveName,
            $pathNames !== [] ? implode('/', $pathNames) : '(top of the drive)'
        ));
    }

    /**
     * The place of a file step as the provider has it ({@see AgentConnectionFileTargetPlace}): the drive, the folder
     * path (from the step's parent folder, else from the parent of its item) and the names. Kept on the operation, so
     * the target line and the consent lines read the provider once.
     */
    public function resolveFileTargetPlace(AgentConnectionOperation $agentConnectionOperation): AgentConnectionFileTargetPlace
    {
        if ($agentConnectionOperation->fileTargetPlace !== null) {
            return $agentConnectionOperation->fileTargetPlace;
        }
        $stepArguments = $agentConnectionOperation->stepArguments;
        $fileTargetPlace = new AgentConnectionFileTargetPlace();
        $fileTargetPlace->targetName = $stepArguments->fileName;
        $adapter = $this->findDriveAdapterOfConnection($agentConnectionOperation->agentConnection);
        if ($adapter instanceof DriveAgentConnectionAdapter) {
            $folderId = $stepArguments->parentFolderId;
            try {
                if ($stepArguments->itemId !== null && $stepArguments->itemId !== '') {
                    $driveItem = $adapter->getDriveItem($stepArguments->itemId);
                    $fileTargetPlace->currentItemName = $driveItem->name;
                    $fileTargetPlace->item = $driveItem;
                    $fileTargetPlace->targetName ??= $driveItem->name;
                    if ($folderId === null || $folderId === '') {
                        $folderId = $driveItem->parentIds[0] ?? null;
                    }
                }
                $visitedIds = [];
                for ($depth = 0; $folderId !== null && $folderId !== '' && $depth < static::MAXIMUM_TARGET_PATH_DEPTH && !in_array($folderId, $visitedIds, true); $depth++) {
                    $visitedIds[] = $folderId;
                    $folderItem = $adapter->getDriveItem($folderId);
                    if ($folderItem->driveId !== null && $folderItem->driveId === $folderItem->itemId) {
                        $fileTargetPlace->driveName = $folderItem->name;
                        break;
                    }
                    if (in_array($folderItem->itemId, ['root', 'my-drive'], true) || $folderItem->parentIds === []) {
                        if (!in_array($folderItem->itemId, ['root', 'my-drive'], true)) {
                            array_unshift($fileTargetPlace->folderNames, $folderItem->name);
                        }
                        break;
                    }
                    array_unshift($fileTargetPlace->folderNames, $folderItem->name);
                    $folderId = $folderItem->parentIds[0] ?? null;
                }
            } catch (AgentConnectionRefusedException) {
                // a parent the token cannot read: the path starts below it
            }
        }
        $agentConnectionOperation->fileTargetPlace = $fileTargetPlace;
        return $fileTargetPlace;
    }

    /** @var int The characters of a new file's text the consent step names; a longer text is named by its start */
    public const int CONSENT_FILE_TEXT_CHARACTERS = 300;

    /**
     * The owner-consent step of a file write in the owner's terms, from the provider's place and the step's arguments:
     * what is done to which name in which folder of which drive, and what follows for the owner. The approval lines
     * name an id and a dump of the content; the consent check asks whether the agent named this step and its
     * consequence, and an id the owner never saw, a "consequence" that is the file's text or a generic drive name could
     * never be matched (a clear explanation and a yes scored 0.09–0.68). Set for a new text file,
     * a move to the trash, a rename and a move; every other file step keeps the approval lines. The names (item, new
     * name, folder, drive) are escaped ({@see UnsafeNameCharacters::escapeUnsafeNameCharacters()}), the file's text is
     * not; a line of clean names stays byte-identical.
     */
    public function applyFileConsentLines(AgentConnectionOperation $agentConnectionOperation): void
    {
        $stepArguments = $agentConnectionOperation->stepArguments;
        $fileTargetPlace = $this->resolveFileTargetPlace($agentConnectionOperation);
        $itemName = '"' . UnsafeNameCharacters::escapeUnsafeNameCharacters($fileTargetPlace->currentItemName ?? (string)$stepArguments->itemId) . '"';
        $folderDescription = UnsafeNameCharacters::escapeUnsafeNameCharacters($fileTargetPlace->describeFolder());
        $newName = UnsafeNameCharacters::escapeUnsafeNameCharacters((string)$stepArguments->fileName);
        $stepKind = $stepArguments->stepKind;
        if ($agentConnectionOperation->operation === AgentConnectionAction::OPERATION_CREATE && $stepKind === ''
            && $stepArguments->fileName !== null && $stepArguments->fileText !== null
        ) {
            $fileText = trim($stepArguments->fileText);
            $namedText = mb_strlen($fileText) > static::CONSENT_FILE_TEXT_CHARACTERS
                ? mb_substr($fileText, 0, static::CONSENT_FILE_TEXT_CHARACTERS) . '…'
                : $fileText;
            $agentConnectionOperation->consentStepLine = 'create the text file "' . $newName . '" with the text "' . $namedText . '" in ' . $folderDescription;
            $agentConnectionOperation->consentConsequenceLine = 'the new file stays in that drive until someone deletes it';
            return;
        }
        if ($stepKind === AgentConnectionDriveStepsService::STEP_TRASH) {
            $agentConnectionOperation->consentStepLine = 'move ' . $itemName . ' from ' . $folderDescription . ' to the trash';
            $agentConnectionOperation->consentConsequenceLine = 'it is gone from that folder; it lies in the trash of the drive, where it can still be restored';
            return;
        }
        if ($stepKind === AgentConnectionDriveStepsService::STEP_RENAME && $stepArguments->fileName !== null) {
            $agentConnectionOperation->consentStepLine = 'rename ' . $itemName . ' in ' . $folderDescription . ' to "' . $newName . '"';
            $agentConnectionOperation->consentConsequenceLine = 'only the name changes; the item keeps its folder and its content';
            return;
        }
        if ($stepKind === AgentConnectionDriveStepsService::STEP_MOVE) {
            $agentConnectionOperation->consentStepLine = 'move ' . $itemName . ' into ' . $folderDescription;
            $agentConnectionOperation->consentConsequenceLine = 'it is no longer in its current folder but in that one';
        }
    }

    /**
     * A file step that creates a name at the provider (a new text file, folder, upload or document, a rename, the parts
     * and folders of a batch copy) is refused when a new name holds a control, text-direction or invisible character, or
     * only joiners and blanks ({@see UnsafeNameCharacters::findUnsafeNameCharactersReason()}, reason code
     * `NAME_UNSAFE_CHARACTERS`): before the consent card, the approval request and any provider call. A stored name is
     * never checked here; it is escaped where it is shown.
     *
     * @throws AgentConnectionUnsafeNameException
     */
    public function requireNewNamesWithoutUnsafeCharacters(AgentConnectionOperation $agentConnectionOperation): void
    {
        if ($agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES) {
            return;
        }
        $stepArguments = $agentConnectionOperation->stepArguments;
        $stepKind = $stepArguments->stepKind;
        if ($stepKind === AgentConnectionDriveStepsService::STEP_COPY_BATCH) {
            $copyParts = json_decode((string)$stepArguments->copyPartsJson, true);
            foreach (is_array($copyParts) ? $copyParts : [] as $copyPart) {
                $partPath = is_array($copyPart) ? trim((string)($copyPart['folderPath'] ?? ''), '/') . '/' . (string)($copyPart['name'] ?? '') : '';
                $unsafeNameException = AgentConnectionUnsafeNameException::findForNewPath($partPath, 'a part of the copy is refused, nothing was copied: ');
                if ($unsafeNameException !== null) {
                    throw $unsafeNameException;
                }
            }
            return;
        }
        $createsNamedItem = in_array($stepKind, static::STEPS_CREATING_A_NAME, true)
            || ($stepKind === '' && $agentConnectionOperation->operation === AgentConnectionAction::OPERATION_CREATE);
        if (!$createsNamedItem || $stepArguments->fileName === null) {
            return;
        }
        $unsafeNameException = AgentConnectionUnsafeNameException::findForNewName($stepArguments->fileName);
        if ($unsafeNameException !== null) {
            throw $unsafeNameException;
        }
    }

    /** @var string[] The drive steps whose `fileName` is a name the step creates at the provider */
    public const array STEPS_CREATING_A_NAME = [
        AgentConnectionDriveStepsService::STEP_RENAME,
        AgentConnectionDriveStepsService::STEP_CREATE_FOLDER,
        AgentConnectionDriveStepsService::STEP_UPLOAD,
        AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT,
    ];

    /**
     * A file write names account, connection, drive and target path itself ({@see buildFileTargetLine()}): the yes
     * and the approval request show it whatever the tool wrote (a folder id, nothing), so no tool text can leave it out.
     * Not for an approved request (its summary was shown already) and not for a read.
     */
    public function addFileTargetLine(AgentConnectionOperation $agentConnectionOperation): void
    {
        if ($agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES || $agentConnectionOperation->approvedRequestId !== null
            || in_array($agentConnectionOperation->operation, static::READ_OPERATIONS, true)) {
            return;
        }
        $fileTargetLine = $this->buildFileTargetLine($agentConnectionOperation);
        if (!str_contains($agentConnectionOperation->approvalSummary, $fileTargetLine)) {
            $agentConnectionOperation->approvalSummary = trim($agentConnectionOperation->approvalSummary . "\n" . $fileTargetLine);
        }
        $this->applyFileConsentLines($agentConnectionOperation);
        // the owner's screen: the typed preview of the drive change beside the two lines (the drive steps service builds it)
        $agentConnectionOperation->stepPreview ??= $this->getDriveStepsService()->buildStepPreview($agentConnectionOperation);
    }

    /** The drive adapter of the connection for the target line; null when it has none */
    protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        $adapter = $this->getAdaptersService()->getAdapterOfConnection($agentConnection);
        return $adapter instanceof DriveAgentConnectionAdapter ? $adapter : null;
    }

    /**
     * Who a send through `$agentConnection` may reach in this call, as the `recipients` line of `listConnections`
     * (one per connection): {@see RECIPIENTS_ANY_ADDRESS}, or `only …` / `none …` with a clause per channel that has its
     * own rule (`posts: …` for chat, `text messages: …` for messaging, `shares: …` in an eval run). Built from the same
     * checks as the send path ({@see requireStageGuard()}, {@see requireEvalOutboundGuard()}): the FAKE provider and
     * production outside eval context reach any address; outside production a real connection reaches only the stage's
     * allow-list (`nonProductionAllowedRecipients`) and its internal chat channels, unless the stage lets every recipient
     * through (`nonProductionAllowsEveryRecipient`); in eval context
     * only the test inboxes and test numbers of `AI.evalOutboundRecipients` (both lists apply together); an evaluation
     * harness call reaches nobody through a real connection.
     *
     * @param string[] $capabilities the capabilities of the connection (`AgentConnectionPermission::CAPABILITY_*`)
     */
    public function describeRecipientsOfConnection(AgentConnection $agentConnection, array $capabilities, ?AgentToolCallProvenance $callProvenance, ?int $actingAccountId): string
    {
        if ($agentConnection->provider === AgentConnection::PROVIDER_FAKE) {
            return static::RECIPIENTS_ANY_ADDRESS;
        }
        if ($callProvenance?->isEvalHarnessCall) {
            return static::RECIPIENTS_NONE_IN_EVAL_HARNESS;
        }
        $isStageGuarded = $this->isStageRecipientGuardApplied($agentConnection);
        $evalOutboundRecipientsService = $this->getEvalOutboundRecipientsService();
        $isEvalGuarded = $evalOutboundRecipientsService->isEvalContext($actingAccountId, null, $this->isEvalRunConversationOfCall($callProvenance));
        if (!$isStageGuarded && !$isEvalGuarded) {
            return static::RECIPIENTS_ANY_ADDRESS;
        }
        // the stage list holds addresses and numbers alike; a mail never matches a number and a message never an address
        $stageAllowedRecipients = $isStageGuarded ? $this->getAgentConnectionsConfiguration()->getNonProductionAllowedRecipients() : null;
        $stageAllowedAddresses = $stageAllowedRecipients === null ? null : array_values(array_filter($stageAllowedRecipients, [static::class, 'isEmailAddressTarget']));
        $stageAllowedPhoneNumbers = $stageAllowedRecipients === null ? null : array_values(array_diff($stageAllowedRecipients, $stageAllowedAddresses));
        $ruleParts = [];
        $addressCapabilities = [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_CONTACTS];
        if ($capabilities === [] || array_intersect($capabilities, $addressCapabilities) !== []) {
            if (!$isEvalGuarded) {
                $allowedAddresses = $stageAllowedAddresses ?? [];
            } elseif ($stageAllowedAddresses === null) {
                $allowedAddresses = $evalOutboundRecipientsService->findAllowedTestEmailTargets();
            } else {
                $allowedAddresses = [];
                foreach ($stageAllowedAddresses as $stageAllowedAddress) {
                    if ($evalOutboundRecipientsService->isAllowListedTestEmailAddress($stageAllowedAddress)) {
                        $allowedAddresses[] = $stageAllowedAddress;
                    }
                }
            }
            $ruleParts[] = static::describeAllowedTargets($allowedAddresses);
            if ($isEvalGuarded && in_array(AgentConnectionPermission::CAPABILITY_FILES, $capabilities, true)) {
                $ruleParts[] = 'shares: none';
            }
        }
        if (in_array(AgentConnectionPermission::CAPABILITY_MESSAGING, $capabilities, true)) {
            if (!$isEvalGuarded) {
                $allowedPhoneNumbers = $stageAllowedPhoneNumbers ?? [];
            } else {
                $allowedPhoneNumbers = [];
                foreach ($stageAllowedPhoneNumbers ?? $evalOutboundRecipientsService->findAllowedTestPhoneNumbers() as $candidatePhoneNumber) {
                    if ($evalOutboundRecipientsService->isAllowListedTestPhoneNumber($candidatePhoneNumber)) {
                        $allowedPhoneNumbers[] = $candidatePhoneNumber;
                    }
                }
            }
            $ruleParts[] = 'text messages: ' . static::describeAllowedTargets($allowedPhoneNumbers);
        }
        if (in_array(AgentConnectionPermission::CAPABILITY_CHAT, $capabilities, true)) {
            $ruleParts[] = 'posts: ' . static::describeAllowedTargets($isEvalGuarded ? [] : $this->findInternalChannelIds($agentConnection));
        }
        return implode('; ', $ruleParts);
    }

    /**
     * `only a, b` or `none` — the targets of one rule of {@see describeRecipientsOfConnection()}
     *
     * @param string[] $allowedTargets
     */
    protected static function describeAllowedTargets(array $allowedTargets): string
    {
        return $allowedTargets === [] ? 'none' : 'only ' . implode(', ', array_values(array_unique($allowedTargets)));
    }

    /** Whether an allow-list entry is a mail address (else a number or a handle) */
    protected static function isEmailAddressTarget(string $allowedRecipient): bool
    {
        return str_contains($allowedRecipient, '@');
    }

    /** Whether the stage allow-list applies to a send through the connection: outside production unless the stage lets every recipient through, never to the FAKE provider */
    protected function isStageRecipientGuardApplied(AgentConnection $agentConnection): bool
    {
        $agentConnectionsConfiguration = $this->getAgentConnectionsConfiguration();
        return $agentConnection->provider !== AgentConnection::PROVIDER_FAKE && !$agentConnectionsConfiguration->isProductionStage()
            && !$agentConnectionsConfiguration->isEveryRecipientAllowedOutsideProduction();
    }

    /**
     * Whether a provider notification to `$recipient` passes the stage recipient rule ({@see isStageRecipientGuardApplied()}):
     * always in production, through a FAKE connection and when the stage sets `nonProductionAllowsEveryRecipient`;
     * otherwise only an address on `nonProductionAllowedRecipients` (an unknown address fails closed). For a step that
     * tells someone as a side effect without a recipient of its own, so the step runs but the notification is withheld
     * (the organizer of an answered invitation); a step WITH recipients is refused by {@see requireStageGuard()} instead.
     */
    public function isRecipientAllowedByStageGuard(AgentConnection $agentConnection, ?string $recipient): bool
    {
        if (!$this->isStageRecipientGuardApplied($agentConnection)) {
            return true;
        }
        $normalizedRecipient = mb_strtolower(trim((string)$recipient));
        return $normalizedRecipient !== '' && in_array($normalizedRecipient, $this->getAgentConnectionsConfiguration()->getNonProductionAllowedRecipients(), true);
    }

    /** Whether the call belongs to a conversation of an eval run tree (the eval outbound guard's own question) */
    protected function isEvalRunConversationOfCall(?AgentToolCallProvenance $callProvenance): bool
    {
        $conversation = $callProvenance?->conversation;
        return $conversation !== null && $this->getEvalOutboundRecipientsService()->isConversationOfAnEvalRunTree($conversation);
    }

    /** The configuration of the connections — the override point of the tests */
    protected function getAgentConnectionsConfiguration(): AgentConnectionsConfiguration
    {
        return AgentConnectionsConfiguration::current();
    }

    /** Outside production an outward step reaches only allow-listed recipients; fails closed. Eval runs send only through FAKE. */
    protected function requireStageGuard(AgentConnectionOperation $agentConnectionOperation): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        if ($agentConnectionOperation->callProvenance?->isEvalHarnessCall && $agentConnection->provider !== AgentConnection::PROVIDER_FAKE) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, 'Evaluation runs never send through a real connection; "' . $agentConnection->getLabel() . '" is one. A FAKE connection takes any address. Nothing was sent.');
        }
        $this->requireEvalOutboundGuard($agentConnectionOperation);
        if (!$this->isStageRecipientGuardApplied($agentConnection)) {
            return;
        }
        if ($agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_FILES || $agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_CONTACTS) {
            // a file or a contact written into the connected account reaches nobody (sharing a file is a SEND and is checked below)
            if ($agentConnectionOperation->recipients === []) {
                return;
            }
        }
        if ($agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_CHAT) {
            // outside production a post reaches only channels configured on the connection as internal
            foreach ($agentConnectionOperation->recipients as $channelId) {
                if (!in_array($channelId, $this->findInternalChannelIds($agentConnection), true)) {
                    $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, "Outside production a post through \"{$agentConnection->getLabel()}\" reaches only its internal channels; $channelId is not one. Nothing was posted.");
                }
            }
            return;
        }
        $allowedRecipients = $this->getAgentConnectionsConfiguration()->getNonProductionAllowedRecipients();
        foreach ($agentConnectionOperation->recipients as $recipient) {
            if (!in_array(mb_strtolower($recipient), $allowedRecipients, true)) {
                $this->refuse(
                    $agentConnectionOperation,
                    AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD,
                    sprintf(static::STAGE_RECIPIENT_REFUSED, $agentConnection->getLabel(), static::describeAllowedTargets($allowedRecipients), static::describeTarget($recipient))
                );
            }
        }
    }

    /**
     * The eval block of a write to a real account, at the outward call ({@see executeStep()}, a draft in
     * {@see runRead()}) and before an approval request is opened ({@see openApprovalRequestAndWait()}): in an eval run
     * a step through a real provider is refused — audited once as refused by the guard, the adapter never called, no
     * request stored — unless the case names its tool in `allowExternalWrites`
     * ({@see RunSettings::allowsEvalExternalWriteOfTool()} of the run's root). Everything else runs as in any run: the
     * step is shown, stored and confirmed, a rule covers it. A FAKE connection ({@see isFakeConnection()}) is never
     * refused here. Outside an eval run nothing changes, except that a step naming a conversation that cannot be read
     * is refused ({@see findEvalRunSettingsOfOperation()}).
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireEvalExternalWriteAllowed(AgentConnectionOperation $agentConnectionOperation): void
    {
        try {
            $this->throwUnlessEvalExternalWriteAllowed($agentConnectionOperation);
        } catch (AgentConnectionRefusedException $refusal) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $refusal->getMessage());
        }
    }

    /**
     * {@see requireEvalExternalWriteAllowed()} without the audit row, for a caller that audits the refusal itself
     * ({@see executeStep()} inside {@see callProvider()}). A stored step carrying the eval marker
     * ({@see AgentConnectionStepArguments::$evalRunAllowsExternalWrite} false) is refused without its conversation.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function throwUnlessEvalExternalWriteAllowed(AgentConnectionOperation $agentConnectionOperation): void
    {
        if ($this->isFakeConnection($agentConnectionOperation->agentConnection)) {
            return;
        }
        $evalWriteRefusal = sprintf(static::EVAL_EXTERNAL_WRITE_REFUSED, $agentConnectionOperation->toolName, $agentConnectionOperation->agentConnection->getLabel());
        $evalRunMarker = $agentConnectionOperation->stepArguments->evalRunAllowsExternalWrite;
        if ($evalRunMarker === false) {
            throw new AgentConnectionRefusedException($evalWriteRefusal);
        }
        $evalRunSettings = $this->findEvalRunSettingsOfOperation($agentConnectionOperation);
        if ($evalRunSettings === null && ($evalRunMarker === true || !EvalRunOutboundScope::isAnyScopeOpen())) {
            return;
        }
        if ($evalRunSettings !== null && $evalRunSettings->allowsEvalExternalWriteOfTool($agentConnectionOperation->toolName)) {
            return;
        }
        throw new AgentConnectionRefusedException($evalWriteRefusal);
    }

    /**
     * Stamps the eval decision into the step's stored arguments when the step belongs to an eval run (its conversation
     * carries the eval marker, or an eval scope is open in this process): true when the write is allowed (a FAKE
     * connection, or a case that names the tool), else false. The approval request stores and hashes it, so its
     * execution is refused without reading the conversation ({@see throwUnlessEvalExternalWriteAllowed()}). Outside an
     * eval run the arguments stay unchanged.
     *
     * @throws AgentConnectionRefusedException when a conversation the step names cannot be read
     */
    protected function markStepArgumentsWithEvalRun(AgentConnectionOperation $agentConnectionOperation): void
    {
        $evalRunSettings = $this->findEvalRunSettingsOfOperation($agentConnectionOperation);
        if ($evalRunSettings === null && !EvalRunOutboundScope::isAnyScopeOpen()) {
            return;
        }
        $agentConnectionOperation->stepArguments->evalRunAllowsExternalWrite = $this->isFakeConnection($agentConnectionOperation->agentConnection)
            || ($evalRunSettings?->allowsEvalExternalWriteOfTool($agentConnectionOperation->toolName) ?? false);
    }

    /**
     * Whether the connection runs on the package's test double: the provider type `FAKE` AND its adapter is the FAKE
     * adapter ({@see FakeAgentConnectionAdapter}) — never a name or a label. Production never resolves it
     * ({@see AgentConnectionsConfiguration::isAdapterEnabled()} refuses FAKE there), so there nothing counts as FAKE.
     */
    protected function isFakeConnection(AgentConnection $agentConnection): bool
    {
        if ($agentConnection->provider !== AgentConnection::PROVIDER_FAKE) {
            return false;
        }
        try {
            return $this->getAdaptersService()->getAdapter(AgentConnection::PROVIDER_FAKE) instanceof FakeAgentConnectionAdapter;
        } catch (AgentConnectionRefusedException) {
            return false;
        }
    }

    /**
     * The run settings of the eval run the step belongs to — its root's, else the conversation's own when that carries
     * the eval marker — or null when the step belongs to no eval run. The conversation is the call's (a live one, or
     * by id for a stored step) or, for an approved request, the one it was asked in
     * ({@see AgentConnectionOperation::$originConversationId}). Read past the caller's rights. A conversation or root the
     * step names by id that cannot be read refuses the step (fail closed): whether it belongs to an eval run is unknown.
     *
     * @throws AgentConnectionRefusedException when a conversation the step names cannot be read (not audited here)
     */
    protected function findEvalRunSettingsOfOperation(AgentConnectionOperation $agentConnectionOperation): ?RunSettings
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        $liveConversation = $callProvenance?->conversation;
        $conversation = $liveConversation instanceof AIConversation ? $liveConversation : null;
        $conversationId = $conversation?->id ?? $callProvenance?->conversationId ?? $agentConnectionOperation->originConversationId;
        $rootConversationId = $callProvenance?->rootConversationId ?? $conversation?->rootConversationId ?? null;
        if ($conversation === null && $conversationId !== null && ($rootConversationId === null || $rootConversationId === $conversationId)) {
            $conversation = $this->findReadableConversationOfOperation($agentConnectionOperation, (int)$conversationId);
            $rootConversationId ??= $conversation->rootConversationId ?? null;
        }
        $ownRunSettings = $conversation !== null && isset($conversation->runSettings) ? $conversation->runSettings : null;
        if ($rootConversationId === null || ($conversation !== null && (int)($conversation->id ?? 0) === (int)$rootConversationId)) {
            return $ownRunSettings?->evalRun === true ? $ownRunSettings : null;
        }
        $rootConversation = $this->findReadableConversationOfOperation($agentConnectionOperation, (int)$rootConversationId);
        $rootRunSettings = $rootConversation !== null && isset($rootConversation->runSettings) ? $rootConversation->runSettings : null;
        if ($rootRunSettings?->evalRun === true) {
            return $rootRunSettings;
        }
        return $ownRunSettings?->evalRun === true ? $ownRunSettings : null;
    }

    /**
     * A conversation the step names by id, past the caller's rights; refused when it cannot be read
     * ({@see EVAL_CHECK_CONVERSATION_UNREADABLE})
     *
     * @throws AgentConnectionRefusedException
     */
    protected function findReadableConversationOfOperation(AgentConnectionOperation $agentConnectionOperation, int $conversationId): AIConversation
    {
        $conversation = $this->findConversationIgnoringRights($conversationId);
        if ($conversation === null) {
            throw new AgentConnectionRefusedException(sprintf(static::EVAL_CHECK_CONVERSATION_UNREADABLE, $agentConnectionOperation->toolName, $conversationId));
        }
        return $conversation;
    }

    /** A conversation by id, past the caller's rights; null when it cannot be read */
    protected function findConversationIgnoringRights(int $conversationId): ?AIConversation
    {
        if ($conversationId <= 0) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = AIConversation::getService()->find($conversationId, useEntityRegistrCache: false);
        } catch (Throwable) {
            return null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    /**
     * The eval outbound guard ({@see EvalOutboundRecipientsService}) for a step through a real provider, in every
     * stage: in eval context (a tool call of an eval run, an eval account acting) a mail or an invitation reaches only
     * allow-listed test inboxes, a message only allow-listed test numbers, and a post is refused — a chat channel has no
     * test sink. The FAKE provider reaches nobody and is not asked. The refusal is recorded by the guard on the issues
     * channel and audited here; nothing was sent.
     *
     * @throws AgentConnectionRefusedException
     */
    protected function requireEvalOutboundGuard(AgentConnectionOperation $agentConnectionOperation): void
    {
        if ($agentConnectionOperation->agentConnection->provider === AgentConnection::PROVIDER_FAKE || $agentConnectionOperation->recipients === []) {
            return;
        }
        $evalOutboundRecipientsService = $this->getEvalOutboundRecipientsService();
        $isEvalRunConversation = $this->isEvalRunConversationOfCall($agentConnectionOperation->callProvenance);
        $actingAccountId = $agentConnectionOperation->actingAccountId;
        $evalOutboundRecipientChecks = [];
        $capability = $agentConnectionOperation->capability;
        if ($capability === AgentConnectionPermission::CAPABILITY_MAIL || $capability === AgentConnectionPermission::CAPABILITY_CALENDAR) {
            $evalOutboundRecipientChecks[] = $evalOutboundRecipientsService->checkEmailRecipients($agentConnectionOperation->recipients, $actingAccountId, null, $isEvalRunConversation);
        } elseif ($capability === AgentConnectionPermission::CAPABILITY_MESSAGING) {
            foreach ($agentConnectionOperation->recipients as $phoneNumber) {
                $evalOutboundRecipientChecks[] = $evalOutboundRecipientsService->checkPhoneRecipient(EvalOutboundRecipientsService::CHANNEL_SMS, $phoneNumber, $actingAccountId, null, $isEvalRunConversation);
            }
        } else {
            $evalOutboundRecipientChecks[] = $evalOutboundRecipientsService->checkRecipientWithoutTestSink(
                EvalOutboundRecipientsService::CHANNEL_CHAT_POST,
                $this->describeTargets($agentConnectionOperation->recipients),
                $actingAccountId,
                null,
                $isEvalRunConversation
            );
        }
        foreach ($evalOutboundRecipientChecks as $evalOutboundRecipientCheck) {
            if ($evalOutboundRecipientCheck->isBlocked()) {
                // named per connection: the guard holds for this real connection, a FAKE one takes any address
                $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, sprintf(static::EVAL_RECIPIENT_REFUSED, $agentConnectionOperation->agentConnection->getLabel(), $evalOutboundRecipientCheck->buildBlockedNotice()));
            }
        }
    }

    protected function getEvalOutboundRecipientsService(): EvalOutboundRecipientsService
    {
        /** @var EvalOutboundRecipientsService $evalOutboundRecipientsService */
        $evalOutboundRecipientsService = DDDService::instance()->getService(EvalOutboundRecipientsService::class);
        return $evalOutboundRecipientsService;
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireLimits(AgentConnectionOperation $agentConnectionOperation): void
    {
        $agentConnection = $agentConnectionOperation->agentConnection;
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $agentConnectionActionsService = $this->getActionsService();
        $perHour = $agentConnection->sendsPerHourLimit ?? $agentConnectionsConfiguration->getLimit('sendsPerHour', 20);
        $perDay = $agentConnection->sendsPerDayLimit ?? $agentConnectionsConfiguration->getLimit('sendsPerDay', 100);
        $perRecipient = $agentConnection->sendsPerRecipientPerDayLimit ?? $agentConnectionsConfiguration->getLimit('sendsPerRecipientPerDay', 10);
        if ($agentConnectionActionsService->countOutwardDoneSince((int)$agentConnection->id, (new DateTime())->modify('-1 hour')) >= $perHour
            || $agentConnectionActionsService->countOutwardDoneSince((int)$agentConnection->id, (new DateTime())->modify('-1 day')) >= $perDay) {
            $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_LIMIT, "The connection \"{$agentConnection->getLabel()}\" reached its send limit ($perHour per hour, $perDay per day). Try later.");
        }
        foreach ($agentConnectionOperation->recipients as $recipient) {
            if ($agentConnectionActionsService->countDoneToTargetSince((int)$agentConnection->id, (new DateTime())->modify('-1 day'), static::describeTarget($recipient)) >= $perRecipient) {
                $this->refuse($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_LIMIT, 'The daily limit of sends to ' . static::describeTarget($recipient) . " ($perRecipient) is reached.");
            }
        }
    }

    /**
     * Whether every recipient belongs to the team: the internal domains of the configuration
     * (`AI.agentConnections.internalEmailDomains`), the connection's own address, or no recipient at all (an event
     * without attendees in the account's own calendar, a post into the team's chat).
     */
    protected function areAllRecipientsInternal(AgentConnectionOperation $agentConnectionOperation): bool
    {
        if ($agentConnectionOperation->capability === AgentConnectionPermission::CAPABILITY_CHAT) {
            // a channel is internal only when the connection lists it with the audience INTERNAL
            $internalChannelIds = $this->findInternalChannelIds($agentConnectionOperation->agentConnection);
            foreach ($agentConnectionOperation->recipients as $channelId) {
                if (!in_array($channelId, $internalChannelIds, true)) {
                    return false;
                }
            }
            return $agentConnectionOperation->recipients !== [];
        }
        $internalDomains = array_map('mb_strtolower', (array)(Config::get(AgentConnectionsConfiguration::CONFIG_KEY . '.internalEmailDomains') ?? []));
        $ownAddress = mb_strtolower((string)$agentConnectionOperation->agentConnection->externalAddress);
        foreach ($agentConnectionOperation->recipients as $recipient) {
            if (!static::isInternalRecipientAddress($recipient, $ownAddress, $internalDomains)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether one recipient belongs to the team: the connection's own address, or ONE well-formed address of an
     * internal domain. Anything else counts as outside: a list in one value (`a@outside.example, b@team.example`), a
     * display-name form, a malformed address. Pure. Since 0.43.0
     *
     * @param string[] $internalDomains lower case
     */
    public static function isInternalRecipientAddress(string $recipient, string $ownAddress, array $internalDomains): bool
    {
        $recipient = mb_strtolower(trim($recipient));
        if ($recipient !== '' && $recipient === mb_strtolower(trim($ownAddress))) {
            return true;
        }
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        return in_array(substr((string)strrchr($recipient, '@'), 1), $internalDomains, true);
    }

    /** @return string[] the channels the connection lists with the audience INTERNAL */
    protected function findInternalChannelIds(AgentConnection $agentConnection): array
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionAddresses::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.audience = :internalAudience")->setParameter('internalAudience', AgentConnectionAddress::AUDIENCE_INTERNAL);
            $agentConnectionAddresses = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $internalChannelIds = [];
        foreach ($agentConnectionAddresses?->getElements() ?? [] as $agentConnectionAddress) {
            $internalChannelIds[] = (string)$agentConnectionAddress->externalAddress;
        }
        return $internalChannelIds;
    }

    /**
     * The index of the agent's own text row (never a widget or tool row: their text may come from outside) that showed
     * this step's whole content — every recipient, the subject and the body, as they are now — before the owner
     * message of this turn. Evidence for the consent step, never a consent of its own. Null when no such row exists or
     * for a step without such content. A mail send, and a new text file ({@see findShownFileContentMessageIndex()}).
     */
    public function findShownContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
    {
        if ($agentConnectionOperation->stepArguments->mailDraft === null) {
            return $this->findShownFileContentMessageIndex($agentConnectionOperation);
        }
        $callProvenance = $agentConnectionOperation->callProvenance;
        $mailDraft = $agentConnectionOperation->stepArguments->mailDraft;
        $ownerMessageIndex = $callProvenance?->sourceUserMessage?->indexInConversation ?? null;
        if ($callProvenance === null || $mailDraft === null || $ownerMessageIndex === null || trim($mailDraft->bodyText) === '') {
            return null;
        }
        $conversation = $callProvenance->conversation;
        $messages = $callProvenance->conversationMessages ?? ($conversation instanceof AIConversation && isset($conversation->messages) ? $conversation->messages : null);
        if (!$messages instanceof AIConversationMessages) {
            return null;
        }
        $requiredParts = [static::normalizeShownText($mailDraft->bodyText)];
        if (trim($mailDraft->subject) !== '') {
            $requiredParts[] = static::normalizeShownText($mailDraft->subject);
        }
        foreach ($mailDraft->getAllRecipients() as $recipient) {
            $requiredParts[] = static::normalizeShownText((string)$recipient);
        }
        // a mail with files: the text must name every file it carries (since 0.43.0)
        foreach ($mailDraft->attachments?->getAttachedFiles()?->getElements() ?? [] as $draftAttachment) {
            $requiredParts[] = static::normalizeShownText($draftAttachment->fileName);
        }
        $shownContentMessageIndex = null;
        foreach ($messages->getRowsSortedByIndex() as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex === null || $rowIndex >= (int)$ownerMessageIndex || !$row->isAssistantText()) {
                continue;
            }
            $shownText = static::normalizeShownText((string)($row->message ?? ''));
            $carriesAll = $shownText !== '';
            foreach ($requiredParts as $requiredPart) {
                $carriesAll = $carriesAll && str_contains($shownText, $requiredPart);
            }
            if ($carriesAll) {
                $shownContentMessageIndex = (int)$rowIndex;
            }
        }
        $previewMessageIndex = static::findShownMailPreviewIndex($messages, $agentConnectionOperation->getContentHash(), (int)$ownerMessageIndex);
        if ($previewMessageIndex !== null && ($shownContentMessageIndex === null || $previewMessageIndex > $shownContentMessageIndex)) {
            $shownContentMessageIndex = $previewMessageIndex;
        }
        return $shownContentMessageIndex;
    }

    /** @var int The longest text of a new file whose whole text the agent's own text can show (a longer one is left to the decision model) */
    public const int MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS = 600;

    /**
     * The newest row before the owner message of this turn in which the agent showed a new text file's whole step:
     * its name, its whole text and the drive or folder it lands in ({@see AgentConnectionFileTargetPlace::getPlaceNames()}).
     * Read are the agent's own text rows and the questions of its own `askOwner` widgets (the agent wrote the
     * question; the owner reads it right above the options). Null for any other step, a text longer than
     * {@see MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS}, or when no such row exists.
     */
    public function findShownFileContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
    {
        $callProvenance = $agentConnectionOperation->callProvenance;
        $stepArguments = $agentConnectionOperation->stepArguments;
        $ownerMessageIndex = $callProvenance?->sourceUserMessage?->indexInConversation ?? null;
        if ($callProvenance === null || $ownerMessageIndex === null || $agentConnectionOperation->capability !== AgentConnectionPermission::CAPABILITY_FILES
            || $agentConnectionOperation->operation !== AgentConnectionAction::OPERATION_CREATE || $stepArguments->stepKind !== ''
            || trim((string)$stepArguments->fileName) === '' || trim((string)$stepArguments->fileText) === ''
            || mb_strlen(trim((string)$stepArguments->fileText)) > static::MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS
        ) {
            return null;
        }
        $conversation = $callProvenance->conversation;
        $messages = $callProvenance->conversationMessages ?? ($conversation instanceof AIConversation && isset($conversation->messages) ? $conversation->messages : null);
        if (!$messages instanceof AIConversationMessages) {
            return null;
        }
        $shownTexts = [];
        foreach ($messages->getRowsSortedByIndex() as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex !== null && $rowIndex < (int)$ownerMessageIndex && $row->isAssistantText()) {
                $shownTexts[(int)$rowIndex] = (string)($row->message ?? '');
            }
        }
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            $hostIndex = $shownConversationWidget->hostIndexInConversation;
            $origin = $shownConversationWidget->getOrigin();
            if ($hostIndex === null || $hostIndex >= (int)$ownerMessageIndex || $origin->type !== ConversationWidgetOrigin::TYPE_TOOL || $origin->toolName !== AskOwnerTool::NAME) {
                continue;
            }
            $ownerQuestionWidget = $shownConversationWidget->buildWidget();
            if ($ownerQuestionWidget instanceof OwnerQuestionConversationWidget && trim((string)$ownerQuestionWidget->question) !== '') {
                $shownTexts[$hostIndex] = (string)$ownerQuestionWidget->question;
            }
        }
        $requiredParts = [static::normalizeShownText((string)$stepArguments->fileName), static::normalizeShownText((string)$stepArguments->fileText)];
        $placeNames = array_map([static::class, 'normalizeShownText'], $this->resolveFileTargetPlace($agentConnectionOperation)->getPlaceNames());
        ksort($shownTexts);
        $shownContentMessageIndex = null;
        foreach ($shownTexts as $rowIndex => $shownText) {
            $normalizedShownText = static::normalizeShownText(static::stripQuotationMarks($shownText));
            $carriesAll = $normalizedShownText !== '';
            foreach ($requiredParts as $requiredPart) {
                $carriesAll = $carriesAll && str_contains($normalizedShownText, static::stripQuotationMarks($requiredPart));
            }
            $namesThePlace = false;
            foreach ($placeNames as $placeName) {
                $namesThePlace = $namesThePlace || str_contains($normalizedShownText, static::stripQuotationMarks($placeName));
            }
            if ($carriesAll && $namesThePlace) {
                $shownContentMessageIndex = $rowIndex;
            }
        }
        return $shownContentMessageIndex;
    }

    /** The text without quotation marks of any language (an agent quotes a name „so“, "so" or «so»). Pure. */
    public static function stripQuotationMarks(string $text): string
    {
        return str_replace(['"', '„', '“', '”', '«', '»', '‚', '‘', '’', "'"], '', $text);
    }

    /**
     * The row of the newest DRAFT mail preview a TOOL wrote for exactly this content (`contentHash`) before the owner's
     * message; a block the model typed into its own text reads as the model's and never counts.
     */
    public static function findShownMailPreviewIndex(AIConversationMessages $messages, string $contentHash, int $beforeMessageIndex): ?int
    {
        $previewMessageIndex = null;
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            $hostIndex = $shownConversationWidget->hostIndexInConversation;
            if ($hostIndex === null || $hostIndex >= $beforeMessageIndex || !$shownConversationWidget->isOfType(MailDraftPreviewConversationWidget::WIDGET_TYPE)
                || !$shownConversationWidget->isOnToolRow() || $shownConversationWidget->getOrigin()->type !== ConversationWidgetOrigin::TYPE_TOOL
            ) {
                continue;
            }
            $mailDraftPreviewWidget = $shownConversationWidget->buildWidget();
            if ($mailDraftPreviewWidget instanceof MailDraftPreviewConversationWidget && $mailDraftPreviewWidget->status === MailDraftPreviewConversationWidget::STATUS_DRAFT
                && $mailDraftPreviewWidget->contentHash === $contentHash
            ) {
                $previewMessageIndex = $hostIndex;
            }
        }
        return $previewMessageIndex;
    }

    /** Text as the owner saw it, for a content comparison: lower case, no markdown marks, single spaces */
    public static function normalizeShownText(string $text): string
    {
        $text = preg_replace('/[*_`>#\\\\]+/u', '', $text) ?? $text;
        $text = preg_replace('/\\s+/u', ' ', $text) ?? $text;
        return trim(mb_strtolower($text));
    }

    /**
     * Whether nobody can answer the consent question where the run runs: a schedule, a task, a trigger. An
     * application with further unattended runs widens it.
     */
    public function isRunUnattended(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isCallUnattended($agentConnectionOperation->callProvenance);
    }

    /** {@see isRunUnattended()} for a tool call that has no operation yet */
    public function isCallUnattended(?AgentToolCallProvenance $callProvenance): bool
    {
        if ($callProvenance === null) {
            return true;
        }
        if ($callProvenance->scheduleId !== null) {
            return true;
        }
        $conversation = $callProvenance->conversation;
        if ($conversation instanceof AIConversation) {
            $initiatorType = $conversation->initiatorType ?? null;
            if ($initiatorType !== null && in_array($initiatorType, AIConversation::getOwnerAbsentInitiatorTypes(), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @template T
     * @param object $providerCall an invokable object ({@see AgentConnectionProviderCall} or a named call class), never a closure
     * @return T
     */
    protected function callProvider(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target, ?int $approvalRequestId = null): mixed
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        try {
            $result = $providerCall();
        } catch (AgentConnectionRefusedException $refused) {
            // a guard of ours or of the adapter: audited as a refusal, never counted
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $target, $refused->getMessage(), $approvalRequestId);
            throw $refused;
        } catch (AgentRunClaimLostException $claimLost) {
            // the loop's own signal, never the provider's failure
            throw $claimLost;
        } catch (Throwable $providerFailure) {
            // the tool's time limit (also when an adapter wrapped it): it reaches the loop as itself, which answers the
            // timeout text with its next move; never counted against the connection, never logged as a provider error
            $executionTimeout = AgentToolExecutionTimeoutException::findInChain($providerFailure);
            if ($executionTimeout !== null) {
                $this->auditExecutionTimeout($agentConnectionOperation, $target, $executionTimeout, $approvalRequestId);
                throw $executionTimeout;
            }
            // the one shared rule of every caller: a revoked grant or an expired one sets its status, a failure towards
            // the provider counts toward the pause, a failure on our side is logged, not counted
            $failureOutcome = $agentConnectionsService->recordProviderCallFailure($agentConnectionOperation->agentConnection, $providerFailure, (string)$agentConnectionOperation->toolName);
            $connectionLabel = $agentConnectionOperation->agentConnection->getLabel();
            if ($failureOutcome === AgentConnectionsService::FAILURE_OUTCOME_GRANT_REVOKED) {
                $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_FAILED, $target, 'grant revoked', $approvalRequestId);
                $statusShown = $this->showConnectionStatus($agentConnectionOperation, ConnectionStatusConversationWidget::REASON_GRANT_REVOKED);
                throw new AgentConnectionRefusedException(static::buildGrantRevokedText($agentConnectionOperation->agentConnection) . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
            }
            if ($failureOutcome === AgentConnectionsService::FAILURE_OUTCOME_EXPIRED) {
                $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_FAILED, $target, 'expired', $approvalRequestId);
                $statusShown = $this->showConnectionStatus($agentConnectionOperation, ConnectionStatusConversationWidget::REASON_EXPIRED);
                throw new AgentConnectionRefusedException("The connection \"$connectionLabel\" has expired: its owner must connect it again in the connection settings." . ($statusShown ? ' ' . static::CONNECTION_STATUS_SHOWN : ''));
            }
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_FAILED, $target, $providerFailure->getMessage(), $approvalRequestId);
            $failureText = $failureOutcome === AgentConnectionsService::FAILURE_OUTCOME_COUNTED
                ? "The provider of \"$connectionLabel\" answered with an error: "
                : "The call to the provider of \"$connectionLabel\" failed on our side: ";
            throw new AgentConnectionProviderException($failureText . mb_substr($providerFailure->getMessage(), 0, 300), previous: $providerFailure);
        }
        $agentConnectionsService->recordProviderSuccess($agentConnectionOperation->agentConnection);
        $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_DONE, $target, null, $approvalRequestId);
        return $result;
    }

    /**
     * The audit row of a provider call the tool's time limit aborted. Best effort: the alarm may hit again while the row
     * is written, and nothing here may replace the timeout the caller rethrows.
     */
    protected function auditExecutionTimeout(AgentConnectionOperation $agentConnectionOperation, string $target, AgentToolExecutionTimeoutException $executionTimeout, ?int $approvalRequestId): void
    {
        try {
            $this->audit($agentConnectionOperation, AgentConnectionAction::OUTCOME_FAILED, $target, mb_substr('aborted by the time limit: ' . $executionTimeout->getMessage(), 0, 300), $approvalRequestId);
        } catch (Throwable) {
            // the timeout itself is what the caller must see
        }
    }

    /**
     * The refusal a tool gets while a connection stays paused after repeated errors of its provider
     * ({@see AgentConnectionsService::isPausedAfterProviderErrors()}): nothing runs until its owner resumes it
     */
    public static function buildPausedAfterProviderErrorsText(AgentConnection $agentConnection): string
    {
        $lastErrorText = trim((string)$agentConnection->lastErrorText);
        return "The connection \"{$agentConnection->getLabel()}\" was paused after repeated errors of its provider"
            . ($lastErrorText !== '' ? ' (last: ' . mb_substr($lastErrorText, 0, 200) . ')' : '')
            . ': it stays paused until its owner resumes it in the connection settings. Nothing was read or changed.';
    }

    /**
     * The refusal a tool gets while the provider refuses the connection's grant (GRANT_REVOKED): the access was taken
     * back at the provider, and only the owner's new connect helps
     */
    public static function buildGrantRevokedText(AgentConnection $agentConnection): string
    {
        return "The access of the connection \"{$agentConnection->getLabel()}\" was revoked at the provider (it refused to renew the grant): its owner must connect it again in the connection settings. Nothing was read or changed.";
    }

    /** @throws AgentConnectionRefusedException always */
    protected function refuse(AgentConnectionOperation $agentConnectionOperation, string $outcome, string $reason): never
    {
        $this->audit($agentConnectionOperation, $outcome, $this->describeTargets($agentConnectionOperation->recipients), $reason);
        throw new AgentConnectionRefusedException($reason);
    }

    protected function audit(AgentConnectionOperation $agentConnectionOperation, string $outcome, string $target, ?string $outcomeText, ?int $approvalRequestId = null): void
    {
        $this->getActionsService()->record(
            $agentConnectionOperation,
            $outcome,
            $target,
            in_array($agentConnectionOperation->operation, AgentConnectionAction::OUTWARD_OPERATIONS, true) ? $agentConnectionOperation->getContentHash() : null,
            $outcomeText,
            $approvalRequestId
        );
    }

    /** @param string[] $recipients */
    public function describeTargets(array $recipients): string
    {
        $describedTargets = [];
        foreach ($recipients as $recipient) {
            $describedTargets[] = static::describeTarget($recipient);
        }
        return implode(', ', $describedTargets);
    }

    /** An address of the team in clear, any other as a hash */
    public static function describeTarget(string $recipient): string
    {
        $recipient = mb_strtolower(trim($recipient));
        $internalDomains = array_map('mb_strtolower', (array)(Config::get(AgentConnectionsConfiguration::CONFIG_KEY . '.internalEmailDomains') ?? []));
        $domain = substr((string)strrchr($recipient, '@'), 1);
        if ($domain === '' || in_array($domain, $internalDomains, true)) {
            return $recipient;
        }
        return 'external:' . substr(hash('sha256', $recipient), 0, 16) . '@' . $domain;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        return $ownerConsentsService;
    }

    protected function getAdaptersService(): AgentConnectionAdaptersService
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        return $agentConnectionAdaptersService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        return $agentConnectionActionsService;
    }

    protected function getDriveStepsService(): AgentConnectionDriveStepsService
    {
        /** @var AgentConnectionDriveStepsService $agentConnectionDriveStepsService */
        $agentConnectionDriveStepsService = DDDService::instance()->getService(AgentConnectionDriveStepsService::class);
        return $agentConnectionDriveStepsService;
    }

    protected function getApprovalRequestsService(): AgentConnectionApprovalRequestsService
    {
        /** @var AgentConnectionApprovalRequestsService $agentConnectionApprovalRequestsService */
        $agentConnectionApprovalRequestsService = DDDService::instance()->getService(AgentConnectionApprovalRequestsService::class);
        return $agentConnectionApprovalRequestsService;
    }
}
