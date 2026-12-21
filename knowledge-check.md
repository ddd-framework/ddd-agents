# Knowledge check 3.7.0

Version: 3.7.0
Since: v3.6.3

## Changelog entries

- **The file of an AI picture names its model** (`AgentFileToStore::$aiModelName`): the picture tools set the name of the model that generated or edited the picture beside the AI mark (`aiImageKind`), so a host's own sink can record the origin ("AI · <model>") instead of a generic text. Null for a file without an AI mark. It is the model's catalog name; the bytes never carry it. The drive's sink does not keep it: a picture stored in the drive names no model in its facts; only a host with its own sink and file source (`aiModelName` of the facts, Core 4.9.0) gets it back. — `ddd-module-agents-tools-specialist` › references/image-generation.md › "The file sink port" (`AgentFileToStore::$aiModelName`: the catalog name, set beside the mark; reaches a host only through its own sink and file source; the drive keeps none, the model stays only in the version comment), the sink's contract (record the mark with the name when the store keeps them), "The call" step 4 (the name beside the mark), "Not yet supported" (no model name in the drive)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentFileToStore::$aiModelName` | src/Domain/AI/Entities/Files/AgentFileToStore.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a fresh session that did not build the change. `git log v3.6.3..HEAD`: `0bb64ad0` feat(images). Loaded
  `ddd-composer-update-version` (Step 5a); read `## Unreleased`, the net diff `v3.6.3..HEAD` (`AgentFileToStore`,
  `AgentImageGenerationService::buildFileToStore()`, the new test, the image-generation reference), where
  `AgentGeneratedImageFiles::$modelName` is filled, and the drive's sink and file source of ddd-clouddrive.
- Verified against code: `buildFileToStore()` sets `aiModelName` from `AgentGeneratedImageFiles::$modelName`, which
  holds the catalog name of the model the call ran on (`aiModel->name`), not the provider's model id
  (`modelExternalId`); an empty or blank name gives null. Only the picture tools set it, always together with
  `aiImageKind`. No package sink keeps it: ddd-clouddrive's sink and its `drive` file source carry the AI mark only, so
  a drive picture answers no model name; the model is still written in the version comment (provenance). The value is
  the platform's own catalog value, not foreign input.
- Gaps fixed (knowledge): (1) the reference said "Core after 4.8.0"; the field ships in Core 4.9.0. (2) It did not say
  the name is the catalog name, not the provider's id. (3) The limit is now explicit: the name reaches a host only
  through its own sink and file source; a picture stored in the drive and read back through `drive` names no model;
  added to "Not yet supported". (4) The sink's contract and step 4 of the call name the model beside the mark.
  (5) The changelog entry states the limit the same way.
- Skills new or updated, their `description` triggers: no new skill; `ddd-module-agents-tools-specialist` reference
  body only. Its description already names "AI images (…, AgentFileSink)" and "wiring a file store"; no trigger added.
- References and READMEs updated: `references/image-generation.md` (above); README needs no change (it names no
  field of the file to store).
- Stale knowledge removed: searched skills, references, README, web/README and AGENTS.md for `aiImageKind`,
  `aiModelName`, "AI mark", `AgentFileToStore`, `AgentFileSink`. No text claimed the drive or the bytes carry the
  model; the "Not yet supported" C2PA line stays true. No symbol renamed or removed. Core's `ddd-files-specialist`
  (linked from the sink port) is corrected in Core's 4.9.0 pass to the same limit.
- Standards (`ddd-standards`): no setting, env variable, secret, token, link or HMAC format added; no new foreign input
  path. No dependency floor raised: the field needs no Core class (Core 4.9.0 is needed only by a host whose file
  source answers the name in `FileFacts`).
- Server messages: no new exception text; see Gate.

## Trigger questions

A session given only the skill descriptions; the skill it picked:

| Question | Picked | Expected |
|---|---|---|
| Our own file store keeps the agent's AI pictures; how does my sink learn which model generated a picture so we can show "AI · model"? | ddd-module-agents-tools-specialist | ddd-module-agents-tools-specialist |
| The agent generated a picture into the drive; why does the drive not show which model made it? | ddd-module-agents-tools-specialist | ddd-module-agents-tools-specialist |

## Gate

Run on a scratch clone of the working tree with `composer.json` at 3.7.0 (the repository keeps 3.6.3; the release
commit bumps it):

- `vendor/bin/ddd-knowledge-check release`: coverage since v3.6.3: 1 new symbol (1 member of a class the tag had), 1
  named by the knowledge, 0 left out, 0 not named; consistency: 9673 symbols and 269 links checked, 0 findings; OK.
- `vendor/bin/ddd-server-messages build --check`: 44 server messages, 0 problems.
