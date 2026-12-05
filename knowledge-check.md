# Knowledge check 0.17.1

Version: 0.17.1
Since: v0.17.0

## Changelog entries

- **Fixed: the rename field of a connection card was about one character wide.** The field sat in a wrapping row with no minimum width, so Save and Cancel took the room. It now takes the width of the line, at least 12rem and never below 10rem (`AgentConnectionName`); on a narrow card Save and Cancel wrap below it, the menu stays at the top right. The whole name is selected when the field opens; Enter saves, Escape cancels (as before). — `ddd-module-agents-specialist` references/admin-views.md ("Connections and the reconnect deep link": the in-place rename, its width and wrap, `displayName` only); the doc comment of `AgentConnectionName` (web/src/admin/connections/connection-parts.tsx, an internal part, not exported)
- **Fixed: an empty `dateLocale` (or `locale`, `timeZone`) in the owner settings broke the chat's times.** The chat took `dateLocale ?? locale`, so an empty string reached `Intl` and threw "Invalid language tag". An empty value now falls back like a missing one (`createMessageTimeFormat()`, the drive file card's date and size). — web/README.md ("Date and time in the message list": `dateLocale`, else `locale`, and `timeZone`; an empty value falls back like a missing one); `ddd-module-agents-widgets-specialist` references/interaction-contracts.md points there ("Times in the chat and the host's look")

## New symbols

None: no public symbol is new since v0.17.0.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description changes. `ddd-module-agents-widgets-specialist`
  already routes "the chat shows message times"; `ddd-module-agents-specialist` routes admin views and the
  connections panel.
- References and READMEs updated: web/README.md (the owner-settings fallback of the message times);
  `ddd-module-agents-specialist` references/admin-views.md (the connection card's in-place rename, until now taught
  only in the component's doc comment). The docs commit of this range (`ddd-module-agents-tools-specialist`
  references/file-sources-in-the-drive-tools.md: a refused copy comes from the application's flow rule, Core's default
  refuses none since ddd 3.55.0) needs no changelog entry. README.md and AGENTS.md need no change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): web/README.md said
  the formats follow `dateLocale ?? locale`, which is exactly the fallback that let an empty string through; it now
  states the new rule. No doc described the old width of the rename field (`max-w-64` / `max-w-80`). The copy-refusal
  row in file-sources-in-the-drive-tools.md no longer claims a PERSONAL file into a shared space is always refused.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The chat throws 'Invalid language tag' when the owner's dateLocale is empty — what does the package fall back
    to?" -> ddd-module-agents-widgets-specialist -> references/interaction-contracts.md ("Times in the chat") ->
    web/README.md ("Date and time in the message list").
  - "How does an owner rename a connection in the connections panel, and what does the rename send?" ->
    ddd-module-agents-specialist -> references/admin-views.md ("Connections and the reconnect deep link").
- Findings and fixes: the stale `dateLocale ?? locale` sentence in web/README.md and the untaught rename field, both
  fixed in docs (see above).
