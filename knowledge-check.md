# Knowledge check 0.40.0

Version: 0.40.0
Since: v0.39.0

A minor release without a breaking change: `showImages` shows pictures to the owner as an `ImageGallery` (large
layout, captions, a pick), `viewImages` says that only the model sees its pictures and why it refuses an SVG,
`load_skills` answers name sub-skill tools and a guard stops unproductive loads, a skill may declare a
`minReasoningEffort` floor, and the drive file states are constants. No DDL.

## Changelog entries

- **Added: `showImages` (skill `Agent.Files`, `AgentFilesMCPPackage::showImages()`, `AgentDriveImagesShowRequestDto`) shows pictures to the OWNER.** It writes the package widget `ImageGallery` with drive or file source references (`files`, at most 12, `captions` by position, `title`; `selection` `none` / `one` / `many` with a `name` for a pick, e.g. among logo candidates: the pick arrives as `ImageGallery <name>: the operator picked A (drive/812)`). Each file is read as `showFiles` reads it, under the caller's rights; a folder, a file that is no picture, a picture without a preview in the gallery (SVG, TIFF, camera raw: `hasGalleryPreview()`, protected; the result says to use `showFiles`) and a picture of a connected drive (`external/<id>`: copy it into the own drive first) are left out with the reason. The skill `Agent.Files` teaches it. Chosen as a tool of its own rather than a mode of `showFiles`: the confusion was between seeing and showing, which two tool names (`viewImages` / `showImages`) carry in the catalog, and the picture gallery has arguments a file card has not (captions, a pick, a name). → `ddd-module-agents-tools-specialist` › references/file-sources-in-the-drive-tools.md (find/view/show split table, section on `showImages`: arguments, rights as `showFiles`, refusals incl. connected drives and pictures without a gallery preview, the pick); SKILL.md "Drive mounts" names the tool; the package skill `config/app/AI/Skills/Agent/Files.md` teaches when to show and when to view
- **Added: the optional `ImageGallery` field `layout: "large"`** (`ImageGalleryConversationWidget::LAYOUT_LARGE`, `LARGE_VISIBLE_FILES` 4; web `ImageGalleryLayout`, `IMAGE_GALLERY_LARGE_VISIBLE_FILES`): in the message the first four pictures large (read as PREVIEW), a "+N more" tile that shows the rest, kept inline; on the canvas every picture as a tile. A renderer without the field shows the tiles as before. Example 3 of `image-gallery-widget-contract.json`. → `ddd-module-agents-widgets-specialist` › references/widget-classes-and-wire-names.md (row `ImageGallery`: `layout`, `LAYOUT_LARGE`); `ddd-module-agents-tools-specialist` › file-sources-in-the-drive-tools.md (`LARGE_VISIBLE_FILES`); the web contract example 3 of `image-gallery-widget-contract.json`
- **Changed: `viewImages` says that only the model sees its pictures.** Its description, summary, the first line of its result (`VIEW_IMAGES_SHOWN_TO_YOU_ONLY_LINE`) and its reading line (`VIEW_IMAGES_READING_LINE`): "only you see these pictures; the owner sees nothing. To show pictures to the owner use showImages." → `ddd-module-agents-tools-specialist` › SKILL.md ("Drive mounts": the model only, the owner sees nothing) and references/file-sources-in-the-drive-tools.md (`VIEW_IMAGES_SHOWN_TO_YOU_ONLY_LINE`, `VIEW_IMAGES_READING_LINE`)
- **Changed: `load_skills` answers.** "Already loaded" names the tools of the loaded sub-skills of the named skill and each sub-skill not loaded yet with its tools (`LoadSkillsSubSkillTools`). A `load_skills` call on a step that holds it back is answered with the loaded skills and their tools (`LoadSkillsTool::buildResultOfHeldBackCall()`), never "available again on a later step". → `ddd-module-agents-context-specialist` › references/tool-call-efficiency.md (sections 2 and 3: `LoadSkillsSubSkillTools`, `buildResultOfHeldBackCall()`, `RESULT_OF_HELD_BACK_CALL_HEAD`); `ddd-module-agents-skills-and-purposes-specialist` › references/hierarchy-and-loading.md (the "Already loaded" answer)
- **Added: the repeat guard counts unproductive skill loads.** A `load_skills` call that ran and loaded nothing, or whose name a load gate refused (`ToolCall::$loadSkillsCallRefusedASkill`, `ToolCall::isUnproductiveSkillLoad()`), counts per turn whatever its names (`AgentRepeatedToolCallCheck::MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN` 3, `countUnproductiveSkillLoadsInTurn()`, `AIConversationTurnMessages::countUnproductiveSkillLoadCalls()`): from the third, its answer lists what is loaded with its tools and the skills still loadable here (`LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads()`). The next step answers without tools only after more than three loads in a row that loaded nothing with no progress between them (`AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsSinceLastProgressInTurn()`, `AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()`; a completed tool call or a load that loaded something starts the count anew), so a long turn whose few repeated loads lie between real work keeps its tools. The flag rides the stored tool call JSON; a row stored before reads false. → `ddd-module-agents-context-specialist` › references/tool-call-efficiency.md, section 3 "Unproductive loads" (the per-turn count for the corrective, the count since the last progress for the step without tools); `ddd-module-agents-skills-and-purposes-specialist` › references/hierarchy-and-loading.md (same rule, short)
- **Added: the skill frontmatter key `minReasoningEffort`** (`low`, `medium`, `high`; `AISkill::$minReasoningEffort`, `AISkills::findHighestMinReasoningEffort()`): while such a skill is loaded, every model call of the turn is sent with at least that effort (`AgentReasoningEffortDecisionsService::resolveMinReasoningEffortOfLoadedSkills()`, `AgentReasoningEffortLimits::raiseEffortToSendToSkillMinimum()`, trace `turn.reasoningEffort.skillMinimum`). It raises, never lowers, is clamped to the model's ceiling, leaves a fixed effort alone and also applies with the decision site `reasoningEffort` off; an effort reaches only a model and wire API that take one. The skill-file lint reports any other value. → `ddd-module-agents-skills-and-purposes-specialist` › references/skill-file-format.md (frontmatter row: values, raise only, ceiling, fixed effort, site off, egress check, read per call and the cache cost on the Messages wire) and references/catalog-binding-overrides-and-lint.md (the lint); `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md (where the floor sits after the site); `ddd-module-agents-context-specialist` › references/prompt-cache-and-stable-prefix.md (an effort change invalidates the cached messages once)
- **Changed: `viewImages` says why it cannot show an SVG.** An SVG was refused as "no picture that can be rendered"; now `<reference>: cannot rasterise SVG here: no safe SVG rasteriser is available on this server. Show it to the owner with showFiles.` (`AgentFilePicturesService::SVG_NOT_RASTERISED_TEXT`, `SVG_RASTERISER_UNAVAILABLE_REASON`, `isSvgPicture()`, `buildSvgNotRasterisedText()`). The SVG is recognised by its type or extension before a byte is read (a connected drive's file is not downloaded), else by the type measured on the bytes before the decoder; its markup is never parsed, fetched from or decoded. The untrusted-input standard of `mgamadeus/ddd` has no SVG rasteriser yet; the package builds none of its own. → `ddd-module-agents-tools-specialist` › references/file-sources-in-the-drive-tools.md, section "SVG (0.40.0)" (recognition before a byte is read, the text, no own rasteriser); the package skill `Agent.Files` sends an SVG to `showFiles`
- **Added: the states of a drive file as constants** (`AgentDriveFile::STATE_PENDING_SCAN`, `STATE_BLOCKED`, `STATE_QUARANTINED`, `STATE_WRITTEN_BY_THIRD_PARTY`, `STATE_UNCOMMITTED`; `STATES_REFUSED_BY_SCAN`, `isRefusedByScan()`, `buildStateText()`), so a store reports a file the scan refused apart from one still being checked. The file lines of `listFiles` and `findFiles` read a blocked or quarantined file as `blocked by the scan, will not be available` (`REFUSED_BY_SCAN_STATE_TEXT`) and a pending scan as `pending scan, still being checked` (`PENDING_SCAN_STATE_TEXT`); any other state as the store wrote it. `FileSourcesAgentDriveStoreService::STATE_THIRD_PARTY` is deprecated (same value). → `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md (table of the states and their line texts, what a store reports, `STATE_THIRD_PARTY` deprecated)
- **Docs: the skill `ddd-module-agents-tools-specialist` names `showImages`** in its description ("showing pictures to the owner"), which is now 1,022 characters, within the limit of 1,024. → `ddd-module-agents-tools-specialist` › SKILL.md frontmatter (description 1,022 characters, names "showing pictures to the owner")
- **Hosts:** no DDL. A host that registers its chat widgets explicitly (instead of the package's widget registry) registers `ImageGallery` so the gallery `showImages` writes renders, and binds a `FilePreviewSource`. A host with its own `Agent.Files` skill file names `showImages` there. A skill whose work needs careful thought may declare `minReasoningEffort` in its frontmatter. The gallery previews raster pictures only (JPEG, PNG, GIF as its first frame, WebP, HEIC): an SVG is sent to `showFiles` until the file route previews it. → the CHANGELOG entry itself (host steps); `web/README.md` (`registerFilePreviewSource`, the `FilePreviewSource` the gallery reads); widget-classes-and-wire-names.md (`ImageGallery` registration); skill-file-format.md (`minReasoningEffort`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTurnMessages::countUnproductiveSkillLoadCalls()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnMessages.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationTurnMessages.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `AISkill::$minReasoningEffort` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AISkill::MIN_REASONING_EFFORTS` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AISkill::readMinReasoningEffortOfFrontmatter()` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AISkills::findHighestMinReasoningEffort()` | src/Domain/AI/Entities/Skills/AISkills.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AgentDriveFile::PENDING_SCAN_STATE_TEXT` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::REFUSED_BY_SCAN_STATE_TEXT` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATES_REFUSED_BY_SCAN` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_BLOCKED` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_PENDING_SCAN` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_QUARANTINED` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_UNCOMMITTED` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::STATE_WRITTEN_BY_THIRD_PARTY` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::buildStateText()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::isRefusedByScan()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveImagesShowRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveImagesShowRequestDto.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::SVG_CONTENT_TYPE` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::SVG_FILE_EXTENSIONS` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::SVG_NOT_RASTERISED_TEXT` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::SVG_RASTERISER_UNAVAILABLE_REASON` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::buildSvgNotRasterisedText()` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilePicturesService::isSvgPicture()` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::GALLERY_NAME_PATTERN` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::GALLERY_PREVIEW_CONTENT_TYPES` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::GALLERY_PREVIEW_EXTENSIONS` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::SHOW_IMAGES_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::SHOW_IMAGES_NO_PREVIEW_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::SHOW_IMAGES_PICK_GUIDANCE_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::SHOW_IMAGES_SHOWN_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::VIEW_IMAGES_SHOWN_TO_YOU_ONLY_LINE` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentFilesMCPPackage::showImages()` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `AgentReasoningEffortLimits::raiseEffortToSendToSkillMinimum()` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReasoningEffortLimits.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentRepeatedToolCallCheck::MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsInTurn()` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsSinceLastProgressInTurn()` | src/Domain/AI/Entities/Conversations/Agent/Turns/AgentRepeatedToolCallCheck.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `ImageGalleryConversationWidget::$layout` | src/Domain/AI/Entities/Conversations/Widgets/ImageGalleryConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ImageGalleryConversationWidget::LARGE_VISIBLE_FILES` | src/Domain/AI/Entities/Conversations/Widgets/ImageGalleryConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/file-sources-in-the-drive-tools.md |
| `ImageGalleryConversationWidget::LAYOUT_LARGE` | src/Domain/AI/Entities/Conversations/Widgets/ImageGalleryConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `LoadSkillsSubSkillTools` | src/Domain/AI/Entities/Conversations/Agent/Tools/LoadSkillsSubSkillTools.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `LoadSkillsTool::MAX_LOADABLE_SKILL_NAMES_LISTED` | src/Domain/AI/Entities/Conversations/Agent/Tools/LoadSkillsTool.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `LoadSkillsTool::RESULT_OF_HELD_BACK_CALL_HEAD` | src/Domain/AI/Entities/Conversations/Agent/Tools/LoadSkillsTool.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads()` | src/Domain/AI/Entities/Conversations/Agent/Tools/LoadSkillsTool.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `LoadSkillsTool::buildResultOfHeldBackCall()` | src/Domain/AI/Entities/Conversations/Agent/Tools/LoadSkillsTool.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `ToolCall::$loadSkillsCallRefusedASkill` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |
| `ToolCall::isUnproductiveSkillLoad()` | src/Domain/AI/Entities/Conversations/Messages/ToolCall.php | .claude/skills/ddd-module-agents-context-specialist/references/tool-call-efficiency.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that neither built nor reviewed the change, checked against the code (`git diff v0.39.0..HEAD`).
`CHANGELOG.md`: only `## Unreleased` changed; the `## 0.39.0` section is as tagged.

- Review of the change:
  - `load_skills` guard: a first load refused by a gate (counted) followed by a different, valid load (not counted)
    keeps working; the corrective is text only and the valid name still loads. The step without tools, however, read
    the turn's TOTAL of unproductive loads, so a long turn (a schedule run, a planned turn of many steps) with a few
    repeated loads between real work could be forced to answer after the fourth. Found and fixed in this pass:
    - `fix(loop)`: the step without tools now needs more than three loads in a row that loaded nothing, with no
      completed tool call or productive load between them
      (`AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()`,
      `AgentRepeatedToolCallCheck::countUnproductiveSkillLoadsSinceLastProgressInTurn()`); a call the guard answered
      or the step held back neither counts nor resets, a later call of the same step not run yet is no progress. The
      corrective keeps the per-turn count. Test in `UnproductiveSkillLoadsTest`. The same commit moves the docblock of
      `ToolCall::onlyRepeatedASkillLoad()`, which the new method had separated from it.
  - `minReasoningEffort`: `AgentReasoningEffortLimits::raiseEffortToSendToSkillMinimum()` raises only (returns the
    input unless the floor ranks higher), clamps to the ceiling, leaves a fixed effort alone. A model without an
    effort: the raised value reaches `ArgusAIAgentConversation`, whose egress sends an effort only when
    `$aiModel->isReasoningModel` — ignored there. The floor is read per model call from the newest loaded
    capability set, so the effort changes on the first call after the load and again after an eviction. The loaded
    skill itself already appends to the context (append-only), so that call's prefix is cached up to the load; on the
    Messages wire (`output_config.effort` top-level) the effort change invalidates the cached messages once (tools
    and system stay cached), as the existing purpose and plan-item minimums already do mid-turn. Acceptable; documented
    (skill-file-format.md row, prompt-cache-and-stable-prefix.md "Request shape"): put the floor on a skill loaded at
    the start of its work.
  - `showImages` rights: each argument is resolved and read like `showFiles` (`resolveDrivePath()`, the store's
    `findDriveFiles()` under the call provenance); a folder, a non-picture, a picture without a gallery preview and a
    file without a file-source reference (a connected drive's `external/<id>`) are refused per file with advice
    (`copyFiles` into the own drive, or `showFiles`). `MCPToolEffect::READ` like `showFiles` (the widget it writes into
    its own conversation does not make it a write).
  - SVG: recognised by type or extension before bytes are read, else by the measured type before the decoder; markup
    never parsed. No own rasteriser: consistent with `ddd-standards` (the untrusted-input standard has none yet).
  - CHANGELOG host notes name `ImageGallery` registration, the `FilePreviewSource`, the frontmatter key and "no DDL".
    A minor release.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist`
  description names `showImages` ("showing pictures to the owner"), 1,022 characters (limit 1,024). The other
  descriptions unchanged; their routing rows reach the new sections.
- References and READMEs updated: file-sources-in-the-drive-tools.md (showImages, SVG), agent-files-and-connected-drives.md
  (states), widget-classes-and-wire-names.md (`layout`), tool-call-efficiency.md (load answers, guard; in this pass:
  the escalation rule), hierarchy-and-loading.md (in this pass: the escalation rule), skill-file-format.md and
  prompt-cache-and-stable-prefix.md (in this pass: the effort change and the cache), decision-sites.md,
  catalog-binding-overrides-and-lint.md, the package skill `Agent.Files`.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): searched skills,
  `src`, `config` and `web/src` for "available again" (now only in the refusal of other held-back tools, still true),
  "one more that loaded nothing" / "the fourth that loaded nothing" (replaced in this pass), "no picture that can be
  rendered" (gone). `FileSourcesAgentDriveStoreService::STATE_THIRD_PARTY` is deprecated, not removed. No symbol
  renamed or removed.
- Standards (`ddd-standards`): no token, signed link, secret or new setting; foreign picture bytes go through the
  existing renderer, an SVG is refused rather than rasterised by an own tool. Nothing to send back.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Show me the logo here." / "The agent says it showed me the pictures, but I see nothing." →
    `ddd-module-agents-tools-specialist` (Agent.Files tools) → file-sources-in-the-drive-tools.md: `viewImages` shows
    the model only, `showImages` writes the `ImageGallery` for the owner.
  - "The owner should pick one of three logo candidates in the chat; how does the agent read the pick?" → same skill and
    section (`selection`, `name`, the stored pick sentence); `ddd-module-agents-widgets-specialist` for the widget.
  - "The gallery stays empty in our host." → `ddd-module-agents-widgets-specialist` (register `ImageGallery`) and
    `web/README.md` (`registerFilePreviewSource`).
  - "viewImages refuses our SVG logo." → tools skill, section "SVG (0.40.0)": no safe rasteriser; show it with
    `showFiles`.
  - "A file in the drive listing says 'blocked by the scan'; how does a store report it?" → tools skill ›
    agent-files-and-connected-drives.md (states table).
  - "The agent keeps loading skills and never calls a tool." → `ddd-module-agents-context-specialist` ›
    tool-call-efficiency.md section 3 (unproductive loads, the corrective, the step without tools); the
    skills-and-purposes skill › hierarchy-and-loading.md for the load answers.
  - "A long schedule run ended early with 'Your next step has no tools'." → same section: only loads in a row without
    progress end in a step without tools.
  - "The web skill runs at low effort; how do we make it think harder?" → `ddd-module-agents-skills-and-purposes-specialist`
    › skill-file-format.md (`minReasoningEffort`); decision-sites.md for how it combines with the effort site.
  - "Cached tokens drop once after the web skill loads." → `ddd-module-agents-context-specialist` ›
    prompt-cache-and-stable-prefix.md (an effort change invalidates the cached messages once).
