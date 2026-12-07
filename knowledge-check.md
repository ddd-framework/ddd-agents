# Knowledge check 0.27.2

Version: 0.27.2
Since: v0.27.1

A write into a `READ_WRITE` drive mount that people outside the staff see no longer has to ask the owner: the setting
`AI.drives.outwardWritesNeedConsent` (default true) and the hook `AgentDriveStoresService::isOutwardWriteConsentRequired()`
decide it per mount; the mount keeps naming its audience. The consequence line of such a write is a text key.

## Changelog entries

- **Added: writes into a space partners see can run without a card per step.** — tools skill
  references/agent-files-and-connected-drives.md ("Writes into an outward-visible space (0.27.2)", the mode rules of a
  named mount pointing to it), tools SKILL.md (Drive mounts), decisions-and-guards references/owner-consent.md ("Writes
  into an outward-visible drive space"), entry skill references/config-map.md (`drives.php`)
- **Added: the consequence line of a drive write as a text key.** — agent-files-and-connected-drives.md (same section),
  owner-consent.md ("The lines of a step as text keys"), `i18n/server-messages.json`

## New symbols

- `AgentDriveStoresService::isOutwardWriteConsentRequired()`, `applyOutwardWriteConsentDecision()`,
  `isOutwardWriteConsentRequiredBySetting()`, `OUTWARD_WRITES_NEED_CONSENT_SETTING` — agent-files-and-connected-drives.md,
  config-map.md, changelog
- `AgentDriveMount::$isOutwardWriteConsentRequired`, `AgentDriveMount::buildWriteConsentConsequenceLine()` — same
- `OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE`, `DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE` —
  owner-consent.md, agent-files-and-connected-drives.md
- config `config/app/AI/drives.php` (`AI.drives.outwardWritesNeedConsent`) — config-map.md

## Knowledge pass (a fresh session, not the one that built the change)

- Read: CHANGELOG `## Unreleased`, tools reference agent-files-and-connected-drives.md › "Writes into an
  outward-visible space (0.27.2)", owner-consent.md › "Writes into an outward-visible drive space", config-map.md
  (`drives.php`) against `AgentDriveStoresService::findMountsOfCall()` / `findNamedMountOfCall()` /
  `applyOutwardWriteConsentDecision()` / `isOutwardWriteConsentRequired()` / `isOutwardWriteConsentRequiredBySetting()`,
  `AgentDriveMount::getEffectiveWriteMode()` / `buildWriteConsentConsequenceLine()` and `config/app/AI/drives.php`.
  The setting, the hook, the stored answer and the state lines match the code.
- Fail-closed: every mount built outside the registry (the file-source reference mount, read-only; a store's own
  internal lookups, e.g. a mount resolved from a `drive/<id>` reference inside a drive store) keeps
  `isOutwardWriteConsentRequired` null, which asks. The decision is taken only for `READ_WRITE` + `isOutwardVisible`;
  an eval workspace's read-only downgrade of a named mount runs before it, so a downgraded mount is never decided.
- Not hydratable: no request DTO carries an `AgentDriveMount` (mounts are rebuilt server-side per call; a clicked step
  re-runs the tool, which rebuilds them); the property only appears in the `listFiles` mounts response. The `findFiles`
  continuation decodes to plain strings only.
- Setting read: with Core 3.59 `Config::get()` answers null for a missing key, and null or any non-boolean value counts
  as true; with Core 3.60+ `Config::getSetting()` per key. Tested with the value false in the config tree.
- Evals: harness calls are ungated by owner consent anyway (`OwnerConsentsService::runConsentCheck()`); the eval guard is
  the read-only mode outside `writableMounts`, which the setting does not touch.
- Stored steps: `AgentStepConfirmation::computeLinesHash()` hashes the rendered English line; `OwnerConsentLine::render()`
  (`strtr`) gives the same bytes as the drive store's concatenation for a non-empty audience and for none.
  Difference only for an audience of blank characters (`()` before, `(outside the staff)` now) — relevant once a drive
  store adopts the builder.
- Scope note for hosts: a drive store that itself turns a shared `READ_WRITE` space into an explicit
  `WRITE_WITH_CONSENT` mount is not affected by the setting until the store hands such a mount over as `READ_WRITE`
  (ddd-clouddrive 0.15.4 does this in `CloudDriveAgentDriveStoreService::buildMount()`); its write tools keep asking.
- `ddd-server-messages build --check`: 13 server messages, 0 problems. `phpunit`: 9719 tests green (349 skipped).
