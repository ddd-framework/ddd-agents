# Knowledge check 1.1.1

Version: 1.1.1
Since: v1.1.0

## Changelog entries

- **Mail: a reply left without its thread fields is named as a new mail** (`draftMail` / `sendMail` without
  `threadId` and `inReplyToInternetMessageId` to the sender of a thread the conversation read; the note
  `AgentConnectionsMailMCPPackage::NEW_MAIL_TO_THREAD_SENDER_NOTE`, at most
  `AgentConnectionsMailMCPPackage::MAX_READ_THREADS_CHECKED_FOR_NEW_MAIL_NOTE` threads; on the consent refusal of a
  send). — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("A reply sent as a new mail": which
  threads, the gated and audited re-read, the read cache and its scope, a read on another connection, what the note
  quotes, never stops the mail) and SKILL.md (the AgentConnections routing row names a reply that went out as a new
  mail).
- **Mail: the reply-mail note quotes the sender's internet message id only when it is a plain msg-id**
  (`AgentConnectionsMailMCPPackage::QUOTABLE_INTERNET_MESSAGE_ID_PATTERN`). — `ddd-module-agents-tools-specialist` ›
  references/agent-connections.md (same block: the id comes from the other party's header, quoted only when it
  matches, else the fallback text).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionsMailMCPPackage::MAX_READ_THREADS_CHECKED_FOR_NEW_MAIL_NOTE` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::NEW_MAIL_TO_THREAD_SENDER_NOTE` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::QUOTABLE_INTERNET_MESSAGE_ID_PATTERN` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. The tools skill's description is at 1,021 of
  1,024 characters and stays unchanged; it routes connection mail tools ("a mail attachment or signature",
  "connection permissions"), and its AgentConnections routing row now names "a reply that went out as a new mail".
- References and READMEs updated: agent-connections.md, in the feature commit and completed by this pass: the re-read
  runs through `runRead()` (usable connection, audience, level) with one audit row per read; its cache is the
  connection read cache (`AgentConnectionReadCacheService::DEFAULT_TTL_SECONDS`, per connection and access, not per
  turn), and the `readMailThread` tool's own read is not cached, so the first re-read asks the provider; a side that
  names no connection counts; what the note quotes; a lost run claim or the time limit still reach the loop.
  Checked in the code: the hint never blocks a draft or send (every read failure is caught; the boundary lookup it
  shares already ran in `requireThreadWithinLabels()` before the step); the sender's address printed equals a `to`
  address of the call (no display name, subject or body); the thread id is the conversation's own read argument.
- Found and fixed (separate `fix:` commit): the internet message id from the other party's header was quoted into the
  trusted note under the pattern `^<?[^\s<>]+@[^\s<>]+>?$` (any non-space text, unbounded), so a crafted Message-ID
  could carry the other party's words; now `QUOTABLE_INTERNET_MESSAGE_ID_PATTERN`, with tests, also for a read on
  another named connection.
- Stale knowledge removed: none; no symbol renamed or removed.
- `ddd-standards`: no token, secret or logging; foreign input (the Message-ID header) is the point fixed above.
- Public repository: the diff names no application, person or local path ("Lena Berg", "Anna (Google)" are neutral
  test examples).
- Trigger questions (a fresh session picks the right skill):
  - "The agent answered a customer's mail, but it arrived as a new mail outside the thread. Does the agent get told?"
    → `ddd-module-agents-tools-specialist` (agent-connections.md, "A reply sent as a new mail").
  - "Does the reply-mail hint cost extra Gmail reads or show up in the connection audit?" →
    `ddd-module-agents-tools-specialist` (agent-connections.md: at most three gated, audited re-reads, read cache).
