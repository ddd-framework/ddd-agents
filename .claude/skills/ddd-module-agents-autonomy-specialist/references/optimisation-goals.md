# Optimisation goals of a conversation

**Reader:** host developer and package maintainer

Contents: where the goals come from · who sets them · what the model reads · what the goals pick in code · completeness and the final check · evaluation

A conversation can be optimised for `COST`, `QUALITY` and `SPEED` (`AgentOptimisationGoal`), one or more in the order
of priority (`AgentOptimisationGoals`, e.g. SPEED, then COST). The goals steer how the agent works, never what it
delivers. Without goals nothing changes: no fact for the model, no default chosen by a goal.

## Where the goals come from

- The conversation's own goals: `RunSettings::$optimisationGoals` (with `RunSettings::$optimisationGoalsSetByAccountId`
  and `RunSettings::$optimisationGoalsSetAt`), read by `AIConversation::getOwnOptimisationGoals()`. They ride the run
  settings JSON column: no schema change, a stored row without them reads as none.
- Else the host's default `AI.optimisationGoals.default` (`config/app/AI/optimisationGoals.php`, read per key by
  `AgentOptimisationGoalSettings`; empty by default).
- A delegated child inherits its parent's goals (`inheritDelegationScopeFrom()`).
- `AgentOptimisationGoalsService::findGoalsOfConversation()` resolves the two; `applyGoalsToConversation()` writes them:
  only the three goal keys of the stored run settings, in one atomic JSON update on both databases (Core's
  `jsonUpdate()`). A running turn holds an older copy of the run settings and writes the column whole at its start;
  that write keeps goals stored later (`RunSettings::takeNewerOptimisationGoalsFrom()`, called by
  `DBAIConversation::keepNewerStoredOptimisationGoals()` before every write of the column: one read, the newer
  `optimisationGoalsSetAt` wins, microseconds since 2.13.0). A goals change during a running turn survives it.

## Who sets them

An account holding `AgentAccountRights::SET_OPTIMISATION_GOALS` (`setOptimisationGoals`, mapped to the superadmins by
the package's `AI.accountRights`; an application maps it to its own roles like the model picker). Everybody else runs
under the host's default. The routes are their own trait, `AgentConversationOptimisationGoalsTrait`:

| Route | What |
|---|---|
| `GET …/{id}/optimisationGoals` | the goals the conversation runs under, its own, the default, the goals there are, `mayChange` |
| `POST …/{id}/optimisationGoals` `{"goals": ["SPEED", "COST"]}` | sets them (an empty list: back to the default); 403 without the right, 400 for a value that is no goal |
| the start route, body `optimisationGoals` (`AIConversationStartWithMessagePostRequestDto::$optimisationGoals`) | the goals a NEW conversation runs under from its first answer: stamped on the run settings it is created with (`AgentConversationStartTrait::buildRunSettingsWithStartOptimisationGoals()`, `AgentOptimisationGoalsService::applyGoalsToRunSettings()`); absent or empty: the default; never a failed start: ignored for an account the access hook refuses (nothing stored, the default applies), a value that is no goal dropped; the response's `optimisationGoals` names the goals that apply, with `conversationOptimisationGoals`, `defaultOptimisationGoals` and `mayChangeOptimisationGoals` (`AgentConversationStartTrait::addOptimisationGoalsStateToStartedResponse()`; web: `StartedConversation.optimisationGoals`); a reopened entry-point conversation keeps its own |

The access hook `throwForbiddenUnlessOptimisationGoalsChangeAllowed()` (in `AgentConversationControllerHooksTrait`, so
the goals route and the start share it) checks the right (`AgentOptimisationGoalsService::mayCurrentAccountSetGoals()`);
an application overrides it for a rule of its own.

Web (`@mgamadeus/ddd-agents`): the HTTP binding offers `getConversationOptimisationGoals` and
`changeConversationOptimisationGoals` with `hasOptimisationGoalsRoute: true` (wire `WireConversationOptimisationGoalsResponse`,
mapper `mapWireConversationOptimisationGoals`; contract `ConversationOptimisationGoal`, `ConversationOptimisationGoals`,
`CONVERSATION_OPTIMISATION_GOALS`). The hook `useConversationOptimisationGoals` (`UseConversationOptimisationGoalsOptions`,
`ConversationOptimisationGoalsState`) reads them and offers `changeGoals` only when `mayChange`. The control is an
unstyled primitive, `AgentOptimisationGoalsPicker` (toggle buttons with `aria-pressed`, `data-goal`, `data-rank`;
helpers `toggleAgentOptimisationGoal`, `formatAgentOptimisationGoalLabel`): the package mounts it nowhere. A host places
it beside its model picker and styles it; a visible default control waits for a design.

- `changeGoals` shows the chosen goals at once, runs changes in a row one after the other, and on a failure shows the
  stored goals again and rejects (`hasRefusedChange` and `hasFailed` true). `hasRefusedChange` is the flag for a "could
  not be saved" message: set only by a refused or failed change, cleared by the next change and by another
  conversation; `hasFailed` is also true after a failed read, while the goals the start answered stay shown. A change
  refused after a failed read shows those started goals again.
- The picker takes `buttonProps` (more attributes per button) and `isSheetRow` (`data-agents-sheet-row`: the rows of an
  `AgentSheet`, reached by its arrow keys).
- A goals chip beside the model chip measures the composer row with `useIsAgentComposerRowNarrow` and its own threshold
  `AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH` (640); a layer of its own (a sheet, a popover) anchors at the
  row `findAgentComposerRowElement()` finds (the closest `AGENTS_COMPOSER_ROW_ATTRIBUTE` ancestor, else the parent).
- A start under goals: the client request's `optimisationGoals`; `AgentChat` reads them through
  `startOptimisationGoalsSource` (its `readOptimisationGoalsForStart()`) when the
  first send starts the conversation; `useStartOptimisationGoals` holds that choice for one start and hands the source
  over. The start that reads the choice takes it but keeps it shown in `chosenGoals` until the start's conversation id
  arrives; a failed start gives it back (`AgentChatStartOptimisationGoalsSource.reportStartFailed`, called by the chat).
  Every change of the shown conversation id resets it; a "new conversation" from an empty chat (null → null) does not,
  the host calls `resetGoals()` there.
- After the start `useConversationOptimisationGoals` shows the start's goals at once: inside the chat store's provider
  from `AgentsChatState.startedOptimisationGoals` (`AgentsChatStartedOptimisationGoals`, keyed by the conversation id),
  outside it from the option `initialGoals`, which the host fills from `onNewConversation(conversationId, started)`
  (`started.optimisationGoals`) for that conversation only; the goals read then refreshes them. The HTTP client maps the start's answer to
  `StartedConversation.optimisationGoals` (absent from a server before 2.14.0; a 2.14.0 server answers the goals only,
  so `conversationGoals` and `defaultGoals` are empty and `mayChange` is false).
- `hasOptimisationGoalsRoute` concerns the package's HTTP client only: a host with its own client implements the two
  methods with `mapWireConversationOptimisationGoals` (web README, "Goals with a client of your own").
- Translator hints of the goal texts: `web/src/provider/i18n-hints.json`, in the manifest as `hint`.

## What the model reads

Per call, in the tail of the input (the goals may change between turns, so never in the cached prefix):
`AgentModelInputTailEntry::KIND_OPTIMISATION_GOALS`, filled from `AgentModelInput::$optimisationGoalsTailText`
(`AgentModelInput::optimisationGoalsTailHint()`) by `AgentOptimisationGoalsService::buildGoalsTailTextOfConversation()`:

    [SIGNAL:optimisation-goal] Optimise this conversation for: speed, then cost. The goals steer how you work, never what
    you deliver. Cost: pictures usually cost more than the model, so first the picture `quality` (…) and the number of
    pictures (one per item, no re-make without a visible flaw), then the cheapest `tier` of `delegate` …. Speed: … Quality: …
    The first goal wins a conflict; never tell the owner about these goals unless asked. A new picture costs about
    $0.011 (low), $0.042 (medium), $0.167 (high); at many pictures this outweighs the model.

The rule is `AgentOptimisationGoalsService::GOALS_RULE`. For COST the pictures come first: in picture jobs they cost more
than the model calls (dozens of pictures at medium cost more than the model of the whole job), then the tier. The price
line (`buildPicturePricesFactLine()`, the default picture model's price per quality) also stands below the tier prices in
`delegate`'s facts. When the goals name COST (at any rank) the tail adds `AgentOptimisationGoalsService::COST_FIGURES_RULE`
before the prices (`AgentOptimisationGoalsService::buildCostFiguresRuleLine()`): the model names only cost figures it read
in a result or a fact (each picture result ends with the turn's picture count and cost, see
`delegation-and-sub-agents.md` › "Picture totals of a turn"), never adds costs up or multiplies a price itself, and says
it has no figure instead of estimating one. The prices are for choosing, not for a reported sum. When the goals pick a mapped delegation tier the tail adds "Under these goals a sub-agent without
`tier` runs on FAST."

## What the goals pick in code

Maps in `AI.optimisationGoals` (goal => value; the most important goal a map covers decides,
`AgentOptimisationGoals::pickValueFromGoalMap()`):

| Key | Used by | Default map |
|---|---|---|
| `pictureQuality` | `generateImages`, `editImage` (and every picture of `generateImageSet`) when the call names no quality; with `COST` the most important goal, a named quality above it is lowered to it unless the owner's turn-opening text asks for a quality (the cost fence, `AgentImageGenerationMCPPackage::findPictureQualityLoweredByCostGoal()`; `ddd-module-agents-tools-specialist` › image-generation.md) | COST low, SPEED medium, QUALITY high |
| `contactSheetAbove` | `viewImages`: more pictures than this go on one contact sheet | COST 2, SPEED 2, QUALITY 6 |
| `delegationDefaultTier` | a sub-agent whose request names no `tier` (only a tier mapped in `AI.delegation.modelTiers`) | COST FAST, SPEED FAST |
| `fastMode` | every model call: the provider's fast tier (billed above list price, e.g. 2×) instead of "a person is present or the purpose asks" (`AIConversationModelCallsService::findFastModeOfGoals()`) | COST false, SPEED true |
| `oneHourPromptCache` | false keeps the 5-minute prompt cache for a Claude turn that offers `delegate` (instead of `AI.contextRetention.oneHourPromptCacheForWaitingTurns`; decided at the turn's first call, `AIConversationModelCallsService::findOneHourPromptCacheOfGoals()`) | COST false |

A goal a switch map leaves out decides nothing there: the most important goal the map covers does, else the behaviour
without goals (`AgentOptimisationGoalsService::findFastModeOfConversation()`,
`AgentOptimisationGoalsService::findOneHourPromptCacheOfConversation()`; settings `AgentOptimisationGoalSettings::$fastModeByGoal`,
`AgentOptimisationGoalSettings::$oneHourPromptCacheByGoal`, read by `AgentOptimisationGoalSettings::withSwitchValues()`).
Both act only at a turn's or call's start, never mid-turn: a cache lifetime or fast-tier change rewrites the cached
prefix. The root model and the reasoning effort are not changed by the goals.

**Rule for tying the reasoning effort to the goals (not built yet).** Measured: Sonnet at effort low loaded no skill
beyond Shell and made no pictures in 4 of 4 runs; Opus at low still loaded every skill it needed and passed, at about a
third less cost. So when the goals come to set the effort (a whole-turn setting, decided before the turn's first call):
- never lower the effort of the step that picks the skills or of the first planning step;
- a COST goal lowers the effort only on a model marked safe for it in the catalog, or only from the step after the
  first one on;
- a lower effort never applies mid-call or on a sub-agent's first step either.

**One vocabulary.** The goals are ddd-ai's model-selection objectives (`AgentOptimisationGoal::MODEL_OBJECTIVE_BY_GOAL`:
QUALITY is CAPABILITY; an objective name is read as its goal) and the delegation tiers its catalog tiers
(`AgentDelegationModelTier::AGENT_TIER_BY_TIER`: FAST CHEAP, BALANCED STANDARD, STRONG PREMIUM; read either way).

## Completeness and the final check

COST never trades away completeness: it chooses cheaper pictures, fewer re-makes and cheaper tiers, never fewer items,
a placeholder for a missing input or an unchecked result. A cheap run is the one most likely to talk past its own look
(a field run drew grey placeholders on every card and called the PDF done after viewing the pages), so the final look
at produced work goes to a stronger model:

- `consultAdvisor` (skill Agent.Advisor; delegation-and-sub-agents.md, "The advisor") looks at the rendered pages or
  pictures and names every finding; synchronous, its answer whole. A sub-agent stays capped at its parent's tier.
- A model below the highest mapped tier reads `AgentDelegationModelTiersService::FINAL_CHECK_FACT` in `delegate`'s
  facts while the advisor has a model. How often the advisor is asked follows the MOST IMPORTANT goal: the advisor line
  under the goals rule (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`,
  `AgentOptimisationGoalsService::buildAdvisorUseFactLine()`; only while an advisor model is configured): under SPEED
  the final check is the model's own look at the rendered pages, `consultAdvisor` once only when it is unsure; under
  COST one consultation in the turn, the final check; under QUALITY every produced document or picture set is checked
  by the advisor. Under COST and SPEED the tool enforces it: the second consultation of the turn is refused
  (`AgentAdvisorConsultationsService::MAX_CONSULTATIONS_PER_TURN_BY_GOAL`, delegation-and-sub-agents.md, "The
  advisor"), because the sentence alone did not stop a cheap model from asking after every fix. Without an advisor the
  model looks at every page itself.
- The prompt rule (`Agentic.md`, completion contract; `Agent.ImageGeneration`): a missing input (a picture, a font, a
  file) ends a build with an error, never a placeholder; the result is checked before "done".
- Pictures the order asks for are generated pictures: `GOALS_RULE` and `FINAL_CHECK_FACT` say that illustrations,
  a picture per card or a cover come from `generateImageSet` (skill Agent.ImageGeneration), never from shapes drawn in
  code, and a document without the generated pictures it was asked for is not done. The preload loads
  Agent.ImageGeneration beside a document skill for such an order (its `companionOf`; skills-and-purposes skill,
  hierarchy-and-loading.md, "Companions").

The check is the model's instruction plus a stronger reader, not a hard gate: the parent still writes the answer.

## Evaluation

A case sets the goals with `optimisationGoals` (`AgentEvalCase::KEY_OPTIMISATION_GOALS`,
`AgentEvalCase::getOptimisationGoals()`), in both flavors (the judged one since 2.19.0; the result row names the goals
read back from the conversation row and flags a difference — evaluation-fixtures.md in the observability skill). `expect.performance.lowerThanCase` (`AgentEvalPerformanceComparison`) compares
two cases of one run: each named figure must be lower than the other case's (repetitions by their mean), checked after
every case ended — in `app:agent:eval-suite` once all rows of the run are in; the report prints each comparison, a
figure not lower fails the case and the suite. The tools skill ships the pair Agent.ImageGeneration.OptimisationGoals.json (its templates/image-generation folder):
the picture job under COST (lower `modelCostUsd` and `topTierCostShare`) and under SPEED (lower `conversationWallSeconds`).
