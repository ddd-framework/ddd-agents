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

- Pending.
