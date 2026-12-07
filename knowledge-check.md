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

Read the net diff `v0.31.0..HEAD` (one commit, `web/` and the widgets reference only), the changelog entries and
`references/chat-window-parts.md` against the code. Nothing blocks.

- **Stylesheet.** The compiled order is `.fill`, `.fill[data-family]`, the family variables, `.fill[data-step="1"]`,
  `.fill[data-step="2"]`, then `.barPart`: the fill rule (two classes' rank) outranks `.barPart`'s `background: none`
  (one class), and steps 1 and 2 at the same rank come after it, so they still apply. Every element with `.fill`
  carries `data-family` (`fillAttributesOf`: bar part, legend swatch, segment head). The stylesheet spec fails against
  the 0.31.0 stylesheet (checked out temporarily, then restored: `system step 0: expected 'none' to contain
  'var(--agents-context-fill)'`).
- **Threshold card parity.** `CompactionThresholdBanner` renders the same as in 0.31.0: fill percent, its share text
  (`Intl.NumberFormat` percent, no decimals) and the four source texts are the moved code, unchanged. The chat card
  leaves the meter out when the context's size is unknown, caps width and `aria-valuenow` at 100 % (and at 0 below),
  and returns nothing for a threshold of 0 or less; `compactionThresholdFillPercentOf` returns null for a limit of 0;
  the part shares divide by `max(total, 1)` and `formatProportionShare` maps a non-finite share to 0 — no division by
  zero. `./admin` still exports `compactionThresholdFillPercentOf` and `formatProportionShare` (re-exported from their
  old modules); `public-api.json` is unchanged and the package check passes.
- **Removed text key** "%tokens% in use (%percent% %)": added in 0.31.0, the release before, and asked only by the
  chat's old threshold line. The manifest is a snapshot of the sources (`i18n-keys.mjs --check` compares it with
  them, not with the last release), so a removal passes the build. A host that translated the key keeps an unused
  entry; its translate function is never asked for it — nothing breaks, nothing falls back. The changelog names the
  removal. Acceptable in a patch.
- **Unchanged.** The debug gate (`resolveCanSeeAgentDebugParts` in panel and dialog) is untouched; the stylesheet
  uses `--agents-*` roles only; the new shared modules import no admin UI package and the spec that walks `./chat`'s
  imports passes. No application or persona names in the diff.

Findings (not blocking):

- The stylesheet spec checks that the winning background contains `var(--agents-context-fill)`; the step rules'
  `color-mix(…)` contain it as well, so the spec still passes with the step 1 and 2 rules deleted (tried, restored).
  It guards step 0 against the reset, not that steps 1 and 2 win over `[data-family]`. The order is right today.
- The chat now asks the admin banner's keys ("Under the threshold", "Context now", "%share% of the threshold",
  "Compaction nodes", the source texts) through `AgentsEnvironment.texts`. A host that feeds the admin UI's store and
  the chat's store from different exports shows them in English in the chat until its chat export imports them
  (the manifest lists the chat file under `usedIn`).
- Small wording differences to the admin banner stay: the chat's state chip says "Compaction due" (the admin's
  "Compaction is due"), an unknown context now is `–` (admin `—`).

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
- Knowledge pass (repeated): `npm run typecheck` clean; vitest 310 files / 2748 tests passed; `npm run build` passes
  (every subpath of `public-api.json` exported); phpunit 9778 tests, 364 skipped, no failure;
  `ddd-knowledge-check release --since v0.31.0 --dir .`: 0 new symbols, 6052 symbols and 243 links, 0 findings; the
  only complaint is the version (`composer.json` still 0.31.0 until the release bump).

## Open points

- The chat's legend keeps its compact token figure (`≈ 9.4K`); the admin legend writes full digits (`≈9,419`). The
  share is the same in both.
- `extraTabs` does not guard against an id of a built-in tab (open since 0.31.0).
- The HTTP conversation client has no sent-payload read yet (open since 0.31.0).
