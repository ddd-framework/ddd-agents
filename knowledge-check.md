# Knowledge check 3.23.0

Version: 3.23.0
Since: v3.22.4

## Changelog entries

- **Web: a host names a side of a move line without a key.** `ConversationSpaceMoveMarker` asked the host only by key (`AgentsEnvironment.readAgentSpaceName(key)`); a side whose key is null (a host that hands out no key for personal or shared spaces) kept the mover's name and language. New optional hook `AgentsEnvironment.readSpaceMoveLineSpaceName(space, signal)` receives the whole side (`SpaceMoveLineSpace`, now exported from the root and `/provider` entries) and is tried first; no name (null, undefined, blank) or a failure hands on to `readAgentSpaceName(key)` when the side has a key, then to the stored name. Without the new hook nothing changes. — `ddd-module-agents-specialist` › `references/agent-space-anchors.md` ("The spaces of the line": order `readSpaceMoveLineSpaceName(space)` → `readAgentSpaceName(key)` → stored name, side without a key, hand-on on no name or failure); `web/README.md` (agent spaces, move line: `AgentsEnvironment.readSpaceMoveLineSpaceName(space, signal)`, `SpaceMoveLineSpace` exported, fallbacks); docblocks of `AgentsEnvironment.readSpaceMoveLineSpaceName`, `useSpaceMoveDisplayName`, `SpaceMoveLineSpace`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `SpaceMoveLineSpace` (npm type, entries `.` and `./provider`) | web/src/chat/ConversationMessage/ConversationSpaceMoveMarker/space-move-line.ts | web/README.md, .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentsEnvironment.readSpaceMoveLineSpaceName` (optional member of an exported interface) | web/src/provider/environment.ts | web/README.md, .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |

The report listed no new symbol: the new type export was missing from `web/public-api.json`; this pass added `SpaceMoveLineSpace` to the types of `.` and `./provider` (build + `check-package` green: both entries export it).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-specialist` already routes agent spaces and moves, its topic table sends the move to `agent-space-anchors.md`; no description change needed
- References and READMEs updated: `agent-space-anchors.md`, `web/README.md`, CHANGELOG (with the change; checked against the code: hook signature `(space, signal) => Promise<string | null | undefined>`, order and hand-on in `useSpaceMoveDisplayName`, no read without a data block); `web/public-api.json` completed by this pass. The README has no full list of environment hooks (`readAgentSpaceName` is not in the hook bullets near "onNavigate" either); the new hook is documented where the move line is
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or removed; the 3.22.4 text "names each space through readAgentSpaceName(key)" is rewritten in both places; no other package links these symbols
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Our personal and shared spaces have no key — how do we show today's name on the move line in the chat?" → `ddd-module-agents-specialist` (agent-space-anchors › The spaces of the line; web/README for `readSpaceMoveLineSpaceName`); "What does the move marker do when our space-name hook throws or answers blank?" → same skill and reference (hand-on to `readAgentSpaceName(key)`, then the stored name)

Follow-up before the tag: a synchronously throwing name hook falls back (finding 3), and the four ./admin exports of 3.22.2 are declared in web/public-api.json (finding 4).
