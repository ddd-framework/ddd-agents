# Knowledge check 0.50.1

Version: 0.50.1
Since: 9714a886

## Changelog entries

- feat(drives): the agent's own material with content from outside says both who made it and where its content came from. New states `AgentDriveFile::STATE_OWN_WEB_DOWNLOAD` (`your web download of this conversation (content from the web)`) and `AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT`; `AgentDriveFile::STATES_WITH_THIRD_PARTY_CONTENT` lists the three states whose content stays untrusted. A store that knows the conversation's own material sets them (ddd-clouddrive). The Storage skill says such files are the agent's own intermediate material. Seen in a sponsor import: the agent read its own web downloads, listed as `written by a third party`, as foreign and left them behind on "clean up your intermediate files". — `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md: the state table (rows `STATE_OWN_WEB_DOWNLOAD`, `STATE_OWN_THIRD_PARTY_CONTENT`), the paragraph on `STATES_WITH_THIRD_PARTY_CONTENT` and (this pass) that a state is never a trust decision and never names a file of another conversation as own; the agent skill config/app/AI/Skills/Agent/Storage.md (the two listing labels are its own material).
- feat(task-plan): a hint, never a gate, when a plan item that asks to delete or clean up is closed `done` while no completed call of the turn removed anything (`TaskPlanItemTickGate::REMOVAL_ITEM_PATTERN`, `TaskPlanItemTickGate::REMOVAL_HINT_LINE`; a removal is a DELETE tool or a shell `rm`, `AIConversationToolCallHistory::hasCompletedRemovalAfterIndex()`). The tick applies. — `ddd-module-agents-loop-specialist` › references/task-plan-and-long-tasks.md, the bullet "A deleting item closed without a removal (a hint, never a gate)" (this pass: what the shell pattern matches, a wrong match never blocks).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationToolCallHistory::SHELL_REMOVE_COMMAND_PATTERN` | src/Domain/AI/Entities/Conversations/Messages/AIConversationToolCallHistory.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |
| `AIConversationToolCallHistory::hasCompletedRemovalAfterIndex()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationToolCallHistory.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |
| `AgentDriveFile::STATES_WITH_THIRD_PARTY_CONTENT` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_OWN_THIRD_PARTY_CONTENT` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_OWN_WEB_DOWNLOAD` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `TaskPlanItemTickGate::REMOVAL_HINT_LINE` | src/Domain/AI/Entities/Conversations/Agent/TaskPlanItemTickGate.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |
| `TaskPlanItemTickGate::REMOVAL_ITEM_PATTERN` | src/Domain/AI/Entities/Conversations/Agent/TaskPlanItemTickGate.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. `ddd-module-agents-tools-specialist`
  already routes drive store ports and the `Agent.Files` tools (file states), `ddd-module-agents-loop-specialist` the
  task plan. The agent skill `Agent.Storage` names the two own labels.
- References updated in this pass: agent-files-and-connected-drives.md (the state is a model text, never a trust
  decision; own states only for the calling conversation's tree); task-plan-and-long-tasks.md (what
  `SHELL_REMOVE_COMMAND_PATTERN` matches; a wrong match only adds or leaves out the hint).
- Stale knowledge removed: none found; the new rows extend the state table, `STATE_WRITTEN_BY_THIRD_PARTY` keeps its
  meaning. ddd-clouddrive links here (agent-part.md names the two constants) and is updated in its 0.18.1.
- `ddd-standards` / untrusted input: no token, link, secret, env variable or setting. The untrusted signal of content
  does not depend on the state text: `AgentFilesMCPPackage` wraps names by `FileFacts::$isContentUntrusted`,
  `FileSourcesAgentDriveStoreService` sets the state from the same flag; no code in the package compares a state with
  `STATE_WRITTEN_BY_THIRD_PARTY` (`STATES_WITH_THIRD_PARTY_CONTENT` is used by no code path yet, only documented).
- Trigger questions:
  - "My agent leaves its own web downloads in `.agent/web/` when the owner asks it to clean up, because the listing says
    `written by a third party`; which state should my drive store report?" → `ddd-module-agents-tools-specialist`
    (agent-files-and-connected-drives.md, the state table).
  - "Why does `setTaskStatus` answer 'asks to delete or clean up, and no call of this turn removed anything' although
    the tick went through?" → `ddd-module-agents-loop-specialist` (task-plan-and-long-tasks.md, the removal hint).

## Review findings

- (a) holds: both own labels still say where the content came from (`content from the web`, `content written by a
  third party`); `STATES_WITH_THIRD_PARTY_CONTENT` lists them with `STATE_WRITTEN_BY_THIRD_PARTY`. No code path reads
  the state to decide trust (src/Domain/AI/Entities/Drives/AgentDriveFile.php `buildStateText()` only renders it).
- (b) the package sets no own state itself; the store decides (ddd-clouddrive reads the record by root conversation).
- (d) holds: the hint is appended to the information lines (src/Domain/AI/Entities/Conversations/Agent/TaskPlanItemTickGate.php:157-160),
  the tick applies (test asserts `updatedCount` 1). `SHELL_REMOVE_COMMAND_PATTERN` needs a start, space or `;&|(` before
  and a space after the word: `form`, `storm`, `perform`, `terraform` do not match (test added in this pass). Over-match
  on the item side (`Entfernung` "distance" matches `entfern\w*`) and on the call side (any string argument containing
  ` rm `, e.g. a file text) only adds or suppresses a hint. Only top-level string arguments are scanned.
- (e) holds: the `## Unreleased` entries name the new states, the store that sets them and that the hint never gates.
- Public repository: the new test used a real third-party domain and an internal scenario id; replaced by
  `example.org` in this pass.
- Note (not blocking): the owner's file card shows the raw state as its chip, so an owner may read "your web download
  of this conversation" addressed to the agent.
