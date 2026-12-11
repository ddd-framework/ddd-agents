# Knowledge check 1.1.7

Version: 1.1.7
Since: v1.1.6

## Changelog entries

- **A background job that ended no longer shows as running.** No host step. Every end of a job (the end a check reads, a job no provider knows, the deadline of the check and of the reaper, the agent's and the owner's stop, the stamp of a stopped, cancelled or deleted conversation, a tool call the turn answered itself) clears `liveStatus` and sets `updated` in the same statement; the other writes of the row (check claim, reading, moved check or deadline, outcome, report stamp) set `updated` too. A job read with an end state never carries a live status (`AgentBackgroundJob::clearLiveStatusWhenEnded()`, applied by `DBAgentBackgroundJob::postProcessAfterMapping()` and the trace), so rows an older version stored with `state = SUCCEEDED` and `liveStatus = RUNNING` show as ended without a migration. — `ddd-module-agents-autonomy-specialist` › references/background-jobs.md (row `liveStatus`, `liveNote`).
- **The text excerpts of the admin conversations list keep code as written.** No host step. The excerpt reader of the list screen (`AgentConversationsScreen`) keeps the content of inline code spans and fenced code blocks verbatim (only the backticks, fences and info string go) and strips `**` / `__` only where they pair up as bold, never inside a word: `python3 -c "print(2**10)"` no longer reads `print(210)`. The CSV export uses the same reader. — `ddd-module-agents-observability-specialist` › references/turn-trace-and-inspect.md (the list's text excerpts; added by this pass).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentBackgroundJob::clearLiveStatusWhenEnded()` | src/Domain/AI/Entities/Conversations/BackgroundJobs/AgentBackgroundJob.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/background-jobs.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. The autonomy skill's
  description already names "a background job stays RUNNING"; the observability skill's names the conversations
  analysis list.
- References and READMEs updated: background-jobs.md (feature commit; this pass adds the narrowed-select rule);
  turn-trace-and-inspect.md gets the excerpt rule of the list screen (the feature commit changed no knowledge for it);
  CHANGELOG entry completed.
- Checked in the code (adversarial review):
  - (a) Terminal paths: every write of an end state to the job table goes through one of seven statements, all now
    with `liveStatus = NULL` and `updated`: `updateEndOfJob()` (behind `claimEndOfJob()` / `endJob()`: SUCCEEDED and
    FAILED of a check reading, LOST of an unknown kind, of a gone tool call and of the reaper's pass, TIMED_OUT of the
    check deadline and of the notifications reaper), the agent's stop, the owner's stop, the stamp of a stopped,
    cancelled or deleted conversation (CASE over every unreported row), and the tool call the turn answered itself
    (`AgentToolCallBackgroundJobsService`, SUCCEEDED / FAILED). Each mirrors the end onto the in-memory job with
    `clearLiveStatusWhenEnded()`. No other package writes the table (sandbox and browser report readings through the
    provider port). There is no `STOPPED` state for jobs (`ENDED_STATES`: SUCCEEDED, FAILED, TIMED_OUT, CANCELLED,
    LOST). Non-terminal writes (check claim, reading, moved check, moved deadline, outcome, report stamp) set `updated`.
  - (b) `postProcessAfterMapping()`: only clears, never synthesises, and reads nothing else (no lazy-load). Defect
    found and fixed: on an ended job read with a select that leaves `liveStatus` out, it initialised the property to
    null (so the output gained `liveStatus: null`), contrary to the AGENTS.md rule and its own docblock ("never fills
    one in"). `clearLiveStatusWhenEnded()` now clears only a set value (test
    `testAnEndedJobReadWithoutItsLiveStatusInTheSelectGetsNoneFilledIn`). Set loads pass every element through the
    entity repository's `find()`, so the clear runs per row.
  - (c) Excerpt edge cases probed: unpaired `**` and `__` stay; paired bold beside punctuation (`**a**,**b**`), nested
    bold and bold around a code span are stripped; a cut fence keeps the rest as code; a lone backtick stays; private
    use characters of the input are dropped before the placeholders; 6 kB of adversarial input in about 1 ms.
    Observations, not changed: `***bold italic***`, `**a**b` and `**a**__b__` now keep their asterisks (before: all
    `**` were removed); `~~~` fences cut on one line keep the tildes.
- `ddd-standards`: no own token, secret, setting or foreign-input sink in the diff.
- Stale knowledge removed: none found (no reference described the old excerpt stripping or a live status after an end).
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "The control panel shows a sandbox job as ended but still RUNNING in its live status; do we need a migration?" →
    `ddd-module-agents-autonomy-specialist` (background-jobs.md, `liveStatus` row): no, the read clears it.
  - "The admin conversations list shows `print(210)` for a message with `2**10` in a code span" →
    `ddd-module-agents-observability-specialist` (turn-trace-and-inspect.md, the list's text excerpts).
