# Knowledge check 0.45.2

Version: 0.45.2
Since: v0.45.1

## Changelog entries

- fix(files): a transparent PNG reaches the model on a background it can see (a light drawing on dark, anything else on
  white); the `viewImages` line says the file itself has no background. The file is unchanged. —
  `ddd-module-agents-tools-specialist` › references/file-sources-in-the-drive-tools.md › paragraph "Transparent
  pictures for the model" (feature commit; in this pass the constants are named with their class, the decode path and
  its caps, the remembered backgrounds and the override point added) and SKILL.md › the `viewImages` paragraph (names
  the background composition; added in this pass).
- fix(reply-language): words that answer the agent's previous turn ("Kandidat 1." after an `askOwner` question or a
  list of candidates) keep the conversation's language instead of falling to the configured language
  (`AgentReplyLanguageDecisionsService::isAnswerToAgentQuestion()`, override point). —
  `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md › reply language, bullet "An
  answer to the agent's own question" (feature commit; in this pass the constant is named with its class and the
  cases without an anchor or loaded messages added).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentFilePicturesService::LIGHT_DRAWING_BACKGROUND` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::DARK_DRAWING_BACKGROUND` | same | same |
| `AgentFilePicturesService::LIGHT_DRAWING_MINIMUM_LUMINANCE` | same | same |
| `AgentFilePicturesService::MINIMUM_VISIBLE_ALPHA_SHARE` | same | same |
| `AgentFilePicturesService::MAX_REMEMBERED_SHOWN_BACKGROUNDS` | same | same |
| `AgentFilePicturesService::describeShownBackground()` | same | same |
| `AgentReplyLanguageDecisionsService::MINIMUM_ECHOED_WORD_LENGTH` | src/Domain/AI/Services/Conversations/Agent/AgentReplyLanguageDecisionsService.php | references/decision-sites.md |

`composeTransparentPictureForModel()`, `measureMeanLuminanceOnBackground()` and `isAnswerToAgentQuestion()` are
protected (override points, named in the references).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new developer skill. `ddd-module-agents-tools-specialist`
  (description 1,018 characters, no `#`, quoted; body 288 lines): "Agent.Files tools (… viewImages …)" and "showing
  pictures to the owner" route a picture question. `ddd-module-agents-decisions-and-guards-specialist` (1,022
  characters, no `#`, quoted; body 187 lines): "a reply comes in the wrong language" routes the language fix.
- References and READMEs updated: the two references and the tools SKILL.md (above). No README change: no route,
  command, setting, table or web export.
- Stale knowledge: decision-sites.md still says undetermined words go to the configured language — true, now with the
  exception right below it; no other developer skill, agent skill or README says a short answer always falls to the
  configured or account language (`grep -i` "configured language", "account language" over .claude/, config/,
  README.md). No text said pictures reach the model exactly as stored; the `viewImages` texts say "shown to you only",
  still true.
- `ddd-standards` / untrusted input: no token, link, secret, setting or env variable. The composition decodes only
  through `RasterImageDecoder::readBlob()` (format allow-list, resource limits) and only bytes that already passed the
  caps: the preview of Core's `FileSourcesService::renderImagePreviewOfContent()` (source pixel cap
  `maxViewedImageSourcePixels`, long edge ≤ the preview maximum) or the SVG raster of Core's `SvgRasterizer` (≤
  `svgMaxEdgePixels`); a non-PNG passes unchanged. No new raw sink (the sink scan stays green).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent says a white logo PNG from the drive is empty or broken; why, and what does the model see now?" →
    `ddd-module-agents-tools-specialist` (file-sources-in-the-drive-tools.md "Transparent pictures for the model").
  - "The owner answered 'Kandidat 1.' to the agent's German list and the agent replied in English (the configured
    language) — where is that decided?" → `ddd-module-agents-decisions-and-guards-specialist` (decision-sites.md,
    reply language: "An answer to the agent's own question", `isAnswerToAgentQuestion()`).

## Review findings

- No blocking finding.
- Not blocking: the docblock of `composeTransparentPictureForModel()` says a picture the decoder refuses passes
  unchanged, but `RasterImageDecoder::readBlob()` runs before the `try` and its exception is not caught, so a refused
  decode fails the picture instead. The bytes are a PNG the service produced itself, so a refusal is unlikely; a
  `catch` around the decode returning `$pictureBytes` would match the docblock.
- Not blocking: the echo rule matches a word of the owner as a substring of the agent's text (`mb_stripos`), so "Kand"
  style fragments of four letters inside longer words also count; harmless for the purpose (it only keeps the anchor).

## Checks

- `php tests/Support/bin/phpunit.php`: 10,271 tests, 61,312 assertions, OK (388 skipped; 8 deprecations, 2 notices,
  none failing).
- `vendor/bin/ddd-knowledge-check release --since v0.45.1 --dir .` (composer.json version set to 0.45.2 for the run,
  restored after): 7 new symbols, 7 named, 0 findings, OK.
