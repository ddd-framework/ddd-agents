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

- Pending: to be done by a session that did not build the change, before the tag.
