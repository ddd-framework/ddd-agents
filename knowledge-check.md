# Knowledge check 3.34.1

Version: 3.34.1
Since: v3.34.0

## Changelog entries

- **Fixed: a memory stored twice is no key violation** (the write of a new memory reads the key of the unique index, scope key and content hash, before the insert and answers with the current memory holding it; a missed duplicate lookup no longer leaves a surrounding transaction rollback-only) — skill `ddd-module-agents-context-specialist` › references/memories-and-standing-directives.md, section 7 "Dedup per space" (the read before the insert through `DBAgentMemories::findCurrentMemoryByScopeKeyAndContentHashIgnoringRights()`, the remaining race caught at the insert, an edit still throws); references/private-conversations.md, section 6 "Stored form" (the same for the keyed hash of a private memory).
- **Documentation: key material of private memories** (the default `calculateKeyedHashOfAgentSpaceMemoryContent()` through `Encrypt::calculateKeyedFingerprint()` needs `APP_SECURITY_ENCRYPTION_FINGERPRINT_KEY` or the hash salt `APP_SECURITY_ENCRYPTION_SCOPE_HASH_SALT`; a codec that keys its hashes itself overrides the hook) — private-conversations.md, section 2 (the hook paragraph and "What the application does", item 3); `ddd-module-agents-specialist` › host-duties.md ("Private conversations") and override-points.md (the codec row).

## New symbols

- None. The fix is inside the protected `AgentMemoryStoreService::persistMemoryOfSourceConversation()`; no public symbol added, renamed or removed.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change needed; the context skill's description already names "a memory hits the unique key in a space" and "private (encrypted) conversations and their memories".
- References and READMEs updated: memories-and-standing-directives.md ("Dedup per space": the duplicate answered before the insert); private-conversations.md (section 2: key material of the default hash, the override when the codec keys its hashes itself; section 6: the duplicate before the insert); host-duties.md (key material, override, in the change itself); override-points.md (codec row). README needs no change (it does not describe the memory write or the hash keys).
- Stale knowledge removed: "a new memory that still collides … gets the current row back instead of a unique violation" (it now reads the row before the insert; only a race reaches the catch); "memories of private conversations need nothing more" in private-conversations.md section 2 (they need the fingerprint key or the hash salt); "optionally … for an own key" in override-points.md (the override is due whenever the codec keys its hashes itself). No sentence left says the default hook needs no key.
- Trigger questions: "Storing a memory inside my own transaction throws a unique-key violation on `uniq_virtualCurrentDedupKey` and the transaction can only roll back; why?" → `ddd-module-agents-context-specialist` (description: "a memory hits the unique key in a space") › memories-and-standing-directives.md, "Dedup per space". "Storing a memory of a private conversation throws about a missing key; which environment value does it need, and must my codec override the memory hash?" → `ddd-module-agents-specialist` › host-duties.md, "Private conversations", then the context skill's private-conversations.md, section 2.
