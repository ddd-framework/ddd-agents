# Knowledge check 0.27.0

Version: 0.27.0
Since: v0.26.7

Mail attachments become files of the package's file source `mail` (`mail/<connectionId>-<messageId>-<part>`): read
through the connection gate, copied by `copyFiles`, read by `readDocument(s)` and `viewImages` without code of their
own. The tool-result injection screen asks about mail and calendar results as correspondence to a human recipient, and
the guidance lines of the mail and agenda reads move into the platform note. Breaking host step: a host mail adapter
implements `readMailAttachment()`.

## Changelog entries

- **Breaking (host step): mail adapters read one attachment.** — tools skill references/agent-connections.md ("Mail
  attachments as files", host step) and references/file-sources-in-the-drive-tools.md ("Mail attachments")
- **Added: mail attachments are files (`mail/<id>`).** — references/file-sources-in-the-drive-tools.md (reference
  form, gate, call context, facts, cap, audience, flow-rule override, offer), references/agent-connections.md, tools
  SKILL.md (Drive mounts, description), agent skill `Agent.Connections.Mail` (Attachments)
- **Added: the running tool call for ports without call context.** — references/file-sources-in-the-drive-tools.md
  ("Call context"), tools SKILL.md
- **Changed: the tool-result screen asks about mail as correspondence.** — decisions-and-guards
  references/injection-defence.md ("The wording follows the content kind", option b as a follow-up), tools
  references/tool-attributes.md (`contentKind`)
- **Changed: guidance of the mail and agenda reads moved into the platform note.** — references/injection-defence.md,
  references/agent-connections.md
- **Fixed: failures on our side no longer pause a connection; an ended grant outside the gate gets its status.** — tools references/agent-connections.md ("Provider errors and
  the auto-pause": the counting table, the callers, the refusal of an auto-paused connection, no push or mail notice;
  the grant section points to it)

## New symbols

- `AgentConnectionMailAttachmentContent`, `AgentConnectionMailAttachmentContent::buildTooLargeText()` — the adapter's
  answer and its refusal text (agent-connections.md host step)
- `AgentConnectionMailAttachmentReference` (`ID_PATTERN`, `tryFromId()`) — file-sources-in-the-drive-tools.md
- `AgentConnectionMailAttachmentFileSourceService` (`isAvailable()`, `findAudienceOfConnection()`) — same
- `AgentToolCallScopeService` (`enterToolCall()`, `leaveToolCall()`, `findRunningToolCallProvenance()`,
  `rememberForToolCall()`, `findRememberedForToolCall()`) — same, changelog
- `MailAgentConnectionAdapter::readMailAttachment()`, with its implementations
  `FakeMailAgentConnectionAdapterTrait::readMailAttachment()`, `GoogleMailAgentConnectionAdapterTrait::readMailAttachment()`
  and `ImapSmtpAgentConnectionAdapter::readMailAttachment()` — the IMAP read uses `ImapClient::fetchBodyPart()` and
  `ImapClient::fetchBodyPartMimeHeaders()` (the part's transfer encoding); provider calls as named in the reference
- `AgentConnectionMailAttachment::$fileReference`; `AgentConnectionMailAttachment::isKnownToBeLargerThan()` — the cap
  check from the stated size before the fetch
- `AgentConnectionsConfiguration::getMailAttachmentMaxBytes()`, `AgentConnectionsConfiguration::DEFAULT_MAIL_ATTACHMENT_MAX_BYTES`
  (config key `mailAttachmentMaxBytes`, 25 MiB)
- `AgentConnectionsMailMCPPackage::MAIL_ATTACHMENT_REFERENCES_NOTE`
- `AgentConnectionResultMcpResponseDto::addPlatformNoteLine()` (now a `MCPToolResponsePlatformNoteProvider`)
- `MCPToolReturnsUntrustedContent::$contentKind`, `MCPToolReturnsUntrustedContent::CONTENT_KIND_WEB_TEXT`,
  `MCPToolReturnsUntrustedContent::CONTENT_KIND_CORRESPONDENCE`, `MCPToolReturnsUntrustedContent::CONTENT_KINDS`,
  `MCPToolReturnsUntrustedContent::findContentKindOfToolName()`
- `ArgusAgentToolResultInjectionDecision::$contentKind`, `ArgusAgentToolResultInjectionDecision::buildCorrespondenceQuestions()`

- `AgentConnectionInternalFailureException`, `AgentConnectionResponseTooLargeException`,
  `AgentConnectionCredentialsUnavailableException`, `AgentConnectionMailAttachmentTooLargeException`;
  `AgentConnectionsService::recordProviderCallFailure()`, `AgentConnectionsService::isInternalProviderCallFailure()`,
  `AgentConnectionsService::INTERNAL_FAILURE_CLASSES`, `AgentConnectionsService::FAILURE_OUTCOME_GRANT_REVOKED`,
  `AgentConnectionsService::FAILURE_OUTCOME_EXPIRED`, `AgentConnectionsService::FAILURE_OUTCOME_COUNTED`,
  `AgentConnectionsService::FAILURE_OUTCOME_NOT_COUNTED`, `AgentConnectionsService::isPausedAfterProviderErrors()`,
  `AgentConnectionsService::getPauseAfterConsecutiveErrors()`, `AgentConnectionsService::PAUSE_AFTER_CONSECUTIVE_ERRORS_LIMIT`,
  `AgentConnectionsService::DEFAULT_PAUSE_AFTER_CONSECUTIVE_ERRORS`; `AgentConnectionOperationsService::buildPausedAfterProviderErrorsText()`
  — agent-connections.md ("Provider errors and the auto-pause")
- `GoogleAgentConnectionAdapter::GMAIL_UNKNOWN_ID_STATUSES`, `ImapSmtpAgentConnectionAdapter::findMaximumEncodedBytes()`
  — file-sources-in-the-drive-tools.md ("Not found", the IMAP read)

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change (adversarial review of the three commits since v0.26.7 and of the
follow-up fix commit), against the changelog entries, the tools, decisions-and-guards references and the agent skill:

- **Mail attachments as files:** the reference form is checked strictly before any lookup
  (`AgentConnectionMailAttachmentReference::ID_PATTERN`), again in every adapter and in `ImapClient` (digits and dots
  only for a part, so no IMAP command can be built from it; the Gmail attachment id is taken from the part, never from
  the caller). The connection is resolved like the mail tools do (the call's account and reach); an unreachable
  connection, a malformed id, no running tool call, an unknown mail (Gmail 404/400 included) and a missing part all
  answer "not found". Labels are checked fail closed after the read; facts (type, size, sha256, pixel size) are
  measured from the bytes; `isContentUntrusted` is set; the cap holds before the fetch (stated size) and after it
  (bytes) for Gmail, IMAP and FAKE. The audience follows the MAIL release (file-sources-in-the-drive-tools.md,
  "Audience") — matches the code.
- **Correspondence wording:** text addressed to an AI and any claim of approval or authority for an action of the
  assistant still flag, also as a statement; the platform note carries only the package's constant lines, never mail
  text (injection-defence.md) — matches the code and the wording test.
- **Auto-pause:** one rule for the gate and the callers outside it (`recordProviderCallFailure()`); no exception that
  carries a provider's answer is on `INTERNAL_FAILURE_CLASSES` directly or by subclass;
  `AgentConnectionCredentialsUnavailableException` is thrown only where the stored credentials cannot be read here
  (none stored, a system secret not set, a key that does not decrypt them), never after a provider's refusal. Gmail
  401/403/500 on an attachment read still throw and count; the counter resets on success; the refusal text of an
  auto-paused connection carries `lastErrorText` (no tokens or credentialed URLs in the shipped adapters' messages).
  The counting table in agent-connections.md matches the code.
- **Host steps** in the changelog: `readMailAttachment()` (with the too-large exception and null for unknown ids), a
  file source named `mail`, the flow-rule branch for PERSONAL files, a host copy of `Mail.md`, the optional
  `contentKind` and the optional internal-failure exception — complete.
- **Checked:** `vendor/bin/phpunit` green; the Gmail tests that need `google/apiclient` (skipped here) pass in a
  scratch copy with the library installed; `ddd-knowledge-check release --since v0.26.7` names every new symbol, with no
  consistency finding.
