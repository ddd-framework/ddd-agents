# Tables and persisted names

**Reader:** host developer and package maintainer

Contents: the database entities · how a table is named · keeping a host's own table names · the schema · names that
leave the process.

## The database entities

Forty-five entities of the package have a database repository; every other entity is a value object, a config file or
an Argus load.

| Entity (set) | What a row is | Skill that explains it |
|---|---|---|
| `DDD\Domain\AI\Entities\AgentSpaces\AgentSpace` (`AgentSpaces`) | what the agent works for | this skill, [agent-space.md](agent-space.md) |
| `DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor` (`AgentSpaceAnchors`) | the anchor of a shared or personal space (opt-in; missing table = feature unavailable) | this skill, [agent-space-anchors.md](agent-space-anchors.md) |
| `AIConversation` (`AIConversations`) | one conversation, its run state and working state; `deletedAt` (nullable, no index) = deleted by the owner | `ddd-module-agents-loop-specialist` |
| `AIConversationMessage` (`AIConversationMessages`) | one message, tool call, tool result or signal | `ddd-module-agents-loop-specialist` |
| `AIConversationMessageEmbedding` (`AIConversationMessageEmbeddings`) | the vector of one message (VECTOR column) | `ddd-module-agents-context-specialist` |
| `AIConversationCompactionNode` (`AIConversationCompactionNodes`) | one node of the compaction tree | `ddd-module-agents-context-specialist` |
| `AIConversationToolCallBatch` (`AIConversationToolCallBatches`) | the tool calls of one model response | `ddd-module-agents-tools-specialist` |
| `AIConversationFileChange` (`AIConversationFileChanges`) | one file a tool call added, changed, deleted or renamed, with its diff preview (written while `AI.fileChanges.enabled` is on; the code works without the table); goes with its conversation, and `app:agent:file-changes-purge` deletes rows older than `AI.fileChanges.retentionDays` (180) with their stored diffs | `ddd-module-agents-observability-specialist` |
| `AIConversationDelegationBatch` (`AIConversationDelegationBatches`) | one fan-out to sub-agents and its deadline | `ddd-module-agents-autonomy-specialist` |
| `AIConversationSchedule` (`AIConversationSchedules`) | one schedule of unattended runs | `ddd-module-agents-autonomy-specialist` |
| `AgentMandate` (`AgentMandates`) | one standing permission, or a row of a schedule's approved order (the order or one of its permissions, scope `SCHEDULE`) | `ddd-module-agents-autonomy-specialist` |
| `ChronicleNode` (`ChronicleNodes`) | one entry of the agent's chronicle per area and period (one unique `coverageKey`); written only while the host registers an area source, read only then; the conversation that wrote it is a reference only | `ddd-module-agents-context-specialist` |
| `AgentWriteToolCall` (`AgentWriteToolCalls`) | the audit of writing tool calls of admin-audience tools, one row per finished call; written only while `AI.writeToolCallAudit.enabled` is on (create the table first) | `ddd-module-agents-observability-specialist` |
| `AgentStepConfirmation` (`AgentStepConfirmations`) | one step a tool stored for the owner's click in a chat (tool, arguments, hash, lines, status); goes with its conversation (FK cascade); its typed preview has no column: `DBAgentStepConfirmation` keeps it under the key `stepPreview` (`TARGET_TEXT_STEP_PREVIEW_KEY`) of the `targetText` JSON column, a row without the key reads `preview` null; a preview written without a loaded `targetText` is merged into the stored column | `ddd-module-agents-decisions-and-guards-specialist` |
| `AgentMemory` (`AgentMemories`) | one durable memory of the owner (the package's memory store; written only while `AI.agentMemory.enabled` is on) | `ddd-module-agents-context-specialist` |
| `AIConversationTaskPushNotificationConfig` (`AIConversationTaskPushNotificationConfigs`) | the push target of an external agent | `ddd-module-agents-widgets-specialist` |
| `AIConversationTraceEvent` (`AIConversationTraceEvents`) | one trace event of a run | `ddd-module-agents-observability-specialist` |
| `AIConversationTurnEvent` (`AIConversationTurnEvents`), `AIConversationTurnEventSnapshot` (`AIConversationTurnEventSnapshots`) | the timed events of one turn | `ddd-module-agents-observability-specialist` |
| `AgentEvalSuiteRun` (`AgentEvalSuiteRuns`) | one evaluation run: command, label, host, times, counts, options, result folder; since 3.19.0 its live record (state, end reason, origin, starter, run slot, cap, estimate, selection, heartbeat, progress) | `ddd-module-agents-observability-specialist` |
| `AgentEvalSuiteCase` (`AgentEvalSuiteCases`) | one case of a stored evaluation run with its verdict and figures | `ddd-module-agents-observability-specialist` |
| `AgentVoiceCall` (`AgentVoiceCalls`) | one voice call: its account, its conversation, the provider's session, its times, its end reason, its booked seconds (required only while `AI.agentVoice.enabled` is on and the call store is `entity`) | `ddd-module-agents-voice-specialist` |
| `AIConversationSubjectBinding` (`AIConversationSubjectBindings`) | the record of the host a conversation is about (its subject), with space and purpose copied at creation | `ddd-module-agents-skills-and-purposes-specialist` |
| `AIConversationWorkedSubject` (`AIConversationWorkedSubjects`) | one record a conversation's WRITE or DELETE calls changed or tried to change (worked record): counts, first and last call; goes with its conversation (FK cascade); the code works without the table | `ddd-module-agents-observability-specialist`, `ddd-module-agents-tools-specialist` |
| `AgentBackgroundJob` (`AgentBackgroundJobs`) | one background job of a root conversation: kind, reference, label, state, delivery, deadlines, checks, end, the report stamp and the outcome (JSON); goes with its root (FK cascade). Required: the activity read, the trace and the loop read it | `ddd-module-agents-autonomy-specialist` (background-jobs reference) |
| `AgentBackgroundToolCall` (`AgentBackgroundToolCalls`) | the data of one tool call that runs as a background job (`tool.call`): its gate pass, anchors, delivery mode, claim, outcome and the result-row stamp; one per job (unique, FK cascade to the job) | `ddd-module-agents-autonomy-specialist`, `ddd-module-agents-tools-specialist` |
| `AgentGoal` (`AgentGoals`) | one goal of the goal register (owner or agent goal) | `ddd-module-agents-context-specialist` |
| `AgentRuntimeSetting` (`AgentRuntimeSettings`), `AgentRuntimeSettingChange` (`AgentRuntimeSettingChanges`) | the runtime settings of one environment for new conversations, and each recorded change (optional tables: without them a conversation is created without runtime settings) | this skill, [admin-views.md](admin-views.md) |
| `AgentConnection` and its 13 neighbours in `Entities/Connections/` (`AgentConnectionPermission`, `AgentConnectionRelease`, `AgentConnectionCredentials`, `AgentConnectionAddress`, `AgentConnectionAccountLink`, `AgentConnectionThread`, `AgentConnectionTrigger`, `AgentConnectionAction`, `AgentConnectionActionTarget`, `AgentConnectionApprovalRequest`, `AgentConnectionInboundEvent`, `AgentConnectionDriveRoot`, `AgentConnectionDriveRootRelease`; since 0.33.0 `AgentConnectionThreadMessage`, table `AgentConnectionThreadMessages`: every chat message a conversation handled, with its marker) | the external accounts of AgentConnections, their levels, releases, drive roots and audit (needed only while `AI.agentConnections.enabled` is on) | `ddd-module-agents-tools-specialist` |

Conversations, schedules, mandates and memories carry `accountId` and `agentSpaceId`. The read rights of the conversation,
message, schedule, memory, batch, event and embedding repositories run through `DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService`; the space and the
mandate repositories keep their own rule (the row's own account, or an admin with access to all resources); the
mandate repository refuses every create, update and delete while the entity rights are on (the package's services
write through `AgentMandatesService::persistWithoutEntityRights()`). A stored step is read, changed and deleted only by
its own account and created only by the package's service (rights lifted). The
stored evaluation runs and their cases are read by an admin only: an admin reads every row, every other account none
(a host narrows or widens the rule in `isAuthenticatedAccountReaderOfEveryRow()` of its same-path repositories).
A voice call is read under the read rights of its conversation.

## How a table is named

No entity of the package carries a fixed table name, and the package ships its Doctrine models without a table
prefix. A table is `Base.Database.tablePrefix` plus the name of the entity set (`AIConversationMessages`; with the prefix
"Entity": "EntityAIConversationMessages").

Module code reads table names from the module's model classes (`DBAIConversationScheduleModel::getTableName()` in a
raw statement). A same-path model in the host therefore cannot change a name; only the regeneration of the models in
the host's vendor copy does.

## Keeping a host's own table names

A host that keeps another name for a package table lists it in its "config/app/Base/Repo/database.php":

```php
return [
    'tableNames' => [
        \DDD\Domain\AI\Entities\Conversations\AIConversation::class => 'HostConversations',
    ],
];
```

The name is taken verbatim (no prefix) and wins over a `DatabaseTableName` attribute; the entry of the package class
also covers the host's same-path subclass (`EntityModelGeneratorService::TABLE_NAMES_CONFIG_KEY`). The package ships
no such file.

A host with a prefix or with `tableNames` entries regenerates the models in vendor with
`app:generate-doctrine-models-for-entities`. No package declares a Composer script: the host adds the command to
`post-install-cmd` and `post-update-cmd` of its own `composer.json` (or runs it after every install and update) and
**never runs Composer with `--no-scripts`**. Without the regeneration the vendor models keep the shipped names, and
every module statement that reads a table name from a model hits a missing table. After a change of a name:
regenerate, then clear the cache.

## The schema

`app:entity:show-sql` prints the DDL generated from the entity attributes (MariaDB 11.8 or newer for the VECTOR
columns, or PostgreSQL). The generator orders tables by entity, so a foreign key may name a table created further down:
apply with the foreign key checks off. There is no command that creates or migrates the schema; schema changes of a
release reach a host as a difference between the generated DDL and its database: the host applies them through its
schema diff, and the changelog of the release names each one and whether the code runs before it is applied.

`AgentEvalSuiteRuns` gets three columns for the whole cost of an evaluation run in 2.4.0: `casesNotRun` (integer,
default 0: the cases the cost limit left not run), `totalCostInUSD` (double, nullable: agent, decision model, simulated
owner, judge and other together) and `runCosts` (JSON, nullable: that split, `AgentEvalRunCosts`). The code runs
before that DDL: the columns are probed (`AgentEvalSuiteRunCostSchemaService`, rechecked every minute while missing),
reads leave them at their defaults and writes leave them out until they exist, so a run is stored without its cost
and the estimate falls back to its constant. Apply it through the schema diff of the entities (MariaDB `INT DEFAULT 0`,
`DOUBLE`, `JSON`; PostgreSQL `integer DEFAULT 0`, `double precision`, `json`); no data migration, no backfill.

`AgentEvalSuiteRuns` gets the nineteen job columns of the live record in 3.19.0 (`AgentEvalSuiteRunJobSchemaService::JOB_COLUMNS`),
all nullable or with a default, and two indexes besides the plain ones: a UNIQUE index on `activeRunSlot` (one active
run per slot; NULL repeats freely on both engines) and plain indexes on `status`, `startedByAccountId` and
`selectionSignature`. The code runs before that DDL: the columns are probed as one group
(`AgentEvalSuiteRunJobSchemaService`, beside the cost group; `AgentEvalSuiteRunAddedColumnsSchemaService` merges both
for the repository), reads and writes leave them out, a console run keeps no live record and takes no slot, the admin
start answers `eval_run_schema_missing`, and the counts `casesSkipped` / `casesWithoutVerdict` fold into
`casesNotApplicable`. Rows written before read `status` null = FINISHED. No data migration, no backfill. The verdict
column of `AgentEvalSuiteCases` (VARCHAR(16)) takes the new values `SKIPPED` and `NO_VERDICT` without DDL. The
statements (table name with the host's prefix):

```sql
-- MariaDB
ALTER TABLE `AgentEvalSuiteRuns`
    ADD COLUMN IF NOT EXISTS `status` VARCHAR(16) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `endReason` VARCHAR(24) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `origin` VARCHAR(16) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `startedByAccountId` INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `stopRequestedAt` DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `stopRequestedByAccountId` INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `heartbeatAt` DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `activeRunSlot` VARCHAR(64) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `maxCostInUSD` DOUBLE DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `estimatedCostInUSD` DOUBLE DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `costEstimate` JSON DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `selection` JSON DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `selectionSignature` VARCHAR(64) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `casesPlanned` INT DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `casesSkipped` INT DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `casesWithoutVerdict` INT DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `progress` JSON DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `stage` VARCHAR(32) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `followUpOfAgentEvalSuiteRunId` INT DEFAULT NULL;
CREATE INDEX IF NOT EXISTS `idx_status` ON `AgentEvalSuiteRuns` (`status`);
CREATE INDEX IF NOT EXISTS `idx_startedByAccountId` ON `AgentEvalSuiteRuns` (`startedByAccountId`);
CREATE UNIQUE INDEX IF NOT EXISTS `uniq_activeRunSlot` ON `AgentEvalSuiteRuns` (`activeRunSlot`);
CREATE INDEX IF NOT EXISTS `idx_selectionSignature` ON `AgentEvalSuiteRuns` (`selectionSignature`);

-- PostgreSQL
ALTER TABLE "AgentEvalSuiteRuns"
    ADD COLUMN IF NOT EXISTS "status" varchar(16) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "endReason" varchar(24) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "origin" varchar(16) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "startedByAccountId" integer,
    ADD COLUMN IF NOT EXISTS "stopRequestedAt" timestamp(0) without time zone,
    ADD COLUMN IF NOT EXISTS "stopRequestedByAccountId" integer,
    ADD COLUMN IF NOT EXISTS "heartbeatAt" timestamp(0) without time zone,
    ADD COLUMN IF NOT EXISTS "activeRunSlot" varchar(64) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "maxCostInUSD" double precision,
    ADD COLUMN IF NOT EXISTS "estimatedCostInUSD" double precision,
    ADD COLUMN IF NOT EXISTS "costEstimate" json,
    ADD COLUMN IF NOT EXISTS "selection" json,
    ADD COLUMN IF NOT EXISTS "selectionSignature" varchar(64) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "casesPlanned" integer DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "casesSkipped" integer DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "casesWithoutVerdict" integer DEFAULT 0,
    ADD COLUMN IF NOT EXISTS "progress" json,
    ADD COLUMN IF NOT EXISTS "stage" varchar(32) COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "followUpOfAgentEvalSuiteRunId" integer;
CREATE INDEX IF NOT EXISTS "AgentEvalSuiteRuns_idx_status" ON "AgentEvalSuiteRuns" ("status");
CREATE INDEX IF NOT EXISTS "AgentEvalSuiteRuns_idx_startedByAccountId" ON "AgentEvalSuiteRuns" ("startedByAccountId");
CREATE UNIQUE INDEX IF NOT EXISTS "AgentEvalSuiteRuns_uniq_activeRunSlot" ON "AgentEvalSuiteRuns" ("activeRunSlot");
CREATE INDEX IF NOT EXISTS "AgentEvalSuiteRuns_idx_selectionSignature" ON "AgentEvalSuiteRuns" ("selectionSignature");
```

The stored class name of the message `DDD\Domain\AI\MessageHandlers\Evals\AgentEvalSuiteRunMessage` (3.19.0) is a
persisted name like every Messenger message class.

`AIConversationFileChanges` gets three nullable columns for downloaded files (`sourceUrl`, `agentBackgroundJobId`
with an index, `fileRole`) in 0.46.0. The code runs before that DDL: the columns are probed
(`AIConversationFileChangeSchemaService`, rechecked every minute while missing), reads leave them null and writes
leave them out until they exist, so a download is recorded without address, job and role. Apply it through the schema
diff of the entities (`DatabaseModelsControllerTrait` or the diff command), on MariaDB and PostgreSQL alike; no data
migration, no backfill. The statements the diff produces (table name with the host's prefix):

```sql
-- MariaDB
ALTER TABLE `AIConversationFileChanges`
    ADD COLUMN IF NOT EXISTS `sourceUrl` TEXT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `agentBackgroundJobId` INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `fileRole` VARCHAR(32) DEFAULT NULL;
CREATE INDEX IF NOT EXISTS `idx_agentBackgroundJobId` ON `AIConversationFileChanges` (`agentBackgroundJobId`);

-- PostgreSQL
ALTER TABLE "AIConversationFileChanges"
    ADD COLUMN IF NOT EXISTS "sourceUrl" text COLLATE "ddd_ci_ai",
    ADD COLUMN IF NOT EXISTS "agentBackgroundJobId" integer,
    ADD COLUMN IF NOT EXISTS "fileRole" varchar(32) COLLATE "ddd_ci_ai";
CREATE INDEX IF NOT EXISTS "AIConversationFileChanges_idx_agentBackgroundJobId" ON "AIConversationFileChanges" ("agentBackgroundJobId");
```

The new values `DOWNLOADED` (change type) and `WEB` (source) go into the existing text columns: no DDL.

`agentSpaceId` carries a single-column index on `AgentBackgroundJobs`, `AIConversationWorkedSubjects` and
`AIConversationFileChanges` since 0.22.2 (reads by space, such as a host's purge of one space).

A host that derives `AgentSpace` with a required column of its own creates the space rows itself; the package never
creates one ([agent-space.md](agent-space.md)).

## Names that leave the process

| Group | Where | Rule |
|---|---|---|
| `objectType` values in stored JSON | every value object stored in a JSON column (the conversation's working state, a message's tool call, a widget) carries its class name | never move or rename such a class without a `Common.objectTypeMigrations` entry (old name to new) |
| Messenger message classes | the twelve classes of `AgentMessengerTransports::ROUTING_BY_MESSAGE_CLASS` (among them `AgentBackgroundJobCheckMessage` and `AgentToolCallBackgroundJobMessage`) and the two of `AgentVoiceMessengerTransports::ROUTING_BY_MESSAGE_CLASS`, in a broker queue during a deploy | a rename needs drained queues or a `class_alias` of the old name in the host |
| Stored kinds and wire names | a state note kind (`agentSpaceContextStateKind` of the wording), signal sources, widget wire names, the `kind` of a background job (`timer`, `tool.call`, a module's own) and its `reference` | a host that changes one no longer reads the rows stored under the earlier value |

Package maintainer: a rename of a persisted class ships with its migration entry in the same release, and the
skill that owns the class names it ([source-ownership.md](source-ownership.md)).
