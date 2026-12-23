# Knowledge check 3.21.2

Version: 3.21.2
Since: v3.21.1

## Changelog entries

- **Web: a chat closed while its start is on its way no longer swallows the next opening request.** The chat store keeps a pending start across an unmount (so a remount still receives its answer). A new opening request handed to a newly mounted chat on the same store was held back until that start answered; the late answer then opened the first conversation and the new request was never sent. A chat now abandons a pending start that another, closed chat sent when an opening request arrives: the new start goes out at once, the late answer of the abandoned start opens nothing (token mismatch). A late failure of a replaced start also no longer puts an error card on the new one. — web/README.md ("AgentChat in a host window", row `onNewConversation`: a new opening request on a chat mounted again is sent at once, the closed chat's start abandoned, added in this pass) and .claude/skills/ddd-module-agents-widgets-specialist/references/chat-window-parts.md (paragraph after the chat's own props, same rule, added in this pass)

## New symbols

None: no public symbol is new since v3.21.1.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: none new; `ddd-module-agents-widgets-specialist` keeps its description (a bug fix, no new capability; the reference is reached through "chat-window parts")
- References and READMEs updated: web/README.md (row `onNewConversation`), widgets-specialist references/chat-window-parts.md (pending start paragraph); both described only the close-drops-the-answer case
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none stale; no symbol renamed or removed; the internal ticket key left two code comments (no knowledge named it)
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "The host sets an opening request after the user closed the chat during its start, and nothing is sent — why?" → `ddd-module-agents-widgets-specialist` (chat-window parts → web README › AgentChat in a host window); "Does the answer of a start survive a React StrictMode remount?" → same skill and reference
