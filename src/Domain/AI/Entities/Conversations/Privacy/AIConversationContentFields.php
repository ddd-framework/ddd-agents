<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionActionModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionApprovalRequestModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionPermissionChangeModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Repo\DB\Voice\Calls\DBAgentVoiceCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\DBAgentBackgroundJobModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;

/**
 * The columns of the package that hold content of a conversation, and how a private conversation stores them
 * ({@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService}). The names are stable: an
 * application binds them into its ciphertext as additional data, and its own repositories encode the same columns
 * the same way.
 *
 * A JSON column is encoded fail-closed: every string value is encoded unless it stands under a control key — one of
 * {@see GLOBAL_CONTROL_KEYS}, a key ending in {@see GLOBAL_CONTROL_KEY_SUFFIXES}, or a control key of the column — at
 * the top of the document or inside a structural key of the column, or on a control path of the column. Below any
 * other key (a content key such as tool arguments or a result) every string is encoded, whatever its key is called. A
 * key added later is encoded by default. Numbers, booleans, null and the property names stay readable.
 */
class AIConversationContentFields
{
    public const string MESSAGE_TEXT = 'AIConversationMessage.message';
    public const string MESSAGE_CLIENT_CONTEXT = 'AIConversationMessage.clientContext';
    public const string MESSAGE_TOOL_CALL = 'AIConversationMessage.toolCall';
    public const string MESSAGE_DELEGATION_RESULTS = 'AIConversationMessage.delegationResults';
    public const string MESSAGE_REQUEST_SNAPSHOT = 'AIConversationMessage.requestSnapshot';
    public const string MESSAGE_TASK_PLAN_SNAPSHOT = 'AIConversationMessage.taskPlanSnapshot';
    public const string CONVERSATION_SUMMARY = 'AIConversation.summary';
    public const string CONVERSATION_EPISODIC_HISTORY = 'AIConversation.episodicHistory';
    public const string CONVERSATION_AGENT_WORKING_STATE = 'AIConversation.agentWorkingState';
    public const string TURN_EVENT_PAYLOAD = 'AIConversationTurnEvent.payload';
    public const string TRACE_EVENT_SUMMARY = 'AIConversationTraceEvent.summary';
    public const string TRACE_EVENT_PAYLOAD = 'AIConversationTraceEvent.payload';
    public const string BACKGROUND_JOB_LABEL = 'AgentBackgroundJob.label';
    public const string BACKGROUND_JOB_LIVE_NOTE = 'AgentBackgroundJob.liveNote';
    public const string BACKGROUND_JOB_OUTCOME = 'AgentBackgroundJob.outcome';
    public const string BACKGROUND_TOOL_CALL_OUTCOME_TOOL_CALL = 'AgentBackgroundToolCall.outcomeToolCall';
    public const string STEP_CONFIRMATION_TOOL_ARGUMENTS = 'AgentStepConfirmation.toolArgumentsJson';
    public const string STEP_CONFIRMATION_TARGET_LINE = 'AgentStepConfirmation.targetLine';
    public const string STEP_CONFIRMATION_CONSEQUENCE_LINE = 'AgentStepConfirmation.consequenceLine';
    public const string STEP_CONFIRMATION_TARGET_TEXT = 'AgentStepConfirmation.targetText';
    public const string STEP_CONFIRMATION_CONSEQUENCE_TEXT = 'AgentStepConfirmation.consequenceText';
    public const string STEP_CONFIRMATION_RESULT_EXCERPT = 'AgentStepConfirmation.resultExcerpt';
    public const string FILE_CHANGE_PATH = 'AIConversationFileChange.path';
    public const string FILE_CHANGE_PREVIOUS_PATH = 'AIConversationFileChange.previousPath';
    public const string FILE_CHANGE_DIFF_PREVIEW = 'AIConversationFileChange.diffPreview';
    public const string COMPACTION_NODE_SUMMARY_TEXT = 'AIConversationCompactionNode.summaryText';
    public const string COMPACTION_NODE_PRESERVED_FACTS = 'AIConversationCompactionNode.preservedFacts';
    public const string MEMORY_CONTENT = 'AgentMemory.content';
    public const string MEMORY_SUBJECT = 'AgentMemory.subject';
    public const string WRITE_TOOL_CALL_ARGUMENTS_SUMMARY = 'AgentWriteToolCall.argumentsSummary';
    public const string WRITE_TOOL_CALL_REASON = 'AgentWriteToolCall.reason';
    public const string CONNECTION_THREAD_MESSAGE_TEXT = 'AgentConnectionThreadMessage.text';
    public const string CONNECTION_THREAD_MESSAGE_FILES = 'AgentConnectionThreadMessage.files';
    public const string BACKGROUND_TOOL_CALL_GATE_PASS = 'AgentBackgroundToolCall.gatePass';
    public const string TURN_EVENT_SUBJECT = 'AIConversationTurnEvent.subject';
    public const string FILE_CHANGE_SOURCE_URL = 'AIConversationFileChange.sourceUrl';
    public const string FILE_CHANGE_MOUNT_NAME = 'AIConversationFileChange.mountName';
    public const string VOICE_CALL_TASK = 'AgentVoiceCall.callTask';
    public const string CONNECTION_ACTION_OUTCOME_TEXT = 'AgentConnectionAction.outcomeText';
    public const string CONNECTION_APPROVAL_REQUEST_SUMMARY = 'AgentConnectionApprovalRequest.summary';
    public const string CONNECTION_APPROVAL_REQUEST_CONTENT = 'AgentConnectionApprovalRequest.content';
    public const string CONNECTION_APPROVAL_REQUEST_STEP_ARGUMENTS = 'AgentConnectionApprovalRequest.stepArgumentsJson';
    public const string CONNECTION_APPROVAL_REQUEST_OPTIONS = 'AgentConnectionApprovalRequest.options';
    public const string CONNECTION_PERMISSION_CHANGE_NOTE = 'AgentConnectionPermissionChange.note';

    /** @var string[] Keys that stay plain in every JSON column: class markers, states, kinds */
    public const array GLOBAL_CONTROL_KEYS = ['objectType', 'id', 'status', 'state', 'kind', 'currency', 'scope', 'usageScope'];

    /** @var string[] Suffixes of keys that stay plain in every JSON column: ids, id lists, times */
    public const array GLOBAL_CONTROL_KEY_SUFFIXES = ['Id', 'Ids', 'At'];

    /** @var string[] Control keys of a tool call (tool and skill names, states, the lease token, measurements) */
    public const array TOOL_CALL_CONTROL_KEYS = [
        'name', 'injectionScreening', 'executionLease', 'dictatedWidgetType', 'skill_names', 'skillName', 'skillNames',
        'toolName', 'toolNames', 'modelName', 'wasHeldForOwnerConsent', 'wasRefusedAsDuplicate', 'returnedUntrustedContent',
        'emittedBatchSize', 'durationSeconds', 'injectionProbability', 'loopOverheadMs', 'argusEndpointTimings',
        'executionCosts',
    ];

    /** @var string[] Paths of a tool call read by statements below its content keys (the skills a load call names) */
    public const array TOOL_CALL_CONTROL_PATHS = ['arguments.skill_names', 'arguments.skill_names.*'];

    /** The value under a key is walked by the top rule (a structural key of the column) */
    public const string KEY_ROLE_STRUCTURAL = 'structural';

    /** The value under a key stays plain as a whole (a control key) */
    public const string KEY_ROLE_CONTROL = 'control';

    /** Every string below a key is encoded, but for the control paths of the column (a content key) */
    public const string KEY_ROLE_CONTENT = 'content';

    /**
     * The role of a key at the top of a JSON document of `$contentFieldName` or inside one of its structural keys:
     * {@see KEY_ROLE_CONTROL}, {@see KEY_ROLE_STRUCTURAL} or {@see KEY_ROLE_CONTENT}. Below a content key no key has a
     * role of its own (only {@see AIConversationContentField::isControlPath()} counts there).
     */
    public static function findRoleOfKey(string $contentFieldName, string $documentKey): string
    {
        $aiConversationContentField = static::getContentFieldDefinitions()->findByName($contentFieldName);
        if (in_array($documentKey, $aiConversationContentField?->structuralKeys ?? [], true)) {
            return self::KEY_ROLE_STRUCTURAL;
        }
        return static::isControlKeyOfContentField($contentFieldName, $documentKey) ? self::KEY_ROLE_CONTROL : self::KEY_ROLE_CONTENT;
    }

    /** Whether a dotted path below a content key of `$contentFieldName` stays plain */
    public static function isControlPathOfContentField(string $contentFieldName, string $documentPath): bool
    {
        return static::getContentFieldDefinitions()->findByName($contentFieldName)?->isControlPath($documentPath) ?? false;
    }

    /**
     * Whether a key NAME counts as a control key of `$contentFieldName` ({@see GLOBAL_CONTROL_KEYS},
     * {@see GLOBAL_CONTROL_KEY_SUFFIXES}, the column's own control keys) — where a name counts at all: see
     * {@see findRoleOfKey()}.
     */
    public static function isControlKeyOfContentField(string $contentFieldName, string $documentKey): bool
    {
        if (in_array($documentKey, static::GLOBAL_CONTROL_KEYS, true)) {
            return true;
        }
        foreach (static::GLOBAL_CONTROL_KEY_SUFFIXES as $controlKeySuffix) {
            if (strlen($documentKey) > strlen($controlKeySuffix) && str_ends_with($documentKey, $controlKeySuffix)) {
                return true;
            }
        }
        return in_array($documentKey, static::getContentFieldDefinitions()->findByName($contentFieldName)?->controlKeys ?? [], true);
    }

    /** @return string[] The control keys of a column besides the global ones */
    public static function getControlKeysOfContentField(string $contentFieldName): array
    {
        return static::getContentFieldDefinitions()->findByName($contentFieldName)?->controlKeys ?? [];
    }

    /** The model of the memories, read from their repository (the memory store owns the table) */
    protected static function getMemoryModelClassName(): string
    {
        return AgentMemory::getRepoClassInstance()::BASE_ORM_MODEL;
    }

    /** Every column of the package that holds content of a conversation */
    public static function getContentFieldDefinitions(): AIConversationContentFieldDefinitions
    {
        $definitions = new AIConversationContentFieldDefinitions();
        foreach ([
            AIConversationContentField::create(self::MESSAGE_TEXT, DBAIConversationMessageModel::class, 'message', 'aiConversationId'),
            AIConversationContentField::create(self::MESSAGE_TOOL_CALL, DBAIConversationMessageModel::class, 'toolCall', 'aiConversationId', true, self::TOOL_CALL_CONTROL_KEYS, [], self::TOOL_CALL_CONTROL_PATHS),
            AIConversationContentField::create(self::MESSAGE_CLIENT_CONTEXT, DBAIConversationMessageModel::class, 'clientContext', 'aiConversationId', true),
            AIConversationContentField::create(self::MESSAGE_DELEGATION_RESULTS, DBAIConversationMessageModel::class, 'delegationResults', 'aiConversationId', true, [
                'requestedByToolName', 'modelName', 'modelTier', 'number', 'currentRunNumber', 'notifiesParentWithoutResuming',
                'resumesParentOnlyWhenRequestEnded', 'reportsRunEndInOneLine', 'runNumber', 'endKind', 'endedBy',
            ], ['subAgent', 'runs']),
            AIConversationContentField::create(self::MESSAGE_REQUEST_SNAPSHOT, DBAIConversationMessageModel::class, 'requestSnapshot', 'aiConversationId', true, [
                'modelName', 'reasoningEffort', 'timezoneIdentifier', 'forceToolChoice', 'toolsHash', 'wireApi', 'skillLoadingStrategy',
                'toolDelivery', 'appendedToolsHash', 'epochCoverFingerprint', 'epochTopLevelToolSet', 'appendedSkillNames',
                'appendedToolNames', 'appendedPreloadLoadCallSkillNames', 'appendedSituationKind', 'systemSegmentHashes',
                'skillSections', 'variants',
            ]),
            AIConversationContentField::create(self::MESSAGE_TASK_PLAN_SNAPSHOT, DBAIConversationMessageModel::class, 'taskPlanSnapshot', 'aiConversationId', true),
            AIConversationContentField::create(self::CONVERSATION_SUMMARY, DBAIConversationModel::class, 'summary', 'id', true),
            AIConversationContentField::create(self::CONVERSATION_EPISODIC_HISTORY, DBAIConversationModel::class, 'episodicHistory', 'id'),
            AIConversationContentField::create(self::CONVERSATION_AGENT_WORKING_STATE, DBAIConversationModel::class, 'agentWorkingState', 'id', true, [
                'interfaceLanguageConfirmedCode', 'interfaceLanguageDetectionAttemptCount', 'turnMinimumSteps',
                'replyLanguageCode', 'languageCode', 'reasoningEffort', 'skillNames', 'toolNames', 'skillName', 'toolName',
                // the environment stamp: the environment predicate of the scans reads it by JSON path
                'environment',
            ]),
            AIConversationContentField::create(self::TURN_EVENT_PAYLOAD, DBAIConversationTurnEventModel::class, 'payload', 'aiConversationId', true, [
                'arm', 'site', 'skillNames', 'toolNames', 'skillName', 'toolName', 'modelName',
                // the states, reasons and names the run claims, the trace, the quality and decision reports select by path
                'outcome', 'pass', 'mode', 'decidedBy', 'skipReason', 'fallbackReason', 'forcedBy', 'move', 'preconditionReason',
                'secondPassReason', 'stallShape', 'turnClosingMode', 'effectiveEffort', 'resolvedEffort', 'pickedSkillName',
                'unlockedByRootSkillName', 'coveringMandateActionClass', 'admittedSkillNames', 'preloadedSkillNames', 'sites',
                'modelVersion', 'batchId', 'transportFailureReason', 'evictedBy',
            ]),
            AIConversationContentField::create(self::TRACE_EVENT_SUMMARY, DBAIConversationTraceEventModel::class, 'summary', 'aiConversationId'),
            AIConversationContentField::create(self::TRACE_EVENT_PAYLOAD, DBAIConversationTraceEventModel::class, 'payload', 'aiConversationId', true),
            AIConversationContentField::create(self::BACKGROUND_JOB_LABEL, DBAgentBackgroundJobModel::class, 'label', 'rootConversationId'),
            AIConversationContentField::create(self::BACKGROUND_JOB_LIVE_NOTE, DBAgentBackgroundJobModel::class, 'liveNote', 'rootConversationId'),
            AIConversationContentField::create(self::BACKGROUND_JOB_OUTCOME, DBAgentBackgroundJobModel::class, 'outcome', 'rootConversationId', true),
            AIConversationContentField::create(self::BACKGROUND_TOOL_CALL_OUTCOME_TOOL_CALL, DBAgentBackgroundToolCallModel::class, 'outcomeToolCall', 'rootConversationId', true, self::TOOL_CALL_CONTROL_KEYS, [], self::TOOL_CALL_CONTROL_PATHS),
            AIConversationContentField::create(self::STEP_CONFIRMATION_TOOL_ARGUMENTS, DBAgentStepConfirmationModel::class, 'toolArgumentsJson', 'aiConversationId'),
            AIConversationContentField::create(self::STEP_CONFIRMATION_TARGET_LINE, DBAgentStepConfirmationModel::class, 'targetLine', 'aiConversationId'),
            AIConversationContentField::create(self::STEP_CONFIRMATION_CONSEQUENCE_LINE, DBAgentStepConfirmationModel::class, 'consequenceLine', 'aiConversationId'),
            AIConversationContentField::create(self::STEP_CONFIRMATION_TARGET_TEXT, DBAgentStepConfirmationModel::class, 'targetText', 'aiConversationId', true),
            AIConversationContentField::create(self::STEP_CONFIRMATION_CONSEQUENCE_TEXT, DBAgentStepConfirmationModel::class, 'consequenceText', 'aiConversationId', true),
            AIConversationContentField::create(self::STEP_CONFIRMATION_RESULT_EXCERPT, DBAgentStepConfirmationModel::class, 'resultExcerpt', 'aiConversationId'),
            AIConversationContentField::create(self::FILE_CHANGE_PATH, DBAIConversationFileChangeModel::class, 'path', 'aiConversationId'),
            AIConversationContentField::create(self::FILE_CHANGE_PREVIOUS_PATH, DBAIConversationFileChangeModel::class, 'previousPath', 'aiConversationId'),
            AIConversationContentField::create(self::FILE_CHANGE_DIFF_PREVIEW, DBAIConversationFileChangeModel::class, 'diffPreview', 'aiConversationId'),
            AIConversationContentField::create(self::COMPACTION_NODE_SUMMARY_TEXT, DBAIConversationCompactionNodeModel::class, 'summaryText', 'aiConversationId'),
            AIConversationContentField::create(self::COMPACTION_NODE_PRESERVED_FACTS, DBAIConversationCompactionNodeModel::class, 'preservedFacts', 'aiConversationId', true),
            // memories name their source message, not the conversation
            AIConversationContentField::create(self::MEMORY_CONTENT, static::getMemoryModelClassName(), 'content', null),
            AIConversationContentField::create(self::MEMORY_SUBJECT, static::getMemoryModelClassName(), 'subject', null),
            AIConversationContentField::create(self::WRITE_TOOL_CALL_ARGUMENTS_SUMMARY, DBAgentWriteToolCallModel::class, 'argumentsSummary', 'conversationId'),
            AIConversationContentField::create(self::WRITE_TOOL_CALL_REASON, DBAgentWriteToolCallModel::class, 'reason', 'conversationId'),
            AIConversationContentField::create(self::CONNECTION_THREAD_MESSAGE_TEXT, DBAgentConnectionThreadMessageModel::class, 'text', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_THREAD_MESSAGE_FILES, DBAgentConnectionThreadMessageModel::class, 'files', 'aiConversationId', true, ['mimeType', 'mimetype', 'filetype', 'size', 'sizeBytes']),
            // the pass of the gates: the package, the mandate class and binding key stay plain, the gated arguments are encoded
            AIConversationContentField::create(self::BACKGROUND_TOOL_CALL_GATE_PASS, DBAgentBackgroundToolCallModel::class, 'gatePass', 'rootConversationId', true, [
                'toolPackageClass', 'coveredByMandateActionClass', 'firstUseMandateBindingKey', 'isContinuationOfTurnCall', 'continuationLimitSeconds',
            ]),
            AIConversationContentField::create(self::TURN_EVENT_SUBJECT, DBAIConversationTurnEventModel::class, 'subject', 'aiConversationId'),
            AIConversationContentField::create(self::FILE_CHANGE_SOURCE_URL, DBAIConversationFileChangeModel::class, 'sourceUrl', 'aiConversationId'),
            AIConversationContentField::create(self::FILE_CHANGE_MOUNT_NAME, DBAIConversationFileChangeModel::class, 'mountName', 'aiConversationId'),
            AIConversationContentField::create(self::VOICE_CALL_TASK, DBAgentVoiceCallModel::class, 'callTask', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_ACTION_OUTCOME_TEXT, DBAgentConnectionActionModel::class, 'outcomeText', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_APPROVAL_REQUEST_SUMMARY, DBAgentConnectionApprovalRequestModel::class, 'summary', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_APPROVAL_REQUEST_CONTENT, DBAgentConnectionApprovalRequestModel::class, 'content', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_APPROVAL_REQUEST_STEP_ARGUMENTS, DBAgentConnectionApprovalRequestModel::class, 'stepArgumentsJson', 'aiConversationId'),
            AIConversationContentField::create(self::CONNECTION_APPROVAL_REQUEST_OPTIONS, DBAgentConnectionApprovalRequestModel::class, 'options', 'aiConversationId', true),
            AIConversationContentField::create(self::CONNECTION_PERMISSION_CHANGE_NOTE, DBAgentConnectionPermissionChangeModel::class, 'note', 'aiConversationId'),
        ] as $aiConversationContentField) {
            $definitions->add($aiConversationContentField);
        }
        return $definitions;
    }
}
