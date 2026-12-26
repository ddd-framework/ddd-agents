<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCallWriteGuard;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGateOutcome;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture;
use DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperations;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Base\DateTime\DateTime;
use Throwable;

/**
 * Runs ONE tool call against the conversation's loaded tools (formerly `ToolCall::execute()`,
 * a value object that resolved the executor itself). The call's own pure steps decide what needs no executor (a skill
 * called as a tool, no skill loaded) and the server-supplied arguments; this service builds the provenance, runs the
 * executor with the Argus request journal and the recording of the AI costs the tool books around it
 * ({@see ToolCall::$executionCosts}), and hands the outcome back to the call. The three callers keep their own ceilings:
 * the inline dispatch and the forked child bound the call, the mechanical background child runs it under its turn's
 * outer alarm.
 */
class AgentToolCallExecutionService extends Service
{
    /**
     * @var bool True in the child process of the fork-join (`app:agent:execute-tool-call`, set by
     * {@see \DDD\Symfony\Commands\Agents\AgentExecuteToolCallCommand}): every call this process runs is a parallel call
     * and its provenance says so ({@see AgentToolCallProvenance::$isInParallelToolCallChild}).
     */
    public static bool $executesInForkedChildProcess = false;

    public function executeToolCall(ToolCall $toolCall, AIConversation $conversation): ToolResult
    {
        $loadedPackages = $conversation->findLoadedPackages();
        $refusalBeforeExecution = $toolCall->buildRefusalBeforeExecution($loadedPackages);
        if ($refusalBeforeExecution !== null) {
            return $refusalBeforeExecution;
        }
        $provenance = $this->buildProvenanceOfToolCall($toolCall, $conversation, $conversation->getNewestUserMessage());
        return $this->runToolCallWithExecutionRecords($toolCall, $conversation, $provenance, $loadedPackages, null);
    }

    /**
     * The gates of a call that runs as a background job (`tool.call`), in the turn: the call's own refusals before
     * execution, then the executor's gates ({@see MCPToolExecutorService::passGatesOfToolCall()}) under the call's
     * provenance. A refusal is taken onto the call as the inline call takes it; the outcome keeps the provenance for a
     * body that runs in this process ({@see executeToolCallAfterGatesInTurn()}).
     *
     * @throws \DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException
     */
    public function passGatesOfToolCall(ToolCall $toolCall, AIConversation $conversation): MCPToolGateOutcome
    {
        $loadedPackages = $conversation->findLoadedPackages();
        $refusalBeforeExecution = $toolCall->buildRefusalBeforeExecution($loadedPackages);
        if ($refusalBeforeExecution !== null) {
            return MCPToolGateOutcome::refused($refusalBeforeExecution);
        }
        $provenance = $this->buildProvenanceOfToolCall($toolCall, $conversation, $conversation->getNewestUserMessage());
        $gateStartedAt = microtime(true);
        $mCPToolGateOutcome = $this->findToolExecutor()->passGatesOfToolCall(
            $toolCall->name ?? '',
            $toolCall->buildExecutionArguments($conversation),
            $loadedPackages,
            $this->buildLogContextOfToolCall($toolCall, $conversation),
            $provenance
        );
        if ($mCPToolGateOutcome->refusal !== null) {
            $toolCall->durationSeconds = round(microtime(true) - $gateStartedAt, 3);
            $toolCall->applyExecutionOutcome($mCPToolGateOutcome->refusal);
            $toolCall->wasHeldForOwnerConsent = $provenance->isWriteHeldForOwnerConsent;
            $toolCall->wasHeldForOwnerClick = $provenance->isWriteAwaitingOwnerClick;
        }
        return $mCPToolGateOutcome;
    }

    /**
     * The body of a call whose gates passed in this turn and which stays in the turn (its pass holds the owner's consent
     * the gate after an untrusted read reserved): the same execution records as an inline call, under the provenance
     * the gates ran under.
     */
    public function executeToolCallAfterGatesInTurn(ToolCall $toolCall, AIConversation $conversation, MCPToolGateOutcome $mCPToolGateOutcome): ToolResult
    {
        $mCPToolGatePass = $mCPToolGateOutcome->gatePass;
        if ($mCPToolGatePass === null) {
            throw new \LogicException('A refused tool call has no body to run.');
        }
        $provenance = $mCPToolGateOutcome->getProvenance()
            ?? $this->buildProvenanceOfToolCall($toolCall, $conversation, $conversation->getNewestUserMessage());
        return $this->runToolCallWithExecutionRecords($toolCall, $conversation, $provenance, $conversation->findLoadedPackages(), $mCPToolGatePass);
    }

    /**
     * The body of a call in the worker of its background job: the tools of the skills loaded on the call's anchor row
     * and the provenance of the owner message the call answered — the call's own moment, never what the conversation
     * holds later — then the execution records of an inline call around
     * {@see MCPToolExecutorService::executeWithGatePass()}. The call's parent is its stored row.
     */
    public function executeToolCallWithGatePass(
        ToolCall $toolCall,
        AIConversation $conversation,
        MCPToolGatePass $mCPToolGatePass,
        AIConversationMessage $sourceUserMessage,
        AIConversationMessage $loadedCapabilitiesMessage
    ): ToolResult {
        $loadedPackages = $conversation->findLoadedAISkills($loadedCapabilitiesMessage)->getPackages();
        $provenance = $this->buildProvenanceOfToolCall($toolCall, $conversation, $sourceUserMessage);
        return $this->runToolCallWithExecutionRecords($toolCall, $conversation, $provenance, $loadedPackages, $mCPToolGatePass, true);
    }

    /**
     * Provenance of THIS tool call — the user message it traces back to + the assistant message that emitted it,
     * injected server-side into any tool declaring an AgentToolCallProvenance param (the model never supplies it).
     * It carries the conversation's space as an object (loaded here when it is not yet); none = the call works at
     * account level. ONE read of the space's zone per tool call — a zone a call earlier in this batch changed is
     * what THIS call parses and stamps with (no-op for a schedule-bound run).
     */
    protected function buildProvenanceOfToolCall(ToolCall $toolCall, AIConversation $conversation, ?AIConversationMessage $sourceUserMessage): AgentToolCallProvenance
    {
        $parentMessage = $toolCall->getParent();
        $conversation->refreshAgentSpaceTimezone();
        $provenance = new AgentToolCallProvenance(
            $sourceUserMessage,
            $parentMessage instanceof AIConversationMessage ? $parentMessage : null,
            $conversation->id ?? null,
            $conversation->agentSpace ?? null,
            $conversation->rootConversationId ?? $conversation->id ?? null,
            $conversation->messages ?? null,
            $conversation->scheduleId ?? null,
            $toolCall->name ?? null,
            $conversation,
        );
        $provenance->toolCallId = isset($toolCall->toolCallId) && $toolCall->toolCallId !== '' ? $toolCall->toolCallId : null;
        $provenance->workspaceKey = isset($conversation->runSettings) ? $conversation->runSettings->workspaceKey : null;
        $provenance->isInParallelToolCallChild = static::$executesInForkedChildProcess;
        return $provenance;
    }

    /**
     * The provenance of a STORED call for work that runs on its behalf outside the executor (a slice process of a
     * background copy): the same values the body of the call gets ({@see buildProvenanceOfToolCall()}).
     */
    public function buildProvenanceOfStoredToolCall(ToolCall $toolCall, AIConversation $conversation, ?AIConversationMessage $sourceUserMessage): AgentToolCallProvenance
    {
        return $this->buildProvenanceOfToolCall($toolCall, $conversation, $sourceUserMessage);
    }

    /**
     * Whether the conversation is private ({@see AIConversationContentCodecService::isConversationContentPrivate()}):
     * the call's recorders (the Argus request journal, the record-change capture) write nothing for it. A loaded
     * conversation is asked by its setting, a stand-in by its row.
     */
    protected function isConversationContentPrivateForRecorders(AIConversation $conversation): bool
    {
        if (!isset($conversation->id)) {
            return $conversation->isContentPrivate();
        }
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService->isConversationContentPrivate($conversation);
    }

    /** @return array<string, mixed> The log context of the executor's failure log */
    protected function buildLogContextOfToolCall(ToolCall $toolCall, AIConversation $conversation): array
    {
        $parentMessage = $toolCall->getParent();
        return [
            'conversationId' => $conversation->id ?? null,
            'isDelegation' => $conversation->isDelegation(),
            'model' => ($parentMessage instanceof AIConversationMessage && isset($parentMessage->aiModelName)) ? $parentMessage->aiModelName : null,
        ];
    }

    /**
     * The execution records of one call around its run — one path for the inline call and the body of a background
     * job: the Argus request journal, the AI costs the tool books, the eval outbound scope, the record changes of a
     * writing call, the owning subjects read before; after it the stored images, the outcome, the held flags and the
     * worked subjects. Without a pass the executor runs the whole call ({@see MCPToolExecutorService::execute()}), with
     * one only its body ({@see MCPToolExecutorService::executeWithGatePass()}). In the worker of a background job the
     * body runs inside the conversation write guard ({@see AgentBackgroundToolCallWriteGuard}): the records around it
     * (the worked subjects) are the platform's and stay outside.
     *
     * @param array<int, class-string> $loadedPackages
     */
    protected function runToolCallWithExecutionRecords(
        ToolCall $toolCall,
        AIConversation $conversation,
        AgentToolCallProvenance $provenance,
        array $loadedPackages,
        ?MCPToolGatePass $mCPToolGatePass,
        bool $guardsConversationWrites = false
    ): ToolResult {
        $startedAt = microtime(true);
        // The Argus request journal runs ONLY for a conversation that stores request snapshots (debug/eval), and only
        // for the duration of this call — never globally.
        // A private conversation records neither the journal nor the record changes (their texts are the conversation's).
        $recordsCallContent = !$this->isConversationContentPrivateForRecorders($conversation);
        $journalArgusRequests = $recordsCallContent
            && ((isset($conversation->contextRetentionSettings) ? $conversation->contextRetentionSettings : null)?->storeRequestSnapshot ?? false);
        $argusCallJournalLengthBefore = ArgusApiOperations::getCallJournal()->count();
        if ($journalArgusRequests) {
            ArgusApiOperations::$journalRequests = true;
        }
        $toolCall->executionStartedAt = (new DateTime())->format('Y-m-d H:i:s') . sprintf('.%03d', (int)(fmod($startedAt, 1) * 1000));
        // The AI costs the tool books while it runs (a search fee, a page reading) — recorded for THIS call only
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        $executionBookedCosts = $aIUsageEnvelopesService->startRecordingBookedCosts();
        // An eval run's tool call runs in eval context: every outbound send it makes (mail, SMS, call, push) reaches
        // only the test sinks, whatever space it runs for ({@see EvalOutboundRecipientsService}).
        $evalRunOutboundScope = $this->findEvalOutboundRecipientsService()->openEvalRunScopeForConversation($conversation);
        // The records a writing call changes, each field before and after, read at the call's own write statements
        // (the trace's changes pane shows them); a read runs without the capture.
        $toolEffect = $toolCall->getEffect()?->effect;
        $recordChangeCapture = $recordsCallContent && ($toolEffect === MCPToolEffect::WRITE || $toolEffect === MCPToolEffect::DELETE)
            ? AgentToolCallRecordChangeCapture::start()
            : null;
        // the rows of a record the call's declarations name are read BEFORE the call (their owners stay known when the
        // call deletes them); fail-open, a no-op for a read
        $aIConversationWorkedSubjectsService = $this->findWorkedSubjectsService();
        $aIConversationWorkedSubjectsService->readOwningSubjectsBeforeCall($toolCall, $provenance);
        $toolResult = null;
        try {
            if ($mCPToolGatePass === null) {
                $toolResult = $this->findToolExecutor()->execute($toolCall->name ?? '', $toolCall->buildExecutionArguments($conversation), $loadedPackages, $this->buildLogContextOfToolCall($toolCall, $conversation), $provenance);
            } else {
                if ($guardsConversationWrites) {
                    AgentBackgroundToolCallWriteGuard::open((string)($toolCall->name ?? ''));
                }
                try {
                    $toolResult = $this->findToolExecutor()->executeWithGatePass($toolCall->name ?? '', $toolCall->arguments, $loadedPackages, $this->buildLogContextOfToolCall($toolCall, $conversation), $provenance, $mCPToolGatePass);
                } finally {
                    if ($guardsConversationWrites) {
                        AgentBackgroundToolCallWriteGuard::close();
                    }
                }
            }
        } finally {
            $toolCall->recordChanges = $recordChangeCapture?->stop();
            try {
                if ($toolResult === null) {
                    // the call threw (a timeout, an exception): what it wrote before still binds its records; inside
                    // its own try, so the clean-up below always runs and the call's exception stays the one thrown
                    $aIConversationWorkedSubjectsService->recordWorkedSubjectsOfToolCall($toolCall, null, $provenance);
                }
            } catch (Throwable $recordingFailure) {
                // only a database error inside a claim-fenced write reaches here; the call's own exception is the one
                // that propagates, this one is logged
                DDDService::instance()->getLogger()->warning('[AIConversationWorkedSubjects] not recorded after a throw', [
                    'toolName' => $toolCall->name ?? null,
                    'reason' => $recordingFailure::class . ': ' . mb_substr($recordingFailure->getMessage(), 0, 200),
                ]);
            } finally {
                $evalRunOutboundScope->close();
                // the live phase of the call ends with it (the strip of the conversation view reads it)
                if ($provenance->reportedPhases !== null && $provenance->conversationId !== null && $provenance->toolCallId !== null) {
                    $this->findLivePhasesService()->forgetLivePhase($provenance->conversationId, $provenance->toolCallId);
                }
                // a throw or the tool ceiling's timeout must not leave the journal on for the rest of the process
                $toolCall->durationSeconds = round(microtime(true) - $startedAt, 3);
                // the measured facts it reported so far (counts, milliseconds, flags), also when the call threw or
                // timed out: the dispatch catches the throw and stores this row FAILED with them
                $toolCall->applyReportedMetrics($provenance->reportedMetrics);
                $aIUsageEnvelopesService->stopRecordingBookedCosts($executionBookedCosts);
                $toolCall->applyExecutionCosts($executionBookedCosts);
                if ($journalArgusRequests) {
                    ArgusApiOperations::$journalRequests = false;
                    $toolCall->applyArgusCallJournalSlice(
                        ArgusApiOperations::getCallJournal()->getElementsSlice($argusCallJournalLengthBefore, PHP_INT_MAX)
                    );
                    ArgusApiOperations::clearCallJournal();
                }
            }
        }
        // a picture without a store of its own goes to the durable spool first, so the reference built next names it
        // and the next worker invocation re-reads the same bytes (the frozen result stays byte-identical)
        $this->findToolCallImageStoreService()->storeInlineToolResultImages($toolResult, $conversation);
        $this->applyOwnerOrderReportNote($toolResult, $provenance);
        $toolCall->applyExecutionOutcome($toolResult);
        // what the call did as facts for a reader, with the phases it reported
        $toolCall->applyOutcome($toolResult->outcome, $provenance->reportedOutcome, $provenance->reportedPhases);
        $toolCall->wasHeldForOwnerConsent = $provenance->isWriteHeldForOwnerConsent;
        $toolCall->wasHeldForOwnerClick = $provenance->isWriteAwaitingOwnerClick;
        if ($provenance->continuedAsBackgroundJobId !== null && !$toolResult->isError) {
            // the body handed its rest to a background job: the row is the detached call, its result follows as a row
            $toolCall->isDetachedToBackgroundJob = true;
            $toolCall->backgroundJobId = $provenance->continuedAsBackgroundJobId;
        }
        // the records the call worked on: stamped on the call, one row per conversation and record (fail-open)
        $aIConversationWorkedSubjectsService->recordWorkedSubjectsOfToolCall($toolCall, $toolResult, $provenance);
        return $toolResult;
    }

    /**
     * A call whose write ran on the owner's order of this turn, without a card
     * ({@see AgentToolCallProvenance::$isWriteConsentedByOwnerOrder}): the model reads beside the result that it says what
     * it did, with the records, so the owner can take it back ({@see OwnerConsentVerdict::ORDERED_IN_THIS_TURN_REPORT_TEXT}).
     */
    protected function applyOwnerOrderReportNote(ToolResult $toolResult, AgentToolCallProvenance $provenance): void
    {
        if (!$provenance->isWriteConsentedByOwnerOrder || $toolResult->isError) {
            return;
        }
        $toolResult->platformNoteForModel = trim(($toolResult->platformNoteForModel ?? '') . "\n" . OwnerConsentVerdict::ORDERED_IN_THIS_TURN_REPORT_TEXT);
    }

    protected function findLivePhasesService(): AgentToolCallLivePhasesService
    {
        /** @var AgentToolCallLivePhasesService $agentToolCallLivePhasesService */
        $agentToolCallLivePhasesService = DDDService::instance()->getService(AgentToolCallLivePhasesService::class);
        return $agentToolCallLivePhasesService;
    }

    protected function findWorkedSubjectsService(): AIConversationWorkedSubjectsService
    {
        /** @var AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService */
        $aIConversationWorkedSubjectsService = DDDService::instance()->getService(AIConversationWorkedSubjectsService::class);
        return $aIConversationWorkedSubjectsService;
    }

    protected function findEvalOutboundRecipientsService(): EvalOutboundRecipientsService
    {
        /** @var EvalOutboundRecipientsService $evalOutboundRecipientsService */
        $evalOutboundRecipientsService = DDDService::instance()->getService(EvalOutboundRecipientsService::class);
        return $evalOutboundRecipientsService;
    }

    protected function findToolCallImageStoreService(): AgentToolCallImageStoreService
    {
        /** @var AgentToolCallImageStoreService $agentToolCallImageStoreService */
        $agentToolCallImageStoreService = DDDService::instance()->getService(AgentToolCallImageStoreService::class);
        return $agentToolCallImageStoreService;
    }

    protected function findToolExecutor(): MCPToolExecutorService
    {
        /** @var MCPToolExecutorService $toolExecutor */
        $toolExecutor = DDDService::instance()->getService(MCPToolExecutorService::class);
        return $toolExecutor;
    }
}
