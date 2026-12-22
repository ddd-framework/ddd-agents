# Knowledge check 3.14.0

Version: 3.14.0
Since: v3.13.0

## Changelog entries

- **A decision about another skill's record is not stored as a memory.** The `Agent.Memory` skill text and the `remember` tool description now say: a decision about a record another skill manages (a declined topic, an entry of a shared list or catalog, a setting) is recorded with that skill's tool after loading it, never as a memory, so it reaches everyone who works from that record. — skill text `config/app/AI/Skills/Agent/Memory.md` (the `remember` entry), `AgentMemoryMCPPackage::remember()` description; `ddd-module-agents-context-specialist` › references/memories-and-standing-directives.md (section 1, Tools: decisionCriteria + skill text)
- **The connection lists of a person no longer load every release to every space of an account of the installation.** The management reach (`AgentConnectionReach::acrossMemberSpaces()`) loaded every active such release, then listed the covered spaces of each with `findAgentSpaceIdsCoveredByAccountSpacesRelease()`. New host hook `AgentConnectionsService::findAllMemberAgentSpaceIdsOfAccount()` (default null: unchanged): a host that names the account's spaces gets a read that grows with the reader — the spaces are confirmed by `findMemberAgentSpaceIds()`, only the releases of the accounts `findAccountIdsWhoseSpacesMayIncludeAgentSpace()` names for one of them are loaded (null for any space: every one), and each is tested per member space with `isAgentSpaceCoveredByAccountSpacesRelease()`, never with the list hook. Same answer as before; fail closed (a member space left out is not reached there, a throw reaches nothing). Adoption: a host with many such releases or spaces overrides the new hook (and `findAccountIdsWhoseSpacesMayIncludeAgentSpace()`); nothing else changes. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Host hooks", "Release to every space of an account": management reach); `ddd-module-agents-specialist` › references/override-points.md (AgentConnectionsService row)
- **Setting the main connection of a space covered by a release to every space of an account** loads that one release by its id instead of every such release of the installation. — internal read (protected `findActiveAccountSpacesReleaseById()`), no host-visible change; `ddd-module-agents-tools-specialist` › references/agent-connections.md (tests paragraph: main mark written on the release loaded by its id)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionsService::findAllMemberAgentSpaceIdsOfAccount()` | src/Domain/AI/Services/Connections/AgentConnectionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; the runtime skill `Agent.Memory` (config/app/AI/Skills/Agent/Memory.md) updated; no `description` change needed (existing triggers cover memories and connection host hooks)
- References and READMEs updated: ddd-module-agents-tools-specialist › agent-connections.md (new hook, management reach, tests), ddd-module-agents-specialist › override-points.md, ddd-module-agents-context-specialist › memories-and-standing-directives.md (knowledge pass: skill text and `remember` description named)
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the management reach removed from the list of list-hook callers in agent-connections.md (now: list hook only without `findAllMemberAgentSpaceIdsOfAccount()`); no symbol renamed or removed
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "The connection list of a person loads every all-spaces release of the installation; which hook makes it scale with the person?" → `ddd-module-agents-tools-specialist` (agent-connections, `findAllMemberAgentSpaceIdsOfAccount()`); "The agent stored a declined topic as a memory instead of in the topic list; where is that rule?" → `ddd-module-agents-context-specialist` (memories-and-standing-directives)
