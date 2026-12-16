# Knowledge check 3.2.0

Version: 3.2.0
Since: v3.1.2

## Changelog entries

- **feat(context): a completion compaction below the threshold no longer shortens a resumed conversation.** The finalize pass (`AIConversationCompactionService::finalizeConversationCompaction()`) covers an idle conversation to its last row for the closing analytics: the search within compactions, the episodic memory and the final summary. Up to now that cover was also the model-facing edge: a 9-row conversation resumed on two leaf summaries plus the new message, lost exact details (ids, amounts, tool answers) and could forget a waiting step. Now the nodes of the pass are marked completion-only (`AIConversationCompactionCoverMarker`, kept in the working-state slice `compactionCoverMarker` of the existing JSON column: no DDL). The context build of every live path (`AIConversation::findModelFacingCompactionCoverNodes()`, used by `AIConversationMessagesService::findContextTailMessages()`) loads only the regular part of the cover and the raw rows above it while they fit below the same threshold the threshold round uses (`AIConversationCompactionService::findModelFacingCoverNodes()`); once they do not fit, or the threshold round runs, the cover is promoted to regular and replaces the rows as before (the decision never flips back). The completion tree itself (nodes, embeddings, final summary, retrieval) is unchanged. A conversation finalized before this release (nodes, `finalizeCompactedAt`, no marker) counts as completion-only with no regular part: resumed below the threshold it reads all its rows raw, above it keeps its cover. Each call records the cover edge it read (`RequestSnapshot::$compactionCoveredUpToIndex`), so the point-in-time rebuild of the context viewer shows a call that read raw rows as sent: those rows, not the finalize summaries (`AIConversation::narrowCompactionNodesToCoverSeenBy()`); a call stored before this release is rebuilt as before. **New setting** `AI.compaction.finalizeMinMessages` (`config/app/AI/compaction.php`, default 6, at least 1; `AIConversationCompactionService::getFinalizeMinMessages()`), read by the finalize handler and `app:agent:compact-finalized-conversations`. **Hosts:** nothing to change; a resumed short conversation now costs its raw rows instead of the summaries (bounded by the compaction threshold), and `app:agent:compact` (also with `--show-only`) prints a line in its cover section naming a completion-only cover and its regular edge. A host that calls `finalizeConversationCompaction()` itself passes `getFinalizeMinMessages()` to honour the setting (its parameter default is the package default 6, not the setting). — `ddd-module-agents-context-specialist` › references/context-reduction.md › section 7 (Finalize: the setting, `getFinalizeMinMessages()`, `SETTING_FINALIZE_MIN_MESSAGES`) and the new section 7a (marker, read, model-facing context build, promotion, point-in-time rebuild, `app:agent:compact --show-only`), section 9 (two symptom rows); the skill's rule "The finalize cover is completion-only"; `ddd-module-agents-specialist` › references/config-map.md (`compaction.php` row) and source-ownership.tsv; this pass: the routing table and the knobs row of the context skill, references/host-duties.md › section 5 (a Setting row: default, completion-only tree, a direct caller passes the minimum), `ddd-module-agents-observability-specialist` › references/console-commands.md › `app:agent:compact` (the completion-only line), two docblocks

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversation::findModelFacingCompactionCoverNodes()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/SKILL.md |
| `AIConversation::getCompactionCoverMarker()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversation::getCompletionOnlyCoverRegularEdgeIndex()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversation::narrowCompactionNodesToCoverSeenBy()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversationCompactionCoverMarker` | src/Domain/AI/Entities/Conversations/Compaction/AIConversationCompactionCoverMarker.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversationCompactionNodes::buildNodesCoveringUpToIndex()` | src/Domain/AI/Entities/Conversations/Compaction/AIConversationCompactionNodes.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversationCompactionService::SETTING_FINALIZE_MIN_MESSAGES` | src/Domain/AI/Services/Conversations/AIConversationCompactionService.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversationCompactionService::findModelFacingCoverNodes()` | src/Domain/AI/Services/Conversations/AIConversationCompactionService.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AIConversationCompactionService::getFinalizeMinMessages()` | src/Domain/AI/Services/Conversations/AIConversationCompactionService.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `AgentWorkingState::$compactionCoverMarker` | src/Domain/AI/Entities/Conversations/Agent/AgentWorkingState.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `ConversationCompactionNodesService::findCoverNodesForConversationUpToIndex()` | src/Domain/AI/Services/Conversations/ConversationCompactionNodesService.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |
| `RequestSnapshot::$compactionCoveredUpToIndex` | src/Domain/AI/Entities/Conversations/Messages/RequestSnapshot.php | .claude/skills/ddd-module-agents-context-specialist/references/context-reduction.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v3.1.2..HEAD`: one commit, `5890a67b
  feat(context)` (completion-only compaction cover). Loaded `ddd-composer-update-version` (Step 5a); read
  `## Unreleased` and the net diff `v3.1.2..HEAD` (marker VO, working-state slice, `AIConversation` cover reads and
  rebuild narrowing, `AIConversationCompactionNodes`, `RequestSnapshot`, compaction service, nodes service, the loaders
  switched to the model-facing cover, finalize handler, `app:agent:compact`, `app:agent:compact-finalized-conversations`,
  console chat scope, `config/app/AI/compaction.php`, tests, the context reference, config map and ownership map).
- Verified against code: the finalize writes `AIConversationCompactionCoverMarker::completionOnly()` with the regular
  edge before the pass (a re-finalize keeps it; a finalize below the minimum writes `regular()` when nothing is
  marked); `AIConversation::getCompletionOnlyCoverRegularEdgeIndex()` answers -1 for an unmarked conversation with
  `finalizeCompactedAt` (legacy = completion-only, no regular part); `findModelFacingCoverNodes()` keeps the rows raw
  while they fit below the threshold, else promotes (trace `compaction.completionOnlyCover.promoted`), and
  `runCompactionTreeRound()` promotes before it plans; every live loader (agent service resume and truncation,
  delegation spawn, summary inputs, owed-reply check, resume diagnosis) moved from `findCompactionCoverNodes()` to
  `findModelFacingCompactionCoverNodes()`; each call stores `RequestSnapshot::$compactionCoveredUpToIndex` and the
  rebuild narrows with `narrowCompactionNodesToCoverSeenBy()` (a call without the field: unchanged);
  `getFinalizeMinMessages()` reads `AI.compaction.finalizeMinMessages` via `Config::getSetting()`, falls back to
  `DEFAULT_FINALIZE_MIN_MESSAGES` (6), floors at 1; the handler and the inline sweep pass it;
  `finalizeConversationCompaction()` still defaults its parameter to the constant.
- CHANGELOG checked: states the behaviour change (a resumed finalized conversation below the threshold reads its raw
  rows; promotion; legacy conversations), the setting and its default (`AI.compaction.finalizeMinMessages`,
  `config/app/AI/compaction.php`, 6, at least 1) and the direct-caller duty (pass `getFinalizeMinMessages()`). Gaps
  fixed in the entry: the context viewer now says what the host sees (the raw rows a call read, not the finalize
  summaries; calls stored before the release rebuilt as before); `app:agent:compact` says where the line appears (the
  cover section, also with `--show-only`) and what it names (the regular edge); the direct-caller sentence names the
  parameter default (the package default, not the setting).
- Gaps fixed (knowledge): (1) the context skill's routing table had no row for "a resumed finalized conversation reads
  summaries instead of its rows" or the finalize minimum — added to the context-reduction row; its knobs row now names
  `config/app/AI/compaction.php`; (2) `ddd-module-agents-specialist` › references/host-duties.md › section 5 (the
  host's finalize cron duty) did not name the setting nor the direct-caller duty — a Setting row added;
  (3) `ddd-module-agents-observability-specialist` › references/console-commands.md › `app:agent:compact` did not
  mention the completion-only line — added with a link to context-reduction.md › 7a; (4) the docblock of
  `AIConversationCompactionService::DEFAULT_FINALIZE_MIN_MESSAGES` ended mid-sentence and did not say it is only the
  package default of the setting — rewritten; (5) the docblock of `AIConversation::buildLeafRangesToEnd()` said "a
  finalized conversation keeps no verbatim tail" — now says the completion cover keeps none while the model still
  reads the raw rows above the regular edge.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-context-specialist` (rule and
  routing row; description unchanged at 1,011 of 1,024 characters — "compaction … loses an id" and "context reduction
  (compaction …)" already route the trigger questions; no room for a further phrase).
- References and READMEs updated: context-reduction.md (in the change), config-map.md and source-ownership.tsv (in the
  change), host-duties.md and console-commands.md (this pass). README needs nothing: it names no finalize or compaction
  behaviour.
- Stale knowledge removed: searched skills, references, README, AGENTS.md, docblocks and config for "finalize",
  "finalizeCompactedAt", "FINALIZE_MIN", "minMessages", "summary alone carries", "keeps no verbatim tail", "completion
  compaction", "resumed … on its summaries". Nothing left says a finalized conversation continues on its summaries
  (the one docblock fixed above); nothing says the finalize minimum is only a parameter (context-reduction.md › 7,
  host-duties.md › 5 and the constant's docblock name the setting). No renamed or removed symbol
  (`findCompactionCoverNodes()` stays for the whole cover; the skill rule says not to use it for the context).
- Standards (`ddd-standards`): the new value is a setting in a config file (`config/app/AI/compaction.php`, read per
  key with `Config::getSetting()`, stage files apply), no env variable; no token, link, HMAC or secret; the marker
  lives in the existing working-state JSON column (no DDL; old rows degrade to completion-only).
- Server messages: no new exception text; see Gate.

## Trigger questions

This session, given only the skill descriptions (and the SKILL.md routing tables), picked:

| Question | Picked | Expected |
|---|---|---|
| A conversation finished yesterday; the owner wrote again today and the agent lost the order id from earlier, why? | ddd-module-agents-context-specialist | ddd-module-agents-context-specialist (routing row → context-reduction.md › 7a and the symptom table) |
| How do we make short finished conversations skip the compaction tree, and where is that set? | ddd-module-agents-context-specialist | ddd-module-agents-context-specialist (knobs row; context-reduction.md › 7; config-map row in `ddd-module-agents-specialist`) |

## Gate

Run with `composer.json` and `web/package.json` temporarily at 3.2.0 (reverted; the release commit bumps them):

- `vendor/bin/ddd-knowledge-check release`: coverage since v3.1.2: 12 new symbols (11 members of classes the tag had), 12 named by the knowledge, 0 left out, 0 not named; consistency: 9248 symbols and 267 links checked, 0 findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems.
- `vendor/bin/phpunit`: 11207 tests, 65214 assertions, 505 skipped, 1 failure in `AgentLiveVoiceSessionDelegationTest` (a timing-dependent voice test outside this change; green in 3 of 3 runs alone); deprecations and notices only otherwise.
