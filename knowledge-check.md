# Knowledge check 0.43.0

Version: 0.43.0
Since: v0.42.0

## Changelog entries

- **Added: files on outgoing mails.** `draftMail` and `sendMail` take `files` (references or drive paths: a drive file, a mail attachment `mail/…`, a chat file; at most `AI.agentConnections.operationLimits.mailMaxFiles`, default 10, together at most `operationLimits.mailFilesMaxBytes`, default 25 MB; `AgentLimitSettings::MAIL_MAX_FILES`, `MAIL_FILES_MAX_BYTES`). Each file is resolved and checked by the file flow rule (`FileFlowPolicyService`, target store `mail`, audience INTERNAL when every recipient is internal, else SHARED) before its bytes are read. The draft keeps name, type, size and the sha256 of the bytes as read (`AgentConnectionMailDraft::$attachments`, part of the step content hash). The send reads the bytes again and refuses a file whose content is no longer what the owner said yes to (the hash, or the size where the source states no hash; `AgentConnectionMailFilesService::attachUploads()`, `isContentAsDrafted()`). The Slack post files share the resolver (`AgentConnectionOutgoingFilesService`; `AgentConnectionChatPostFilesService` delegates to it, and its texts and limits are unchanged). — `ddd-module-agents-tools-specialist` › agent-connections.md ("Files, forwards and signatures of outgoing mails": resolver, flow rule target `mail`, content check at send), routing row in SKILL.md; `ddd-module-agents-specialist` › host-limit-settings.md (`mailMaxFiles`, `mailFilesMaxBytes`); agent skill `config/app/AI/Skills/Agent/Connections/Mail.md` ("Files")
- **Added: forward and sender.** `forwardOfMessageId` / `forwardOfThreadId` quote a read mail below the text ("Fwd:" subject) and attach its files (`withoutOriginalAttachments` leaves them out; pictures in its text are left out). `fromAddress` sends as a listed send-as address. — agent-connections.md ("Forward and sender"); agent skill Mail.md ("Forward", "Sender")
- **Added: MIME with files for Gmail, SMTP and FAKE.** `AgentConnectionMimeMessageBuilder::build()` nests `multipart/mixed` › `multipart/related` (pictures by `cid:`) › `multipart/alternative` only where parts exist (a mail without files is unchanged). It names files in ASCII and RFC 2231 form (`buildAsciiFileName()`, `buildRfc2231FileName()`), removes every control character from a header value, marks every mail `X-Agent-Composed: yes`, and refuses a draft whose files were not read. Gmail uploads a mail above 4 MB as a multipart upload and refuses one above 35 MB. — agent-connections.md ("MIME": nesting, both file name forms, folding, `X-Agent-Composed`, Gmail upload thresholds)
- **Added: reading the parts of a mail.** Attachments carry `isInline`, `contentId` and `isMessage`. A part without a name gets one (`image-<part>.<ext>`, `<subject>.eml`, cleaned like every attachment name). A forwarded mail (`message/rfc822`) is one attachment whose text `readDocument` reads (`MimeTextExtractor::describeMessage()`). This works for Gmail, IMAP and FAKE. `MailThread` rows carry `fileReference`, `isInline` and `isMessage`; `MailDraftPreview` carries `fromAddress`, `attachments`, `signatureText` and `quotedText`. — agent-connections.md ("Reading the parts of a mail"); `ddd-module-agents-widgets-specialist` › widget-classes-and-wire-names.md (`MailThread`, `MailDraftPreview` fields)
- **Added: mail signatures.** New tables: - `AgentConnectionMailSignatures`: one row per connection and send-as address, with source GMAIL or MANAGED, auto-append and the current version. - `AgentConnectionMailSignatureVersions`: append-only versions with origin, evidence, layout and logo. — agent-connections.md ("Signatures": tables, tools table, auto-append, HTML sanitising and pixels, Gmail scope, IMAP, before the DDL); agent skill Mail.md ("Set up a signature", "Signature"); `ddd-module-agents-specialist` › host-limit-settings.md (`mailSignatureDerivationMailCount`)
- **Added: mail signature widgets and the admin section "Signature".** New widgets: - `MailSignatureProposal` (`deriveMailSignature`); - `MailSignatureDesign` (`proposeMailSignatureDesign`: light and dark in sandboxed frames, and text); - `MailSignatureChange` (the step proposal of `setMailSignature`, kinds SET and REVERT). — `ddd-module-agents-widgets-specialist` › widget-classes-and-wire-names.md (three rows); `ddd-module-agents-specialist` › admin-views.md (trait row, section "Signature", `onDraftSignatureWithAgent`), admin-exports.md (`hasAgentConnectionMailAccess`); web/README.md
- **Fixed: a list of addresses in one recipient value counted as internal.** A recipient is internal only as the connection's own address or one well-formed address of `internalEmailDomains` (`AgentConnectionOperationsService::isInternalRecipientAddress()`). Before, `a@outside.example, b@team.example` in one value was judged by its last domain: a SEND_BY_RULE step ran without a yes, and the files of such a mail were checked for the audience INTERNAL. — agent-connections.md (files section and the SEND_BY_RULE line: one well-formed address each)
- **Fixed: a long file name made a header line longer than RFC 5322 allows.** Its `Content-Disposition` is folded and the RFC 2231 form split into sections (`AgentConnectionMimeMessageBuilder::buildRfc2231FileNameSections()`). — agent-connections.md ("MIME", members by full name)
- **Fixed: untranslated mail widget texts.** "Sender not verified" (mail list, thread) and the origin of a draft's file ("Mail attachment, …", "Chat file, …") are text keys now. — web/src/i18n-keys.json (the text keys); no skill text: translating keys is the existing web/README.md section
- **Fixed: a set element passed by reference in the Slack post files.** `AgentConnectionChatPostFilesService` passed a call result to `ObjectSet::add()`. In a debug kernel this threw, so a post with files failed in development only. A contract test now refuses this shape in the whole package (`ObjectSetElementsArePassedAsVariablesTest`). — `ddd-module-agents-tools-specialist` › traps.md ("Package maintainer traps": `ObjectSet::add()` by reference, the contract test)
- **Host steps:** - **DDL** (additive, two new tables; with the host's table prefix). The code runs before it: no signature is read or appended, every signature write answers that the tables are missing (`AgentConnectionMailSignatureSchemaService`), mails with files, forwards and send-as work, and `app:agent:check-installation` warns. — agent-connections.md ("Before the DDL"), `ddd-module-agents-specialist` › admin-views.md (mount the trait, reconsent `withMailSignaturePermission`); the DDL itself stays in the changelog

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AdminAgentConnectionMailSignaturePostRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionMailSignaturePostRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionMailSignaturesGetRequestDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionMailSignaturesGetRequestDto.php | left out: *RequestDto |
| `AdminAgentConnectionMailSignaturesGetResponseDto` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionMailSignaturesGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentConnectionMailSignaturesTrait` | src/Presentation/Api/Admin/Connections/AdminAgentConnectionMailSignaturesTrait.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AdminAgentConnectionOAuthStartPostRequestDto::$withMailSignaturePermission` | src/Presentation/Api/Admin/Connections/Dtos/AdminAgentConnectionOAuthStartPostRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailAttachment::$contentId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment::$isInline` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment::$isMessage` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment::buildGeneratedFileName()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment::isInlinePart()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment::withPlacement()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailComposeRequestDto::$files` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailComposeRequestDto::$forwardOfMessageId` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailComposeRequestDto::$forwardOfThreadId` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailComposeRequestDto::$fromAddress` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailComposeRequestDto::$withoutOriginalAttachments` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailComposeRequestDto::$withoutSignature` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailComposeRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailDraft::$attachments` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$forwardOfMessageId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$fromAddress` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$quotedText` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$signatureHtml` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$signatureText` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::$signatureVersionId` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::buildTextBody()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::getUploads()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::hasAttachments()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraft::setUploads()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraft.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraftAttachment` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraftAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailDraftAttachments` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailDraftAttachments.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailFilesService` | src/Domain/AI/Services/Connections/AgentConnectionMailFilesService.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionMailMessage::$isComposedByAgent` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailMessage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSendAsAddress` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailSendAsAddress.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSendAsAddresses` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailSendAsAddresses.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignature` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignature.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureChange` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureChange.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureDesign` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureDesign.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureDesigns` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureDesigns.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureEvidence` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureEvidence.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureMcpResponseDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailSignatureMcpResponseDto.php | left out: *ResponseDto |
| `AgentConnectionMailSignatureOverview` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureOverview.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureOverviews` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureOverviews.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureRequestDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionMailSignatureRequestDto.php | left out: *RequestDto |
| `AgentConnectionMailSignatureSchemaService` | src/Domain/AI/Services/Connections/AgentConnectionMailSignatureSchemaService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureService` | src/Domain/AI/Services/Connections/AgentConnectionMailSignatureService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureVariant` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureVariant.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureVariants` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureVariants.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureVersion` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureVersion.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureVersions` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatureVersions.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatureVersionsService` | src/Domain/AI/Services/Connections/AgentConnectionMailSignatureVersionsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignatures` | src/Domain/AI/Entities/Connections/AgentConnectionMailSignatures.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailSignaturesService` | src/Domain/AI/Services/Connections/AgentConnectionMailSignaturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailUpload` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailUpload.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailUploads` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailUploads.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::BASE64_LINE_LENGTH` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::MAXIMUM_HEADER_LINE_LENGTH` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::RFC2231_SECTION_LENGTH` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::buildAsciiFileName()` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::buildHtmlDocument()` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::buildRfc2231FileName()` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMimeMessageBuilder::buildRfc2231FileNameSections()` | src/Domain/AI/Services/Connections/Adapters/Mime/AgentConnectionMimeMessageBuilder.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOperationsService::isInternalRecipientAddress()` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOutgoingFile` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionOutgoingFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOutgoingFiles` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionOutgoingFiles.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOutgoingFilesService` | src/Domain/AI/Services/Connections/AgentConnectionOutgoingFilesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionStepArguments::$mailSignatureChange` | src/Domain/AI/Entities/Connections/AgentConnectionStepArguments.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_DEFAULT_MAILS` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_MAXIMUM_MAILS` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVATION_MINIMUM_MAILS` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_DERIVED_NOTE` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_DESIGNS_SHOWN` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_LINES_UNKNOWN` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::SIGNATURE_PROPOSAL_SHOWN` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::buildForwardedText()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::deriveMailSignature()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `AgentConnectionsMailMCPPackage::describeDraftExtras()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::proposeMailSignatureDesign()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionsMailMCPPackage::setMailSignature()` | src/Presentation/Mcp/Client/Connections/AgentConnectionsMailMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentLimitSettings::MAIL_FILES_MAX_BYTES` | src/Domain/AI/Libs/Settings/AgentLimitSettings.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentLimitSettings::MAIL_MAX_FILES` | src/Domain/AI/Libs/Settings/AgentLimitSettings.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentLimitSettings::MAIL_SIGNATURE_DERIVATION_MAIL_COUNT` | src/Domain/AI/Libs/Settings/AgentLimitSettings.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `DBAgentConnectionMailSignature` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignature.php | left out: DB* |
| `DBAgentConnectionMailSignatureModel` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignatureModel.php | left out: DB*Model |
| `DBAgentConnectionMailSignatureVersion` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignatureVersion.php | left out: DB* |
| `DBAgentConnectionMailSignatureVersionModel` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignatureVersionModel.php | left out: DB*Model |
| `DBAgentConnectionMailSignatureVersions` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignatureVersions.php | left out: DB* |
| `DBAgentConnectionMailSignatures` | src/Domain/AI/Repo/DB/Connections/DBAgentConnectionMailSignatures.php | left out: DB* |
| `FakeMailAgentConnectionAdapterTrait::listSendAsAddresses()` | src/Domain/AI/Traits/Connections/FakeMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `FakeMailAgentConnectionAdapterTrait::readSentMails()` | src/Domain/AI/Traits/Connections/FakeMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `FakeMailAgentConnectionAdapterTrait::updateSendAsSignature()` | src/Domain/AI/Traits/Connections/FakeMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleAgentConnectionAdapter::MAIL_SIGNATURE_SCOPES` | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleAgentConnectionAdapter::isMailSignatureScopeGranted()` | src/Domain/AI/Services/Connections/Adapters/Google/GoogleAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleMailAgentConnectionAdapterTrait::GMAIL_MAXIMUM_MESSAGE_BYTES` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-specialist/references/host-limit-settings.md |
| `GoogleMailAgentConnectionAdapterTrait::GMAIL_RAW_UPLOAD_THRESHOLD_BYTES` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleMailAgentConnectionAdapterTrait::listSendAsAddresses()` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleMailAgentConnectionAdapterTrait::readSentMails()` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleMailAgentConnectionAdapterTrait::updateSendAsSignature()` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailDraftPreviewConversationWidget::$attachments` | src/Domain/AI/Entities/Conversations/Widgets/MailDraftPreviewConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `MailDraftPreviewConversationWidget::$fromAddress` | src/Domain/AI/Entities/Conversations/Widgets/MailDraftPreviewConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailDraftPreviewConversationWidget::$quotedText` | src/Domain/AI/Entities/Conversations/Widgets/MailDraftPreviewConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailDraftPreviewConversationWidget::$signatureText` | src/Domain/AI/Entities/Conversations/Widgets/MailDraftPreviewConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailDraftPreviewConversationWidget::isFilledField()` | src/Domain/AI/Entities/Conversations/Widgets/MailDraftPreviewConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailSignatureChangeConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/MailSignatureChangeConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `MailSignatureDesignConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/MailSignatureDesignConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `MailSignatureProposalConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/MailSignatureProposalConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `MailSignaturesAgentConnectionAdapter` | src/Domain/AI/Services/Connections/Adapters/MailSignaturesAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MimeTextExtractor::describeMessage()` | src/Domain/AI/Services/Connections/Adapters/Imap/MimeTextExtractor.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MimeTextExtractor::findAttachmentNames()` | src/Domain/AI/Services/Connections/Adapters/Imap/MimeTextExtractor.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MimeTextExtractor::findDecodedPart()` | src/Domain/AI/Services/Connections/Adapters/Imap/MimeTextExtractor.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `SentMailsAgentConnectionAdapter` | src/Domain/AI/Services/Connections/Adapters/SentMailsAgentConnectionAdapter.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `hasAgentConnectionMailAccess` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/admin-exports.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a fresh session that neither built nor ingested the change, checked against the code (`git diff v0.42.0..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed.

- Review of the change:
  - MIME: every header value goes through `cleanHeaderValue()` (C0 controls and DEL, CR/LF included); the subject is
    RFC 2047 encoded, file names come as an ASCII fallback (quotes, backslashes, non-ASCII as `_`) and RFC 2231
    (percent-encoded), the content type is allow-listed by pattern, the Content-ID cleaned; boundaries carry 12 random
    bytes. Found: a long non-ASCII name made the `Content-Disposition` line longer than 998 characters; fixed (folded,
    RFC 2231 sections, test). The signature HTML is inserted after the body's own sanitising, but it is never model
    text: it is either a package layout (every value escaped, logo only `cid:` or an https address) or passed
    `sanitizeForeignHtml()` at every entry point (admin by hand, Gmail import and sync, provider list, and again in
    `executeChange()` for any HTML without a layout; a revert copies a stored, already sanitised version).
  - Files: the draft keeps the source's sha256 and the size; `attachUploads()` reads the bytes again under the
    caller's rights, asks the flow rule again (a rule that now wants a yes the step did not ask is refused) and refuses
    a changed hash. A source that states no sha256 is compared by size only (documented in `isContentAsDrafted()`;
    the mail attachment source is immutable by message id). Found: the audience of the rule (INTERNAL vs SHARED) and
    the SEND_BY_RULE check judged a recipient value by its last `@`, so `a@outside.example, b@team.example` in one
    value counted as internal and went out under that audience and, at SEND_BY_RULE, without a yes. Fixed for both
    (`AgentConnectionOperationsService::isInternalRecipientAddress()`: own address or one `FILTER_VALIDATE_EMAIL`
    address of an internal domain), test added.
  - Signature HTML: tracking pixels removed before and after Core's sanitiser (attribute, style, hidden), 64 KB cap,
    a parse failure drops the HTML (fail closed). Remote pictures: an https logo the owner chose stays (as Core's
    sanitiser keeps https images); the web preview renders in `sandbox=""` frames with a CSP of `img-src https: data:`
    and no referrer, so the owner's browser may load that chosen logo, nothing else.
  - Consent: `setMailSignature` is MAIL:UPDATE through `runOutwardStep()` (consent at the connection's level, step
    proposal `MailSignatureChange`); Gmail's `sendAs.patch` runs only in `executeChange()` after the yes, or on a
    person's own admin step behind `requireManageableConnection()`. The two READ tools write no provider state; they
    mirror Gmail's current signature into a version (`syncFromProvider()`), which needs the tables.
  - OAuth: `gmail.settings.basic` is in no level; it is added only by a reconsent with `withMailSignaturePermission`,
    with `include_granted_scopes`, so existing grants keep every level, and `canSetAtProvider()` falls back to MANAGED.
  - Rights: both repositories read only rows of a connection the signed-in account owns, return `true` where they add
    conditions, refuse create with rights on, versions are append-only. The service reads and writes with rights off
    after the tool's connection gate or the admin manage check. The admin list shows versions to any account that may
    read the connection (a signature is what every recipient sees); syncing and every change need the manage check.
    Every admin route goes through `requireConnectionsAccount()` (feature switch, then the access hook) before any
    lookup.
  - Before the DDL: reads answer empty, `applyToDraft()` appends nothing, every write calls `requireSignatureTables()`
    first (`setMailSignature` before the owner is asked); covered by `MailSignaturesBeforeTheirTablesDatabaseTest`.
  - Auto-append: `applyToDraft()` once per draft, skipped when the body already ends with it (normalised); the text part
    is body, `-- ` block, then the quote; the HTML part body, signature, then the escaped quote. Gmail's API adds no
    signature of its own to a raw message, so a GMAIL source is appended once by the package.
  - `.eml`: `MimeTextExtractor` is a string parser (depth and part caps), HTML text through `SafeXml`
    (`AgentConnectionHtmlTextExtractor`); readDocument reads `message/rfc822` or `.eml` as a described mail, never as
    executable or raw MIME; a generated `.eml` name passes `AgentConnectionMailAttachmentFileName::cleanFileName()`.
  - Conventions: no `private` / `final`; typed sets for uploads, attachments, send-as addresses, variants, designs;
    `array{0: string, 1: string}` only on the protected MIME helper. Examples in docs and tests are neutral.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist`: description
  already names "a mail attachment, file or signature"; its AgentConnections routing row names files, forwards,
  send-as, signatures, the scope and the tables before their DDL. Widgets and admin skills: new rows in their
  references (descriptions already route "adding a widget type" and "mounting an agent admin screen").
- References and READMEs updated: tools › agent-connections.md (this pass: the one-address rule, folding of long
  names, the new members), traps.md (this pass: `ObjectSet::add()` by reference); widgets ›
  widget-classes-and-wire-names.md; agents-specialist › admin-views.md, admin-exports.md, host-limit-settings.md;
  web/README.md; agent skill `Agent/Connections/Mail.md`.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or
  removed; `AgentConnectionChatPostFilesService` keeps its texts and limits and delegates. Searched skills, the agent
  skills and READMEs for statements that mail tools cannot attach, forward or sign: none.
- Standards (`ddd-standards`): no own token or signed link, no secret, no env variable; the limits are settings
  (`AgentLimitSettings`, config). Foreign input: HTML through Core's sanitiser and `SafeXml`, names through
  `UnsafeNameCharacters` / the attachment name cleaner. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Attach a drive file to a mail." → `ddd-module-agents-tools-specialist` (description: "a mail attachment, file or
    signature"; routing row › agent-connections.md, "Files, forwards and signatures of outgoing mails"): `files` on
    `draftMail`/`sendMail`, limits, the flow rule target `mail`.
  - "Forward a mail with its attachments." → same skill › agent-connections.md ("Forward and sender"):
    `forwardOfMessageId`, `withoutOriginalAttachments`.
  - "The agent should copy my signature from sent mails." → `ddd-module-agents-tools-specialist` › agent-connections.md
    ("Signatures": `deriveMailSignature`, then `proposeMailSignatureDesign`, `setMailSignature`); the agent's own
    wording: agent skill Mail.md ("Set up a signature").
  - "Set the Gmail signature." → same reference ("Gmail": `gmail.settings.basic` via reconsent
    `withMailSignaturePermission`, else MANAGED); the admin drawer: `ddd-module-agents-specialist` › admin-views.md
    ("Signature").
  - "A mail with files was refused although the recipients are internal." → agent-connections.md (one well-formed
    address per recipient, `internalEmailDomains`).
  - "A signature widget renders nothing." → `ddd-module-agents-widgets-specialist` › widget-classes-and-wire-names.md
    (`MailSignatureProposal`, `MailSignatureDesign`, `MailSignatureChange`).
