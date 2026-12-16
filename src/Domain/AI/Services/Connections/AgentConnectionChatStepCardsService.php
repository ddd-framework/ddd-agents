<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButton;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButtons;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepApprovalSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\AgentConnectionToolOperation;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Services\AccountsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * The approval card of a stored step in the chat thread of its conversation (Slack colleague mode). A turn of a chat
 * conversation that needs the owner's click stores the step ({@see AgentStepConfirmationsService::openForStep()}); after
 * the turn's answer is posted ({@see AgentConnectionThreadRepliesService}), the bot posts one card per open step into the
 * thread ({@see postCardsOfOpenSteps()}): what will happen (target channel and thread, the text, the files, or the
 * step's lines) and two buttons whose value carries a random token, never an id (`approval:<token>:APPROVE|REJECT`).
 *
 * The answer resolves the SAME stored step the admin card resolves ({@see AgentStepConfirmationsService::execute()} /
 * {@see AgentStepConfirmationsService::discard()}): one source of truth, the click resumes the waiting conversation
 * like the admin click. Two ways in the chat:
 * - a button ({@see answerCardButton()}): the card is found by its posted message and the token; only the step's
 *   owner (the linked account of the clicking chat user) answers; a click on an expired, closed, unknown or foreign
 *   step answers only to the clicking person (ephemeral) and changes nothing;
 * - a plain-text yes or no ({@see answerStepByText()}), DETERMINISTIC: only the linked owner's own message in the thread
 *   of their conversation, only while EXACTLY ONE step of that conversation is open and its card was posted in this
 *   channel, only for a whole message that is one of the configured words
 *   ({@see AgentConnectionStepApprovalSettings::matchAnswer()}), never a classifier. Several open steps: the bot asks for
 *   the buttons. Anyone else's yes, every message read along and a yes posted through an app with the owner's user
 *   token ({@see isAcceptedAsTextAnswer()}) is a normal message. The answer starts no turn of
 *   its own: the stored step's outcome signal resumes the waiting one.
 *
 * Both the card and the admin card show the outcome: the Slack card is updated in place (`chat.update`), its buttons
 * replaced by the outcome line ({@see updateCardToOutcome()}), also after an answer in the admin
 * ({@see afterStepAnsweredInAdmin()}). Every answer in the chat is one row of the conversation's chat trace
 * ({@see AgentConnectionThreadMessage::MARKER_STEP_APPROVED} / `MARKER_STEP_CANCELLED`, decided by `BUTTON` or `TEXT`).
 *
 * The gates of the step itself stay as they are: the stored step runs through its tool, which checks the flow rule of
 * files again before the upload; a turn that read third-party text needs the click (the card) for every outward step.
 */
class AgentConnectionChatStepCardsService
{
    /** @var string The option of the approving button */
    public const string OPTION_APPROVE = AgentConnectionApprovalRequest::OPTION_APPROVE;

    /** @var string The option of the cancelling button */
    public const string OPTION_CANCEL = AgentConnectionApprovalRequest::OPTION_REJECT;

    /** @var int Characters of a post's text the card quotes */
    public const int MAXIMUM_PREVIEW_CHARACTERS = 700;

    /** @var int Steps of a list the card names one by one */
    public const int MAXIMUM_LISTED_STEPS = 10;

    /** @var int The newest steps of a conversation read to find a card's step */
    public const int MAXIMUM_STEPS_READ = 100;

    /** @var string The answer channel named in the trace and the logs */
    public const string VIA_ADMIN = 'ADMIN';

    /**
     * Posts a card for every open step of the conversation that has none yet, into the thread the conversation answers
     * in. Called after the thread's answers were posted. A failed post is recorded on the connection; the step stays
     * open in the admin.
     *
     * @return int how many cards were posted
     */
    public function postCardsOfOpenSteps(AIConversation $conversation, AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, ChatAgentConnectionAdapter $chatAdapter): int
    {
        // a card needs Block Kit buttons: Slack only
        if (!$chatAdapter instanceof SlackAgentConnectionAdapter || !isset($conversation->id)) {
            return 0;
        }
        $slackAdapter = $chatAdapter;
        $stepApprovalSettings = $this->getStepApprovalSettings($agentConnection);
        if (!$stepApprovalSettings->cardsEnabled) {
            return 0;
        }
        $postedCards = 0;
        foreach ($this->findOpenStepsOfConversation((int)$conversation->id)->getElements() as $agentStepConfirmation) {
            if ($agentStepConfirmation->isBundleMember() || !$agentStepConfirmation->isOpen() || (($agentStepConfirmation->chatCard ?? null)?->isPosted() ?? false)
                || ($agentStepConfirmation->accountId ?? null) === null || (int)$agentStepConfirmation->accountId !== (int)$agentConnectionThread->openedByAccountId
            ) {
                continue;
            }
            $bundleSteps = $this->getStepConfirmationsService()->findStepsOfBundle($agentStepConfirmation);
            $chatCard = new AgentStepChatCard();
            $chatCard->agentConnectionId = (int)$agentConnection->id;
            $chatCard->channelId = (string)$agentConnectionThread->externalChannelId;
            $chatCard->threadId = $agentConnectionThread->externalThreadId ?? null;
            // a step on the owner's explicit request: the card goes to the owner alone (a direct message), the thread
            // others read gets one line that it went there; without the owner's linked chat user no card is posted
            if (($agentStepConfirmation->chatCard ?? null)?->isDirectMessage ?? false) {
                $ownerExternalUserId = $this->findLinkedExternalUserId($agentConnection, (int)$agentStepConfirmation->accountId);
                if ($ownerExternalUserId === null) {
                    continue;
                }
                $chatCard->isDirectMessage = true;
                $chatCard->channelId = $ownerExternalUserId;
                $chatCard->threadId = null;
            }
            $chatCard->token = bin2hex(random_bytes(16));
            $chatCard->bundleHash = $agentStepConfirmation->isBundleHead() ? AgentStepConfirmation::computeBundleHash($bundleSteps) : null;
            $chatCard->action = $stepApprovalSettings->findActionOfTool((string)($agentStepConfirmation->toolName ?? ''), MCPToolEffectCatalog::isDeleteToolName((string)($agentStepConfirmation->toolName ?? '')));
            $cardMrkdwn = static::buildCardMrkdwn($bundleSteps, $chatCard->action, $stepApprovalSettings, true);
            $cardButtons = static::buildCardButtons($chatCard, $stepApprovalSettings);
            $cardTitle = $stepApprovalSettings->getTitleOfAction($chatCard->action);
            if ($chatCard->isDirectMessage && !$agentStepConfirmation->isBundleHead()) {
                // since the permissions release: the owner's own card names the one step in full (from, to, subject,
                // attachment, the text) with "Send" / "View in the admin" / "No"
                $chatPermissionCardsService = $this->getChatPermissionCardsService();
                $cardMrkdwn = $chatPermissionCardsService->buildOwnerRequestCardMrkdwn($agentStepConfirmation, (string)$agentConnectionThread->externalChannelId);
                $cardButtons = $chatPermissionCardsService->buildOwnerRequestCardButtons($chatCard->token, static::OPTION_APPROVE, static::OPTION_CANCEL, $this->buildOwnerRequestAdminLink($agentStepConfirmation, $agentConnectionThread));
                $cardTitle = $chatPermissionCardsService->buildOwnerRequestCardTitle($agentStepConfirmation);
            }
            try {
                $sendResult = $slackAdapter->postStepCard(
                    $chatCard->channelId,
                    $chatCard->threadId,
                    $cardMrkdwn,
                    $cardButtons,
                    null,
                    null,
                    $cardTitle
                );
            } catch (Throwable $postFailure) {
                // recorded on the connection (a revoked grant sets its status); the step stays open in the admin
                $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $postFailure, 'step approval card');
                continue;
            }
            if ($sendResult->externalId === '') {
                continue;
            }
            $chatCard->messageId = $sendResult->externalId;
            if ($chatCard->isDirectMessage) {
                // the direct message channel the provider opened (a click there names it)
                $chatCard->channelId = $sendResult->channelId !== '' ? $sendResult->channelId : $chatCard->channelId;
                $this->postDirectMessageNoteIntoThread($agentConnection, $agentConnectionThread, $slackAdapter);
            }
            $this->storeChatCard($agentStepConfirmation, $chatCard);
            $this->recordCardMessage($agentConnection, $agentConnectionThread, $chatCard, $stepApprovalSettings->getTitleOfAction($chatCard->action));
            $postedCards++;
        }
        return $postedCards;
    }

    /**
     * A click on a button of a step card. Null when the token names no step card of this connection's message (the
     * caller tries the approval requests and answers the person). Otherwise what happened.
     */
    public function answerCardButton(AgentConnection $agentConnection, AgentConnectionInbound $inbound, int $accountId): ?string
    {
        $cardMessage = $this->findCardMessage($agentConnection, (string)$inbound->channelId, (string)$inbound->messageId);
        if (!$cardMessage instanceof AgentConnectionThreadMessage) {
            return null;
        }
        $agentStepConfirmation = $this->findStepOfCard((int)$cardMessage->aiConversationId, (int)$agentConnection->id, (string)$inbound->messageId, (string)$inbound->approvalToken);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation) {
            return null;
        }
        $stepApprovalSettings = $this->getStepApprovalSettings($agentConnection);
        $refusalLine = $this->findRefusalLineOfStep($agentStepConfirmation, $accountId, $stepApprovalSettings);
        if ($refusalLine !== null) {
            $this->postEphemeral($agentConnection, $inbound, $refusalLine);
            return 'step card: refused (' . $agentStepConfirmation->status . ', account ' . $accountId . ')';
        }
        $optionKey = (string)$inbound->optionKey;
        if (!in_array($optionKey, [static::OPTION_APPROVE, static::OPTION_CANCEL], true)) {
            $this->postEphemeral($agentConnection, $inbound, $stepApprovalSettings->unknownLine);
            return 'step card: unknown option';
        }
        $agentConnectionThread = $this->findThreadIgnoringRights((int)$cardMessage->agentConnectionThreadId);
        return $this->answerStep(
            $agentConnection,
            $agentStepConfirmation,
            $optionKey === static::OPTION_APPROVE,
            $accountId,
            AgentConnectionThreadMessage::DECIDED_BY_BUTTON,
            $inbound,
            $agentConnectionThread
        );
    }

    /** A click whose token names neither an approval request nor a step card: only the clicking person hears it */
    public function answerUnknownCard(AgentConnection $agentConnection, AgentConnectionInbound $inbound): void
    {
        $this->postEphemeral($agentConnection, $inbound, $this->getStepApprovalSettings($agentConnection)->unknownLine);
    }

    /**
     * The owner's plain-text yes or no in the thread of their conversation. Null when the message is no such answer
     * (the caller routes it as a normal message): not the owner's own conversation of this thread, not exactly a
     * configured word, no open step, or the one open step has no card in this channel. Several open steps: the person
     * is asked to use the buttons and nothing else happens.
     *
     * @param AgentConnectionThreads $runningThreads the running conversations of the message's thread (one per person)
     */
    public function answerStepByText(AgentConnection $agentConnection, AgentConnectionInbound $inbound, int $accountId, AgentConnectionThreads $runningThreads): ?string
    {
        if ($inbound->kind === AgentConnectionInbound::KIND_BUTTON || ($inbound->files !== null && $inbound->files->count() > 0)
            || !$this->isAcceptedAsTextAnswer($inbound)
        ) {
            return null;
        }
        $stepApprovalSettings = $this->getStepApprovalSettings($agentConnection);
        if (!$stepApprovalSettings->cardsEnabled || !$stepApprovalSettings->textAnswersEnabled) {
            return null;
        }
        $answer = $stepApprovalSettings->matchAnswer((string)$inbound->text);
        if ($answer === null) {
            return null;
        }
        $ownThread = null;
        foreach ($runningThreads->getElements() as $runningThread) {
            if ((int)$runningThread->openedByAccountId === $accountId && !$runningThread->isEnded()) {
                $ownThread = $runningThread;
                break;
            }
        }
        if (!$ownThread instanceof AgentConnectionThread) {
            return null;
        }
        $openHeads = [];
        foreach ($this->findOpenStepsOfConversation((int)$ownThread->aiConversationId)->getElements() as $openStep) {
            if (!$openStep->isBundleMember() && $openStep->isOpen()) {
                $openHeads[] = $openStep;
            }
        }
        if ($openHeads === []) {
            return null;
        }
        if (count($openHeads) > 1) {
            $this->postEphemeral($agentConnection, $inbound, $stepApprovalSettings->severalOpenLine);
            return 'text answer: ' . count($openHeads) . ' open steps, asked to use the buttons';
        }
        $agentStepConfirmation = $openHeads[0];
        $chatCard = $agentStepConfirmation->chatCard ?? null;
        // the owner's direct message card of a step on their request takes the click only, never a typed yes
        if (!$chatCard instanceof AgentStepChatCard || $chatCard->isDirectMessage || $chatCard->agentConnectionId !== (int)$agentConnection->id || $chatCard->channelId !== (string)$inbound->channelId
            || $chatCard->threadId !== ($ownThread->externalThreadId ?? null) || (int)($agentStepConfirmation->accountId ?? 0) !== $accountId
            || !static::isPostedAfter((string)$inbound->messageId, $chatCard->messageId)
        ) {
            // the card is in another thread, or the message was written before the card (it answers something else)
            return null;
        }
        return $this->answerStep(
            $agentConnection,
            $agentStepConfirmation,
            $answer === AgentConnectionStepApprovalSettings::ANSWER_YES,
            $accountId,
            AgentConnectionThreadMessage::DECIDED_BY_TEXT,
            $inbound,
            $ownThread
        );
    }

    /**
     * Hook: whether a message may answer a step by text at all. Default: only a message the person wrote in Slack
     * itself, never one posted through an app ({@see AgentConnectionInbound::$hasBotId} or an
     * {@see AgentConnectionInbound::$authorAppId}): an integration or automation that posts with the person's user token
     * is read as the person's message, but its "yes" never approves a step; the person clicks the card's button. Such a
     * message is routed as a normal message.
     */
    protected function isAcceptedAsTextAnswer(AgentConnectionInbound $inbound): bool
    {
        return !$inbound->hasBotId && $inbound->authorAppId === null;
    }

    /**
     * Whether the chat message `$messageId` was posted after the message `$earlierMessageId` (Slack `ts`: seconds, a
     * dot, microseconds). Fail-closed: false for anything that is not such a timestamp.
     */
    public static function isPostedAfter(string $messageId, string $earlierMessageId): bool
    {
        if (!preg_match('/^(\d{1,12})\.(\d{1,9})$/', $messageId, $messageParts) || !preg_match('/^(\d{1,12})\.(\d{1,9})$/', $earlierMessageId, $earlierParts)) {
            return false;
        }
        $messageSortKey = str_pad($messageParts[1], 12, '0', STR_PAD_LEFT) . str_pad($messageParts[2], 9, '0');
        $earlierSortKey = str_pad($earlierParts[1], 12, '0', STR_PAD_LEFT) . str_pad($earlierParts[2], 9, '0');
        return strcmp($messageSortKey, $earlierSortKey) > 0;
    }

    /**
     * The step's chat thread owes an answer BEFORE the step is answered anywhere: the outcome signal resumes the
     * conversation, and its next answer goes into the thread (a fast worker answers before the click returns).
     */
    public function beforeStepAnswer(int $aiConversationId): void
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled() || !$this->isChatSchemaComplete()) {
            return;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentConnectionThreadModel::class . ' thread SET thread.answerOwed = :owed'
            . ' WHERE thread.aiConversationId = :aiConversationId AND thread.endedAt IS NULL'
        );
        $updateQuery->setParameters(['owed' => true, 'aiConversationId' => $aiConversationId]);
        $updateQuery->execute();
    }

    /** After an answer in the admin: the chat card shows the outcome (who, "in the admin"); no card, nothing to do */
    public function afterStepAnsweredInAdmin(AgentStepConfirmation $agentStepConfirmation, int $answeringAccountId): void
    {
        $chatCard = $agentStepConfirmation->chatCard ?? null;
        if (!$chatCard instanceof AgentStepChatCard || !AgentConnectionsConfiguration::current()->isEnabled()) {
            return;
        }
        $agentConnection = $this->getAgentConnectionsService()->findIgnoringRights($chatCard->agentConnectionId);
        if (!$agentConnection instanceof AgentConnection) {
            return;
        }
        $this->updateCardToOutcome($agentConnection, $agentStepConfirmation, $this->buildPersonLabelOfAccount($agentConnection, $answeringAccountId), static::VIA_ADMIN);
    }

    /**
     * Answers the step through the owner's port: run (the stored step, once) or discard. The owner's thread owes the
     * answer first; the step runs under the owner's account. A refusal of the port (closed meanwhile, changed list)
     * answers only to the person; an error of the run updates the card and goes on to the application's handling.
     */
    protected function answerStep(
        AgentConnection $agentConnection,
        AgentStepConfirmation $agentStepConfirmation,
        bool $approves,
        int $accountId,
        string $decidedBy,
        AgentConnectionInbound $inbound,
        ?AgentConnectionThread $agentConnectionThread
    ): string {
        $stepApprovalSettings = $this->getStepApprovalSettings($agentConnection);
        $aiConversationId = (int)$agentStepConfirmation->aiConversationId;
        $personLabel = $inbound->externalUserId !== null ? '<@' . $inbound->externalUserId . '>' : $this->buildPersonLabelOfAccount($agentConnection, $accountId);
        $this->beforeStepAnswer($aiConversationId);
        $previousAccount = AuthService::instance()->getAccount();
        $answeringAccount = $this->findAccount($accountId);
        if ($answeringAccount instanceof Account) {
            AuthService::instance()->setAccount($answeringAccount);
        }
        try {
            $answeredStep = $approves
                ? $this->getStepConfirmationsService()->execute(
                    $aiConversationId,
                    (int)$agentStepConfirmation->id,
                    (string)$agentStepConfirmation->contentHash,
                    $accountId,
                    true,
                    ($agentStepConfirmation->chatCard ?? null)?->bundleHash
                )
                : $this->getStepConfirmationsService()->discard($aiConversationId, (int)$agentStepConfirmation->id, $accountId);
        } catch (ForbiddenException|NotFoundException|BadRequestException|ConflictException $answerRefused) {
            $this->postEphemeral($agentConnection, $inbound, sprintf($stepApprovalSettings->refusedLine, $answerRefused->getMessage()));
            return 'step #' . $agentStepConfirmation->id . ' answer refused: ' . $answerRefused->getMessage();
        } catch (Throwable $runFailure) {
            // the port marked the step FAILED and told the conversation; the card says so, the error goes on
            $this->recordAnswerMessage($agentConnection, $agentConnectionThread, $agentStepConfirmation, $approves, $decidedBy, $inbound, $accountId, $stepApprovalSettings);
            $agentStepConfirmation->status = AgentStepConfirmation::STATUS_FAILED;
            $this->updateCardToOutcome($agentConnection, $agentStepConfirmation, $personLabel, $decidedBy);
            throw $runFailure;
        } finally {
            AuthService::instance()->setAccount($previousAccount);
        }
        $this->recordAnswerMessage($agentConnection, $agentConnectionThread, $agentStepConfirmation, $approves, $decidedBy, $inbound, $accountId, $stepApprovalSettings);
        $answeredStep->chatCard ??= $agentStepConfirmation->chatCard ?? null;
        $this->updateCardToOutcome($agentConnection, $answeredStep, $personLabel, $decidedBy);
        return 'step #' . $agentStepConfirmation->id . ' ' . $answeredStep->status . ' by ' . strtolower($decidedBy) . ' of account ' . $accountId;
    }

    /**
     * Why the person may not answer the step from the chat, as the line only they see; null when they may: the step's
     * owner, and the step still open.
     */
    public function findRefusalLineOfStep(AgentStepConfirmation $agentStepConfirmation, int $accountId, AgentConnectionStepApprovalSettings $stepApprovalSettings): ?string
    {
        if (($agentStepConfirmation->accountId ?? null) === null || (int)$agentStepConfirmation->accountId !== $accountId) {
            return $stepApprovalSettings->notYoursLine;
        }
        if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_EXPIRED
            || ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired())
        ) {
            return $stepApprovalSettings->expiredLine;
        }
        if ($agentStepConfirmation->status !== AgentStepConfirmation::STATUS_OPEN) {
            return sprintf($stepApprovalSettings->closedLine, $agentStepConfirmation->status);
        }
        return null;
    }

    /** The card shows the step's outcome: the buttons are replaced by who answered how; the line is kept on the step */
    public function updateCardToOutcome(AgentConnection $agentConnection, AgentStepConfirmation $agentStepConfirmation, string $personLabel, string $answeredVia): void
    {
        $chatCard = $agentStepConfirmation->chatCard ?? null;
        $slackAdapter = $this->findSlackAdapter($agentConnection);
        if (!$chatCard instanceof AgentStepChatCard || $slackAdapter === null) {
            return;
        }
        $stepApprovalSettings = $this->getStepApprovalSettings($agentConnection);
        $outcomeMrkdwn = static::buildOutcomeMrkdwn($agentStepConfirmation->status, $personLabel, $answeredVia, $stepApprovalSettings);
        $cardMrkdwn = static::buildCardMrkdwn($this->getStepConfirmationsService()->findStepsOfBundle($agentStepConfirmation), $chatCard->action, $stepApprovalSettings, false);
        $cardTitle = $stepApprovalSettings->getTitleOfAction($chatCard->action);
        if ($chatCard->isDirectMessage && !$agentStepConfirmation->isBundleHead()) {
            // the owner's own card keeps the one step in full (from, to, subject, the text) above its outcome
            $chatPermissionCardsService = $this->getChatPermissionCardsService();
            $cardMrkdwn = $chatPermissionCardsService->buildOwnerRequestCardMrkdwn($agentStepConfirmation, null);
            $cardTitle = $chatPermissionCardsService->buildOwnerRequestCardTitle($agentStepConfirmation);
        }
        try {
            $slackAdapter->postStepCard($chatCard->channelId, $chatCard->threadId, $cardMrkdwn, null, $outcomeMrkdwn, $chatCard->messageId, $cardTitle);
        } catch (Throwable $updateFailure) {
            // recorded on the connection; the step's outcome stands, only the card in the chat still shows its buttons
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $updateFailure, 'step approval card update');
            return;
        }
        $chatCard->outcomeLine = $outcomeMrkdwn;
        $this->storeChatCard($agentStepConfirmation, $chatCard);
    }

    /**
     * The card's text, built and escaped here (mrkdwn): the title of the action, then per step what happens — a post
     * names its channel (`<#C…>`, Slack shows its name), the thread, the quoted text and the files; any other step its
     * two lines. A list names its steps one by one (at most {@see MAXIMUM_LISTED_STEPS}).
     */
    public static function buildCardMrkdwn(AgentStepConfirmations $bundleSteps, string $action, AgentConnectionStepApprovalSettings $stepApprovalSettings, bool $withAnswerHint): string
    {
        $cardLines = ['*' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->getTitleOfAction($action)) . '*'];
        $steps = $bundleSteps->getElements();
        if (count($steps) > 1) {
            $cardLines[] = SlackAgentConnectionAdapter::escapeText(sprintf($stepApprovalSettings->stepsLabel, count($steps)));
        }
        foreach (array_slice($steps, 0, static::MAXIMUM_LISTED_STEPS) as $stepIndex => $bundleStep) {
            $stepLines = static::buildStepLines($bundleStep, $stepApprovalSettings);
            if (count($steps) > 1) {
                $stepLines[0] = ($stepIndex + 1) . '. ' . $stepLines[0];
            }
            array_push($cardLines, ...$stepLines);
        }
        if (count($steps) > static::MAXIMUM_LISTED_STEPS) {
            $cardLines[] = '…';
        }
        if ($withAnswerHint && $stepApprovalSettings->textAnswersEnabled && count($steps) >= 1) {
            $cardLines[] = '_' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->answerHint) . '_';
        }
        return implode("\n", $cardLines);
    }

    /** @return string[] the escaped mrkdwn lines that describe one step */
    public static function buildStepLines(AgentStepConfirmation $agentStepConfirmation, AgentConnectionStepApprovalSettings $stepApprovalSettings): array
    {
        $toolArguments = $agentStepConfirmation->getToolArguments();
        $channelId = is_string($toolArguments['channelId'] ?? null) ? trim($toolArguments['channelId']) : '';
        if (!in_array((string)($agentStepConfirmation->toolName ?? ''), $stepApprovalSettings->postToolNames, true) || $channelId === '') {
            $stepLines = [SlackAgentConnectionAdapter::escapeText(trim((string)($agentStepConfirmation->targetLine ?? '')))];
            $consequenceLine = trim((string)($agentStepConfirmation->consequenceLine ?? ''));
            if ($consequenceLine !== '') {
                $stepLines[] = SlackAgentConnectionAdapter::escapeText($consequenceLine);
            }
            return $stepLines;
        }
        // a channel id names only a channel (`<#C…>`); anything else (a name the tool resolved) is shown as text
        $channelMention = preg_match('/^[CGD][A-Z0-9]{2,30}$/', $channelId) === 1 ? '<#' . $channelId . '>' : SlackAgentConnectionAdapter::escapeText($channelId);
        $threadId = is_string($toolArguments['threadId'] ?? null) && trim($toolArguments['threadId']) !== '' ? ' · ' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->inThreadSuffix) : '';
        $stepLines = ['*' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->whereLabel) . ':* ' . $channelMention . $threadId];
        $text = trim(is_string($toolArguments['text'] ?? null) ? $toolArguments['text'] : '');
        if ($text !== '') {
            $preview = mb_strlen($text) > static::MAXIMUM_PREVIEW_CHARACTERS ? mb_substr($text, 0, static::MAXIMUM_PREVIEW_CHARACTERS) . ' […]' : $text;
            $stepLines[] = '*' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->textLabel) . ':*';
            foreach (explode("\n", $preview) as $previewLine) {
                $stepLines[] = '>' . SlackAgentConnectionAdapter::escapeText($previewLine);
            }
        }
        $fileNames = [];
        foreach (static::findFileNamesOfStep($agentStepConfirmation, $toolArguments) as $fileName) {
            // a name people read: text-direction and invisible characters shown as `<U+XXXX>`, nothing forms markup
            $fileNames[] = '`' . str_replace('`', "'", SlackAgentConnectionAdapter::escapeText(UnsafeNameCharacters::escapeUnsafeNameCharacters($fileName))) . '`';
        }
        if ($fileNames !== []) {
            $stepLines[] = '*' . SlackAgentConnectionAdapter::escapeText($stepApprovalSettings->filesLabel) . ':* ' . implode(', ', $fileNames);
        }
        return $stepLines;
    }

    /**
     * The names of a post's files: as the tool resolved them (the step's `CHAT_POST` preview), else — a step stored
     * before the preview — the last part of each reference
     *
     * @param array<array-key, mixed> $toolArguments
     * @return string[]
     */
    public static function findFileNamesOfStep(AgentStepConfirmation $agentStepConfirmation, array $toolArguments): array
    {
        $preview = $agentStepConfirmation->preview ?? null;
        if ($preview instanceof AgentStepPreview && $preview->kind === AgentStepPreview::KIND_CHAT_POST && is_array($preview->data['files'] ?? null)) {
            $fileNames = [];
            foreach ($preview->data['files'] as $previewFile) {
                $fileName = is_array($previewFile) && is_string($previewFile['name'] ?? null) ? trim($previewFile['name']) : '';
                if ($fileName !== '') {
                    $fileNames[] = mb_substr($fileName, 0, 200);
                }
            }
            return $fileNames;
        }
        $fileNames = [];
        foreach (is_array($toolArguments['files'] ?? null) ? $toolArguments['files'] : [] as $fileReference) {
            if (is_string($fileReference) && trim($fileReference) !== '') {
                $fileNames[] = mb_substr(basename(trim($fileReference)), 0, 200);
            }
        }
        return $fileNames;
    }

    /** The two buttons of a card: the action's word (primary) and cancel (danger), each `approval:<token>:<option>` */
    public static function buildCardButtons(AgentStepChatCard $chatCard, AgentConnectionStepApprovalSettings $stepApprovalSettings): AgentConnectionChatButtons
    {
        $chatButtons = new AgentConnectionChatButtons();
        foreach ([static::OPTION_APPROVE => [$stepApprovalSettings->getButtonOfAction($chatCard->action), 'primary'], static::OPTION_CANCEL => [$stepApprovalSettings->cancelButton, 'danger']] as $optionKey => [$label, $style]) {
            $chatButton = new AgentConnectionChatButton();
            $chatButton->label = $label;
            $chatButton->actionValue = 'approval:' . $chatCard->token . ':' . $optionKey;
            $chatButton->style = $style;
            $chatButtons->add($chatButton);
        }
        return $chatButtons;
    }

    /** The outcome line of a card (mrkdwn): who (`<@U…>` or an escaped name) and how */
    public static function buildOutcomeMrkdwn(string $stepStatus, string $personLabel, string $answeredVia, AgentConnectionStepApprovalSettings $stepApprovalSettings): string
    {
        $viaLabel = match ($answeredVia) {
            AgentConnectionThreadMessage::DECIDED_BY_BUTTON => $stepApprovalSettings->viaButton,
            AgentConnectionThreadMessage::DECIDED_BY_TEXT => $stepApprovalSettings->viaText,
            default => $stepApprovalSettings->viaAdmin,
        };
        $template = match ($stepStatus) {
            AgentStepConfirmation::STATUS_EXECUTED, AgentStepConfirmation::STATUS_RUNNING => $stepApprovalSettings->approvedLine,
            AgentStepConfirmation::STATUS_DISCARDED => $stepApprovalSettings->cancelledLine,
            default => $stepApprovalSettings->failedLine,
        };
        $safePersonLabel = preg_match('/^<@[A-Z0-9]{2,30}>$/', $personLabel) === 1 ? $personLabel : SlackAgentConnectionAdapter::escapeText($personLabel);
        // the template is escaped with its placeholders held aside, so only the person's own `<@U…>` forms a mention
        $heldTemplate = str_replace(['%1$s', '%2$s'], ["\u{1}", "\u{2}"], $template);
        return str_replace(["\u{1}", "\u{2}"], [$safePersonLabel, SlackAgentConnectionAdapter::escapeText($viaLabel)], SlackAgentConnectionAdapter::escapeText($heldTemplate));
    }

    /**
     * The person in the outcome line of an answer in the admin: the account's chat user (`<@U…>`), else the neutral
     * {@see AgentConnectionStepApprovalSettings::$ownerLabel} (only the step's owner answers it)
     */
    protected function buildPersonLabelOfAccount(AgentConnection $agentConnection, int $accountId): string
    {
        foreach ($this->getAgentConnectionsService()->findAccountLinksOfConnection($agentConnection)->getElements() as $agentConnectionAccountLink) {
            if ((int)$agentConnectionAccountLink->accountId === $accountId && ($agentConnectionAccountLink->externalUserId ?? '') !== '') {
                return '<@' . $agentConnectionAccountLink->externalUserId . '>';
            }
        }
        // no chat user linked: no account number and no e-mail address goes into a channel
        return $this->getStepApprovalSettings($agentConnection)->ownerLabel;
    }

    /** The trace row of an answer in the chat: the owner's text or the button, no turn of its own */
    protected function recordAnswerMessage(
        AgentConnection $agentConnection,
        ?AgentConnectionThread $agentConnectionThread,
        AgentStepConfirmation $agentStepConfirmation,
        bool $approves,
        string $decidedBy,
        AgentConnectionInbound $inbound,
        int $accountId,
        AgentConnectionStepApprovalSettings $stepApprovalSettings
    ): void {
        if (!$agentConnectionThread instanceof AgentConnectionThread || !$this->isChatSchemaComplete()) {
            return;
        }
        $answerMessage = AgentConnectionThreadMessage::newInstance();
        $answerMessage->agentConnectionId = (int)$agentConnection->id;
        $answerMessage->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $answerMessage->aiConversationId = (int)$agentStepConfirmation->aiConversationId;
        $answerMessage->externalMessageId = $decidedBy === AgentConnectionThreadMessage::DECIDED_BY_TEXT ? $inbound->messageId : null;
        $answerMessage->authorExternalUserId = $inbound->externalUserId;
        $answerMessage->authorName = $inbound->authorName;
        $answerMessage->authorAccountId = $accountId;
        $answerMessage->marker = $approves ? AgentConnectionThreadMessage::MARKER_STEP_APPROVED : AgentConnectionThreadMessage::MARKER_STEP_CANCELLED;
        // the step it answers, by id (left out by the repository while the column is missing)
        $answerMessage->stepConfirmationId = isset($agentStepConfirmation->id) ? (int)$agentStepConfirmation->id : null;
        $answerMessage->decidedBy = $decidedBy;
        $answerMessage->triggersTurn = false;
        $answerMessage->text = $decidedBy === AgentConnectionThreadMessage::DECIDED_BY_TEXT
            ? (string)$inbound->text
            : '[' . ($approves ? $stepApprovalSettings->getButtonOfAction(($agentStepConfirmation->chatCard ?? null)?->action ?? '') : $stepApprovalSettings->cancelButton) . ']';
        $answerMessage->postedAt = new DateTime();
        $this->getThreadMessagesService()->persistMessage($answerMessage);
    }

    /** The trace row of a posted card: the agent's own post (the transcript the classifier reads) */
    protected function recordCardMessage(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentStepChatCard $chatCard, string $title): void
    {
        if (!$this->isChatSchemaComplete()) {
            return;
        }
        $cardMessage = AgentConnectionThreadMessage::newInstance();
        $cardMessage->agentConnectionId = (int)$agentConnection->id;
        $cardMessage->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $cardMessage->aiConversationId = (int)$agentConnectionThread->aiConversationId;
        $cardMessage->externalMessageId = $chatCard->messageId;
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_STEP_CARD;
        $cardMessage->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_SETTINGS;
        $cardMessage->text = $title;
        $cardMessage->postedAt = new DateTime();
        $this->getThreadMessagesService()->persistMessage($cardMessage);
    }

    /** The trace row of the card posted as `$messageId` on the connection; null when there is none */
    protected function findCardMessage(AgentConnection $agentConnection, string $channelId, string $messageId): ?AgentConnectionThreadMessage
    {
        if ($messageId === '' || !$this->isChatSchemaComplete()) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $threadAlias = $alias . '_thread';
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->innerJoin("$alias.agentConnectionThread", $threadAlias)
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$threadAlias.externalChannelId = :channelId")->setParameter('channelId', $channelId)
                ->andWhere("$alias.externalMessageId = :messageId")->setParameter('messageId', $messageId)
                ->andWhere("$alias.marker = :marker")->setParameter('marker', AgentConnectionThreadMessage::MARKER_STEP_CARD)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
            $cardMessage = $repository->find($queryBuilder, false)?->first();
            if (!$cardMessage instanceof AgentConnectionThreadMessage) {
                // a card sent as a direct message: its channel is not the thread's (the token of the click decides)
                $directMessageQueryBuilder = $repository::createQueryBuilder(true);
                $directMessageQueryBuilder
                    ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                    ->andWhere("$alias.externalMessageId = :messageId")->setParameter('messageId', $messageId)
                    ->andWhere("$alias.marker = :marker")->setParameter('marker', AgentConnectionThreadMessage::MARKER_STEP_CARD)
                    ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
                $cardMessage = $repository->find($directMessageQueryBuilder, false)?->first();
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $cardMessage instanceof AgentConnectionThreadMessage ? $cardMessage : null;
    }

    /**
     * Why the card of a step that only its owner's click confirms cannot reach the owner as a direct message from the
     * chat thread this conversation answers in; null when it can, or when the conversation is no chat thread others
     * read (its card is the step widget of the conversation). The card needs Block Kit buttons (Slack), step cards
     * switched on for the provider and the owner's verified chat user. Since 0.47.0: such a step is refused up front,
     * never left to a typed yes.
     */
    public function findReasonWithoutDirectMessageCard(int $aiConversationId, int $ownerAccountId): ?string
    {
        $sharedThread = $this->findSharedThreadOfConversation($aiConversationId);
        if (!$sharedThread instanceof AgentConnectionThread) {
            return null;
        }
        $chatConnection = $this->findConnectionIgnoringRights((int)$sharedThread->agentConnectionId);
        if (!$chatConnection instanceof AgentConnection || $this->findSlackAdapter($chatConnection) === null) {
            return 'this chat cannot send the owner a direct message with a button';
        }
        if (!$this->getStepApprovalSettings($chatConnection)->cardsEnabled) {
            return 'step cards are switched off for this chat';
        }
        if ($this->findLinkedExternalUserId($chatConnection, $ownerAccountId) === null) {
            return 'the owner has no linked chat user here to receive the direct message';
        }
        return null;
    }

    /**
     * Whether the conversation answers in a chat thread of a connection (shared or read by its owner only): there a
     * stored step is answered by its approval card and the card's strict text answer, never by the typed agreement of
     * the app chat (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`). False when connections are off or
     * the chat tables are not there (no thread can exist).
     */
    public function isConversationAnsweredInChatThread(int $aiConversationId): bool
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled() || !$this->isChatSchemaComplete()) {
            return false;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aiConversationId)
                ->setMaxResults(1);
            $agentConnectionThreads = $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThreads->first() instanceof AgentConnectionThread;
    }

    /** The running chat thread others read that this conversation answers in; null when there is none */
    protected function findSharedThreadOfConversation(int $aiConversationId): ?AgentConnectionThread
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled() || !$this->isChatSchemaComplete()) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aiConversationId)
                ->andWhere("$alias.readByOwnerOnly = :sharedThread")->setParameter('sharedThread', false)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
            $sharedThreads = $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $sharedThread = $sharedThreads->first();
        return $sharedThread instanceof AgentConnectionThread ? $sharedThread : null;
    }

    protected function findConnectionIgnoringRights(int $agentConnectionId): ?AgentConnection
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnection = AgentConnection::getService()->find($agentConnectionId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnection instanceof AgentConnection ? $agentConnection : null;
    }

    /** The chat user linked to `$accountId` on the chat connection; null when the person has no verified link */
    protected function findLinkedExternalUserId(AgentConnection $agentConnection, int $accountId): ?string
    {
        foreach ($this->getAgentConnectionsService()->findAccountLinksOfConnection($agentConnection)->getElements() as $accountLink) {
            if ($accountLink->accountId !== null && (int)$accountLink->accountId === $accountId && $accountLink->verifiedAt !== null
                && ($accountLink->externalUserId ?? '') !== '') {
                return (string)$accountLink->externalUserId;
            }
        }
        return null;
    }

    /**
     * "View in the admin" of an owner's direct message card: the cell of the step's connection at the thread's place,
     * opened in its editor ({@see AgentConnectionPermissionProposalsService::buildProfileLink()}, since the permissions
     * release). The connection is the one the step names, by id, display name or address among the owner's
     * connections; the capability is the one its tool declares (#[AgentConnectionToolOperation]). Null when the step
     * names no connection or the name fits none or several.
     */
    protected function buildOwnerRequestAdminLink(AgentStepConfirmation $agentStepConfirmation, AgentConnectionThread $agentConnectionThread): ?string
    {
        $toolArguments = $agentStepConfirmation->getToolArguments();
        $connectionReference = is_scalar($toolArguments['connection'] ?? null) ? trim((string)$toolArguments['connection']) : '';
        $ownerAccountId = $agentStepConfirmation->accountId ?? null;
        if ($connectionReference === '' || $ownerAccountId === null) {
            return null;
        }
        $stepConnection = $this->findConnectionOfOwnerNamed((int)$ownerAccountId, $connectionReference);
        if ($stepConnection === null) {
            return null;
        }
        $capability = $this->findCapabilityOfStepTool($agentStepConfirmation);
        $placeKey = $agentConnectionThread->agentSpaceId !== null ? AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace((int)$agentConnectionThread->agentSpaceId) : AgentConnectionPermissionProfilesService::PLACE_KEY_OWNER;
        /** @var AgentConnectionPermissionProposalsService $permissionProposalsService */
        $permissionProposalsService = DDDService::instance()->getService(AgentConnectionPermissionProposalsService::class);
        return $permissionProposalsService->buildProfileLink($stepConnection, $capability, $placeKey, true);
    }

    /** The owner's connection a step names: its id, else the only one whose display name or address matches */
    protected function findConnectionOfOwnerNamed(int $ownerAccountId, string $connectionReference): ?AgentConnection
    {
        $matchingConnections = [];
        foreach ($this->getAgentConnectionsService()->findListedConnectionsOfAccount($ownerAccountId, AgentConnectionReach::ofPerson())->getElements() as $agentConnection) {
            if ((string)($agentConnection->id ?? '') === $connectionReference) {
                return $agentConnection;
            }
            if (mb_strtolower((string)($agentConnection->displayName ?? '')) === mb_strtolower($connectionReference)
                || mb_strtolower((string)($agentConnection->externalAddress ?? '')) === mb_strtolower($connectionReference)) {
                $matchingConnections[] = $agentConnection;
            }
        }
        return count($matchingConnections) === 1 ? $matchingConnections[0] : null;
    }

    /** The capability the step's tool declares (#[AgentConnectionToolOperation]); MAIL for a tool without one */
    protected function findCapabilityOfStepTool(AgentStepConfirmation $agentStepConfirmation): string
    {
        $toolPackageClass = $agentStepConfirmation->toolPackageClass ?? null;
        $toolName = $agentStepConfirmation->toolName ?? null;
        if ($toolPackageClass !== null && $toolName !== null && class_exists($toolPackageClass) && method_exists($toolPackageClass, $toolName)) {
            $toolOperation = AgentConnectionToolOperation::findOnToolMethod(new ReflectionMethod($toolPackageClass, $toolName));
            $capability = $toolOperation?->resolveCapability(new ReflectionClass($toolPackageClass));
            if ($capability !== null) {
                return $capability;
            }
        }
        return AgentConnectionPermission::CAPABILITY_MAIL;
    }

    protected function getChatPermissionCardsService(): AgentConnectionChatPermissionCardsService
    {
        /** @var AgentConnectionChatPermissionCardsService $chatPermissionCardsService */
        $chatPermissionCardsService = DDDService::instance()->getService(AgentConnectionChatPermissionCardsService::class);
        return $chatPermissionCardsService;
    }

    /** The one line in the thread others read: the confirmation went to the owner as a direct message */
    protected function postDirectMessageNoteIntoThread(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, SlackAgentConnectionAdapter $slackAdapter): void
    {
        $chatPost = AgentConnectionChatPost::newInstance();
        $chatPost->channelId = (string)$agentConnectionThread->externalChannelId;
        $chatPost->threadId = $agentConnectionThread->externalThreadId ?? null;
        $chatPost->text = $this->getAgentConnectionsService()->getOwnerFacingText('ownerRequest.confirmationSentAsDirectMessage', 'I sent you the confirmation as a direct message.');
        try {
            $slackAdapter->postChatMessage($chatPost);
        } catch (Throwable $postFailure) {
            // the card is in the direct message; the missing line is recorded on the connection
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $postFailure, 'direct message note');
        }
    }

    /** The step whose card is `$messageId` and whose token is `$token` (compared in constant time); null when none */
    protected function findStepOfCard(int $aiConversationId, int $agentConnectionId, string $messageId, string $token): ?AgentStepConfirmation
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        foreach ($this->findRecentStepsOfConversation($aiConversationId)->getElements() as $agentStepConfirmation) {
            $chatCard = $agentStepConfirmation->chatCard ?? null;
            if ($chatCard instanceof AgentStepChatCard && $chatCard->agentConnectionId === $agentConnectionId && $chatCard->messageId === $messageId
                && hash_equals($chatCard->token, $token)
            ) {
                return $agentStepConfirmation;
            }
        }
        return null;
    }

    /** The OPEN steps of a conversation, oldest first, read without rights (the callers check the owner) */
    protected function findOpenStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        return $this->findStepsOfConversation($aiConversationId, true);
    }

    /** The newest steps of a conversation in any state (a card of an answered step is still found) */
    protected function findRecentStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        return $this->findStepsOfConversation($aiConversationId, false);
    }

    protected function findStepsOfConversation(int $aiConversationId, bool $openOnly): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId);
            if ($openOnly) {
                $queryBuilder->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                    ->orderBy("$alias.id", 'ASC');
            } else {
                $queryBuilder->orderBy("$alias.id", 'DESC');
            }
            $queryBuilder->setMaxResults(static::MAXIMUM_STEPS_READ);
            $agentStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmations instanceof AgentStepConfirmations ? $agentStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /** Stores the card on its step (the `targetText` JSON column, merged with what the row holds) */
    protected function storeChatCard(AgentStepConfirmation $agentStepConfirmation, AgentStepChatCard $chatCard): void
    {
        $agentStepConfirmation->chatCard = $chatCard;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentStepConfirmation->updatePartialIgnoringRights('chatCard');
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function postEphemeral(AgentConnection $agentConnection, AgentConnectionInbound $inbound, string $line): void
    {
        $slackAdapter = $this->findSlackAdapter($agentConnection);
        if ($slackAdapter === null || $inbound->externalUserId === null || $inbound->channelId === null) {
            return;
        }
        try {
            $slackAdapter->postEphemeralLine((string)$inbound->channelId, $inbound->isThreadReply || $inbound->kind === AgentConnectionInbound::KIND_BUTTON ? $inbound->threadId : null, $inbound->externalUserId, $line);
        } catch (Throwable $postFailure) {
            // recorded on the connection; the answer itself changed nothing
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $postFailure, 'step approval line');
        }
    }

    protected function getStepApprovalSettings(AgentConnection $agentConnection): AgentConnectionStepApprovalSettings
    {
        return AgentConnectionsConfiguration::current()->getAdapterSettings((string)$agentConnection->provider)->getStepApprovalSettings();
    }

    /** The Slack adapter of the connection; null for any other provider (no card there) */
    protected function findSlackAdapter(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $chatAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $chatAdapter instanceof SlackAgentConnectionAdapter ? $chatAdapter : null;
    }

    protected function findThreadIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionThread = AgentConnectionThread::getService()->find($agentConnectionThreadId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThread instanceof AgentConnectionThread ? $agentConnectionThread : null;
    }

    protected function findAccount(int $accountId): ?Account
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AccountsService $accountsService */
            $accountsService = Account::getService();
            $account = $accountsService->find($accountId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $account instanceof Account ? $account : null;
    }

    protected function isChatSchemaComplete(): bool
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService->isChatSchemaComplete();
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        /** @var AgentConnectionThreadMessagesService $agentConnectionThreadMessagesService */
        $agentConnectionThreadMessagesService = DDDService::instance()->getService(AgentConnectionThreadMessagesService::class);
        return $agentConnectionThreadMessagesService;
    }
}
