# Knowledge check 2.7.0

Version: 2.7.0
Since: v2.6.0

## Changelog entries

- **feat: AI images for the agent** (skill `Agent.ImageGeneration`, package `agent.imageGeneration`, `AgentImageGenerationMCPPackage`, right `useImageGeneration` — `AgentAccountRights::USE_IMAGE_GENERATION`, a paid right in `AgentAccountRights::PAID_RIGHTS`: by default superadmins only). Tools `generateImages` (1–4, optional `references`), `editImage` (the first picture is changed, further ones are put in or guide; optional `mask`), `enhanceImage` (a larger, cleaner copy; a redraw without an upscaler), `removeBackground` (a new PNG with alpha; a redraw on a generative model) and `listImageModels`. WRITE tools with new work on every repeat, 200 s in the turn (they write an `ImageGallery` widget), not parallel-safe. Providers, models, capability checks, the budget gate and the cost record are ddd-ai's `AIImageGenerationService` (requires `mgamadeus/ddd-ai` ^4.1). Inputs are file source references (`drive/`, `media/`, chat attachments) or own-drive paths, read through `AgentFilePicturesService::renderPictureForImageModel()` (flow rule with target MODEL, pixel cap, SVG refused, long edge ≤ 2048); a connected-drive picture is refused with the `copyFiles` hint. Without an agent space (or an eval workspace) the tools refuse before anything is read or paid; there is no fallback store. Every result is a NEW file in the own drive's folder `AI.agentImageGeneration.folderName` (default `AI images`) with tags `ai-image` + `ai-generated`/`ai-edited`, a description (operation, model, size, prompt, sources, conversation) and the IPTC AI mark where the bytes carry neither C2PA nor XMP. Settings `AI.agentImageGeneration` (read per key): `enabled`, `folderName`, `scanWaitSeconds`, `inputMaxEdgePixels`. The provider's safety identifier is the operator's account id hashed with the platform's secret salt. — `ddd-module-agents-tools-specialist` › references/image-generation.md (The tools, The call, Settings), SKILL.md routing and task rows and description; runtime skill `config/app/AI/Skills/Agent/ImageGeneration.md`; skills-and-purposes › catalog-binding-overrides-and-lint.md (package id, binding row).
- **feat: `AgentFileSink` port** (tag `ai.agent_file_sink`, `AgentFileSinksService`, `AgentFileToStore`, `AgentFileSinkContext`, `AgentStoredFile`, `AgentStoredFiles`): where files the agent's tools MAKE are kept (first user: the image tools; ddd-clouddrive ships the drive's sink). A host without a sink does not offer the image tools. — `ddd-module-agents-tools-specialist` › references/image-generation.md, The file sink port; SKILL.md routing row; the drive side in ddd-clouddrive.
- **feat: `AgentConditionalStorageFactsProvider`**: a storage facts provider that counts for `Agent.Storage` only while it states places; the images folder (`AgentImageGenerationStorageFactsProviderService`) is one, so a host without a working image setup does not get `describeStorage` offered on its account. — `ddd-module-agents-tools-specialist` › references/storage-facts.md (by this pass) and image-generation.md, Storage facts and the installation check.
- **feat:** installation check `imageGeneration` (`AgentImageGenerationInstallationCheckService`: tools bound but generation off, no provider configured, or no sink). — `ddd-module-agents-tools-specialist` › references/image-generation.md, Storage facts and the installation check.
- Host steps: bind `AISkill::AGENT_IMAGE_GENERATION => [AgentImageGenerationMCPPackage::class]` in a host's own `config/app/AI/skillPackages.php`; grant `useImageGeneration` in a host's own `config/app/AI/accountRights.php` or rights object (the package's mapping gives it to the superadmins only: every call costs money); install a file sink (ddd-clouddrive ≥ the release with `CloudDriveAgentFileSinkService`) and give conversations an agent space; set `folderName` in `config/app/AI/agentImageGeneration.php` when `AI images` does not fit; `AI_OPENAI_API_KEY` in the environment of the app and the workers. Evals that must not call the tools list them in `forbiddenTools`. — `ddd-module-agents-tools-specialist` › references/image-generation.md, Host steps; skills-and-purposes SKILL.md binding example and templates/skillPackages.php.
- Not yet supported: the drive's AI mark for files with a provider's C2PA manifest (the drive does not read C2PA at ingest; tags and description mark them), the conversation's file-change feed for these writes (the workspace view does not list them), an exact cut-out or upscaler (a fal.ai adapter of ddd-ai is not built). — `ddd-module-agents-tools-specialist` › references/image-generation.md, Not yet supported.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AISkill::AGENT_IMAGE_GENERATION` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/SKILL.md |
| `AgentAccountRights::USE_IMAGE_GENERATION` | src/Domain/AI/Entities/Conversations/Entitlements/AgentAccountRights.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentAccountRights::PAID_RIGHTS` | src/Domain/AI/Entities/Conversations/Entitlements/AgentAccountRights.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md, CHANGELOG.md |
| `AgentConditionalStorageFactsProvider` | src/Domain/AI/Services/Storage/AgentConditionalStorageFactsProvider.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentFilePicturesService::renderPictureForImageModel()` | src/Domain/AI/Services/Drives/AgentFilePicturesService.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentFileSink` | src/Domain/AI/Services/Files/AgentFileSink.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentFileSinkContext` | src/Domain/AI/Entities/Files/AgentFileSinkContext.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentFileSinksService` | src/Domain/AI/Services/Files/AgentFileSinksService.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentFileToStore` | src/Domain/AI/Entities/Files/AgentFileToStore.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentGeneratedImageFiles` | src/Domain/AI/Entities/Files/Images/AgentGeneratedImageFiles.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentImageBackgroundRemovalRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImageBackgroundRemovalRequestDto.php | left out: *RequestDto |
| `AgentImageEditRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImageEditRequestDto.php | left out: *RequestDto |
| `AgentImageEnhanceRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImageEnhanceRequestDto.php | left out: *RequestDto |
| `AgentImageGenerationInstallationCheckService` | src/Domain/AI/Services/Installation/AgentImageGenerationInstallationCheckService.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentImageGenerationMCPPackage` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/SKILL.md |
| `AgentImageGenerationService` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentImageGenerationSettings` | src/Domain/AI/Entities/Files/Images/AgentImageGenerationSettings.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentImageGenerationStorageFactsProviderService` | src/Domain/AI/Services/Storage/AgentImageGenerationStorageFactsProviderService.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentImageModelsListRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImageModelsListRequestDto.php | left out: *RequestDto |
| `AgentImagesGenerateRequestDto` | src/Presentation/Mcp/Client/Agents/Dtos/AgentImagesGenerateRequestDto.php | left out: *RequestDto |
| `AgentStoredFile` | src/Domain/AI/Entities/Files/AgentStoredFile.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `AgentStoredFiles` | src/Domain/AI/Entities/Files/AgentStoredFiles.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new developer skill. `ddd-module-agents-tools-specialist`
  updated: with the feature a routing-table row (AI images and the file sink) and a task row pointing to the new
  reference; by this pass its description (1015 of 1024 characters, no `#`) names "AI images (generateImages,
  editImage, enhanceImage, removeBackground, AgentFileSink)" and the triggers "the agent should create or edit an
  image", "where generated images land" (to make room: "web research and its host endpoints" → "web research",
  "storage facts (describeStorage)" → "describeStorage", "connection permissions", "unknown-argument refusal", "a
  read-only drive folder", "signature" left the description; their routing rows remain). New runtime skill
  `Agent.ImageGeneration` (`config/app/AI/Skills/Agent/ImageGeneration.md`) for the agent itself.
- References and READMEs updated: with the feature — `ddd-module-agents-tools-specialist` › references/image-generation.md
  (tools, call order, settings, the `AgentFileSink` port, storage facts and installation check, host steps, not yet
  supported), the skills template `templates/skillPackages.php`. By this pass — skills-and-purposes SKILL.md (binding
  example gains `AISkill::AGENT_IMAGE_GENERATION`), references/catalog-binding-overrides-and-lint.md (package id
  `agent.imageGeneration`, the `AI.skillPackages` default row, skill name constants), tools › references/storage-facts.md
  (`AgentConditionalStorageFactsProvider`, `isStatingStorage()` and `hasProviders()`). Checked in the code: the sink
  context is built (and `NO_AGENT_SPACE_REFUSAL` thrown) before any input is read or ddd-ai is called; settings read
  per key through `Config::getSetting()` with the documented bounds (`scanWaitSeconds` 0–60, `inputMaxEdgePixels`
  256–2048, default folder `AI images`); `USE_IMAGE_GENERATION` is in `EVERYDAY_RIGHTS` and mapped to every account in
  the package's `accountRights.php`; `AI_OPENAI_API_KEY` is ddd-ai's existing name (`OpenAIService::API_KEY_ENV_NAME`),
  no new env variable. `## Unreleased` matches the diff since v2.6.0 (composer floor `mgamadeus/ddd-ai` ^4.1).
- `ddd-standards`: no own token format or secret; the provider's safety identifier is `Encrypt::hashWithSalt()` with the
  platform salt; every setting is a config key, no env variable; inputs read through Core's pinned decoder via
  `AgentFilePicturesService::renderPictureForImageModel()` (SVG refused), the drive write goes through the store's normal
  ingest and malware scan. Sink scan and the full suite green (10682 tests).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed by the change. By this pass: catalog-binding-overrides-and-lint.md said `Agent.Storage` "has no constant"
  (`AISkill::AGENT_STORAGE` exists) — corrected. The widgets skill wrote the shell contract as the selector
  `body[data-ddd-bottom-bar]` in backticks, which `DeveloperSkillNamesExistTest` reads as a name: reworded to the
  attribute `data-ddd-bottom-bar` on `body` (SKILL.md, references/chat-window-parts.md); the test is green.
  ddd-clouddrive documents the drive side (`CloudDriveAgentFileSinkService`) and names `AgentFileSink` /
  `AgentFileSinkContext`; its knowledge-check exceptions for these names can go once this release exists.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "The agent should create or edit an
  image — how do I switch that on?" → `ddd-module-agents-tools-specialist` ("AI images", "the agent should create or
  edit an image") › references/image-generation.md, Host steps. "Where do generated images land, and why does the
  agent refuse with no agent space?" → same skill ("where generated images land") › image-generation.md, The call and
  The file sink port. "Our host has its own file store; how does it keep files a tool makes?" → same skill
  (`AgentFileSink`) › image-generation.md, The file sink port. "describeStorage is offered although image generation
  is not configured" → same skill (describeStorage) › storage-facts.md (`AgentConditionalStorageFactsProvider`).
