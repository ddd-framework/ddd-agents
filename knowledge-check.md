# Knowledge check 0.34.1

Version: 0.34.1
Since: v0.34.0

A patch release. Every root conversation a history list shows gets a display summary (a turn that throws, the end of
an answered voice call, a fallback title from the owner's first words, a missing-summary pass of the reaper, a backfill
command for old rows), written in the reader's interface language; empty conversations cost no summary call. The skill
binding offers each account its own account-dependent packages (`MCPPackage::isAvailableToAuthenticatedAccount()`)
instead of the first account of a worker deciding for every later one. No schema change: the summary is the existing
`summary` column, the backfill and the reaper select over existing columns.

## Changelog entries

- **Fixed: history cards without a title.** Many root conversations never got a display summary. Causes found and fixed: (1) a turn whose loop threw (provider error, budget refusal, a crash) skipped the summary refresh after the loop — it now asks before the error goes on; (2) a voice call's sentences are written by its session worker, never by a settled turn — the end of an answered call now asks for the summary; (3) a model answer without title or text (`null_summary`), a failed summary call and a scope that refuses automation left the conversation empty for good — such a conversation now gets a fallback title from the owner's first words (`AIConversation::buildFallbackDisplaySummary()`, `AIConversationsService::persistFallbackSummaryWhenNoneIsStored()`; no model call, no coverage marker, so the next settle asks the model again); a stored summary and a title edited by hand are never replaced; (4) a lost summarize message had no recovery — the reaper (`app:agent:reap`) has a missing-summary pass: root conversations of the last two days, older than ten minutes, with text and no summary, at most 50 per run, each dispatched as its account (`runMissingDisplaySummariesPass()`, `dispatchDisplaySummaryOfConversation()`). — skill `ddd-module-agents-loop-specialist` › references/architecture-of-a-turn.md, "The display summary, in full" (a throwing turn, no content no call, the fallback and its limits, every kind of conversation, the reaper pass, the backfill); `ddd-module-agents-observability-specialist` › references/console-commands.md (`app:agent:reap` row: the pass, its constants and limits); `ddd-module-agents-specialist` › SKILL.md command table (`app:agent:reap`).
- **Changed: empty conversations get no summary.** A conversation without a text of the owner or the assistant (and without a compaction cover) costs no summary call any more (`AIConversation::hasContentForDisplaySummary()`); the web client already lists only conversations with a title, so it stays out of the history. — the same section of architecture-of-a-turn.md, "Nothing to describe, no call".
- **Fixed: the summary language.** Title, text and outcome are written in the user's interface language, not in the language of the conversation's first messages: the language the conversation confirmed, else the space's (`AgentSpacesService::findKnownUserLanguageCode()`, new; `resolveUserLanguageCode()` reads it), passed as `{%SUMMARY_LANGUAGE%}` of the prompt `AI.Conversation.Summary` (`ArgusAIConversationSummary::buildSummaryLanguageInstruction()`); only when neither is known, the conversation's language. — the same section, "The reader's language"; `ddd-module-agents-specialist` › references/agent-space.md (row `findKnownUserLanguageCode()`); the prompt `config/app/AI/Prompts/AI/Conversation/Summary.md` (`{%SUMMARY_LANGUAGE%}`).
- **Added: `app:agent:backfill-conversation-summaries`** (`AIConversationBackfillSummariesCommand`): writes the display summary of the root conversations still without one. Scope `--agentSpaceId` (or the space options the host's agent-spaces service declares, e.g. a location), `--accountId`, `--conversationIds`, `--limit` (default 100, 0 = all); `--force-full-rebuild` regenerates every summary in scope except a title edited by hand; `--async` dispatches to the summarize workers; `--dry-run` lists ids and counts; inline runs print the cost. Selection: `AIConversationsService::findConversationIdsForDisplaySummaryBackfill()` with `AIConversationSummaryBackfillScope`. — `ddd-module-agents-observability-specialist` › references/console-commands.md (row with options, defaults, writes, exit codes and override points); `ddd-module-agents-specialist` › SKILL.md command table, references/host-duties.md (duty row and "Write the missing display summaries once"); architecture-of-a-turn.md (the selection and `AIConversationSummaryBackfillScope`).
- **Action (host):** run `app:agent:backfill-conversation-summaries --dry-run` once, then without `--dry-run` (or with `--async` while the `ai_conversation_compaction` workers run) to fill the cards of existing conversations; repeat with `--limit=0` or in batches until the dry run counts 0. — `ddd-module-agents-specialist` › references/host-duties.md, "Write the missing display summaries once".
- **Action (host):** an application that keeps the interface language somewhere else than the conversation's confirmed language or `AgentSpace::findLanguageCode()` (e.g. on the account) overrides `AgentSpacesService::findKnownUserLanguageCode()`. An application that replaced the prompt file `AI/Conversation/Summary.md` whole writes `{%SUMMARY_LANGUAGE%}` into its copy. — `ddd-module-agents-specialist` › references/agent-space.md (row `findKnownUserLanguageCode()`: the host's own place of the interface language); architecture-of-a-turn.md, "The reader's language" (the replaced prompt file).
- **Fixed: the first account of a worker decided the model switch for every later one.** The skill binding was cached per process together with the availability of its packages, and `AgentModelMCPPackage::isAvailable()` asked the signed-in account: a turn worker offered `switchConversationModel` (and the skill text of `Agent.Model` with the switch) to every account after an allowed one, or to nobody after a refused one. The binding now caches only what the installation runs (`AISkill::getInstallationPackageClassesBySkillName()`, `MCPPackage::isAvailable()`); what an account is offered is decided on every read (`MCPPackage::isAvailableToAuthenticatedAccount()`, new, default every account; `AISkill::withoutPackagesUnavailableToAuthenticatedAccount()`), and the `ifToolOffered` / `whenToolsNotOffered` variants of the skill files follow it. `AgentModelMCPPackage` decides through `AgentConversationModelSwitchesService::mayAccountSwitchConversationModel()` per account; `getConversationModel` stays offered to everyone. The other packages' `isAvailable()` read configuration only and keep their per-process answer. — skill `ddd-module-agents-skills-and-purposes-specialist` › references/catalog-binding-overrides-and-lint.md, "Two kinds of availability" and "What is read once per process" (completed in this pass: no signed-in account, the installation-level readers, the binding section names both readers); `ddd-module-agents-tools-specialist` › references/slack-colleague-mode.md (`getConversationModel` / switch per account), references/tool-attributes.md and references/package-bundle-and-controller.md (corrected in this pass).
- **Action (host):** a host package whose `isAvailable()` depends on the signed-in account or the request moves that check to `isAvailableToAuthenticatedAccount()`; `isAvailable()` is read once per process. — catalog-binding-overrides-and-lint.md, "Two kinds of availability" ("An account-dependent answer in `isAvailable()` is a bug").

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversation::FALLBACK_DISPLAY_SUMMARY_TEXT_MAX_CHARACTERS` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversation::FALLBACK_DISPLAY_SUMMARY_TITLE_MAX_CHARACTERS` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversation::buildFallbackDisplaySummary()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversation::hasContentForDisplaySummary()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversationSummaryBackfillScope` | src/Domain/AI/Entities/Conversations/Summaries/AIConversationSummaryBackfillScope.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversationsService::findConversationIdsForDisplaySummaryBackfill()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AIConversationsService::persistFallbackSummaryWhenNoneIsStored()` | src/Domain/AI/Services/Conversations/AIConversationsService.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `AISkill::getInstallationPackageClassesBySkillName()` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/catalog-binding-overrides-and-lint.md |
| `AISkill::withoutPackagesUnavailableToAuthenticatedAccount()` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/catalog-binding-overrides-and-lint.md |
| `AgentSpacesService::findKnownUserLanguageCode()` | src/Domain/AI/Services/AgentSpaces/AgentSpacesService.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `ArgusAIConversationSummary::SUMMARY_LANGUAGE_OF_THE_CONVERSATION` | src/Domain/AI/Repo/Argus/Conversations/ArgusAIConversationSummary.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `ArgusAIConversationSummary::buildSummaryLanguageInstruction()` | src/Domain/AI/Repo/Argus/Conversations/ArgusAIConversationSummary.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |
| `DBAIConversations::buildDisplaySummaryBackfillQueryBuilder()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `DBAIConversations::findConversationIdsForDisplaySummaryBackfill()` | src/Domain/AI/Repo/DB/Conversations/DBAIConversations.php | left out: DB* |
| `MCPPackage::isAvailableToAuthenticatedAccount()` | src/Domain/AI/Entities/MCPPackages/MCPPackage.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/catalog-binding-overrides-and-lint.md |
| `app:agent:backfill-conversation-summaries` | src/Symfony/Commands/Agents/AIConversationBackfillSummariesCommand.php | .claude/skills/ddd-module-agents-loop-specialist/references/architecture-of-a-turn.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.34.0..HEAD`).

- Skills new or updated, their `description` triggers: no new skill. Descriptions completed in this pass (each at most
  1,024 characters, no hash character): `ddd-module-agents-loop-specialist` (the display summary: title, fallback,
  language; "a history card has no title or the wrong language"), `ddd-module-agents-specialist` (backfills among the
  commands; "history cards lack titles"), `ddd-module-agents-skills-and-purposes-specialist` (per-account offer
  `isAvailableToAuthenticatedAccount`; "a tool offered to some accounts only").
- References and READMEs updated: architecture-of-a-turn.md, console-commands.md, catalog-binding-overrides-and-lint.md,
  agent-space.md, host-duties.md, source-ownership.tsv (`Summaries/**` → loop), slack-colleague-mode.md (with the
  change); catalog-binding-overrides-and-lint.md, tool-attributes.md, package-bundle-and-controller.md (this pass).
  No README states either behaviour.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Corrected: tool-attributes.md said the tool catalogs are built from `AISkill::getPackageClassesBySkillName()`
  and package-bundle-and-controller.md that it "reads the binding once per process" (both now per account); the binding
  section of catalog-binding-overrides-and-lint.md named the per-account reader as the config reader; its config row
  said "the info package alone where nobody may switch" (now: an account that may not switch). Searched for leftovers:
  no text says an account-dependent availability is cached, no text says the display summary follows the
  conversation's language (the remaining "conversation's language" lines are the activity lines, the voice language and
  the compaction prompt, which writes English on purpose). The voice, web-research, files, memory and picture-store
  references name `isAvailable()` for installation switches only: correct.
- Standards (`ddd-standards`): no token, link or HMAC format in the diff; no env variable, no new setting (the reaper's
  window and batch are class constants an override can change). The backfill and the reaper dispatch each request as
  the conversation's own account (`actAsAccount()`, the foreign-impersonation guard).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Many conversations in the history have no title — how do I fill them?" → `ddd-module-agents-specialist` (trigger
    "history cards lack titles", host-duties.md) → `app:agent:backfill-conversation-summaries`.
  - "Why does a German user see English conversation titles?" → `ddd-module-agents-loop-specialist` ("a history card
    has … the wrong language") → `findKnownUserLanguageCode()` override.
  - "A turn failed / a voice call ended and its card never got a title" → `ddd-module-agents-loop-specialist`.
  - "What does `app:agent:reap` do and how many summaries does it request?" → `ddd-module-agents-observability-specialist`
    (the command reference).
  - "My MCP package must be offered only to some accounts" → `ddd-module-agents-skills-and-purposes-specialist`
    ("a tool offered to some accounts only", `isAvailableToAuthenticatedAccount`).
  - "Every account in a worker suddenly gets (or loses) `switchConversationModel`" → the same skill ("Two kinds of
    availability").

## Review of the diff (this pass)

- **Fixed (code, commit `fix(skills): tool catalogs read the installation binding …`):** `MCPToolAttributeCatalog` and
  `MCPToolEffectCatalog` (and the widget catalog) are built once per process but read the per-account binding: a worker
  whose first account was refused the switch knew no effect of `switchConversationModel` for the later accounts allowed
  it (no write effect: the supervisor, the repeat refusal and the eval read-only gate saw no write). They now read the
  installation binding, as do the lint (which ran without an account in the console and would have missed the
  switch package), the installation check, `app:agent:tool-response-stats`, the trace's tool catalog and the eval
  harness. Test: `tests/Domain/AI/Services/Skills/ToolCatalogsIgnoreTheSignedInAccountTest.php` (fails before the fix).
- **No signed-in account:** `AgentModelMCPPackage::isAvailableToAuthenticatedAccount()` asks the host hook with null;
  the package default refuses (`SkillOffersPerAccountInOneProcessTest::testNoSignedInAccountIsOfferedNoSwitch`).
- **Legacy rows, no schema:** the selection reads `summary`, `rootConversationId`, `agentSpaceId`, `accountId`,
  `created` and the message rows, all existing; an old summary JSON without `manuallyEdited` counts as not edited
  (`JSON_FIELD_TEXT … IS NULL`), on MariaDB and PostgreSQL through the Core dialect function.
- **Manual title:** the fallback is stored only when no summary is stored (`isset($conversation->summary)`, lazy-safe);
  `--force-full-rebuild` excludes a manual title in the query and `generateAndPersistSummary()` refuses it again.
- **Reaper pass cost:** one id query (limit 50, two-day window, newest first) and per id one find and one dispatch, no
  model call in the reaper. Open points below.

## Runs

- phpunit, full suite after the fix: 9943 tests, 0 failures, 0 errors (372 skipped; deprecations and notices as before).
- `ddd-knowledge-check release --since v0.34.0 --dir .`: 16 new symbols (14 named, 2 `DB*` left out with a reason),
  6491 symbols and 247 links consistent, 0 findings; only complaint the version (`composer.json` names 0.34.0 until the
  release bump).

## Open points

- A conversation the query selects (a TEXT row of the owner or the assistant exists) but whose loaded context has no
  usable text (whitespace-only rows; a long uncompacted conversation whose bounded tail holds no text row) is skipped as
  `no_content`, gets neither summary nor fallback and is selected again on every reaper run for two days: a cheap
  worker no-op each time, but it takes one of the 50 places (newest first, so it delays only older ones).
- While the summarize workers are down, every reaper run dispatches the same up to 50 conversations again; the queue
  holds duplicates that the worker later skips as `not_stale`.
