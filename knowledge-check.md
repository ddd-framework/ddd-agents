# Knowledge check 0.29.0

Version: 0.29.0
Since: v0.28.1

A minor release: the chat-window parts every host with an agent window built itself move into
`@mgamadeus/ddd-agents/chat` (model picker, context fill ring, side pane with its tabs, window panel, compact trace
view menu, attach button with host menu entries, drop and paste; the context breakdown dialog in `./admin`), and the
model change of a shown conversation gets a route of its own (`AgentConversationModelChangeTrait`).

## Changelog entries

- **The chat-window parts** — widgets skill, new references/chat-window-parts.md (each part: binding, props, gates,
  data, host points; the debug gate `canSeeAgentDebugParts`); the skill's task table and description name it. The
  observability skill's references/web-trace-exports.md lists `TraceViewModeMenu` beside `TraceViewModeSwitch`.
  `web/README.md` has the section "Chat-window parts (`/chat`)" and the port row of `changeConversationModel`.
- **The model change of a shown conversation** — widgets skill, chat-window-parts.md (section "Model picker": the
  route, the access hook that refuses by default, 404 / 400, the stored `aiModelNameOverride`, a host route at the
  same path wins); the entry skill's task table and references/installation.md (step 9, the chat controller) name the
  trait. The application fields of a picker entry (default flag, list prices, factor) are documented there and on
  `SelectableModel`.
- **Host step** — the CHANGELOG entry and chat-window-parts.md; no host duty becomes mandatory.

## New symbols

- PHP: `AgentConversationModelChangeTrait` (`changeAIConversationModel()`, protected
  `buildConversationModelChangedResponse()`, `throwForbiddenUnlessConversationModelChangeAllowed()`),
  `AIConversationModelChangePostRequestDto`, `AIConversationModelChangePostResponseDto` (DTOs: coverage exception).
- `./chat`: `AgentModelPicker`, `AgentContextFillRing`, `useLatestContextFill`, `contextFillOfComposition`,
  `LatestContextFill`, `canSeeAgentDebugPartsOfPolicy`, `resolveCanSeeAgentDebugParts`, `useAgentSidePaneContent`,
  `agentSidePaneTabsOf`, `agentSidePaneCountsOf`, `AgentSidePaneTabs`, `AgentSidePaneBody`, `AgentSidePaneContent`,
  `AgentSidePaneTab`, `AgentWindowSidePanel`, `AgentWindowSidePanelSearch`, `TraceViewModeMenu`,
  `ComposerAttachButton`, `ComposerAttachMenuItem`, `ComposerDropHint`, `useComposerFileDrop`, `useComposerFilePaste`,
  `dropCarriesFolder` (and the `…Props` types).
- `./admin`: `AgentContextDialog`, `AgentContextPanels`, `AgentContextView`.
- `./contract` / `./client`: `ConversationModelChange`, `WireConversationModelChangeResponse`,
  `AgentsConversationClient.changeConversationModel`, `AgentsConversation.modelName`, the optional `SelectableModel`
  fields, the HTTP option `hasModelChangeRoute`, the in-memory option `changesConversationModel`.

`ddd-knowledge-check release --since v0.28.1` on the working tree: coverage 41 new symbols, 29 named, 12 left out with
a reason, 0 not named; consistency 0 findings. Its version check passes once `composer.json` carries 0.29.0 (the
release bumps it).

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change, against `git diff v0.28.1..HEAD` (48 files), as an adversarial
review. Nothing blocks.

- CHANGELOG `## Unreleased` against the net diff: both entries and the host step match the code; existing exports and
  `web/public-api.json` only gained entries (no removed line); `hasModelChangeRoute` defaults to off, and
  `modelName` is mapped from `aiModelNameOverride`, which the conversation read already carried (additive).
- The route `POST /{aiConversationId}/model` (`AgentConversationModelChangeTrait`): the application's gate, then the
  access hook, are called before the request is resolved and before any read; the hook throws by default (test:
  nothing persisted). The conversation is read with `findVisibleToCustomer()` under the account read rights, the same
  lookup the post path uses: a foreign, owner-deleted or customer-hidden id answers 404 like an unknown one, and the
  conversation is read before the model is checked, so a bad model on a foreign id is 404, not 400 (no existence
  leak). The model is checked server side against the controller's `findSelectableAgentModels()` (the customer
  picker list, the same whitelist a post's `aiModelName` is checked against); an empty or blank name is 400. The pick
  grants nothing a post with `aiModelName` does not already grant; the list is not plan-gated by design (a pricier
  model spends the AI budget faster), so a host that needs an entitlement narrows the list or the hook. The write is
  the targeted single-column `updatePartialIgnoringRights('aiModelNameOverride')` (no full-row write over a running
  claim).
- A running turn: the worker drives with the model it read when it loaded the conversation; the change reaches the
  next turn and a run that loads the conversation afresh after a park (delegations, resume). Written into
  chat-window-parts.md.
- Route precedence, checked against Core's `CustomAnnotationClassLoader` (routes in `ReflectionClass::getMethods()`
  order, route names by method) and PHP: a same-named method in the controller replaces the trait's; a method of
  another name, in the controller or a parent, comes before the trait's method and is matched first. A same-named
  method inherited from a parent is replaced by the trait's. The sentence in chat-window-parts.md now says so.
- The debug gate: `canSeeAgentDebugPartsOfPolicy()` needs a policy that offers Verbose; no answer and no policy
  refuses. `AgentContextFillRing` reads nothing without the gate; `AgentSidePaneBody` renders no context tab body
  without it; the tab itself is the host's `agentSidePaneTabsOf(content, hasContext)`. `AgentContextDialog` has no gate
  of its own (the host opens it, as documented). The server lock is real and unchanged: `contextComposition` and
  `sentPayload` call `throwForbiddenUnlessTraceDebugAllowed()` (the reader's `AgentTraceViewPolicyService` policy) after
  the conversation read; the client gate is cosmetic on top of it.
- Public surface: no host, persona or application name, no local path in code, texts, i18n keys or docs of the diff.
  `./chat` imports nothing from `@mgamadeus/ddd-admin-ui` (only a comment in `pasted-files.ts` names it);
  `AgentContextDialog` sits in `./admin`. `src/i18n-keys.json` is fresh.
- Attach menu: host `items` labels are rendered as React text children (no `dangerouslySetInnerHTML` anywhere in the
  diff), so a label is never HTML.
- Corrected: the entry skill's task row said "a running conversation"; the change applies to the next turns.

## Runs

- Knowledge pass: `vendor/bin/phpunit` 9744 tests OK (364 skipped). Web: typecheck OK, `vitest run` 2723 tests OK;
  under load one run failed `_drive-files.spec.ts` › "is exported by ./widgets" (a dynamic import of the whole entry
  against the 5 s timeout), green alone and on the re-runs; not part of this change.
- `ddd-knowledge-check release --since v0.28.1`: coverage 41 new symbols, 29 named, 12 left out with a reason, 0 not
  named; consistency 5998 symbols and 243 links, 0 findings; only the version check fails until the release bumps
  `composer.json` to 0.29.0.

## Open points

- The route does not refuse a closed conversation (a post answers `ConversationClosedException`); the pick is stored
  and only matters if the conversation is driven again. Harmless, not symmetrical.
- A host that narrows the picker by overriding `findSelectableAgentModels()` narrows the list and the model change,
  but not a start or post that sends `aiModelName`: the drive checks the package's
  `getCustomerSelectableAgentModels()`. Pre-existing; a host that must lock the model for an account narrows the
  container's `AgentCustomerSelectableModels` subclass instead.
- An admin-operating session may pick any agent-eligible model through a post, but the model change accepts only the
  customer list. Stricter, by design of the route; the picker of an admin screen keeps using the post.
- Not covered by a test: the route under the real routing (the precedence above was checked by reading the loader and
  a PHP probe), and the picker's behaviour when the stored model is off the list (it shows the raw name).
- Flaky web test outside this change: `_drive-files.spec.ts` › "is exported by ./widgets" can hit the 5 s timeout under
  a loaded machine.
