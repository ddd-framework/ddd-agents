# Knowledge check 3.33.1

Version: 3.33.1
Since: v3.33.0

## Changelog entries

- **A value read empty while a private conversation is locked is never written back:** a write that carries a content column as null (a JSON document reads null while locked, e.g. a connection thread message's files) is refused like every other write of a locked private conversation; before, it stored NULL over the encoded value. — skill `ddd-module-agents-context-specialist` › references/private-conversations.md, section 4 (the entity mapping: a column carried as null counts as written) and section 6 ("Locked"); `ddd-module-agents-specialist` › host-duties.md (optional duties, "Private conversations": the host's own repositories refuse such a write while locked)

## New symbols

None: the change is in the protected `PrivateConversationContentMappingTrait::isContentFieldWrittenByOrmInstance()` (behaviour only, signature unchanged) and a new integration test.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description changed; the context skill's description already names "private (encrypted) conversations", its routing table points to references/private-conversations.md.
- References and READMEs updated: private-conversations.md section 4 now says that a column the write carries as null counts as written, so a value read empty while locked is never written back; host-duties.md "Private conversations" says the host's own repositories refuse such a write while locked. README needs no change (it describes the codec and the stored form, not the write gate of a locked conversation).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed. The previous statement "a locked conversation ... cannot be written" did not contradict the fix but was silent on a null column; it is now explicit. No other package links this place.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "An update of a locked private conversation throws AIConversationContentLockedException although the message's files were only read and not changed — why?" → `ddd-module-agents-context-specialist` (description: "private (encrypted) conversations") › private-conversations.md, sections 4 and 6. "My application's repository of a package table writes the content columns: what must it do while the conversation is locked?" → `ddd-module-agents-specialist` › host-duties.md, "Private conversations", then the context skill's private-conversations.md.
