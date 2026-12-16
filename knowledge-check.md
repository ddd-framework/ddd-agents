# Knowledge check 2.28.1

Version: 2.28.1
Since: v2.28.0

## Changelog entries

- **perf: `findFiles` lists its folder hits with the mounts of the call.** The first level of the folder hits (stage `actionLines`) resolved the call's mounts a second time (every store asked again, about as long as the stage `mounts`); it now takes the mounts the call resolved before its search (`AgentFilesMCPPackage::findMountsOfFindCall()`). Nothing to adopt; works with every ddd-clouddrive it allows. Together with ddd-clouddrive 2.24.0 (no node read per hit, no space read before a search) and drive server 3.19.0 (passages of a continued page in time) a `findFiles` call over the drive answers without the repeated reads. — this pass: skill `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md › the `findFiles` timings (stage `actionLines`: the first level of up to `AgentFilesMCPPackage::FIND_FOLDERS_EXPANDED` folder hits listed with the call's own mounts, `findMountsOfFindCall()`); the changelog entry names its partners (every ddd-clouddrive it allows; with ddd-clouddrive 2.24.0 and drive server 3.19.0 the whole call without repeated reads)

## New symbols

None: no public symbol is new since v2.28.0.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no skill new; `ddd-module-agents-tools-specialist` reference updated (the description already routes `findFiles`, its timings and drive search to it; a protected performance change adds no trigger).
- References and READMEs updated: references/agent-files-and-connected-drives.md (stage `actionLines`). README needs no change (no setting, command, export or contract change).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none found; no public symbol renamed or removed, `findMountsOfFindCall()` is protected and falls back to `AgentDriveStoresService::findMountsOfCall()` for another call, so a subclass overriding the action lines keeps working.
- Checked in the code: the mounts are reused only for the same `AgentToolCallProvenance` object (identity), so a later call, another conversation or a scope switch resolves its own mounts; covered by `AgentDriveFindActionLinesTest`.
- Standards (`ddd-standards`): no setting, env variable, secret, token or link format touched.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "findFiles' `searchTimings` show `actionLines` about as long as `mounts` when folders are among the hits. What does that stage do?" → `ddd-module-agents-tools-specialist` (references/agent-files-and-connected-drives.md › findFiles timings: from 2.28.1 the folder hits reuse the call's mounts).
  - "Does the agent's file search ask every connected store twice per call?" → `ddd-module-agents-tools-specialist` (same section: one resolution of the mounts per `findFiles` call from 2.28.1).
