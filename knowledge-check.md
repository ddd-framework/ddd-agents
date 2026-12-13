# Knowledge check 2.15.0

Version: 2.15.0
Since: v2.14.0

## Changelog entries

- **feat: a start answers the whole goals state.** Beside `optimisationGoals` the start's answer carries `conversationOptimisationGoals`, `defaultOptimisationGoals` and `mayChangeOptimisationGoals` (`AIConversationStartWithMessagePostResponseDto`, filled by `AgentConversationStartTrait::addOptimisationGoalsStateToStartedResponse()`), what the goals route answers, so a client shows the new conversation's goals without a second read. — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the start-route row: `addOptimisationGoalsStateToStartedResponse()`); README.md › "Optimisation goals at a conversation's start" (this pass: the three state fields)
- **feat(web): `StartedConversation.optimisationGoals`.** The answer of `startConversation` carries the goals that apply, mapped with `mapWireConversationOptimisationGoals` (absent from an older server or a binding that does not answer them). — web/README.md › "Goals with a client of your own" (`StartedConversation.optimisationGoals`; this pass: what a 2.14.0 server answers); `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the web list; this pass: the same)
- **feat(web): `useStartOptimisationGoals` holds the goals before a conversation exists.** It keeps the choice for one start (`chosenGoals`, `chooseGoals`, `resetGoals`), feeds `AgentChat`'s `startOptimisationGoalsSource`; the start that reads it takes the choice, and it goes back to the host's default when the shown conversation changes (a new conversation): a host needs no holder of its own. — web/README.md › "Goals with a client of your own" › "Goals before the conversation exists"; `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the web list)
- **feat(web): `findAgentComposerRowElement`.** The composer row an element sits in (the closest ancestor with `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else its parent), exported so a host anchors a layer of its own chip at the row. — web/README.md › "Goals with a client of your own" › "Goals before the conversation exists" (the composer row paragraph); `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the web list; this pass)
- **docs(web): `startConversation` no longer says 403.** A start never fails because of goals: the server ignores them for an account without the right and answers the goals that apply. — web/README.md › "Goals with a client of your own" (only the goals route answers 403); README.md › "Optimisation goals at a conversation's start"; the doc comment of `AgentsConversationClient.startConversation`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationStartWithMessagePostResponseDto::$conversationOptimisationGoals` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostResponseDto.php | left out: *ResponseDto |
| `AIConversationStartWithMessagePostResponseDto::$defaultOptimisationGoals` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostResponseDto.php | left out: *ResponseDto |
| `AIConversationStartWithMessagePostResponseDto::$mayChangeOptimisationGoals` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostResponseDto.php | left out: *ResponseDto |
| `StartOptimisationGoalsState` | web/public-api.json | web/README.md |
| `UseStartOptimisationGoalsOptions` | web/public-api.json | web/README.md |
| `findAgentComposerRowElement` | web/public-api.json | web/README.md |
| `useStartOptimisationGoals` | web/public-api.json | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.14.0..HEAD` (fb14b24b and this pass's commit),
`## Unreleased`, the skills, their references, README.md and web/README.md, against the code of
`AgentConversationStartTrait`, `AIConversationStartWithMessagePostResponseDto`, `createAgentsHttpConversationClient`
(`startConversation`), the doc of `AgentsConversationClient.startConversation`, `use-start-optimisation-goals.tsx` and
`findAgentComposerRowElement` in `AgentSpaceChip.tsx`.

- **Version:** 2.15.0, a minor: additive features only (three new fields on the start's answer, the optional
  `StartedConversation.optimisationGoals`, the web exports `useStartOptimisationGoals`, `UseStartOptimisationGoalsOptions`,
  `StartOptimisationGoalsState`, `findAgentComposerRowElement`) and a doc correction.
- **No breaking change:** no public or protected signature removed or changed; the new response fields default to
  empty / false, `StartedConversation.optimisationGoals` is optional, and the private `findAgentSpaceChipRowElement`
  is now an alias of the exported function (same behaviour). A client against an older server keeps working (the field
  is absent before 2.14.0; a 2.14.0 server answers the goals only).
- **Code against docs (checked):** each changelog entry maps to the doc named above. The start answers
  `conversationOptimisationGoals` (the conversation's own goals), `defaultOptimisationGoals` (`AI.optimisationGoals.default`)
  and `mayChangeOptimisationGoals` (the access hook lets the caller through), all left empty / false when the goals cannot
  be read; the hook's source hands the choice to ONE start and resets on every `conversationId` change after the first
  render; `findAgentComposerRowElement` looks from the element's parent for the marked row, else answers the parent.
  `ddd-knowledge-check`: 7 new symbols, 4 named, 3 left out by the `*ResponseDto` exception (documented anyway in
  optimisation-goals.md and README.md).
- Skills new or updated, their `description` triggers: no description changed; the entries route through the autonomy
  skill's existing "optimisation goals" trigger and the web README. No new skill.
- References and READMEs updated: before this pass optimisation-goals.md (start-route row, web list) and web/README.md
  ("Goals before the conversation exists", the composer row). Fixed in this pass:
  - README.md › "Optimisation goals at a conversation's start" named only `optimisationGoals` on the start's answer, not
    the three new state fields;
  - optimisation-goals.md: `findAgentComposerRowElement` was only in web/README.md, now in the web list beside
    `useIsAgentComposerRowNarrow`; the mapping of the start's answer to `StartedConversation.optimisationGoals` added;
  - web/README.md and optimisation-goals.md: "absent from an older server" was incomplete: a 2.14.0 server answers
    `optimisationGoals` without the state fields, so the mapped object is present with empty `conversationGoals` /
    `defaultGoals` and `mayChange` false (the wire comment in `agents-http-wire.ts` says "absent before 2.14.0" for
    `optimisationGoals` only; code left unchanged).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the 403 of the start
  is gone from the `startConversation` doc comment and nowhere else in the knowledge (web/README.md and README.md give
  the 403 to the goals route only); no symbol renamed or removed; no other package links these symbols.

## Trigger questions

| Question | Skill picked |
|---|---|
| "After starting a conversation with goals, how does the client know which goals apply and whether the user may change them?" | `ddd-module-agents-autonomy-specialist` ("optimisation goals" → optimisation-goals.md: the start-route row, `conversationOptimisationGoals` / `defaultOptimisationGoals` / `mayChangeOptimisationGoals`) |
| "Where do I keep the goals a user picks before the first message is sent?" | `ddd-module-agents-autonomy-specialist` (optimisation-goals.md web list → web/README.md › Goals before the conversation exists: `useStartOptimisationGoals`) |
| "Our goals chip opens a sheet; where do I anchor it so it lines up with the composer row?" | web/README.md (`findAgentComposerRowElement`); `ddd-module-agents-autonomy-specialist` › optimisation-goals.md web list |
| "Does a start with goals answer 403 for an account without the right?" | `ddd-module-agents-autonomy-specialist` (optimisation-goals.md: never a failed start; only the goals route answers 403) |
