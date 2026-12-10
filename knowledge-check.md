# Knowledge check 1.1.2

Version: 1.1.2
Since: v1.1.1

## Changelog entries

- **Tool arguments reach the tool byte for byte** (`MCPToolExecutorService::hydrateToolRequestDto()`,
  `MCPToolExecutorService::restoreStringArgumentsAsSent()`, `MCPController::findToolCallArgumentsAsSent()`, the
  calendar description sanitised at output by `AgentConnectionCalendarEvent::buildDescriptionForProvider()`). —
  `ddd-module-agents-tools-specialist` › references/schema-and-dtos.md (the hydration without input sanitising, the
  override path and what it restores, "Arguments arrive byte for byte" with every output guard, the HTTP-MCP mount;
  completed by this pass: only top-level `string` properties come back on the override path, a header parameter takes
  the argument of the same name) and SKILL.md (trap line and the routing row "an SVG, HTML, XML or JSX argument
  arrives emptied (purified)").
- **`describeStorage` is no longer removed as an injection** (`MCPToolReturnsTrustedContent` on `describeStorage` and
  `getConversationModel`, the provider rule on `AgentStorageFactsProvider`). — `ddd-module-agents-tools-specialist` ›
  references/storage-facts.md ("Only the platform's own words"), references/tool-attributes.md (the rule for the
  trusted mark, the package's trusted tools) and SKILL.md (trap line, routing row "the result of `describeStorage` was
  removed for security"); `ddd-module-agents-decisions-and-guards-specialist` › references/injection-defence.md (which
  packages declare trust, the rule for the mark).
- **Sheets: a formula that fetches from outside the sheet is refused**
  (`AgentConnectionSheetRange::EXTERNAL_DATA_FORMULA_FUNCTIONS`,
  `AgentConnectionSheetRange::findExternalDataFormulaFunction()`; found and fixed by this pass). —
  `ddd-module-agents-tools-specialist` › references/agent-files-and-connected-drives.md ("Sheet ranges": `USER_ENTERED`,
  which functions, the apostrophe, why it differs from Core's `ExcelDocument::writeCellValue()` rule) and SKILL.md (the
  Agent.Files routing row names the refusal).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionCalendarEvent::buildDescriptionForProvider()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarEvent.php | .claude/skills/ddd-module-agents-tools-specialist/references/schema-and-dtos.md |
| `AgentConnectionSheetRange::EXTERNAL_DATA_FORMULA_FUNCTIONS` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionSheetRange.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConnectionSheetRange::findExternalDataFormulaFunction()` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionSheetRange.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |

The new executor and controller methods are protected (no public symbol); the references name them all the same.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description changed. The tools skill's
  description stays at 1,021 of 1,024 characters (it routes "DTOs", "storage facts (describeStorage,
  AgentStorageFactsProvider)", "testing a tool"); the decisions-and-guards skill's at 1,022. The new cases are routed
  by body rows of the tools skill.
- References and READMEs updated: schema-and-dtos.md, storage-facts.md, tool-attributes.md, injection-defence.md
  in the feature commits; completed by this pass: schema-and-dtos.md (the override path restores only top-level
  `string` / `?string` properties, arrays, nested objects and union types keep the purified value; a header parameter
  is filled from the argument of the same name, as before, because the arguments are the JSON body the hydration
  applies last), agent-files-and-connected-drives.md and SKILL.md for the sheet fix. Checked in the code: the claim
  that the inbound purifier guarded nothing holds (`Datafilter::sanitizeInput('&lt;script&gt;')` answers
  `<script>`).
- Security review of the change (sinks a string argument reaches without the inbound purifier):
  - Guarded at output, unchanged: the mail (headers stripped of line breaks, Subject MIME-encoded, HTML body through
    `Datafilter::sanitizeHtml()`; SMTP envelope and IMAP strings cleaned and quoted), the mail signature (designed
    signatures escaped per line, colour and logo address by pattern, foreign HTML sanitised), Slack (every text
    through `SlackAgentConnectionAdapter::escapeText()` / `escapeTextAsMrkdwn()`, links only http(s) or host paths),
    the HTML transcript (`htmlspecialchars`, CSP without scripts), the web client (React text; the only raw HTML is
    highlight.js, KaTeX with `trust: false`, Mermaid `strict` and SVG through DOMPurify; the custom visualization and
    the signature preview run in sandboxed frames; markdown without raw HTML; links of the kit only http(s); React
    19 blocks `javascript:` URLs), served drive files (`UntrustedContentHeaders`). No Twig `|raw`, no PDF rendering in
    the package. SQL takes no argument by concatenation; processes are allowlisted with argument arrays.
  - The sandbox `shell` command reaches only the runner pods over HTTP (`SandboxRunnerClientService`, transports
    `direct` and `service`); the host runs no argument in a shell.
  - The HTTP-MCP mount: only the source of `arguments` changed; the firewall (`^/app/mcp/`, ROLE_USER), the
    redundant account check and the tool rights are the same lines as in 1.1.1. The new hydration runs only in
    `MCPToolExecutorService::buildMethodArguments()`; no HTTP endpoint DTO lost its purification.
  - `describeStorage`: the providers of Agents, AgentSandbox, CloudDrive and AgentBrowser name places as patterns or
    configuration (zone folders, system folder names of the drive service's settings, the web root folder); no drive,
    folder or file name. One foreign text remains: CloudDrive's provider quotes the drive service's exception message
    (up to 200 characters) when its settings cannot be read — the host's own service, low; a follow-up for
    ddd-clouddrive (state the failure without the message). DesignStudio has no provider.
  - `getConversationModel`: names come from the message's recorded model and the conversation's override, both set
    by the platform or checked against the picker list; only an admin operating session may store a model name off
    the list (free text of an administrator, low).
  - Found and fixed (separate `fix:` commit): sheet writes use `USER_ENTERED`, so text starting with `=` (also web or
    mail text the model copies) became a formula; a formula with IMPORTXML, IMAGE and the like could carry the
    sheet's data out. Refused now before the owner is asked; plain formulas stay (a feature of the tools).
- Stale knowledge removed: none; no symbol renamed or removed. `message-writes.md` (loop skill) still names the
  purifier for request bodies of HTTP endpoints, which holds.
- `ddd-standards`: no token, secret or setting. Foreign input: the change moves markup guarding to the output, as rule
  7 of `ddd-untrusted-input-specialist` asks; the sheet write is not an export of the server (Core's
  `ExcelDocument::writeCellValue()` rule) and keeps formulas on purpose, with the exfiltrating functions refused.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "Our tool `writeWorkspaceFile` writes an SVG with 0 bytes, the shell heredoc loses its HTML body. Why?" →
    `ddd-module-agents-tools-specialist` (schema-and-dtos.md, "Arguments arrive byte for byte").
  - "My own MCP tool prints an argument as HTML in a mail or a calendar event. Who sanitises it now?" →
    `ddd-module-agents-tools-specialist` (schema-and-dtos.md: the tool, at output, with `Datafilter::sanitizeHtml()`).
  - "The agent's answer about where it keeps files was removed for security. What is wrong?" →
    `ddd-module-agents-tools-specialist` (storage-facts.md) or `ddd-module-agents-decisions-and-guards-specialist`
    (injection-defence.md, the trusted mark).
  - "appendSheetRows refuses a row with `=IMAGE(…)`. Why, and how do I write it as text?" →
    `ddd-module-agents-tools-specialist` (agent-files-and-connected-drives.md, "Sheet ranges").
