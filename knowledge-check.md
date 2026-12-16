# Knowledge check 2.28.3

Version: 2.28.3
Since: v2.28.2

## Changelog entries

- **fix(drives): pictures and contact sheets on hardened ImageMagick policies.** The composed picture of a transparent PNG (`AgentFilePicturesService`) is written through `RasterImageDecoder::setOutputFormat()` (upper-case `PNG`) instead of `setImageFormat('png')`: an allow-list `policy.xml` that lists upper-case names only refused the lower-case name in a fresh process. `AgentContactSheetService` logs once per process (warning, not per tile) when ImageMagick draws no text (no Freetype or no font) and the tile numbers are left out, instead of dropping them silently; new seams `annotateTileNumber()`, `logTextRenderingUnavailableOnce()`, `writeTextRenderingUnavailableLog()`. Nothing to do on update; Core's `app:untrusted-input:check-runtime` reports both conditions (`imagemagick-lower-case-output-format`, `text-rendering`) from its next release. — `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md › "Many pictures at a glance" (one warning per process, `drawTileNumber()` / `annotateTileNumber()`, Core's `text-rendering`; composed pictures written upper-case through `RasterImageDecoder::setOutputFormat()`; added in this pass); docblocks of `AgentContactSheetService`; Core skill `ddd-untrusted-input-specialist` (both runtime-check entries, policy template)

## New symbols

None: no public symbol is new since v2.28.2.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v2.28.2..HEAD`: `11e99abd` fix(drives), the
  same source change as on `main` (3.1.0); no other change on this maintenance line. Loaded
  `ddd-composer-update-version` (Step 5a); read `## Unreleased` and the net diff `v2.28.2..HEAD`.
- Verified against code: `AgentFilePicturesService` writes the composed PNG through
  `RasterImageDecoder::setOutputFormat()`; `AgentContactSheetService::drawTileNumber()` catches a throwing
  `annotateTileNumber()` and logs once per process (protected static flag; a logger failure never costs the sheet).
  New methods are protected; no public symbol new.
- Gap fixed (knowledge): the contact-sheet reference did not mention the log line or the upper-case write (added, the
  same text as on `main`).
- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-tools-specialist` reference
  only (its description already routes "checking 30 pictures at once", "showing pictures").
- References and READMEs updated: agent-files-and-connected-drives.md.
- Stale knowledge removed: searched skills and README for `setImageFormat` and "font for the numbers"; the one
  sentence was extended, nothing contradicts the change. No renamed or removed symbol.
- Standards (`ddd-standards`): no setting, env variable, secret, token or HMAC format added.
- Server messages: no new exception text; see Gate.

## Trigger questions

A session given only the skill descriptions; the skill it picked:

| Question | Picked | Expected |
|---|---|---|
| The viewImages contact sheet has no numbers under its tiles and the log says "contact sheets carry no tile numbers". What is missing? | ddd-module-agents-tools-specialist | ddd-module-agents-tools-specialist |
| Pictures of transparent PNGs fail with "not authorized by the security policy `png'" in a fresh worker. Which side must change? | ddd-untrusted-input-specialist (Core, policy) | ddd-untrusted-input-specialist |

## Gate

Run with `composer.json` and `web/package.json` temporarily at 2.28.3 (reverted; the release commit bumps them):

- `vendor/bin/ddd-knowledge-check release`: coverage since v2.28.2: 0 new symbols; consistency: 9270 symbols and 267
  links checked, 0 findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems.
- `vendor/bin/phpunit`: 11208 tests, 65221 assertions, 478 skipped, no failures.
