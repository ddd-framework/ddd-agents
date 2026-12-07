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

- Pending: to be done by a session that did not build the change, before the tag. Also to check there: the Gmail
  test `testGmailTakesTheDispositionThenTheTypeNameThenItsOwnFileName` needs `google/apiclient` (skipped without it).
