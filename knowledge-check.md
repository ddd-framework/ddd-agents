# Knowledge check 0.31.2

Version: 0.31.2
Since: v0.31.1

A patch release, one commit (`fix(consent): …`): names of connected drives with control, text-direction or invisible
characters are shown escaped on every card line and refusal that names them, and a new name with such a character is
refused before any card. Built on Core's `UnsafeNameCharacters` (`mgamadeus/ddd` 3.63.0; the floor moves to
`^3.63.0` at release).

## Changelog entries

- **Fixed: names with unsafe characters on the owner's card** — tools `references/agent-files-and-connected-drives.md`
  › "Names with unsafe characters" (shown escaped), `references/agent-connections.md` (the preview), decisions
  `references/owner-consent.md` (the consent lines); class documentation of `buildFileTargetLine()`,
  `applyFileConsentLines()`.
- **Fixed: a new name with such a character is refused before any card** — tools
  `references/agent-files-and-connected-drives.md` › "Names with unsafe characters" (new names refused); the tools
  skill's task table names `NAME_UNSAFE_CHARACTERS` and `AgentConnectionUnsafeNameException`.
- **Requires `mgamadeus/ddd` ^3.63.0** — the changelog; `composer.json` at release.

## New symbols

- `AgentConnectionUnsafeNameException` (class, `$reasonCode`, `findForNewName()`, `findForNewPath()`) — tools skill
  task table and the reference section.
- `AgentConnectionOperationsService::requireNewNamesWithoutUnsafeCharacters()`,
  `AgentConnectionOperationsService::STEPS_CREATING_A_NAME` — the reference section.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be filled in by a session that did not build the change before the tag.

## Open points

- At release: raise `mgamadeus/ddd` to `^3.63.0` in `composer.json` (this commit leaves it at `^3.59.0`; Core 3.63.0
  is not released yet).
- Not blocking: refusals of the mail, calendar and contacts tools that name the connection's label are not escaped;
  only the drive paths are.
- Not blocking: `AgentConnectionFileTargetPlace::getPlaceNames()` (the evidence match against the agent's own text)
  stays raw on purpose: the agent's text carries the raw name.
- Not blocking: the joiners U+200C / U+200D are escaped on display (as in the drive packages), so a card line of a
  name with an emoji sequence or a Persian joiner now reads `<U+200D>` where it showed the joiner before.
