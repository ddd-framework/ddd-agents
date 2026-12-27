# Private conversations

A conversation can keep its content private: its texts are stored only through the application's codec (encrypted
with keys the application holds), nothing is recorded beside the messages, searches and text reports leave it out,
and while the application holds no key for it the conversation is locked and skipped. An open conversation is
unchanged, byte for byte.

## The switch

- `ContextRetentionSettings::$isContentPrivate` (bool, in the existing JSON column, no DDL), read with
  `AIConversation::isContentPrivate()`, set with `AIConversation::setContentPrivate()` (persist the conversation
  afterwards). A delegated child inherits it.
- At the start: `isContentPrivate` on `AIConversationStartWithMessagePostRequestDto` (and the space start that extends
  it) and `AIConversationStartPurposePostRequestDto`; it travels as `RunSettings::$requestedContentPrivate` and is
  stamped before the first text is written.
- Switchable both ways at any time, also in the middle of a turn (a tool may call `setContentPrivate(true)`): from the
  switch on every write of the conversation follows the new value. In the switching process every object of the
  conversation counts as private from then on, also one loaded before the switch
  (`AIConversationContentCodecService::noteContentPrivacyChangeOfConversation()`); other processes read the row.
  Texts written before keep their stored form; converting existing rows is not part of this release.

## The codec

`AIConversationContentCodecService` (from the container). The application replaces it with a same-name subclass in
`App\Domain\AI\Services\Conversations\Privacy` and overrides three protected methods:

```php
protected function encryptContentOfConversation(int $conversationId, string $plainText, string $contentField): string;
protected function decryptContentOfConversation(int $conversationId, string $storedText, string $contentField): string; // throw AIConversationContentLockedException without key
protected function isContentOfConversationUnlocked(int $conversationId): bool;
```

`$contentField` is a stable column name (`AIConversationContentFields::MESSAGE_TOOL_CALL` = `AIConversationMessage.toolCall`, …):
bind it into the ciphertext as additional data. Without an application subclass a private conversation is locked
(the defaults encrypt nothing and refuse every read and write) — never written in plain text.
`calculateKeyedHashOfConversationContent()` (protected) is the keyed hash of `calculateContentKeyHash()` for keys built
from text; `AgentMemoriesService::calculateMemoryContentHash()` is the hook of the memories' duplicate hash.

Public API the package (and the application's own repositories) use: `isConversationContentPrivate()`,
`isConversationContentUnlocked()`, `assertConversationContentUnlocked()`, `encodeText()` / `decodeText()`,
`encodeJsonDocument()` / `decodeJsonDocument()`, `encodeJsonContent()` / `decodeJsonContent()`,
`encodeJsonPathValue()`, `calculateContentKeyHash()`, `buildConversationIsNotContentPrivateSqlPredicate()`, and for the
issues log `enterPrivateContentScopeOf()` / `markPrivateContentThrowableOf()` / `restorePrivateContentScopeOf()`.
`AIConversationContentCodecService::isEncodedText()` and `AIConversationContentCodecService::isEncodedJson()` tell a
stored form; `AIConversationContentCodecService::STORED_FORM_PREFIX` is its prefix.

## Stored form

- A text column: `ddd-private:v1:` + the application's ciphertext. Decoding reads the prefix, not the setting, so a
  text written before a switch and a private text after a switch back read the same way. A text that only begins
  with the prefix (typed by a person) is encoded like any other; only a stored form the codec can decrypt is kept.
- A JSON column, fail-closed, value by value: every string is encoded unless it stands under a control key at the top
  of the document or inside a structural key of the column, or on a control path. Below any other key (tool
  `arguments`, a `result`) every string is encoded, whatever its key is called. Numbers, booleans, null and property
  names stay readable. Control keys: `AIConversationContentFields::GLOBAL_CONTROL_KEYS` (`objectType`, `id`, `status`,
  `state`, `kind`, …), keys ending in `AIConversationContentFields::GLOBAL_CONTROL_KEY_SUFFIXES` (`Id`, `Ids`, `At`)
  and the column's own (`AIConversationContentField::$controlKeys`, `AIConversationContentField::$structuralKeys`,
  `AIConversationContentField::$controlPaths`; `AIConversationContentFields::TOOL_CALL_CONTROL_KEYS`,
  `AIConversationContentFields::TOOL_CALL_CONTROL_PATHS`). The roles: `AIConversationContentFields::findRoleOfKey()`
  (`AIConversationContentFields::KEY_ROLE_CONTROL`, `AIConversationContentFields::KEY_ROLE_STRUCTURAL`,
  `AIConversationContentFields::KEY_ROLE_CONTENT`), `AIConversationContentFields::isControlKeyOfContentField()`,
  `AIConversationContentFields::isControlPathOfContentField()`, `AIConversationContentField::isControlPath()`.
- Status, ids, times and tool and skill names stay plain, so every SQL condition keeps working.

## Which columns

`AIConversationContentFields::getContentFieldDefinitions()` (`AIConversationContentFieldDefinitions`,
`AIConversationContentFieldDefinitions::findByName()`; each `AIConversationContentField` with table
`AIConversationContentField::getTableName()`, column, id column, conversation column and whether it is JSON): message
text, tool call, delegation results, request snapshot, task-plan snapshot, client context; conversation summary,
episodic history, working state; turn-event payload; trace summary and payload; background job label, live note and
outcome; background tool call outcome; step confirmation arguments, lines, texts and result excerpt; file change path,
previous path and diff preview; compaction node summary and facts; memory content; write-call arguments summary and
reason; connection thread message text. The package encodes every raw write of these columns; writes through the
entity mapping are the application's repositories' (they call the same codec, so one format is stored).

## What a private conversation does not get

No trace events, no full request snapshot or retries record, no Argus request journal, no record-change capture, no
embeddings (messages, compaction nodes), no memory curation (the memory service API for the application keeps
working), no activity lines, no scorecard, no diff text of a file change, no write-call texts, no prompt cache (base
prompt, template and space context are built per turn). The client-tool request cache stores encoded values.
Searches leave it out (recall, keyword and vector searches, the package's memory search, inspect); text reports leave
it out (quality findings: `AgentConversationPopulationScope::buildMembershipConditionSql()` with
`$excludesPrivateConversations`); counts, costs and usage keep it. `DBAIConversations::buildIsContentPrivatePredicate()`
is the SQL mark of a private conversation.

## Locked

`AIConversationContentLockedException` (no 5xx, never shown in the chat; `AIConversationContentLockedException::forConversation()`,
`AIConversationContentLockedException::$conversationId`). A locked conversation is not claimed; a run that meets the
lock at a step boundary stops silently (`AgentRunRelease::afterContentLocked()`: idle, the turn stays owed, no attempt
counted); handlers (compaction, finalize, summarize, screening, resume, background jobs) and the reaper skip it, the
max-age expiry never fails it. A write that cannot be encoded is not made in plain text.

## Errors

Work on a private conversation runs inside the issues log's private content scope (mgamadeus/ddd 4.15:
`IssuesLogService::runInPrivateContentScope()`, `markPrivateContentThrowable()`): an error is logged with its class
and place only, also when it is logged later.
