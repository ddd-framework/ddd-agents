# Knowledge check 3.5.4

Version: 3.5.4
Since: v3.5.3

## Changelog entries

- **No cache marker on a note the provider clears.** Every marker rule skips entries with
  `AgentMessagesRequestComposer::KEY_CLEAR_AT` (`ArgusAIAgentConversation::addPromptCacheBreakpointToLastTextMessageBefore()`
  passes over such a note to the text entry before it), and
  `ArgusAIAgentConversation::convertPromptCacheBreakpointsToAnthropicCacheControl()` never sets `cache_control` on a
  message with `clear_at` (the dropped marker does not count toward the four). — skill
  `ddd-module-agents-context-specialist` › references/prompt-cache-and-stable-prefix.md › section 2 ("Anthropic
  `cache_control`" paragraph: the rule, the provider's refusal and its OpenRouter form `authentication_error` /
  `invalid x-api-key`) and section 5a ("Notes of a call": a note with `clear_at` never carries a cache marker); skill
  `ddd-module-agents-observability-specialist` › references/debugging-a-turn.md › "The full payload and raw response"
  (the refusal text and what it means).

## New symbols

None: no public symbol is new since v3.5.3.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-context-specialist`
  (prompt-cache-and-stable-prefix.md) and `ddd-module-agents-observability-specialist` (debugging-a-turn.md). No new
  skill, no description change: the context skill's description already routes "prompt cache and stable prefix
  (breakpoints, wire APIs …)", the observability skill's routes debugging a turn and its request snapshots.
- Checked against the code: the new `continue` in `addPromptCacheBreakpointToLastTextMessageBefore()` on
  `$wireMessages[$position][KEY_CLEAR_AT]` (the search goes on to the earlier entry, so the marker lands on the last
  text entry before the note), and in `convertPromptCacheBreakpointsToAnthropicCacheControl()` the
  `prompt_cache_breakpoint` key is removed first, then a `clear_at` message is skipped before the count of
  `ANTHROPIC_MAX_CACHE_MARKERS`. `addPromptCacheBreakpointToPreviousCallsMessagesWireMessage()` already stepped back
  over `clear_at` entries before the previous call's assistant entry (unchanged). Covered by
  `CacheMarkerSkipsClearAtNotesTest` (both rules). All as documented.
- References and READMEs updated: prompt-cache-and-stable-prefix.md (sections 2 and 5a), debugging-a-turn.md (one
  sentence in the payload paragraph). README.md and web/README.md describe no cache markers; no change. The marker at
  the image retention's turn-change cut (section 5a "Pictures") uses the general method and is covered by the rule
  without its own sentence.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed. Searched `clear_at` and `cache_control` across all .md files outside node_modules and vendor: the other
  mentions (what-the-model-sees.md: the volatile tail as one `clear_at` note; console-commands.md: the reasoning
  replay probe pins calls with a `clear_at` note to Anthropic) stay true.
- ddd-standards: no token, link or HMAC format, no secret, no env variable, no new setting. Untrusted input: no new
  sink, no foreign input handled.
- Trigger questions (a fresh session picks the right skill):
  - "The first Claude call of a new turn fails with 'cache_control is not permitted on a turn-scoped system message'
    (or, over OpenRouter, `invalid x-api-key` although the key works) — where do the cache markers go?" →
    `ddd-module-agents-context-specialist` (prompt-cache-and-stable-prefix.md › section 2: no marker on an entry with
    `AgentMessagesRequestComposer::KEY_CLEAR_AT`, since 3.5.4; debugging-a-turn.md of the observability skill names
    the refusal and points there).
