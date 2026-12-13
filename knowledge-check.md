# Knowledge check 2.18.0

Version: 2.18.0
Since: v2.17.0

## Changelog entries

- **feat: under the cost or the speed goal the advisor answers once per turn.** The goals' advisor line alone did not steer a cheap model (one run under COST consulted four times, after each fix again). When the conversation's MOST IMPORTANT goal is COST or SPEED, the second `consultAdvisor` of the turn is now refused with `AgentAdvisorConsultationsService::GOAL_LIMIT_REFUSAL` ("The cost goal allows one consultation per turn and it is used: check the fix yourself …"): no model call, not counted (`MAX_CONSULTATIONS_PER_TURN_BY_GOAL`, `findGoalLimitingConsultations()`). QUALITY and no goal keep `AI.advisor.maxConsultationsPerTurn` (3). The advisor line (`AgentOptimisationGoalsService::ADVISOR_USE_FACTS_BY_GOAL`) now follows the most important goal, as the limit does, and names that a second call is refused; the Advisor skill and the tool description name the limit. — .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md › "The advisor" (Limits: the goal limit, `MAX_CONSULTATIONS_PER_TURN_BY_GOAL`, `findGoalLimitingConsultations()`, `GOAL_LIMIT_REFUSAL`; "How often follows the goals": the most important goal, a second call refused); .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md (the advisor line follows the MOST IMPORTANT goal and the tool enforces it under COST and SPEED); the model-facing skill `config/app/AI/Skills/Agent/Advisor.md` (Limits) and the `consultAdvisor` tool description; routed by `ddd-module-agents-autonomy-specialist` ("ask a stronger model, optimise cost or speed"); CHANGELOG › Unreleased › "Host / operator"
- **fix: a supervisor's correction no longer restarts the advisor cap; the count goes by the call's status.** The count ran over the turn of the loop, which a supervisor's correction (`SUPERVISOR_CORRECTION`, a turn initiator) starts anew: after a correction the model could consult three more times inside one owner turn. It now restarts at every turn start except a supervisor's correction and a model switch's continuation (which carries on the owner's request): the owner's message or form submit and every work order (a purpose kickoff, an application's work order) still start a new count (`AgentAdvisorConsultationsService::findRowsOfCurrentConsultationTurn()`, `restartsConsultationCount()`). It counts a completed `consultAdvisor` row as answered even when its result text was rewritten (only an answer completes the call); refused, failed and busy-workspace calls still do not count. A delegation child keeps its own count. — .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md › "The advisor" (Limits: restarted at every turn start but a supervisor correction and a model switch continuation, `findRowsOfCurrentConsultationTurn()`, `restartsConsultationCount()`, completed or marked rows count, refused / failed / busy do not, a child counts its own); `config/app/AI/advisor.php` ("consultations per turn"); .claude/skills/ddd-module-agents-specialist/references/config-map.md (`advisor.php` row: "consultations per turn"); CHANGELOG › Unreleased › "Host / operator" (added in this pass: one cap of 3 for a turn with supervisor corrections)
- **fix (web): a refused goals change is told apart from a failed read.** `ConversationOptimisationGoalsState` gains `hasRefusedChange`, set only when `changeGoals` was refused or failed (cleared by the next change and by another conversation); `hasFailed` keeps its meaning (a failed read or change). After a failed read the started goals stay shown with `hasRefusedChange` false, so a "could not be saved" message no longer appears without a save. A change refused after a failed read now shows the started goals again instead of the refused ones. — web/README.md (the `useConversationOptimisationGoals` paragraph: the two flags); .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md (web part, the `changeGoals` bullet: updated in this pass, it named only `hasFailed`); CHANGELOG › Unreleased › "Host / operator"
- **test (web): the web suite runs with a 60 s test and hook timeout,** so a generator-heavy spec (`_i18n-keys.spec.ts` "is fresh", `_drive-files.spec.ts`) no longer fails a release on a loaded runner (the v2.16.0 publish failed that way and was never on npm). — test infrastructure only (`web/vitest.config.mjs`, its comment says why); no skill or README documents the web suite's settings, nothing to teach a host; CHANGELOG entry suffices
- A host that shows "could not be saved" for the goals reads `hasRefusedChange` instead of `hasFailed`. — the Host / operator part, reworded in this pass ("Web: … the new flag `hasRefusedChange`"); web/README.md and .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md
- Under COST or SPEED the advisor is asked once per owner turn; a host that wants more consultations puts QUALITY first. — the Host / operator part, reworded in this pass (the limit of 1, a lower setting still applies, QUALITY or no goal); .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md › "The advisor"

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentAdvisorConsultationsService::GOAL_LIMIT_REFUSAL` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::MAX_CONSULTATIONS_PER_TURN_BY_GOAL` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::findGoalLimitingConsultations()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::findRowsOfCurrentConsultationTurn()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::restartsConsultationCount()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.17.0..HEAD` (de036c0d, 18f44bfd, 10561c47),
`## Unreleased`, the autonomy skill and its references, config-map.md, web/README.md, the model-facing skills
(`Agent.Advisor`, `Agent.ImageGeneration`) and the facts texts, against `AgentAdvisorConsultationsService`,
`AgentOptimisationGoalsService`, `AgentAdvisorMCPPackage`, `AIConversationMessages` (turn initiators) and
`use-conversation-optimisation-goals.tsx`.

- Skills new or updated, their `description` triggers: no new skill, no description change.
  `ddd-module-agents-autonomy-specialist` already routes "ask a stronger model, optimise cost or speed" and names
  "the advisor consultAdvisor, optimisation goals"; its routing table sends the goals control to optimisation-goals.md.
  The four new PHP symbols are named in delegation-and-sub-agents.md (tool: 4 of 4 named). `hasRefusedChange` is a
  member of an exported interface, not an export: named in web/README.md and optimisation-goals.md.
- References and READMEs updated: delegation-and-sub-agents.md, optimisation-goals.md (advisor part), Advisor.md,
  `config/app/AI/advisor.php`, web/README.md (all in the change); optimisation-goals.md web part (this pass: the
  `changeGoals` bullet named only `hasFailed`); CHANGELOG "Host / operator" (this pass: no breaking change with the
  signature check, the one cap across supervisor corrections, the limit of 1, the web flag).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed; no public or protected PHP signature changed (only additions). Searched for the old count ("counted from
  the turn's ANSWERED rows", "from the turn start"), for an advisor line that is only guidance or picked by "the most
  important goal that names one", and for "at most one consultation": the change already rewrote
  delegation-and-sub-agents.md, optimisation-goals.md, Advisor.md and the tool text; config-map.md and advisor.php
  already said "per owner turn"; `FINAL_CHECK_FACT` and ImageGeneration.md ("as often as the advisor line of your goals
  says / allows") still hold. The only stale text left was the web bullet above. The `pickValueFromGoalMap()` table in
  optimisation-goals.md is about the `AI.optimisationGoals` maps, which still use it: true. `ddd-standards`: nothing
  concerned (no token, link, secret or setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Under the cost goal the agent asked the advisor four times in one turn; how do I limit it?" →
    `ddd-module-agents-autonomy-specialist` › delegation-and-sub-agents.md › "The advisor" (Limits: 1 under COST or
    SPEED, `MAX_CONSULTATIONS_PER_TURN_BY_GOAL`).
  - "Why is `consultAdvisor` refused with 'The speed goal allows one consultation per turn'?" →
    `ddd-module-agents-autonomy-specialist` (the advisor; optimisation-goals.md: the most important goal decides).
  - "After a supervisor correction the agent consulted the advisor three more times; is that the cap?" →
    `ddd-module-agents-autonomy-specialist` › delegation-and-sub-agents.md (the count runs over the OWNER turn,
    `findRowsOfCurrentConsultationTurn()`).
  - "Our goals picker shows 'could not be saved' although the owner saved nothing; which flag do we read?" →
    `ddd-module-agents-autonomy-specialist` › optimisation-goals.md (web part) / web/README.md (`hasRefusedChange`).
  - (test timeout) no trigger question: a test-infrastructure change with nothing for a host or an agent to look up.
- Review of the count (code, not knowledge): no off-by-one. The check is `count >= limit` before the call, the running
  call has no completed row, so a limit of 1 allows one answered call and refuses the second, 3 refuses the fourth;
  a refusal throws before the model call and leaves a failed row, which does not count. The owner turn start is the
  owner row (`isOwnerOrLegacyUserRoleRow()`, the delegation child's seed included) or a form submit
  (`AIConversationMessages::isOwnerFormSubmitInitiator()`, the predicate the other owner-message sites use: a source
  with `startsAnOwnerTurn()` AND a registered `FormSubmitConversationWidget` that claims the row); no form-submit
  case in the new test. Finding for the builders (not a knowledge gap): a turn opened by a WORK ORDER (a platform
  signal with `startsATurn()`: `PURPOSE_KICKOFF`, `MODEL_SWITCH_CONTINUE`, a host's work order) is no owner-turn start,
  so a work-order turn without an owner message in between inherits the earlier turn's consultations (probe: kickoff,
  one completed consultation, a `MODEL_SWITCH_CONTINUE` turn counts 1). For the model switch that is one owner
  request; for repeated work orders into an autonomous purpose's conversation the cap no longer resets per order as it
  did in 2.17.0 (under COST or SPEED the second order gets no consultation). A fix would start the count at every turn
  initiator except a supervisor's (`startsASupervisorTurn()`). **Fixed before release:** the count now restarts at every turn start
  except a supervisor's correction (`startsASupervisorTurn()`) and `MODEL_SWITCH_CONTINUE`, which stays counted with
  the owner request that asked for the switch (`AgentAdvisorConsultationsService::restartsConsultationCount()`); tests
  in `AdvisorConsultationLimitsTest`: a kickoff then a later work-order turn, a supervisor correction mid-turn (no
  restart), a model switch continuation (no restart), an owner form submit (restart). The two docblock slips
  (`STRONGEST_MODEL_REFUSAL` lost its comment, `ANSWERED_CONSULTATION_MARK` said "only those count") are fixed too.
