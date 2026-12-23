# Knowledge check 3.20.0

Version: 3.20.0
Since: v3.19.0

## Changelog entries

- **Several shared spaces per account (team spaces, e.g. one per customer).** New host hook `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount(Account): string[]` (default: the configured `shared.audienceKey` for a member of it — existing hosts are unchanged). Every place that knew only the configured key asks it: membership, the default key, the space choices (one per key), `isAnchorUsableByAccount()` (a shared space only while its key is among the account's keys, asked fresh at every use, fail closed), the read rights and the search scope. Keyed lookup instead of a read of every shared space: `findSharedAgentSpaceIdsOfAudienceKeys()` (one `IN` over the account's keys, cached 60 s per scope); `findSharedAudienceKeysOfAccountOrDenied()` guards the hook (valid keys once, an exception denies). → ddd-module-agents-specialist › references/agent-space-anchors.md (§ Team spaces, host-hook table; override-points.md row of AgentSpaceAnchorsService; config-map.md)
- **Name and icon per account:** host hook `describeSharedAgentSpaceOfAccount(Account, audienceKey)` → `AgentSpaceDescription` (`label`, `icon`, `groupLabel`; default the configured name and icon). → ddd-module-agents-specialist › references/agent-space-anchors.md (§ Team spaces, `AgentSpaceDescription` row; override-points.md)
- **`shared.besideApplicationSpaces`** (default false, `AgentSpaceAnchorsConfiguration::isSharedBesideApplicationSpaces()`): team spaces beside the host's own spaces — a start without a key stays in the host's space; a shared conversation may carry a working context, checked at every use for the WRITING member (`AgentWorkingContextsService::findWritingAccountOfSharedConversation()`), "context unavailable" without its name otherwise. → ddd-module-agents-specialist › references/agent-space-anchors.md (§ Shared spaces beside the host's own spaces; config-map.md `shared.besideApplicationSpaces`; override-points.md row of AgentWorkingContextsService)
- **Moves in every direction**, only by the owner, nothing silently: personal → shared, shared → another shared space, host space → shared need `confirmSharing`; personal or shared → host space through the new route `POST …/{id}/moveToApplicationAgentSpace?targetAgentSpaceId=&confirmSharing=` (`AgentSpaceMovesService::moveConversationToApplicationAgentSpace()`, `findReasonAgainstMoveToApplicationAgentSpace()`, target checked with `requireAgentSpaceUsableByAccount()`, working context cleared; host hook `isMoveIntoApplicationAgentSpaceAllowed()`). → ddd-module-agents-specialist › references/agent-space-anchors.md (§ Moves in every direction, route table; agent-space.md)
- **Move preview** (read-only): `GET …/{id}/moveToAgentSpacePreview?agentSpaceKey=` or `?targetAgentSpaceId=` (`AgentSpaceMovePreviewsService`, `AgentSpaceMovePreview`, `AIConversationAgentSpaceMovePreviewGetResponseDto`): `reasonAgainstMove`, `isSharingConfirmationRequired`, `isTargetReadByOthers`, `fileReferencesStayingBehindCount`, `isFileCountComplete`, `connectionNamesNotUsableInTarget`, `sourceSpaceMemoriesStayBehind` (memories never move). → ddd-module-agents-specialist › references/agent-space-anchors.md (§ The move preview)
- **Search and recall:** a shared space counts as searchable only for its members (`AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()`, at the choke point where other accounts' personal spaces are left out). → ddd-module-agents-context-specialist › references/recall-and-search.md; ddd-module-agents-specialist › references/agent-space-anchors.md (§ Rights › Shared spaces of other audiences)
- `AgentDriveStoresService::findDriveStoreNames()`. → ddd-module-agents-specialist › references/agent-space-anchors.md (§ The move preview, files)
- **Web:** client methods `moveConversationToApplicationAgentSpace()` and `previewConversationAgentSpaceMove()` (HTTP binding with `hasAgentSpacesRoutes`, polling wrapper), types `ConversationApplicationAgentSpaceMove`, `AgentSpaceMoveTarget`, `ConversationAgentSpaceMovePreview`; `useAgentSpaces()` adds `moveConversationToApplicationSpace` and `previewMove`; `AgentSpaceChip` prop `truncatesLabelWhenNarrow` (default false: unchanged) shows the icon and the name cut with "…" below the narrow-row width (`--agents-space-chip-narrow-label-max-width`). → web/README.md; ddd-module-agents-widgets-specialist › references/chat-window-parts.md (space chip, `truncatesLabelWhenNarrow`, `previewMove`)
- A column `AIConversations.workingContextAgentSpaceId` created as signed `INT` (3.12.0–3.18.0; unsigned since 3.19.0): on MariaDB a `MODIFY … INT UNSIGNED` rewrites the whole table. While the column holds no value (check first), drop and re-add it in one instant statement instead: `ALTER TABLE … DROP COLUMN workingContextAgentSpaceId, ADD COLUMN workingContextAgentSpaceId INT UNSIGNED DEFAULT NULL, ALGORITHM=INSTANT`. → CHANGELOG adoption note (one-off DDL hint for a host; no lasting knowledge)
- Nothing to do for a host that keeps one shared space: the defaults answer as before. No DDL: the `AgentSpaceAnchors` table is unchanged (one row per team space, unique `sharedAudienceKey`). → CHANGELOG adoption note; ddd-module-agents-specialist › references/agent-space-anchors.md (§ Team spaces: no DDL beyond the anchors table)
- A host with team spaces overrides `findSharedAudienceKeysOfAccount()` (and `describeSharedAgentSpaceOfAccount()`), switches `shared.enabled` and, beside its own spaces, `shared.besideApplicationSpaces` on, and decides the personal space per account in `isAccountAllowedToUsePersonalSpace()` (its default still asks the configured audience). → ddd-module-agents-specialist › references/agent-space-anchors.md (§ Team spaces; override-points.md)
- **A space table with a required column of the host** (e.g. a location id `NOT NULL`): the package creates personal and team spaces itself, which carry no such value. Make the column nullable, or fill it in the same-path overrides of `buildNewPersonalAgentSpace()` / `buildNewSharedAgentSpace()` — otherwise the first start in such a space fails. → override-points.md row of AgentSpaceAnchorsService (`buildNewPersonalAgentSpace()` / `buildNewSharedAgentSpace()`)
- Web: offer the preview before a confirmed move (`previewMove`), and `truncatesLabelWhenNarrow` where team spaces look alike by icon. → ddd-module-agents-widgets-specialist › references/chat-window-parts.md; web/README.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationAgentSpaceMovePreviewGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationAgentSpaceMovePreviewGetRequestDto.php | left out: *RequestDto |
| `AIConversationAgentSpaceMovePreviewGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationAgentSpaceMovePreviewGetResponseDto.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AIConversationApplicationAgentSpaceMovePostRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationApplicationAgentSpaceMovePostRequestDto.php | left out: *RequestDto |
| `AIConversationApplicationAgentSpaceMovePostResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationApplicationAgentSpaceMovePostResponseDto.php | left out: *ResponseDto |
| `AgentConversationAgentSpacesTrait::moveAIConversationToApplicationAgentSpace()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationAgentSpacesTrait.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentConversationAgentSpacesTrait::previewAIConversationAgentSpaceMove()` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationAgentSpacesTrait.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentDriveStoresService::findDriveStoreNames()` | src/Domain/AI/Services/Drives/AgentDriveStoresService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsConfiguration::isAnyKindBesideApplicationSpaces()` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsConfiguration::isKindBesideApplicationSpaces()` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsConfiguration::isSharedBesideApplicationSpaces()` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsConfiguration::isValidSharedAudienceKey()` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceAnchorsConfiguration.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::MAX_CACHED_SHARED_AUDIENCE_KEYS` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::MAX_SHARED_AUDIENCE_KEYS_PER_ACCOUNT` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::describeSharedAgentSpaceOfAccount()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::describeSharedAgentSpaceOfAccountOrDefault()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::findAgentSpaceIdsNotSearchableByAccountIdAmong()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-context-specialist/references/recall-and-search.md |
| `AgentSpaceAnchorsService::findSharedAgentSpaceIdsOfAudienceKeys()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccount()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::findSharedAudienceKeysOfAccountOrDenied()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceAnchorsService::findSharedAudienceKeysOfAgentSpaceIdsAmong()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceAnchorsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceDescription` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceDescription.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovePreview` | src/Domain/AI/Entities/AgentSpaces/Anchors/AgentSpaceMovePreview.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovePreviewsService` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovePreviewsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::APPLICATION_SPACE_NOT_USABLE_MESSAGE` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::MOVE_INTO_APPLICATION_SPACE_NOT_ALLOWED_MESSAGE` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::findReasonAgainstMoveToApplicationAgentSpace()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentSpaceMovesService::moveConversationToApplicationAgentSpace()` | src/Domain/AI/Services/AgentSpaces/AgentSpaceMovesService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentWorkingContextsService::NOT_IN_PERSONAL_OR_SHARED_SPACE_MESSAGE` | src/Domain/AI/Services/AgentSpaces/AgentWorkingContextsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |
| `AgentWorkingContextsService::findKindsWithWorkingContext()` | src/Domain/AI/Services/AgentSpaces/AgentWorkingContextsService.php | .claude/skills/ddd-module-agents-specialist/references/agent-space-anchors.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-specialist` description now
  names "team per customer", "move", "preview" in its agent-spaces list (1023 characters; "history filter" left the
  description — it stays in the routing table row, which now also names team spaces, `moveToApplicationAgentSpace`,
  `confirmSharing` and `moveToAgentSpacePreview`). `ddd-module-agents-context-specialist` (search finds another
  account's chats) and `ddd-module-agents-widgets-specialist` (space chip) already route their parts.
- References and READMEs updated: agent-space-anchors.md (§ Team spaces, § Shared spaces beside the host's own spaces,
  § Moves in every direction, § The move preview, § Rights; knowledge pass: intro no longer says ONE shared space, read
  rights note on the owner rule and host hierarchies on the read-by-id path), agent-space.md, config-map.md,
  override-points.md, recall-and-search.md, chat-window-parts.md, web/README.md, README.md (knowledge pass: "ONE shared
  space" → several audience keys per account).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): "ONE shared space"
  in agent-space-anchors.md intro and README.md › "Anchored spaces" corrected. `findPersonalAgentSpaceIdsOfOtherAccountsAmong()`
  still exists and is still named correctly (now a part of `findAgentSpaceIdsNotSearchableByAccountIdAmong()`). No
  renamed or removed public symbol. ddd-standards: no own token/HMAC format, no secret, no env setting
  (`shared.besideApplicationSpaces` is a config setting).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How do I give every customer of my app its own team space for the agent?" → ddd-module-agents-specialist
    (agent spaces: team per customer) → agent-space-anchors.md § Team spaces.
  - "Can a member of customer A find customer B's team conversations in search?" → ddd-module-agents-context-specialist
    (search finds another account's chats) → recall-and-search.md; the read rule in agent-space-anchors.md § Rights.
  - "How does a user move a chat from a team space into one of our projects?" → ddd-module-agents-specialist (move)
    → agent-space-anchors.md § Moves in every direction (`moveToApplicationAgentSpace`, `confirmSharing`).
  - "What should the UI show before a move — which files and connections stay behind?" → ddd-module-agents-specialist
    (preview) → agent-space-anchors.md § The move preview; web side ddd-module-agents-widgets-specialist (`previewMove`).
  - "Team space chips look alike on a narrow row" → ddd-module-agents-widgets-specialist (space chip) →
    chat-window-parts.md `truncatesLabelWhenNarrow`.
