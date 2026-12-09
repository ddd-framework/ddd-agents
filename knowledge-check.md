# Knowledge check 0.41.1

Version: 0.41.1
Since: v0.41.0

A patch release: an `ImageGallery` tile's edge is a role of its own (`--agents-gallery-tile-edge`, slot
`image-gallery-tile`); a background job is named by its label in every notice the model may pass on to the owner (the
number stays where a tool needs it); `MiddleEllipsisText` keeps the space at its cut. Additive only (one public method,
one `/widgets` export, one text key replaced); no schema change.

## Changelog entries

- **Added (web): the role `--agents-gallery-tile-edge` and `data-slot="image-gallery-tile"` on every `ImageGallery` tile** (`IMAGE_GALLERY_TILE_SLOT`, `/widgets`). The role is the tile's 1 px edge; unset it is `--agents-brd-gl` as before, `transparent` drops the line and keeps the tile's size; the selected tile keeps its CTA edge and ring. A host can now restyle the tile alone instead of `--agents-brd-gl`, which changes every border of the chat. — `ddd-module-agents-widgets-specialist` › interaction-contracts.md (roles table: role, slot, constant), routing row in SKILL.md; web/README.md (design-language roles table)
- **Changed: a background job is named by its label, never by its number, in every notice the model may pass on to the owner.** The end notification reads `Background job «site download dl-38 of example.com» SUCCEEDED (…)` (was `Background job #18 «…»`), a wake-up that rang `Wake-up (set 10 min ago): <note>` (was `Wake-up #14 …`), the "Still running:" line of a run-end or job-end notification and the state note `Running in the background: «…» (95 s)` name each job by its label (new `AgentBackgroundJob::buildNameWithoutNumber()`; `«<kind>»` for a job without a label). The number stays where it is the argument of `stop_background_job`: the status report of `check_delegations`, the answers of `stop_background_job` and `wake_me`, the detached tool answer ("Still running in the background as job #12", which `mgamadeus/ddd-agent-sandbox` reads), and the trace's step facts. Stored notification rows keep their text. — `ddd-module-agents-autonomy-specialist` › background-jobs.md (entity helpers: `buildName()` with the number only where a stop is offered, `buildNameWithoutNumber()`, `buildStillRunningName()`; the notice example and head lines); `ddd-module-agents-context-specialist` › what-the-model-sees.md (the `[SIGNAL:background-work]` state note)
- **Changed (web): the owner's line of a running background job** (`RunningBackgroundJobLines`) shows the job's label and its clock without "Background job #12"; the Stop button's accessible name is "Stop the background job %name%" (new text key, replaces "Stop background job #%number%"). The number stays in `data-background-job-id`. — web/README.md (background jobs paragraph: label, accessible name, `data-background-job-id`); `ddd-module-agents-observability-specialist` › web-trace-exports.md (`RunningBackgroundJobLines` row, pass)
- **Fixed (web): `MiddleEllipsisText` keeps the space at its cut.** A name whose cut falls on a space ("Events & flyers") read "Events& flyers": the start part dropped its trailing space as a flex item. The whitespace at the cut is now one non-breaking space of the part, so the ellipsis is measured with it. — web/README.md ("The chat on a phone": `MiddleEllipsisText`, pass); `ddd-module-agents-widgets-specialist` › chat-window-parts.md names the component (unchanged, behaviour only)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentBackgroundJob::buildNameWithoutNumber()` | src/Domain/AI/Entities/Conversations/BackgroundJobs/AgentBackgroundJob.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/background-jobs.md |
| `IMAGE_GALLERY_TILE_SLOT` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/interaction-contracts.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by the ingesting session, which did not build the host's change (built in an application session and handed
over as a patch), checked against the code (`git diff v0.41.0..HEAD`). The `MiddleEllipsisText` fix was added in this
session on request; its entry was checked against the code like the rest. `CHANGELOG.md`: only `## Unreleased`
changed.

- Review of the change:
  - Conventions: no `private` / `final`, `strict_types` kept, no array surface; the new method is public and
    descriptive (`buildNameWithoutNumber()`). `data-slot` and the role follow the composer-tiles pattern
    (`ATTACHED_FILES_COMPOSER_TILES_SLOT`, an optional `--agents-*` role with the old value as fallback); the role is in
    the design-language roles spec, unset it compiles to the old border. i18n: `i18n-keys.json` regenerated, `--check`
    fresh; the old key "Stop background job #%number%" had no other user and no translation catalogue in the package.
  - The model can still stop and wake a job: `stop_background_job` takes the number and points to `check_delegations`,
    whose report keeps `#N` (`DelegationStatusReport` uses `buildName()`); the detached tool answer ("Still running in
    the background as job #N"), the answers of `stop_background_job` and `wake_me` (set, refusal beside a running job,
    the list of open wake-ups) keep the number. Only the end notice (the job has ended), the "Still running:" line and
    the state note lost it.
  - Texts the handoff left to the maintainer, decided conservatively (all model-facing tool answers, the number is the
    argument a follow-up call may need): `AgentToolCallBackgroundJobsService::DUPLICATE_CALL_ANSWER`,
    `STOPPED_IN_WINDOW_ANSWER`, `TURN_DIED_IN_WINDOW_ANSWER`, the `wait_for_sub_agents` answer ("Waiting for background
    job #14 …") and the refused owner report of a scheduled run ("Not sent: background job #12 still runs") keep the
    number. The trace's step facts and the admin step dialog keep it (detail view).
  - Other packages: `mgamadeus/ddd-agent-sandbox` parses only the detached answer's prefix and builds its own texts
    with `buildName()` (unchanged; the empty-label case now reads `#12 «<kind>»` instead of `#12 «»`); no range change
    needed (its constraint covers `<0.42.0`). `mgamadeus/ddd-clouddrive` reads none of these texts.
    `mgamadeus/ddd-agent-browser` already names a download by `dl-N` in its own answers; the handoff's follow-up for it
    is done there.
  - Web: an unlabelled job shows "Background job" and its Stop reads "Stop the background job Background job"; the
    server always sends a label (a provider's label or the kind), so this stays as it is.
- Skills new or updated, their `description` triggers: no new skill, no description change. The widgets routing row
  names the gallery tile edge role and slot; the descriptions already route "takes the host's look (--agents-* roles)"
  and "background jobs".
- References and READMEs updated: autonomy › background-jobs.md; context › what-the-model-sees.md; widgets ›
  interaction-contracts.md, SKILL.md; observability › web-trace-exports.md (pass); web/README.md (roles table,
  background jobs paragraph, `MiddleEllipsisText` (pass)).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched skills,
  READMEs and `src` for "Background job #12", "Wake-up #14 (", "Running in the background: #", "Stop background job":
  the remaining hits are the texts that keep the number on purpose (stop and wake_me answers, the detached answer, the
  tool-call job answers) and earlier CHANGELOG entries.
- Standards (`ddd-standards`): no token, secret, setting or foreign input touched. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Style the ImageGallery tile border." / "Remove the border of the gallery tiles only." →
    `ddd-module-agents-widgets-specialist` (description: "takes the host's look (--agents-* roles)"; routing row ›
    interaction-contracts.md): `--agents-gallery-tile-edge: transparent`, selector `[data-slot="image-gallery-tile"]`
    (`IMAGE_GALLERY_TILE_SLOT` from `/widgets`).
  - "The background job notice shows #12 and the agent tells the owner 'Job #18'." →
    `ddd-module-agents-autonomy-specialist` (description: background jobs) › background-jobs.md: notices use
    `buildNameWithoutNumber()`; the provider puts its own reference into the label.
  - "How does the agent stop a job when the state note has no number?" → autonomy › background-jobs.md (the agent's
    tools: `check_delegations` lists `#N`, `stop_background_job {job}`).
  - "A file name cut in the middle loses its space." → web/README.md "The chat on a phone" (`MiddleEllipsisText`).
