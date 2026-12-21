# Knowledge check 3.7.1

Version: 3.7.1
Since: v3.7.0

## Changelog entries

- **The screen read's title skips hidden headings** (`useDomAgentUIClient`): the first `h1` the page shows titles the read, else `document.title`. Before, a hidden notice's `h1` (`display: none`) could title the screen. — `ddd-module-agents-tools-specialist` › references/agent-ui-and-system-tools.md › host step "The DOM client in one hook" (the read's title is the first shown `h1` below the root, `main` else `body`; one inside a hidden, `aria-hidden` or `display: none` subtree is skipped; else `document.title`)
- **A `getCurrentScreen` focus that is no reference** (a label such as "Keywords table") is refused with what focus takes and what to do (`AgentUIMCPPackage::INVALID_FOCUS`), instead of the generic "letters, digits" refusal. — `ddd-module-agents-tools-specialist` › references/agent-ui-and-system-tools.md › same paragraph (a focus is one reference of an earlier read; a label is refused with `AgentUIMCPPackage::INVALID_FOCUS`); the tool's own parameter text (`GetCurrentScreenRequestDto::$focus`: "One reference of the last read … e.g. f.description") already says what focus takes

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentUIMCPPackage::INVALID_FOCUS` | src/Presentation/Mcp/Client/Agents/AgentUIMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-ui-and-system-tools.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill. `ddd-module-agents-tools-specialist` keeps its description: it already routes "Agent.UI or System tools" and "the agent names the wrong screen or record", which covers a wrong screen title and a refused focus; the routing table row "Wire Agent.UI (… the DOM client in one hook `useDomAgentUIClient()` …)" points to the updated reference. The description is at 1021 of 1024 characters, so no trigger could be added without shortening another.
- References and READMEs updated: `ddd-module-agents-tools-specialist` › references/agent-ui-and-system-tools.md (title rule of the read, focus refusal with `AgentUIMCPPackage::INVALID_FOCUS`), in the same commit as the code. web/README.md › "The DOM client in one hook" names no title rule, so it needs no change; README.md does not describe the screen read.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed. `grep -R` over `.claude/skills`, web/README.md and README.md: no text says the read's title is simply "the h1" or the first heading; no text describes the old focus refusal ("letters, digits" for focus). The only hits are the updated paragraph itself. `INVALID_ARGUMENT` stays the outcome code, so hosts or traces that match the code are unaffected.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent's screen read shows the ad-blocker notice as the page title although the notice is hidden. Where does the title come from?" → `ddd-module-agents-tools-specialist` (Agent.UI row → references/agent-ui-and-system-tools.md)
  - "getCurrentScreen with focus 'Keywords table' answers INVALID_ARGUMENT. What does focus take?" → `ddd-module-agents-tools-specialist` (Agent.UI row → references/agent-ui-and-system-tools.md)
- Standards (`ddd-standards`): the diff adds no token, signed link, HMAC, secret, env variable or setting; nothing to check against signed tokens or settings vs secrets.
