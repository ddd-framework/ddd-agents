# Knowledge check 2.25.1

Version: 2.25.1
Since: v2.25.0

## Changelog entries

- **fix(web): `./client` exports the file-search wire shape and mapper.** `WireConversationFileSearchResponse` and `mapWireConversationFileSearch` were only reachable through the package HTTP client; a host with its own conversation client binding needs them for the optional operations `getConversationFileSearch` / `searchConversationFilesAgain`. — ddd-module-agents-widgets-specialist › references/file-search-results.md (a host's own conversation client binding); web/README.md › "File search results"; web/public-api.json (`./client`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `WireConversationFileSearchResponse` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |
| `mapWireConversationFileSearch` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/file-search-results.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, on branch `release/2.x`, over `git diff v2.25.0..HEAD` (987f27a0),
`## Unreleased`, `web/src/entries/client.ts`, `web/src/client/http/agents-http-file-search.ts`, web/README.md,
`web/public-api.json` and the widgets reference `file-search-results.md`.

- **Version:** 2.25.1 (patch: two names newly exported from `./client`, nothing removed or renamed). No breaking change.
- Skills new or updated, their `description` triggers: no new skill, no description change. The widgets skill already
  routes the file search widget to `file-search-results.md` in its body table.
- References and READMEs updated: `file-search-results.md` and web/README.md › "File search results" name
  `mapWireConversationFileSearch` and `WireConversationFileSearchResponse` as exports of `./client` (checked against
  `agents-http-file-search.ts`: the only two exported names, a const and an interface). Added in this pass:
  `web/public-api.json` › `./client` declares both names (values / types), so `check-package.mjs` guards them.
- Stale knowledge removed: none found; no text says the mapper is reachable only through the package HTTP client.
- Standards: no token, signed link, secret, setting or env variable.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Our own conversation client binding gets the file search answer as raw JSON; how do we map it for the
    FileSearchResults widget?" → `ddd-module-agents-widgets-specialist` (file-search-results.md:
    `mapWireConversationFileSearch`, `WireConversationFileSearchResponse` of `./client`).
- Review findings: none.
- Gates (versions bumped to 2.25.1 for the run, then restored): `ddd-knowledge-check release` OK (2 new symbols,
  2 named, 0 left out, 0 not named; 9106 symbols and 266 links, 0 findings); `ddd-server-messages build --check`
  44 messages, 0 problems.
