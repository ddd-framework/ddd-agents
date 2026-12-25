# Knowledge check 3.31.2

Version: 3.31.2
Since: v3.31.1

## Changelog entries

- **The picture anchor never lands on a system note.** With the opt-in anchor on (`AI.toolCallImageStore.retention.promptCacheAnchor`, still off by default), its marker now goes on the newest tool result or owner message with text before the oldest picture result, never on a system or developer note the harness wrote (`ArgusAIAgentConversation::addPromptCacheBreakpointToLastConversationTextMessageBefore()`); the other markers (image retention cut, reasoning cut, previous call's row, stable prefix) keep `addPromptCacheBreakpointToLastTextMessageBefore()`. Hosts with the anchor off: nothing changes on the wire. — `ddd-module-agents-context-specialist` › references/prompt-cache-and-stable-prefix.md (section 2, "The picture anchor — opt-in, off by default": the measurement with the failed request's snapshot, the anchor on a tool result or owner message since 3.31.2, the new method, switch on still only with a pinned Anthropic route; section 2's description of where every call marks) and references/tool-picture-store.md (section 1.3: where the anchor's marker sits)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ArgusAIAgentConversation::addPromptCacheBreakpointToLastConversationTextMessageBefore()` | src/Domain/AI/Repo/Argus/Conversations/ArgusAIAgentConversation.php | .claude/skills/ddd-module-agents-context-specialist/references/prompt-cache-and-stable-prefix.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. `ddd-module-agents-context-specialist` already routes the prompt cache and the picture store. The one new symbol is named by a reference (coverage: 1 of 1).
- References and READMEs updated: with the change prompt-cache-and-stable-prefix.md (section 2, the anchor paragraph). In this pass: prompt-cache-and-stable-prefix.md (section 2 still said every call marks "the last text entry" before the oldest picture result — now the last tool result or owner message with text, never a system or developer note) and tool-picture-store.md (section 1.3: the anchor's marker sits on the newest tool result or owner message with text, never a system note). README.md and config-map.md need no change: the setting, its default and its route advice are unchanged.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed; `addPromptCacheBreakpointToLastTextMessageBefore()` stays for every other marker. `grep -R` over `.claude/skills` for "last text entry", "text entry before", "before the oldest picture": the remaining "last text entry" sentences describe the image retention cut, the reasoning cut and the previous call's row, which still use the unchanged method, so they stay true.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "With the picture cache anchor switched on, which message gets the cache marker — can it fall on a `[SIGNAL:plan]` system note?" → `ddd-module-agents-context-specialist` › prompt-cache-and-stable-prefix.md (section 2, "The picture anchor — opt-in, off by default") / tool-picture-store.md (section 1.3).
