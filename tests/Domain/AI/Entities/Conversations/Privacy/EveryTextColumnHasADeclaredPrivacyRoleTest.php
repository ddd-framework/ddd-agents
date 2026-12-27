<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use PHPUnit\Framework\TestCase;

/**
 * Every text, JSON and hash column of every table of the package has a declared role for private conversations: a
 * content column ({@see AIConversationContentFields}, stored encoded) or one of the roles below. A column added later
 * without a role fails here, so no column holding text of a private conversation stays plain by oversight.
 */
class EveryTextColumnHasADeclaredPrivacyRoleTest extends TestCase
{
    /** States, kinds, names of tools, skills, models and classes, ids, tokens, settings: read by statements as they are */
    public const string ROLE_CONTROL = 'control';

    /** A hash that is keyed in a private conversation (its text cannot be confirmed by guessing) */
    public const string ROLE_KEYED_HASH = 'keyed hash';

    /** The hash of a file's bytes, which the drive and the sandbox keep themselves; it matches a committed file to its rows */
    public const string ROLE_FILE_BYTES_HASH = 'file bytes hash';

    /** A table or column that holds no content of a conversation: connection and space settings, the host's areas */
    public const string ROLE_OUTSIDE_CONVERSATION = 'outside conversation';

    /** A private conversation writes nothing there */
    public const string ROLE_NOT_WRITTEN_FOR_PRIVATE = 'not written for a private conversation';

    /** The addresses a connection acted on: the activity and limit checks of the connection select by them */
    public const string ROLE_CONNECTION_ACTIVITY = 'connection activity';

    /** What the external channel itself shows its members (author names, links) */
    public const string ROLE_EXTERNAL_CHANNEL = 'external channel';

    /** A record of the owner that outlives the conversation (schedule, mandate, goal): it is run and checked later */
    public const string ROLE_OWNER_RECORD = 'owner record';

    /** The memory store: protected memories of private conversations follow in their own release */
    public const string ROLE_MEMORY_STORE = 'memory store';

    /** Evaluation runs (fixture conversations, no owner's content) */
    public const string ROLE_EVALUATION = 'evaluation';

    /** @return array<string, array<string, string>> table => column => role, for every column that is no content column */
    public static function getDeclaredRolesByTable(): array
    {
        $control = self::ROLE_CONTROL;
        $outside = self::ROLE_OUTSIDE_CONVERSATION;
        return [
            'AIConversationCompactionNodes' => ['aiModelName' => $control],
            'AIConversationDelegationBatches' => ['delegateWakeCondition' => $control],
            'AIConversationFileChanges' => [
                'toolCallId' => $control, 'toolName' => $control, 'source' => $control, 'mountKind' => $control, 'changeType' => $control,
                'contentType' => $control, 'diffState' => $control, 'externalItemId' => $control, 'externalRevisionId' => $control,
                'previousExternalRevisionId' => $control, 'fileRole' => $control,
                'sha256Before' => self::ROLE_FILE_BYTES_HASH, 'sha256After' => self::ROLE_FILE_BYTES_HASH,
                'diffStorageKey' => self::ROLE_NOT_WRITTEN_FOR_PRIVATE,
            ],
            'AIConversationMessages' => [
                'status' => $control, 'messageType' => $control, 'signalSource' => $control, 'authorType' => $control,
                'loadedCapabilities' => $control, 'ownerDevice' => $control, 'aiModelName' => $control, 'role' => $control,
                'virtualToolName' => $control,
            ],
            'AIConversationSchedules' => [
                'initiatorType' => $control, 'schedule' => $control, 'status' => $control, 'stateReason' => $control,
                'reportChannel' => $control, 'runSettings' => $control, 'timezone' => $control,
                'title' => self::ROLE_OWNER_RECORD, 'task' => self::ROLE_OWNER_RECORD, 'doneCriteria' => self::ROLE_OWNER_RECORD,
            ],
            'AIConversationSubjectBindings' => ['purposeName' => $control, 'subjectEntityClass' => $control],
            'AIConversationTaskPushNotificationConfigs' => ['url' => $outside, 'token' => $control, 'lastDeliveredState' => $control],
            'AIConversationToolCallBatches' => ['emittedBatchId' => $control, 'runToken' => $control],
            'AIConversationTraceEvents' => ['source' => $control, 'eventType' => $control, 'eventKey' => $control],
            'AIConversationTurnEventSnapshots' => ['hash' => $outside, 'payload' => $outside],
            'AIConversationTurnEvents' => [
                'kind' => $control, 'site' => $control, 'eventKey' => self::ROLE_KEYED_HASH, 'requestId' => $control,
                'runToken' => $control, 'arm' => $control, 'overrideSource' => $control, 'catalogSnapshotHash' => $control,
            ],
            'AIConversationWorkedSubjects' => ['subjectEntityClass' => $control, 'firstToolCallId' => $control, 'lastToolCallId' => $control],
            'AIConversations' => [
                'aiModelNameOverride' => $control, 'compactionSettings' => $control, 'contextRetentionSettings' => $control,
                'runSettings' => $control, 'environment' => $control, 'runState' => $control, 'runToken' => $control,
                'initiatorType' => $control, 'entryPointKey' => $control, 'timezone' => $control, 'purposeName' => $control,
                'orchestratorModelNameOverride' => $control, 'reportChannel' => $control, 'suppressionReason' => $control,
                'overheadBookedCosts' => $control,
            ],
            'AgentBackgroundJobs' => [
                'toolCallId' => $control, 'toolName' => $control, 'workspaceKey' => $control, 'kind' => $control, 'reference' => $control,
                'state' => $control, 'delivery' => $control, 'liveStatus' => $control, 'reportKind' => $control,
            ],
            'AgentBackgroundToolCalls' => ['toolName' => $control, 'deliveryMode' => $control, 'argumentsHash' => self::ROLE_KEYED_HASH],
            'AgentConnectionAccountLinks' => ['externalUserId' => $outside, 'externalDisplayName' => $outside, 'verificationMethod' => $outside],
            'AgentConnectionActionTargets' => ['target' => self::ROLE_CONNECTION_ACTIVITY],
            'AgentConnectionActions' => [
                'capability' => $control, 'operation' => $control, 'toolName' => $control, 'outcome' => $control, 'accessKind' => $control,
                'target' => self::ROLE_CONNECTION_ACTIVITY, 'contentHash' => self::ROLE_KEYED_HASH,
            ],
            'AgentConnectionAddresses' => [
                'externalAddress' => $outside, 'displayName' => $outside, 'role' => $outside, 'audience' => $outside, 'behaviour' => $outside,
                'postingUse' => $outside, 'requiredAccountRight' => $outside, 'purposeName' => $outside,
            ],
            'AgentConnectionApprovalRequests' => [
                'toolName' => $control, 'capability' => $control, 'operation' => $control, 'status' => $control, 'approvalToken' => $control,
                'answeredVia' => $control, 'postedExternalReference' => $control, 'contentHash' => self::ROLE_KEYED_HASH,
            ],
            'AgentConnectionCredentials' => ['credentialType' => $outside, 'encryptedPayload' => $outside, 'keyFingerprint' => $outside, 'environmentVariableName' => $outside],
            'AgentConnectionDriveRoots' => [
                'itemId' => $outside, 'itemName' => $outside, 'rootKind' => $outside, 'releaseWay' => $outside, 'status' => $outside,
                'providerRole' => $outside, 'providerPermissionId' => $outside, 'filesLevel' => $outside,
            ],
            'AgentConnectionInboundEvents' => ['providerEventId' => $outside, 'eventKind' => $outside, 'state' => $outside, 'stateText' => $outside],
            'AgentConnectionMailSignatureVersions' => [
                'html' => $outside, 'text' => $outside, 'contentHash' => $outside, 'origin' => $outside, 'evidence' => $outside,
                'layout' => $outside, 'logoFileReference' => $outside, 'logoPublicUrl' => $outside,
            ],
            'AgentConnectionMailSignatures' => ['address' => $outside, 'source' => $outside, 'providerContentHash' => $outside],
            'AgentConnectionPermissionChanges' => [
                'kind' => $control, 'capability' => $control, 'placeLabel' => $control, 'fromValue' => $control, 'toValue' => $control,
                'neededValue' => $control, 'limitKind' => $control, 'trigger' => $control, 'operation' => $control, 'toolName' => $control,
            ],
            'AgentConnectionPermissions' => ['capability' => $outside, 'level' => $outside],
            'AgentConnectionReleases' => ['targetType' => $outside, 'capabilityCeilings' => $outside, 'scopeBoundaries' => $outside],
            'AgentConnectionThreadMessages' => [
                'externalMessageId' => $control, 'authorExternalUserId' => $control, 'marker' => $control, 'decidedBy' => $control,
                'authorName' => self::ROLE_EXTERNAL_CHANNEL, 'permalink' => self::ROLE_EXTERNAL_CHANNEL,
            ],
            'AgentConnectionThreads' => ['externalChannelId' => $control, 'externalThreadId' => $control, 'scope' => $control],
            'AgentConnectionTriggers' => [
                'eventKind' => $outside, 'senderFilter' => $outside, 'subjectFilter' => $outside, 'channelFilter' => $outside,
                'purposeName' => $outside, 'missionText' => $outside,
            ],
            'AgentConnections' => [
                'ownership' => $outside, 'provider' => $outside, 'externalAccountId' => $outside, 'displayName' => $outside,
                'scopeBoundaries' => $outside, 'externalAddress' => $outside, 'status' => $outside, 'environment' => $outside,
                'grantedScopes' => $outside, 'lastErrorText' => $outside, 'purpose' => $outside, 'approverRule' => $outside,
                'presetPurpose' => $outside,
            ],
            'AgentEvalSuiteCases' => array_fill_keys(['caseId', 'suiteName', 'fixtureName', 'modelName', 'flavor', 'verdict', 'findings'], self::ROLE_EVALUATION),
            'AgentEvalSuiteRuns' => array_fill_keys([
                'suiteLabel', 'command', 'host', 'runCosts', 'runOptionsJson', 'logDirectoryName', 'status', 'endReason', 'origin',
                'activeRunSlot', 'costEstimate', 'selection', 'selectionSignature', 'progress', 'stage',
            ], self::ROLE_EVALUATION),
            'AgentGoals' => array_fill_keys([
                'holder', 'horizonLevel', 'status', 'provenance', 'statement', 'reason', 'successSignal', 'statusNote', 'blueprintKey',
                'scopeKey', 'statementHash', 'virtualCurrentDedupKey',
            ], self::ROLE_OWNER_RECORD),
            'AgentMandates' => array_fill_keys([
                'actionClass', 'scopeType', 'status', 'customerApprovalExcerpt', 'constraintsNote', 'coveredToolName', 'constraints',
                'grantSource', 'approvedContentHash', 'draftHash',
            ], self::ROLE_OWNER_RECORD),
            'AgentMemories' => [
                'memoryType' => $control, 'source' => $control, 'scopeKey' => $control, 'sourceTimezone' => $control,
                'subject' => self::ROLE_MEMORY_STORE, 'contentHash' => self::ROLE_MEMORY_STORE, 'virtualCurrentDedupKey' => self::ROLE_MEMORY_STORE,
            ],
            'AgentRuntimeSettingChanges' => array_fill_keys(['environment', 'settingName', 'oldValue', 'newValue'], $outside),
            'AgentRuntimeSettings' => array_fill_keys(['environment', 'defaultModelName', 'defaultReasoningEffort', 'reasoningEffortCeiling'], $outside),
            'AgentSpaceAnchors' => array_fill_keys(['kind', 'sharedAudienceKey', 'recordKind'], $outside),
            'AgentSpaces' => ['timezone' => $outside],
            'AgentStepConfirmations' => [
                'toolCallId' => $control, 'toolName' => $control, 'toolPackageClass' => $control, 'status' => $control,
                'contentHash' => self::ROLE_KEYED_HASH, 'targetKey' => self::ROLE_KEYED_HASH, 'linesHash' => self::ROLE_KEYED_HASH,
            ],
            'AgentVoiceCalls' => ['providerCallId' => $control, 'voiceProvider' => $control, 'direction' => $control, 'endReason' => $control],
            'AgentWriteToolCalls' => ['toolName' => $control, 'effect' => $control, 'outcome' => $control, 'errorClass' => $control],
            'ChronicleNodes' => array_fill_keys([
                'area', 'periodType', 'headline', 'summaryText', 'attention', 'facts', 'references', 'coverageKey', 'generatedBy', 'aiModelName',
            ], $outside),
        ];
    }

    /** @return array<string, string[]> table => its text, JSON and hash columns, read from the generated models */
    protected function findTextColumnsByTable(): array
    {
        $textColumnsByTable = [];
        $sourceDirectory = dirname(__DIR__, 6) . '/src';
        $modelFiles = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sourceDirectory, \FilesystemIterator::SKIP_DOTS));
        foreach ($modelFiles as $modelFile) {
            if (!preg_match('#/DB\w+Model\.php$#', $modelFile->getPathname())) {
                continue;
            }
            $modelSource = (string)file_get_contents($modelFile->getPathname());
            if (!preg_match("/TABLE_NAME = '(\\w+)'/", $modelSource, $tableNameMatch)) {
                continue;
            }
            preg_match_all("/ORM\\\\Column\\(type: '(?:string|text|json)'[^\\n]*\\n\\s*public [^\\$]*\\$(\\w+)/", $modelSource, $columnMatches);
            $textColumnsByTable[$tableNameMatch[1]] = $columnMatches[1];
        }
        return $textColumnsByTable;
    }

    /** @return array<string, true> `Table.column` of every content column */
    protected function findContentColumns(): array
    {
        $contentColumns = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $contentColumns[$aiConversationContentField->modelClassName::getTableName() . '.' . $aiConversationContentField->columnName] = true;
        }
        return $contentColumns;
    }

    public function testEveryTextJsonAndHashColumnIsAContentColumnOrHasADeclaredRole(): void
    {
        $contentColumns = $this->findContentColumns();
        $declaredRolesByTable = static::getDeclaredRolesByTable();
        $columnsWithoutRole = [];
        $textColumnsByTable = $this->findTextColumnsByTable();
        foreach ($textColumnsByTable as $tableName => $columnNames) {
            foreach ($columnNames as $columnName) {
                $isContentColumn = isset($contentColumns["$tableName.$columnName"]);
                $declaredRole = $declaredRolesByTable[$tableName][$columnName] ?? null;
                if (!$isContentColumn && $declaredRole === null) {
                    $columnsWithoutRole[] = "$tableName.$columnName";
                }
                self::assertFalse($isContentColumn && $declaredRole !== null, "$tableName.$columnName is a content column and has a declared role");
            }
        }
        self::assertGreaterThan(40, count($textColumnsByTable), 'the generated models are read');
        self::assertSame([], $columnsWithoutRole, 'a text, JSON or hash column needs a content field or a declared role');
    }

    public function testEveryDeclaredRoleNamesAnExistingColumn(): void
    {
        $textColumnsByTable = $this->findTextColumnsByTable();
        $staleDeclarations = [];
        foreach (static::getDeclaredRolesByTable() as $tableName => $rolesByColumn) {
            foreach (array_keys($rolesByColumn) as $columnName) {
                if (!in_array($columnName, $textColumnsByTable[$tableName] ?? [], true)) {
                    $staleDeclarations[] = "$tableName.$columnName";
                }
            }
        }
        self::assertSame([], $staleDeclarations);
    }
}
