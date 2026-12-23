# Knowledge check 3.22.3

Version: 3.22.3
Since: v3.22.2

## Changelog entries

- **A moved conversation shows the move in its history.** After a move into another space (every direction of 3.20.0) the person saw nothing of it: the move's signal is model-only. Every move now writes, before that signal, a stored timeline line: a `TOOL_MESSAGE` row (never on the model's wire, never owed work) labelled `platform:AGENT_SPACE_MOVED` (`AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON`) with the text `Conversation moved from "<old space>" to "<new space>".` (`MOVED_TIMELINE_LINE_TEXT`, each name a JSON string, the names the signal uses), also for a move without a driven turn. Writer: `AIConversationMessagesService::appendPlatformTimelineLineAsInboundWriter()`; override point `AgentSpaceMovesService::buildMovedTimelineLineText()` (names: `findNameOfAgentSpaceForMove()`); a failed write is logged and never stops the move. The signal and its turn are unchanged. Web: `ConversationMessageList` renders the line as a centered marker "Moved from %fromSpace% to %toSpace%" ("Moved to another space" without names; `ConversationSpaceMoveMarker`), also after a reload. Hosts: translate the two new web texts. Moves made before this version have no line. — `ddd-module-agents-specialist` › `references/agent-space-anchors.md` ("The timeline line of a move": row type, label, text constant, writer, failure handling, web marker, override point) and `references/override-points.md` (row `AgentSpaceMovesService`: `buildMovedTimelineLineText()`); `web/README.md` (agent spaces: `ConversationSpaceMoveMarker`, `AGENT_SPACE_MOVED_ROW_LABEL`, `parseSpaceMoveLine()`, `isSpaceMoveLine()`, the two texts); `web/src/provider/i18n-hints.json` (hints of the two texts); docblocks of `appendMovedTimelineLine()` / `findNameOfAgentSpaceForMove()` (protected, class-level knowledge)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationMessagesService::appendPlatformTimelineLineAsInboundWriter()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::MOVED_TIMELINE_LINE_TEXT` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-specialist` description already routes "agent spaces (… move, preview …)" and its topic table row points the move to `agent-space-anchors.md`; no description change needed
- References and READMEs updated: `agent-space-anchors.md`, `override-points.md`, `web/README.md` (all with the change, checked: symbols and names match the code); nothing added by this pass
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed; `buildMovedSignalText()` keeps its signature (names now through `findNameOfAgentSpaceForMove()`, same values); the class docblock of `AgentSpaceMovesService` now states the line before the signal; "the move's signal is model-only" still holds; no other package links these symbols
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "After moving a conversation into the shared space the chat shows nothing — how does the person see the move?" → `ddd-module-agents-specialist` (agent-space-anchors › The timeline line of a move); "How do I change the text of the line a conversation move leaves in the chat, or translate the marker?" → `ddd-module-agents-specialist` (override-points › `AgentSpaceMovesService`, agent-space-anchors; web/README for the two texts)
