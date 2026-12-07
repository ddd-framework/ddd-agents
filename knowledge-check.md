# Knowledge check 0.31.1

Version: 0.31.1
Since: v0.31.0

A patch release (no new public symbol), one commit (`fix(chat): …`, `web/` only): three gaps a host found when it
bound the chat's context breakdown (`AgentChatContextPanel`, `AgentChatContextDialog` in `./chat`).

- The first segment of every family in the bar had no colour: the bar's parts are buttons whose reset
  (`plain-button` › `background: none`) came after the family colour at one class. The colour rule now keys on
  `[data-family]` (two classes' rank), the steps 1 and 2 stay at that rank after it.
- The threshold card gets the admin banner's state chip, fill bar, context now with its share, compaction nodes and
  source.
- The legend chips get each part's share of the whole context, locale-formatted.

## Changelog entries

- **Fixed: the first segment of each family had no colour** — widgets references/chat-window-parts.md (the
  "Colours" bullet: the fill rule's rank); the stylesheet comment.
- **Changed: the chat's threshold card matches the admin banner** — chat-window-parts.md (the
  `AgentChatContextPanel` bullet).
- **Changed: the legend chips show each part's share** — chat-window-parts.md (the same bullet).

## New symbols

None public. `public-api.json` is unchanged (the build's package check passes against it). New internal modules,
not exported by any entry:

| Internal symbol | Where | Knowledge |
|---|---|---|
| `describeCompactionThresholdSource`, `formatCompactionThresholdFillShare` | `web/src/context-composition/compaction-threshold.ts` | CHANGELOG.md (the file) |
| `compactionThresholdFillPercentOf` (moved; `./admin` exports it unchanged, re-exported from `CompactionThresholdBanner`) | same file | CHANGELOG.md |
| `formatProportionShare` (moved; `./admin` exports it unchanged, re-exported from `proportion-bar.ts`) | `web/src/context-composition/proportion-share-format.ts` | CHANGELOG.md |

`i18n-keys.json`: no new key; one removed, "%tokens% in use (%percent% %)" (the chat's old threshold line, which
only the chat used); the chat now asks the admin banner's existing keys ("Under the threshold", "Context fill of the
compaction threshold", "Context now", "%share% of the threshold", "Compaction nodes", the four "Source: …" texts), so
a host that translated the admin banner has them translated. The four source texts moved from the admin marker `t`
to `textKey` in the shared file (no context before or after).

No PHP change. No sandbox release is needed (no new public member, no minor).

## Knowledge pass (a fresh session, not the one that built the change)

Pending.

## Runs

- Web: `npm run typecheck` clean; `npm test` (vitest) 310 files / 2748 tests passed; `npm run build` (i18n key
  check, vite, tsc, package check against `public-api.json`) passes.
- New specs: `web/src/chat/parts/_chat-context-parts-stylesheet.spec.ts` (compiles the SCSS module and resolves the
  background of a bar part, a legend swatch, steps 0–2, by specificity and order; jsdom applies no specificity in
  `getComputedStyle`, so the spec resolves the cascade itself; it fails on the 0.31.0 stylesheet with
  `system step 0: expected 'none'`); `_AgentChatContextDialog.spec.tsx` (threshold card: state, meter value and
  width, cap at 100 %, no meter without the context's size, source; legend shares in en-US and de-DE, `<0.1%`).
- `ddd-knowledge-check check --dir .`: coverage since v0.31.0 0 new symbols; consistency 6052 symbols and 243 links,
  0 findings.

## Open points

- The chat's legend keeps its compact token figure (`≈ 9.4K`); the admin legend writes full digits (`≈9,419`). The
  share is the same in both.
- `extraTabs` does not guard against an id of a built-in tab (open since 0.31.0).
- The HTTP conversation client has no sent-payload read yet (open since 0.31.0).
