# Prompt cache and stable prefix

**Reader:** host developer and package maintainer

Contents: 1. The rule · 2. Breakpoints and the routing key · 3. Wire API and strategy · 4. Append-only loading and
prefix epochs · 5. Reasoning carry-over · 5a. The Messages API: thinking blocks and the frozen part · 6. The cached base prompt · 7. What breaks the cache · 8. Host checklist

## 1. The rule

A provider caches the longest byte-identical prefix of a request in the order tools, system content, history. The
first changed byte invalidates everything after it. The package therefore keeps three things fixed for as long as it
can: the top-level `tools`, the system content, and every history row once it was sent (the volatile tail comes after
it and is the only part that changes per call).

## 2. Breakpoints and the routing key

Explicit cache markers and the routing key are sent only for a model whose catalog prompt cache mode is
`AIModel::PROMPT_CACHE_MODE_EXPLICIT_BREAKPOINTS`, and only over the direct OpenRouter egress
(`ArgusAIAgentConversation::usesExplicitPromptCacheBreakpoints()`; a model a configured alternative to OpenRouter
serves, catalog `modelCallProvider`, is not that egress and gets none). For every other model the system content goes as
one text and no marker and no routing key are sent; the catalog belongs to `mgamadeus/ddd-ai`.

With explicit markers (`ArgusAIAgentConversation::buildModelContext()`):

| Wire API and loading mode | Markers in the system content | Markers in the history |
|---|---|---|
| Responses, `conversationAppend` (the package default) | 1: after the base prompt, on every call (section 5) | the newest stable non-assistant item (user, tool or developer) with text, plus the item the previous call marked |
| Responses, `systemPromptSwap` | 1: after the base prompt, on every call | the same two |
| Chat Completions, `systemPromptSwap` | 3: after the base prompt, before the loaded skills, at the end | the newest stable message before the tail that carries text |

`buildSystemContentPartsWithPromptCacheBreakpoints()` splits the system content into those parts;
`addPromptCacheBreakpointToLastStableWireMessage()` and `addPromptCacheBreakpointToPreviousCallsWireMessage()` set the
history markers. A Responses request reads the cache only at markers it carries, hence the re-marked item of the
previous call; the slots before the loaded skills and at the end of the system content go to the history under the
provider's cap of four (`buildSystemContentPartsWithPromptCacheBreakpoints()` is called there with
`$marksBeforeLoadedSkills` and `$marksEnd` false: the system markers are part of the cache key on that wire).

**Anthropic `cache_control`.** A model whose catalog mode is `AIModel::PROMPT_CACHE_MODE_ANTHROPIC_CACHE_CONTROL` (the
Claude models) over the direct OpenRouter egress (`ArgusAIAgentConversation::usesAnthropicCacheControl()`) gets its
markers as `cache_control: {type: "ephemeral"}` on those text parts
(`convertPromptCacheBreakpointsToAnthropicCacheControl()`, at most four, Anthropic's limit). A turn whose first
Anthropic call offers `delegate` writes them with `ttl: "1h"` (`ArgusAIAgentConversation::buildAnthropicCacheControl()`,
`ArgusAIAgentConversation::$anthropicPromptCacheWriteTtl`, set by
`AIConversationModelCallsService::findAnthropicPromptCacheWriteTtlOfCall()`, switch
`AIConversationModelCallsService::ONE_HOUR_PROMPT_CACHE_FOR_WAITING_TURNS_SETTING`, default on): the wait for the runs
it starts outlasts the 5-minute default, and an expired prefix is written again in full; the write is priced at the
one-hour multiple. **One lifetime per turn:** the first call records its lifetime on its request snapshot
(`RequestSnapshot::$promptCacheWriteTtl`), every later call of the turn — chunks included — reads it there
(`AIConversationModelCallsService::findPromptCacheWriteTtlRecordedInCurrentTurn()`) and never switches. Measured with
a mid-turn switch (the earlier rule: one hour from the first call after a delegation wave started): that call read 0
tokens and wrote 80k, although the system and the tools were the same and the calls before had written 44.5k 49 s
earlier. On Chat Completions (so
`systemPromptSwap`) they sit as in the Chat Completions row above: three in the system content, one on the newest
stable message. On the Messages API under `conversationAppend` the loaded-skills segment is fixed, so the marker
before it is not needed: two in the system content (after the base prompt, at the end; with the picture anchor on, while a picture
rides the wire the base prompt's marker goes to the anchor, below) and two in the history — the
newest stable message and the one the previous call marked
(`addPromptCacheBreakpointToPreviousCallsMessagesWireMessage()`; Anthropic looks an entry up only about 20 blocks back
from a marker, and one step with many parallel calls adds more blocks than that). With the picture anchor off
(`retention.promptCacheAnchor` false) this layout holds whether pictures ride or not. Without markers a Claude
model caches nothing.

**The picture anchor — on by default since 3.31.3** (`AI.toolCallImageStore.retention.promptCacheAnchor`,
`AgentToolCallImageStoreSettings::$retentionPromptCacheAnchor`; `ArgusAIAgentConversation::addPromptCacheBreakpointsAtPictureAnchors()`).
Off, `AIConversationModelCallsService` names no anchor (`AgentModelInput::$promptCacheAnchorImageToolCallId` stays
null) and every wire carries the markers of a call without the anchor — the layout before the anchor, checked byte for
byte against bodies composed on that release (`PictureAnchorOffKeepsTheWireLayoutTest`). History of the default (off
until 3.31.2): over OpenRouter on
the Messages API, with the anchor on and no route of the host's own, every Claude call with a picture in the context
(Sonnet 5.5, Opus 5.6) failed with the upstream answer `authentication_error` / `invalid x-api-key`; text-only calls,
other models with pictures and the same build with the anchor off answered. With the console's
`--provider=anthropic` the anchored calls answered and the anchor did what it is for (the cut call read the history up
to the change, the next call wrote only its normal growth). The cause is not known: the Messages call already carries
`ArgusAIAgentConversation::ANTHROPIC_PROVIDER_PIN` (`only: ["anthropic"]`, no fallback), and `--provider` replaces that
pin with an `order` and also sends no carried thinking on its calls (`ArgusAIAgentConversation::hasConsoleProviderOrder()`),
so either difference may be the one that counts. A later measurement with the failed request's snapshot named the
upstream (Anthropic itself) and showed the anchor on an old system note (`[SIGNAL:plan]`) right after another marked
system note ("Tools added now"); with `--provider` that note was not on the wire and the anchor fell on the marked one.
Since 3.31.2 the anchor never lands on a system or developer note: it marks the newest tool result or owner message
with text before the oldest picture result
(`ArgusAIAgentConversation::addPromptCacheBreakpointToLastConversationTextMessageBefore()`; the other markers keep
`addPromptCacheBreakpointToLastTextMessageBefore()`). On the Messages API a note of the harness still carries the
role `user` there (flag `AgentMessagesRequestComposer::KEY_AS_SYSTEM_MESSAGE`, sent as a system message by the
composer; `[SIGNAL:plan]` also carries `AgentMessagesRequestComposer::KEY_CLEAR_AT`), so since 3.31.3 the anchor also
skips every entry with either key. Measured then over OpenRouter without a route of the host's own, anchor on: Sonnet
5.5 and Opus 5.6 with pictures answered, and a step cut read 41k–42k from the cache and wrote 4k — so the anchor is on
by default; no pinned provider route is needed for it. With the anchor on: while the image
retention cuts pictures in steps ([tool-picture-store.md](tool-picture-store.md), section 1.3), a step cut changes the
history at the oldest picture result on the wire, mid-turn, on any call. Without a marker near that place the cut call
read only the system markers: the entries before the picture were written long ago and expired 5 minutes (or 1 hour)
after their last read, and Anthropic finds an entry only about 20 blocks back from a marker. Measured (Opus 5.6, one
turn of 33 calls with many picture results, system and tools unchanged): one cut call read 329k of 381k, a later one
read 26k (the system) and wrote 390k. So every call marks the last tool result or owner message with text (never a
system or developer note, nor a note flagged as system message or with `clear_at`) before the oldest tool result whose pictures still ride (`ArgusAIAgentConversation::$pictureAnchorWirePosition`, from `AgentModelInput::$promptCacheAnchorImageToolCallId`): each call
reads that entry and keeps it alive. The call whose step cut takes pictures off the wire
(`ArgusAIAgentConversation::takesPicturesOffTheWireOnThisCall()`: the result the previous call anchored,
`ArgusAIAgentConversation::$previousCallsPictureAnchorWirePosition`
from `AgentModelInput::$previousCallsPromptCacheAnchorImageToolCallId`, lies before this call's oldest picture result)
marks the entry before the result the previous call anchored (the bytes before it are unchanged, the read reaches it)
and the entry before the new oldest result (written now, read by the calls after it). The previous call's anchor is
derived, not stored: the step cut follows from the candidates alone, so the cut over the picture results before the
newest row a call stamped with its usage (`AgentModelInput::findPreviousCallsInputEndMessageIndex()`) is the one that
call sent (`AgentModelInput::assignPromptCacheAnchorImageToolCallIds()`).

The slot budget with the anchor on (at most four, `ANTHROPIC_MAX_CACHE_MARKERS`; the converter keeps the first four in
message order, so a fifth would silently drop the newest stable marker):

| Call (Messages API, `conversationAppend`) | System content | History |
|---|---|---|
| no picture on the wire, or the anchor off | base prompt, end | newest stable, previous call's entry |
| pictures on the wire | end | newest stable, previous call's entry, picture anchor |
| the step cut takes pictures off the wire | end | newest stable, anchor the previous calls kept (read), new anchor (write) — the previous call's entry lies behind the change |
| the image retention retires pictures at a turn change | end | newest stable, entry before the retired result (read), new anchor |
| the reasoning cut moves | end | newest stable, the two cut markers — no picture anchor on this call (one skipped read does not expire the anchor's entry) |

**No marker on a note the provider clears (since 3.31.4).** Anthropic refuses `cache_control` on a turn-scoped
system message: the call fails with "cache_control is not permitted on a turn-scoped system message (clear_at:
'next_user_message')"; over OpenRouter the same refusal can surface as `authentication_error` / `invalid x-api-key`.
So no marker rule lands on a wire entry carrying `AgentMessagesRequestComposer::KEY_CLEAR_AT`
(`addPromptCacheBreakpointToLastTextMessageBefore()` skips it like the anchor does), and
`convertPromptCacheBreakpointsToAnthropicCacheControl()` never sets `cache_control` on such a message (a safety net for
any marker that still reaches one). Up to 3.31.3 the marker before a picture the image retention retires at a turn
change (the table's fourth row) could land on a `clear_at` note of the earlier turn, with the picture anchor on or
off: the first call of the turn failed in a conversation whose picture results outnumber `retention.newestImageResults`
across turns. Switching the anchor off does not avoid it there; update.

The anchor takes the base prompt's slot: the end-of-system marker still covers tools and system content, and under
append-only loading the system content changes only at a new epoch, where the history changes too. On Chat Completions
with Claude (the swap: three system markers) a call with an anchor leaves out the two inner system markers (end, newest
stable and up to two anchors). The split of the system parts never changes, only its markers.

On the Responses API (anchor on) the system markers are part of the cache key and never change, so the anchor takes the fourth
slot: a normal call marks the earlier of the reasoning anchor and the picture anchor (an entry before both survives a
change at either place); a cut call marks the anchor the previous calls kept (instead of the previous call's entry) and
the new one; a turn-change retirement keeps the reasoning anchor first. The Chat Completions wire with explicit
breakpoints has no free slot (three system markers and the stable message) and carries no anchor.

The thinking blocks after a removed picture are still dropped (`prefix_binding_mismatch`, section 5a): the anchor
keeps the cache read up to the change, not the thinking after it. Without the anchor a step cut call reads only up to
the markers before the change that are still alive (often only the system content) and writes the rest again; with the
anchor off the turn's cost estimate counts that rewrite on such a step (`AgentModelInput::isPictureStepCutDueOnNextCall()`,
loop skill › architecture-of-a-turn, section 7) — with it on (the default) the cut call writes only what follows the
anchor, which the estimate's step margin covers. What a host should measure on a long picture run (anchor on):
the tokens read from the cache on the calls whose snapshot names a `pictureLeftWire` (`app:agent:cache-diff`) — it should reach the
entry before the first changed result, not only the system prefix — and whether the anchor's write on the call after
a cut is billed (it lies inside the read prefix). The writes are booked at the default lifetime (5 min, 1.25x the input rate); the usage maps
OpenRouter's `prompt_tokens_details.cached_tokens` / `cache_write_tokens`. Anthropic caches tools before the system
content, so under the swap a skill load (new top-level tools) writes the whole prefix again; reordering the system
segments cannot keep the cache across a load. A model with `automaticPrefix` (Kimi K3.1 Pro) gets no markers.

The routing key (`AgentWireRequestParameters::$promptCacheKey`, sent as `prompt_cache_key`) is sent only together
with explicit markers (`ArgusAIAgentConversation::resolvePromptCacheKey()`). Its value comes from
`AgentSpacesService::findPromptCacheRoutingKeyOfConversation()`: one per agent space, the account's for a
conversation without a space.

## 3. Wire API and strategy

`AgentWireConfiguration::resolveFor()` decides, once per run, from the model, the run settings and the stamped retention
settings:

- **Wire API.** `RunSettings::$agentWireApi` if set, else the catalog's value, else `chatCompletions`. The catalog
  (`AIModel::getAgentWireApi()` in mgamadeus/ddd-ai) returns the value as written and checks nothing; the agent matches
  it against the forms it speaks (`AgentWireConfiguration::CATALOG_WIRE_APIS`: `chatCompletions`, `responses`,
  `messages`; `resolveWireApiOfCatalogValue()`), and a value it does not speak is Chat Completions with one warning
  per model and process — a catalog default never makes a model unusable. `responses` is allowed for an OpenAI model
  and `messages` (the Anthropic Messages API) for an Anthropic model, both over the direct OpenRouter egress only; a
  catalog value the egress cannot serve (the LiteLLM proxy, or a model a configured alternative to OpenRouter serves:
  `ArgusAIAgentConversation::targetsDirectOpenRouterEgress()` is false for it) is Chat Completions as well. Such a
  provider: skill `ddd-module-agents-specialist` › config-map.md (`agentEgress.php`).
  `RunSettings::AGENT_WIRE_API_RESPONSES_SERVER_STATE` is a test arm (OpenAI keeps the state,
  `AgentResponsesServerStateChain`) and never a catalog value. It calls OpenAI directly with the key in
  `AI_OPENAI_API_KEY` (`ArgusAIAgentConversation::OPENAI_DIRECT_API_KEY_ENV_NAME`, the one name of every direct OpenAI
  caller) and fails loud without it.
- **Skill-loading strategy.** `systemPromptSwap` (a load changes the catalog lines of the loaded skills in the
  SKILL_CATALOG segment, the LOADED_SKILLS segment and the top-level tools) or `conversationAppend` (Responses and
  Messages, `RunSettings::isAppendOnlyCapableAgentWireApi()`).
- **Rejections** carry a reason instead of a silent switch: `REJECTION_CONVERSATION_APPEND_NEEDS_RESPONSES`,
  `REJECTION_RESPONSES_NEEDS_OPENAI_MODEL`, `REJECTION_RESPONSES_NEEDS_DIRECT_OPENROUTER`,
  `REJECTION_MESSAGES_NEEDS_ANTHROPIC_MODEL`, `REJECTION_MESSAGES_NEEDS_DIRECT_OPENROUTER`,
  `REJECTION_SERVER_STATE_NEEDS_CONVERSATION_APPEND`, `REJECTION_SERVER_STATE_WITH_STATE_NOTES`. They apply to a
  value the conversation's row names; a catalog value falls back as described above.

All API bodies are composed from one API-neutral `AgentWireRequestParameters`: `AgentChatCompletionsRequestComposer`,
`AgentResponsesRequestComposer` (`AgentResponsesInputItems` maps the same messages: system → one `developer`
message, `function_call` / `function_call_output`, `input_image`, the appended `additional_tools` items) or
`AgentMessagesRequestComposer` (section 5a).

The strategy is stamped at creation (`ContextRetentionSettings::buildForNewConversation()`): the global default
`conversationAppend` becomes `systemPromptSwap` when the new conversation's model speaks Chat Completions.

- A strategy the start request names (`RunSettings::$requestedSkillLoadingStrategy`) is kept, and refused on Chat
  Completions: the start answers a bad request with `REJECTION_CONVERSATION_APPEND_NEEDS_RESPONSES`.
- A purpose's wire profile (its `contextRetention:` choices and run settings) that the model cannot run is NOT
  refused: the purposed start drops it (`AIConversationPurposeRunsService`), starts with the purpose's other knobs
  (`AIConversationPurpose::buildContextRetentionSettingsForConversationWithoutAgentWireProfile()`) and the wire-API
  default — the swap on Chat Completions. The developer sees it in the trace line `purpose.agentWireProfile.fellBack`
  (purpose, model, reason) and in `AIConversationPurposeStartSettings::$agentWireProfileRejectionReason`.
- A stored conversation without a stamped strategy or delivery is stamped at its first run start
  (`AIConversationsService::stampCreationSettingsOfUnstampedConversation()`): one that already made a model call gets
  `systemPromptSwap` and `everyCall` (the shape its history already has), one without a model call its stored value or
  the current default for its wire API. A later change of the default never moves a running conversation.
- A model picked mid-conversation that speaks only Chat Completions moves a `conversationAppend` conversation that
  already made a model call to `systemPromptSwap` at the next run start
  (`AIConversationsService::switchToSystemPromptSwapForChatCompletionsModel()`, trace
  `conversation.skillLoadingStrategy.switchedForChatCompletionsModel`) — the one change of the stamp, and one-way: the
  swap runs on both wire APIs. A strategy named at the creation of a Chat Completions conversation is still refused.
- The console chat stamps a new conversation from the model it runs on (`--model`, `--tier`;
  `AgentConsoleChatScopeTrait::$modelNameOfNewConversation`), not from the agentic default.

**Where the combination is checked.** At creation (a bad request, nothing stored); at every run start
(`AIConversationAgentService` fails the run with an error row and the owner report of a service error); when an
override of the run settings is applied (`AIConversationsService::applyAdminRunSettingsOverride()`, a bad request); and
in a model call made outside a run (`AIConversationModelCallsService::performModelCall()` throws
`AIModelCallFailedException`).

**The Messages answer.** `AgentMessagesResponse` reads it (`type: "message"`): the text, the `tool_use` blocks in the
Chat Completions shape, the content blocks verbatim (stored for the replay), the usage (the booked input is the
uncached remainder plus the tokens read from and written to the cache; `output_tokens_details.thinking_tokens`) and
`input_transformations` — the thinking blocks the provider dropped from the REQUEST. An answer without text and
without a call (a `refusal` stop, a cut at `max_tokens` inside the thinking) fails the call with the outcome
`messagesAnswerUnusable`. The readers live in this package: ddd-ai's language-model trait asks three hooks
(`isAnswerObjectWithoutEnvelope()`, `extractAnswerText()`, `extractAnswerUsage()`) which
`ArgusAIAgentConversation` overrides for this answer shape. A Messages body carries no service tier, so none is noted
for the call and no tier multiplier enters its booking.

**The Responses answer.** `AgentResponsesResponse` reads the answer: the calls in the Chat Completions shape, the
reasoning items and the usage including the tokens written to the cache (`AgentResponsesUsage`). An answer the provider refused or cut off (status
incomplete) that carries neither text nor a call fails the call on the provider-error path with the outcome
`responsesAnswerUnusable` (the error row, the report, the failed run), never as an empty answer the loop would treat
as a stall.

## 4. Append-only loading and prefix epochs

Under `conversationAppend` (`AIConversation::buildPrefixEpoch()` → `AgentPrefixEpoch`):

- **Epoch start**: index 0, or the first raw row after the compaction cover's edge, or the state epoch's start when
  that is later. Its **base set** is the capability set at that start; the system content renders the base set with
  the variants of the epoch's first call; the top-level `tools` are the meta tools plus the base set's tools.
- **Each call** (`AgentAppendOnlyCall`) re-renders, at the recorded positions, what earlier calls of the epoch appended
  (read from `RequestSnapshot::$appendedSkillNames`, `$appendedToolNames`, `$appendedSituationChange`, anchored at
  `$appendedAfterMessageIndex`) and appends what is new: skills loaded since (their instructions as a `developer`
  message), joining tools (an `additional_tools` item) and a `# Situation` entry for a variant change.
- **A preload looks like the model's own load.** Skills the platform loaded before the turn's first model call
  (decision model, plan item, structural — any `LoadedCapability::$source` but `model`) are appended behind a
  `load_skills` call and its result (`call_preload_<row index>`, `AIConversationMessage::LOAD_SKILLS_RESULT_LOADED`),
  recorded in `RequestSnapshot::$appendedPreloadLoadCallSkillNames` and re-rendered at the same position. Shown only as
  instructions, the preloaded skill was loaded again by the model as its first call; its own load it never repeats.
  The decision model's preload on row 0 is no part of the first epoch's base set
  (`LoadedCapabilities::withoutSkillsLoadedBySource()`): call 0 appends it in that shape too, and the base prefix (prompt
  + base tools) is the same for every new conversation, whatever the preload picked. A structural or plan-item load on
  row 0 stays in the base set (the same per purpose, cached across conversations).
- **Conditional meta tools** (`AgentAppendOnlyCall::CONDITIONAL_META_TOOL_NAMES`) join once where their condition
  first holds and stay; a cold epoch carries them top-level (`AgentPrefixEpoch::$carriedConditionalMetaToolNames`).
- **Reachable tool set top-level.** When the estimated schemas of every tool the purpose may reach fit
  `appendOnlyReachableToolSetCeilingTokens` (55000), `AgentAppendOnlyToolSet::TOP_LEVEL_REACHABLE_TOOLS` offers them
  all from the epoch start; a skill load then appends text only, and a call of a tool whose skill is not loaded is
  refused with "load the skill first". Above the ceiling each load appends an `additional_tools` item.
- **Situation epochs.** With `rebuildEpochOnSituationChange = true` the system content carries the situation-dependent
  sections; a situation change (`AgentPrefixEpoch::isStartedAnewBySituationOf()`) starts a new epoch whose system
  content carries every skill loaded so far, at the cost of one cache miss after the base prompt. With `false` a
  change appends a `# Situation` entry instead.
- **Nothing unloads** inside an epoch; a step that narrows its offer (`AgentStepToolRestriction`) keeps the whole list
  on the wire and the dispatch refuses a held-back tool; a step left without any tool sends `tool_choice: none`, which
  keeps the cached prefix. The package never sends allowed_tools: that list renders into the prompt.
- **Base set before the first raw row** is read from the stored chain
  (`AIConversationMessagesService::findLoadedCapabilitiesBeforeIndex()`), memoized per run and start index.
- **No repeats.** A recorded appended item never repeats a skill or a tool the epoch's base set or top-level tools
  already carry (possible when a compaction edge falls between a load row and the call that recorded it).
- **A discarded step keeps its record.** When a step's response is discarded (a stall, a bounce, a retry, a
  budget-closing stall, the injection re-drive), the signal row that carries its usage carries the call's slim
  snapshot too (`RequestSnapshot::buildRecordForRowOfDiscardedResponse()`, no debug payload), so later calls place its
  appended items where it sent them.

The appended items are wire items recorded on request snapshots, never rows: the loop's newest-row checks and the
compaction summarizer never see them.

## 5. Reasoning carry-over

`AgentWireConfiguration::$previousReasoningCarryOver` (resolved from `RunSettings`): `all`, `currentTurn`, `capped`,
`off`. Order: the conversation's row, else the model's catalog value (`agenticUseCase.previousReasoning.carryOver`,
the value object `AIModelPreviousReasoningCarryOver` on `AIModelAgenticUseCaseConfig::$previousReasoning` in
mgamadeus/ddd-ai, read with `AIModel::getAgenticPreviousReasoningCarryOver($wireApi)` for the wire the run resolved —
the run settings' row, else the catalog's wire after any fallback — so a value under
`agenticUseCase.previousReasoningByWireApi.<wire API>` replaces the model-wide one on that wire, for the mode and the
numbers of the cut; host-overridable in `config/app/AI/models.php`; applied on the Responses API, on Messages and on Chat Completions over the direct OpenRouter
egress only, where `reasoning_details` reach the provider; a model a configured alternative to OpenRouter serves never
carries reasoning), else the per-API default: `capped` on Responses and on
Messages, `off` on Chat Completions; always `off` on the server-state arm. Catalog values: Kimi K3.1 Pro `currentTurn`
(it keeps its verdicts — what it saw on pictures — in its reasoning, so without its own items it re-read the same
pictures until the repeat guard stopped it); GPT-6 Luna and GPT-6.2 Sol `capped` at 1,000 (the more of its own earlier
reasoning Luna sees, the more it reasons per call and the slower it answers); Claude Opus 5.5 `all` (Opus 5.6 takes the same value, not measured yet; with its thinking
replayed it thinks less per call, the replay is read from the cache, and a cut rewrites the cache from the first removed
step).

**The numbers of the cut, each resolved on its own** (`AgentWireConfiguration::resolveFor()`): 1. the conversation's
row (`RunSettings::$previousReasoningCapTokens`, `…KeptTokensAtCut`, `…KeptStepsAtCut`, `…HeadroomTokensAfterCut`, each
with its `…SetByAccountId` / `…SetAt`); 2. the model's catalog value (`agenticUseCase.previousReasoning.capTokens`,
`keptTokensAtCut`, `keptStepsAtCut`, `headroomTokensAfterCut`); 3. `AI.contextRetention.<key>ByAgentWireApi[<wire API>]`;
4. `AI.contextRetention.<key>`; 5. the built-in default (cap 4,000, min 0, 2 steps, headroom 0 — the rule before the
three cut settings existed). A model that sets only `capTokens` keeps the other three from the config.

**Only the producing model gets its items back.** `RequestSnapshot::holdsWireReasoningItemsFor($wireApi, $modelName)`
compares the stored `RequestSnapshot::$modelName` with the model of the current call — a conversation can switch models
mid-way (`aiModelNameOverride`). Items stored without a model name go back only on the Responses API (encrypted items
are model-bound and a refused item repeats the call without carried items); on Chat Completions they are dropped. The
`capped` cut sums only the items the call would send. Whether a different host of the same model (OpenRouter order
rotation on a retry) accepts carried items is not documented by OpenRouter; plain `reasoning.text` items are expected to
pass, and a refusal naming `CARRIED_REASONING_REJECTION_ERROR_TEXTS` repeats the call without them. Under `capped`,
`AgentPreviousReasoningCut` keeps the previous steps' reasoning items until their sum exceeds the threshold, then drops
the older steps' items in one block and records the cut index (`RequestSnapshot::$previousReasoningCutFromMessageIndex`):
a sawtooth with a stable prefix between two crossings. The threshold is max (the cap) or, after an earlier cut, the
reasoning that cut kept plus the headroom when that is larger: `max(capTokens, keptAtLastCut + headroomTokensAfterCut)`.
At a cut, whole steps are kept walking back from the newest one until at least `keptTokensAtCut` reasoning tokens (min)
and at least `keptStepsAtCut` steps; a step is never split, and a min that keeps every step cuts nothing. Worked example
(cap 4,000, min 1,500, 2 steps, headroom 1,000): steps of 600, 900, 700, 1,200, 800 → 4,200 > 4,000 → 800 + 1,200 =
2,000 ≥ 1,500 with two steps → the cut keeps the last two steps (2,000). The next cut fires above max(4,000, 2,000 +
1,000) = 4,000. With a min of 3,500 the cut would keep 800 + 1,200 + 700 + 900 = 3,600 and the next cut would wait until
max(4,000, 4,600) = 4,600 — without the headroom a large kept block is cut again one step later.

**The cache markers of a cut call.** A call that moves the cut (`AgentPreviousReasoningCut::$movedOnThisCall`) changes the
history from the first step it cuts on, so the entry the previous call wrote is not read. Such a call
(`ArgusAIAgentConversation::addPromptCacheBreakpointsAtPreviousReasoningCut()`, both wire APIs) marks the last text entry
before the earlier cut (`$previousReasoningAnchorCutWirePosition`: the cut call before wrote the cache there, and the
history up to it is unchanged, because the steps below a cut never send their reasoning again) and the last text entry
before the new cut (`$previousReasoningNewCutWirePosition`: written now, read by the next cut call); the previous-call
marker and the system markers after the base prompt and before the loaded skills give up their slots (end of the system
content, the stable message and the two cut markers: four). The system parts keep their split: a cut call leaves out only
their markers on the Messages API (`buildSystemContentPartsWithPromptCacheBreakpoints(…, $marksInnerParts: false)`); a merged part changes
the block structure before every later entry — the call after the cut read only the system prefix, and on the Messages
API every kept thinking block was dropped (`prefix_binding_mismatch`). `PreviousReasoningCutRequestPrefixTest` composes
three calls around a cut on both wires and checks that the bodies, without markers, repeat byte for byte up to the
earlier cut and up to the cut call's last marker. On Responses the markers skip assistant entries like the other wire
markers.

**The first cut.** The first cut of a conversation, and the first after a compaction whose cover hides the recording
rows, has no earlier cut on the wire: the anchor is 0 (the calls before recorded "no cut") or none, and
`$previousReasoningAnchorCutWirePosition` stays null. Its read marker then goes before the oldest step the cut drops
(`AgentPreviousReasoningCut::$oldestCutStepMarkerMessageIndex`: the oldest step at or above the anchor that holds items
of the call's wire API; `$previousReasoningOldestCutStepWirePosition` on the wire). No step below it sent items on any
call, so the history before it is exactly what the call that produced that step sent — and that call marked its last
entry there, as every call marks its newest stable entry. The position is counted after the appended items of an
append-only epoch placed before the step's row: the producing call appended them at the end of its stable history and
marked the last of them (the rule of `addPromptCacheBreakpointToPreviousCallsWireMessage()`). The slot is free on both
wires (the anchor marker is missing), so the call still carries at most four markers. Measured before the change (one
Responses conversation, a cut on call 10): without the marker the cut call read only the base prompt (11,490 tokens),
while the call that produced the oldest carried step had written an entry at 21,196 tokens that was still unchanged.
`PreviousReasoningCutRequestPrefixTest` checks on both wires that the first cut's first history marker sits on the
entry the producing call marked last and that both bodies repeat byte for byte up to it, and over the stored rows that
the position counts an appended developer item. A cut in a later turn reads that entry only while nothing before the
step changed in between (the tool-result clearing at a turn change rewrites older results); the anchor of every later
cut is unaffected. `app:agent:cache-diff` names a call whose cut moved `reasoningCutMoved`.

**The system markers never change on the Responses API.** There the markers inside the multi-part system item are part
of the provider's cache key (markers on separate items are not): two calls whose system text and split were the same
and whose system markers differed did not share an entry, so the call after each cut call read only the system prefix.
The system item therefore carries ONE marker on every call, on the base prompt, never on its end. Normal call: the base
prompt, the newest stable message, the previous call's message and, while a reasoning cut is recorded, the entry before
that cut (four: the cut call that set it wrote there, so a call whose other markers find nothing still reads up to the
cut instead of only the base prompt; while a picture rides the wire the fourth is the earlier of that entry and the
picture anchor, section 2). The previous call's message is the last text entry before the newest row a call
stamped with its usage (`ArgusAIAgentConversation::$previousCallsStampedRowWirePosition`), not before the newest
assistant entry: after a discarded step (a task-plan bounce) the stamped row is the signal row and the discarded
answer is not on the wire; the newest assistant entry was an older step, and every call after a bounce read only the
base prompt. Cut call: the base prompt, the entry before
the earlier cut, the entry before the new cut and the newest stable message (four). Cost: a change right behind the
system content (a compaction summary, a changed variant) reads only the base prompt (about 12k tokens of a typical
system prefix) instead of the whole system content. On the Messages API `cache_control` is not part of the cache key
(the call after a cut reads its whole history), so it stays as it is: a cut call there leaves out the inner system
markers.

Without the cut markers every cut call read only the system prefix (measured on Luna: 23 cut calls in
196, each reading exactly the system prefix). On the Messages API the entry lives 5 minutes from its last read; a gap of
more than that between two cut calls reads the system prefix only, as before. A step's reasoning size is the provider's count (`RequestSnapshot::$wireReasoningTokens`),
else an estimate from the items' JSON (`AgentPreviousReasoningCut::ESTIMATED_REASONING_ITEMS_JSON_OVERHEAD_BYTES`,
1,600 bytes, plus `ESTIMATED_REASONING_ITEMS_JSON_BYTES_PER_TOKEN`, 13 bytes per token);
`RequestSnapshot::$previousReasoningSentTokens` is the carried size of the call. A provider error naming one of `AgentWireConfiguration::CARRIED_REASONING_REJECTION_ERROR_TEXTS`
makes the call retry without carried items (`withoutPreviousReasoningCarryOver()`).

**Why the cap is 4000.** The cut keeps the two newest steps, so the cap must sit well above two steps' reasoning, or
every further step moves the cut and the cached prefix ends at the first dropped item. At medium effort a planning step
reasons for 300–900 tokens: with a cap of 1000 (the shipped value before 0.1.3) the cut moved on 8 of 11 call pairs of
one planning turn, each a partial miss back to the moved item. At 4000 the two kept steps restart the block at about
0.6–1.8k, and a cut is followed by several steps with a stable prefix; only steps above 2,000 reasoning tokens each
cut on every call. Measured on a Responses wire with explicit breakpoints over a six-turn conversation (13–16 calls,
two runs each):

| Carry-over | Cached share | Seconds per model call |
|---|---|---|
| `capped`, 1000 | 95.5 % / 94.7 % | 2.05 / 1.88 |
| `capped`, 4000 | 95.8 % / 94.4 % | 2.06 / 2.54 |
| `all` | 95.9 % / 96.0 % | 1.89 / 1.95 |

`all` drops nothing and has the best cached share, but carries every step's items for the whole conversation (the
input grows with it); `capped` at 4000 bounds the carried block. The latency differences are inside the run-to-run
noise: a call's duration follows its output tokens (about 1.35 s plus 0.49 s per 100 output tokens), not its uncached
input, so the cap is a cache and cost lever, not a latency one. A host that wants `all` sets it per conversation
(`RunSettings::$previousReasoningCarryOver`, a purpose's `runSettings`); a host that wants another cap sets
`previousReasoningCapTokens`.

**A cap per wire API.** `previousReasoningCapTokensByAgentWireApi` (`AI.contextRetention`, keyed by the wire API:
`responses`, `messages`) gives one wire API its own cap; a wire API without an entry takes `previousReasoningCapTokens`,
a conversation's `RunSettings::$previousReasoningCapTokens` and the model's `agenticUseCase.previousReasoning.capTokens`
win over both. The package ships no entry (every wire API at 4000). The same `…ByAgentWireApi` shape exists for
`previousReasoningKeptTokensAtCut`, `previousReasoningKeptStepsAtCut` and `previousReasoningHeadroomTokensAfterCut`. The reason to set one: on the Messages API a cut drops thinking blocks from the cached history, so the next call
writes that history to the cache again, while the blocks below the cap cost little to keep — in a measured
conversation the carried thinking stayed under 3,000 tokens after nine calls, so a cut there costs far more than it
saves. On the Responses API the cut is what bounds the input and stays wanted.

## 5a. The Messages API: thinking blocks and the frozen part

On the Anthropic Messages API a thinking block is signed and bound to the prefix that produced it: the system prompt,
the tool set and every message before the block. A request that changed anything before a block loses that block and
every later one. The request always asks for `thinking.block_binding.prefix_mismatch_behavior: drop_block`
(`AgentMessagesRequestComposer::THINKING`), so the provider drops instead of refusing, and names each drop in the
answer's `input_transformations` (reasons `prefix_binding_mismatch`, `model_binding_mismatch`). Valid changes: appended
messages, appended `role: "system"` messages, a `clear_at` note left in place, tools declared `defer_loading`, moved
cache markers, and removing the thinking of a LEADING run of steps (each block is chained to the one before it; only a
removal from the middle breaks).

The harness edits history on purpose (the notes at the end of each call, cleared tool results, shortened arguments),
so the history of a call has two parts, decided by `AgentMessagesWireReplay::decideFor()`:

| Part | Rendering |
|---|---|
| Below `frozenFromMessageIndex` | as on every other wire API: every edit applies, no thinking block rides |
| At or above it (frozen) | the assistant message is the content the provider returned (`RequestSnapshot::$wireReasoningItemsJson` with `wireReasoningApi = messages`), tool results in full, call arguments unshortened, an owner message with the cue it was sent with, and the notes of each call re-sent where they were sent (`RequestSnapshot::$messagesWireTailJson`) |

Thinking rides from `thinkingFromMessageIndex` on, never below the frozen part:

| Carry-over | Frozen floor | Thinking floor |
|---|---|---|
| `off` | none | none |
| `currentTurn` | the newest turn initiator | the same |
| `all` | the floor the newest earlier call recorded (`RequestSnapshot::$messagesWireFrozenFromMessageIndex`), else the newest turn initiator | the same |
| `capped` (the default) | as `all` | the cut of `AgentPreviousReasoningCut`: the newest steps whose thinking fits the cap, never below the frozen floor |

**After a drop.** The answer names each dropped block by its place (`messages.<position>.content.<block>`). The egress
knows the step of every assistant message it sent (`AgentMessagesConversation::$stepMarkerMessageIndexesByMessagePosition`)
and records the steps of the dropped blocks on the call's snapshot
(`RequestSnapshot::$messagesWireDroppedThinkingStepIndexes`). From the next call on exactly those steps go out
without their thinking (`AgentMessagesWireReplay::$droppedThinkingStepMessageIndexes`); every other step keeps its
blocks and the thinking floor stays. That is the request the provider read and cached. Probed on Opus 5.5: the next
call reads the whole cache and reports no drop, the blocks before the changed place and the reporting call's own
block stay valid (live, after a picture left at a turn end: the call after the drop read 66k of 68k cached tokens,
the last 2k behind a final answer whose thinking was dropped were written again). Sending the dropped blocks again also keeps the cache, but every call reports them again; removing
the thinking of ALL earlier steps rewrites the cache of the whole history (this was the behaviour of 0.2.0). A call
that reported a drop without the steps (a row of 0.2.0, or a path that names no step) lifts the thinking floor to its
own step. Under `capped` the dropped steps do not count against the cap. A stored answer is sent
verbatim only when its `tool_use` ids equal the call ids of the step's rows; otherwise the step is rendered from the
rows, without thinking. Stored content of any Anthropic model is sent to the model of the call: the provider drops the
blocks that model cannot read and reports it (`model_binding_mismatch`).

**Pictures.** A picture inside a tool result of the frozen part is sent again unchanged and breaks nothing. The
picture cap (`ContextRetentionSettings::getMaxToolCallImagesOnWire()`; with the image retention on, its ceiling
`maxPicturesOnWire`) is NOT suspended in the frozen part: when a newer picture pushes an older one off the wire, that
result changes, the provider drops every thinking block after it
(`prefix_binding_mismatch`, probed) and those steps go on without their thinking. The same happens when a picture
that is not durable leaves at the end of its worker invocation (a turn end, a worker chunk): the first call of the
next invocation sends the "no longer on the wire" marker in its place. Seen live: a page picture viewed in turn 1,
turn 2's first call lost the cache from that result on and three thinking blocks after it. One drop per picture that
leaves; the cache before the picture and the thinking before it stay. Since 0.3.7 a picture without a store of its
own is kept by the package (`ToolCallImageReference::SOURCE_STORE_SPOOL`; since 0.3.12 the picture store
`AgentToolCallImageStoreService`, settings `AI.toolCallImageStore`): every later call re-reads the same bytes (L1 →
L2 → L3), so the result stays byte-identical across the worker boundary and the drop above is gone. It still happens
where no tier reaches the next process: only APCu (L2 skipped as process-local, no object store), the L2 TTL ran out
without an object store, or the picture cap pushes the picture off. Both conditions are reported once per process in
the issues log ([tool-picture-store.md](tool-picture-store.md)). With the image retention on, the ceiling cuts in steps
(above `maxPicturesOnWire` the oldest results leave until `picturesAfterCut` remain,
`AgentModelInput::selectToolCallImagesForWireCuttingInSteps()`): such a drop happens once per step, not on every call
past the ceiling. With the picture anchor on (the default, section 2, "The picture anchor") the cut call still reads the
cache up to the first changed result: every call anchors a marker before the oldest picture result on the wire, and the
cut call reads the anchor the calls before it kept alive; off, the cut call reads only what the markers
before the change still hold. Either way the thinking after the change is dropped as described here. The image retention moves its turn cut only at a turn
change; the call that moves it changes the history at the first retired result and therefore marks the cache on the
last text entry before it, on both wires, instead of on the previous call's entry (which lies behind the change):
the calls of the new turn then read the prefix up to there. A tool may also return its own durable
references (`ToolCallImageStore`). `app:agent:cache-diff` names such a change `pictureLeftWire` (a tool result that
sent pictures on the previous call and sends fewer now) and any other rewrite of a tool result `toolResultRewrite` —
on the Messages API a tool result sits in a user message, which is not an owner-message rewrite.

**Notes of a call.** The volatile tail (signals, the plan, the time) goes out as ONE `role: "system"` message with
`clear_at: next_user_message` after the whole history: the model sees it on this call, later calls send it again at the
same place and the provider hides it. A tool result's user message counts as the next user message. The API accepts
such a note only after a user turn and before an assistant turn or at the end; a note placed elsewhere (after an
assistant message) goes out without `clear_at` and stays visible
(`AgentMessagesRequestComposer::withClearAtOnlyWhereTheApiAcceptsIt()`). A note with `clear_at` never carries a
cache marker: Anthropic refuses `cache_control` on a turn-scoped system message (section 2, "No marker on a note the
provider clears").

**Skill loads.** The instructions a load appends go out as a `role: "system"` message at that place, its tools as
`tool_addition` blocks; the tools are declared top-level with `defer_loading: true`, which changes neither the tool
set a block is bound to nor the tools hash of the snapshot (`RequestSnapshot::withoutDeferredTools()`,
`recordAppendedToolsHashOfDeferredTools()`).

**Request shape.** Headers `anthropic-version` and the betas of `AgentMessagesRequestComposer::BETAS`; `thinking:
adaptive`; `output_config.effort` from the step's effort (a change between two calls — a skill's `minReasoningEffort` after its load, a plan item's minimum — invalidates the cached messages once; tools and system stay cached); `max_tokens` from the catalog's maximum output; no
temperature; a forced tool choice goes out as `auto` plus the `[SIGNAL:tool-expected]` line where the catalog says so.

**Provider pin.** A Messages call is pinned to Anthropic (`ArgusAIAgentConversation::ANTHROPIC_PROVIDER_PIN`: `only`,
no fallback): the signatures are valid on the host that minted them and the cache is per provider. Nothing automatic
leaves the pin. A host adds its own route per model with `providerFilters` (`config/app/AI/models.php`, merged into the
same `provider` block); a failed call's ERROR row names the upstream provider the router's error answer names
(`ModelResponse::$upstreamProviderName`). An operator's console provider order (`forceProviderOrder()`, `hasConsoleProviderOrder()`) is itself a
pin for one process and replaces it; the egress then sends no carried reasoning on that call (the same holds for the
OpenAI pin of a call that carries reasoning items).

**Refusals.** A provider error naming one of `CARRIED_REASONING_REJECTION_ERROR_TEXTS` (a thinking block refused in
spite of `drop_block`) repeats the call once without carried thinking. Dropped blocks are recorded on the snapshot
(`RequestSnapshot::$inputTransformations`) and as the trace event `turn.modelCall.inputTransformations`.

## 6. The cached base prompt

`AgentBaseSystemPromptCacheService::resolveBaseSystemPrompt()` keeps the composed base prompt in the cache so a turn
rarely builds it on its critical path. Expiry `BASE_SYSTEM_PROMPT_TTL_SECONDS` (one hour) on both paths.

**`onceWhenChanged` (the package default).** The base prompt is a template without the space's data
(`resolveBaseSystemPromptTemplate()`). Its key (`buildTemplateCacheKey()`): account, space id, plan-dynamics mode, the
account's inputs version, the prompt-files fingerprint, the product name and `TEMPLATE_BUILD_FORMAT_VERSION`. The
space's context text is cached under its own key (`buildAgentSpaceContextCacheKey()`: space, the space's inputs
version, the fingerprint of its unversioned inputs) and resolved once per run (`resolveStateDeliveryBaseValues()`).
A miss builds at once; nothing waits.

**`everyCall`.** The whole prompt, space data and addressing included, under `buildCacheKey()`: account, space,
plan-dynamics mode, the inputs versions of space and account, the fingerprint of the inputs no typed write bumps
(`buildPromptInputsFingerprint()`), the prompt files and `BUILD_FORMAT_VERSION`. A worker that misses while a warm-up
of the same key runs polls for its result every `WAIT_FOR_WARM_POLL_MILLISECONDS` (50) while the warm marker exists,
at most `WAIT_FOR_WARM_MAX_MILLISECONDS` (the marker's lifetime, `WARM_MARKER_TTL_SECONDS` = 5), then builds itself.
The warm-up sets the marker (key plus `WARM_MARKER_SUFFIX`) with its own token, builds, and writes the result only
while the marker still holds that token; a younger warm-up of the same key replaces the marker, the older one then
writes nothing. Marker check and write, and marker check and delete, are one atomic cache step each.

On both paths:

- **Inputs versions.** A version is a random token per space or per account under `INPUTS_VERSION_KEY_PREFIX`, kept
  `INPUTS_VERSION_TTL_SECONDS` (one month); a missing token is created anew, never read as an old one, so a prompt
  cached under a token is always younger than it (`findInputsVersion()`).
- **Bumps.** `bumpInputsVersionOfAgentSpace()` / `bumpInputsVersionForAccountId()` write a new token, so the next run
  builds fresh. While a database transaction is open the bump is held on the service and written when the transaction
  ends (`AgentBaseSystemPromptTransactionEndListener` on commit and rollback; a rollback renews too, an outer
  transaction level still open defers it further): a reader that took the new token before the commit would cache the
  old rows under it.
- **The host's builders read fresh.** A bump changes only the key. The text stored under the new key is whatever the
  host's builder returns on the first read after it. A builder that takes its values from an object the process
  loaded before the write (the entity a conversation's space holds, a settings object filled once per process)
  returns the old text, and the old text is then cached under the new token for `BASE_SYSTEM_PROMPT_TTL_SECONDS`.
  How it shows: a write tool ran, the token changed, the prompt text did not, and no change note of the state
  delivery names the written field. Inside the builder, read the records past the entity registry.
- **Warm-up after the response.** `queueBaseSystemPromptWarmAfterResponse()` (called by the chat controller) remembers
  the conversation on the service instance of the request; `warmQueuedBaseSystemPrompts()` builds every queued entry
  that is not cached yet. Under `onceWhenChanged` the warm-up builds the template and the space's context text, without
  a marker.
- A conversation without an id is built uncached every time; a failed key build falls back to building.
- A private conversation (private-conversations.md) is built uncached every time too: base prompt, template and the
  space's context text are composed per turn and never written to the cache, which holds plain text; the warm-up
  skips it. A failed check of the mark counts as private. The provider-side cache markers and the routing key are unchanged
  for it; a host builder whose text differs from build to build moves its prefix every turn.
- The package calls neither the bumps nor the warm-up runner: both are host duties, described in the entry skill
  `ddd-module-agents-specialist`.

## 7. What breaks the cache

| Cause | Where it hits | What contains it |
|---|---|---|
| A skill load or unload under the swap | tools, the SKILL_CATALOG lines of the skills it loads or unloads (in the part before the loaded skills, so from the catalog on) and LOADED_SKILLS | append-only loading; skill-granular unloading once per owner turn |
| A changed base-prompt input (space text, addressing) | from the base prompt on | state epochs: one note instead (`onceWhenChanged`) |
| A compaction round | the COMPACTION_SUMMARY and the history after it | deliberate; batched by the compaction trigger |
| A new prefix epoch (cover, situation, cold state epoch) | from the base prompt or the skills on | one miss per epoch |
| A deploy that edits a prompt file or a skill file | the base prompt or the item rendering it | one miss |
| A tool result stubbed later | the history from that row | the turn window and the token budget move once per owner turn (the budget walks only the earlier turns); the running turn changes once per batch (`AIConversation::findRunningTurnBatchStubbedIndexes()`) |
| A tiny result stubbed to a longer stub | that row | `ToolCall::MIN_RESULT_CHARS_TO_STUB` |
| An older `update_task_plan` call's arguments stubbed (`{"superseded":true}`) | the history from that call | only calls of earlier turns, once at the turn boundary; the running turn's plan calls keep their arguments |
| A finished bulk call of an earlier turn compacted (`MCPToolCompactedAfterTurn`: the picture tools, reason `AgentImageGenerationMCPPackage::COMPACTED_AFTER_TURN_REASON`; arguments `{"compacted":true}`, the result `ToolCall::buildCompactedResultLine()` — the tool and up to `ToolCall::COMPACTED_RESULT_MAX_REFERENCES` file references) | the history from that call, once | only calls before the current turn's initiator (`ArgusAIAgentConversation::findCompactedBulkCallObjectIds()`), never the frozen Messages-API part; `app:agent:cache-diff` names it `PromptCacheDiffReport::CAUSE_BULK_CALL_COMPACTED` |
| Carried reasoning items dropped by the `capped` cut | the history from the first dropped item | the cap (4000) well above the two kept steps; `all` drops none |
| Messages API: the frozen floor moves up at a turn start (`currentTurn`) or the thinking floor moves (`capped`) | the history from the first step that returns to the plain rendering or loses its thinking | `all` and `capped` keep the recorded frozen floor across turns |
| Messages API: an edit inside the frozen part (a picture leaving under the picture cap or at the end of its worker invocation; anything else should not happen) | the history from the edit on, once; the provider drops the thinking after it and reports it, and those steps go on without thinking | the frozen rendering; durable pictures; `app:agent:cache-diff` and `inspect --snapshots` name the drop |
| A picture leaving the image cap | that result | the cap keeps the newest pictures |
| Messages API: a signal that landed while a model call ran (a sub-agent run end, written by another process at the next free index — between the rows of the running step or after them) | a process that loads the rows later (a resumed or continued turn) rendered it at its own index and split the step whose call rows it sits between: the history changed from that step on, every call after read only the system prefix and lost the thinking blocks | the hand-over writes ONE replay row at the tail and marks the originals it replayed `AIConversationMessage::STATUS_REPLAYED` (`AIConversationMessagesService::markSignalsHandedOverByAReplayRow()`); the wire skips them (`AIConversationMessage::isSignalHandedOverByAReplayRow()`), so a reload renders what the loop sent. Rows written before the fix stay COMPLETED. A signal is replayed exactly once: one that a replay row above it already carries (`AIConversationMessagesService::findSignalIdsAlreadyCarriedByAReplayRow()`) is marked read without a second replay row. The release path's replay (ends that landed during the turn's last call, e.g. the call of an interim owner reply) marks its originals the same way, so the next turn sends each end once, but only by compare and set on the text it replayed (`AIConversationMessagesService::markSignalHandedOverByAReplayRowUnlessItsTextChanged()`): a row an injection merged a newer text into after the load stays waiting and the turn re-fires, so the merged part is never lost |
| Messages API: a picture result of the frozen part stubbed by the token budget | the frozen rendering keeps the result's text but the picture resolution left the picture out — or brought it back on the next call | `AgentModelInput::$frozenToolResultsFromMessageIndex`: a result of the frozen part keeps its pictures (`AgentModelInput::keepsFullToolResultAt()`) |

A batch of the running turn's tool results (`AIConversation::findRunningTurnBatchStubbedIndexes()`) changes the
history once per batch; between batches the tool-result stubs of a turn are identical on every call.

`app:agent:cache-diff` names, beside the wire position of the first difference, the conversation row it renders
(`PromptCacheMessageDifference::$rowIndex`, `PromptCacheDiffReport::findRowIndexOfDifference()`: the tool call whose
`tool_use` / result the first differing block holds, or the signal whose text it is) — on the Messages API one message
holds the blocks of many rows. The wire-replay test of a picture set (`MessagesWirePrefixStabilityAcrossAPictureSetTest`)
composes consecutive calls from the rows as a new process loads them and checks that each repeats the previous call's
history up to its marked block and marks that block.

## 8. Host checklist

1. Give the model `effectiveContextTokens`, `contextWindowTokens`, `agentWireApi` and its prompt cache mode in the
   catalog (`mgamadeus/ddd-ai`).
2. Keep the space's context text deterministic: same inputs, same bytes (no timestamps, no unordered lists).
3. Call the inputs-version bumps from the writers of what the space contributes; register the warm-up subscriber.
4. Compare a call with the previous one with the request snapshot hashes (`RequestSnapshot::$systemSegmentHashes`,
   `$toolsHash`, `$appendedToolsHash`); the tooling around them belongs to the observability skill.
