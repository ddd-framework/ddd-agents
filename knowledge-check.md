# Knowledge check 0.27.1

Version: 0.27.1
Since: v0.27.0

A mail attachment gets a real name for every sink of the file source `mail`: the declared name read from the part's
headers (RFC 2231 / RFC 2047 decoded, generic names such as `attachment` counted as missing), else the mail's subject,
else `attachment-<part>`, with the extension of the measured type appended where the name lacks a fitting one.

## Changelog entries

- **Fixed: a mail attachment keeps a real name.** — tools skill references/file-sources-in-the-drive-tools.md
  ("Mail attachments": "Name (0.27.1)" with the four steps, the FAKE fixture keys in "Gate", "Facts from the bytes"
  pointing to it)

## New symbols

- `AgentConnectionMailAttachmentFileName` (`chooseDeclaredFileName()`, `chooseDeclaredFileNameFromHeaders()`,
  `isGenericFileName()`, `buildFileNameForMeasuredContentType()`, `buildNeutralFileName()`,
  `appendExtensionOfMeasuredContentType()`, `findExtension()`, `cleanFileName()`, `capFileNameKeepingExtension()`,
  `GENERIC_FILE_NAME_STEMS`, `EXTENSIONS_BY_CONTENT_TYPE`, `CONTENT_TYPES_KEEPING_ANY_EXTENSION`,
  `UNKNOWN_CONTENT_TYPES`, `MAXIMUM_FILE_NAME_CHARACTERS`, `MAXIMUM_SUBJECT_CHARACTERS`, `PART_FILE_NAME`) —
  file-sources-in-the-drive-tools.md ("Name (0.27.1)"), changelog
- `AgentConnectionMimeHeaderParameters` (`parseHeaderValue()`, `fromNameValueList()`, `findDecodedParameter()`,
  `decodeExtendedValue()`, `decodeEncodedWords()`, `MAXIMUM_HEADER_CHARACTERS`, `MAXIMUM_CONTINUATIONS`) — same
- `GoogleMailAgentConnectionAdapterTrait::chooseFileNameOfPart()`,
  `FakeMailAgentConnectionAdapterTrait::chooseFixtureAttachmentFileName()` (fixture keys `contentDispositionHeader`,
  `contentTypeHeader`) — same ("Declared name, per adapter")

## Knowledge pass (a fresh session, not the one that built the change)

- Read: CHANGELOG `## Unreleased`, tools reference file-sources-in-the-drive-tools.md › "Name (0.27.1)" against
  `AgentConnectionMailAttachmentFileName`, `AgentConnectionMimeHeaderParameters`, `ImapFetchResponseParser::readFileName()`,
  `GoogleMailAgentConnectionAdapterTrait::chooseFileNameOfPart()`, `FakeMailAgentConnectionAdapterTrait::chooseFixtureAttachmentFileName()`
  and `AgentConnectionMailAttachmentFileSourceService::buildFileFacts()`. The four steps, the order of the declared
  names, the generic stems, the subject fallback, `attachment-<part>`, the measured-type extension rule and the
  cleaning match the code; facts and read share one `FileContent`, so a copy stores the corrected name (covered by
  `AgentMailAttachmentCopyFilesTest`).
- Probed with foreign headers: `../`, `\`, `%2F` and `%00` from RFC 2231, continuations up to `*9999` (capped at
  `MAXIMUM_CONTINUATIONS`), bidi and zero-width characters, U+2028, names of only dots or spaces, unknown charsets
  (RFC 2231 and 2047), invalid UTF-8, 50 MB inputs (no ReDoS, linear time) — all end in a plain last segment or the
  neutral name, without a warning under a throwing error handler.
- The Gmail test `testGmailTakesTheDispositionThenTheTypeNameThenItsOwnFileName` and the other Gmail attachment
  tests ran green in a copy with `google/apiclient`.
- No host step: an own `MailAgentConnectionAdapter` keeps its listed name; the subject fallback and the extension apply.
- Fixed after the pass: a backticked `.dat` in the reference read as a symbol (DeveloperSkillNamesExistTest), the subject
  wording ("replaced by spaces"), and the 0.27.0 test that built `CacheCapabilityUnavailableException` with one argument
  (Core 3.61+ takes four).
