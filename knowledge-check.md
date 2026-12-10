# Knowledge check 1.1.0

Version: 1.1.0
Since: v1.0.0

## Changelog entries

- **Web: the agent names itself on a proposed permission step** (`ExtendConnectionPermission`, both forms; the line
  "%agentName% suggests" / "Suggested by the agent", two new text keys in `web/src/i18n-keys.json`;
  `--agents-proposal-eyebrow-color`; `AgentsEnvironment.showsProposalEyebrow`). —
  `ddd-module-agents-widgets-specialist` › SKILL.md (routing row of the design-language roles) and
  references/interaction-contracts.md (role table row: what the line is, the switch, the fallback `--agents-fg-light`);
  `ddd-module-agents-tools-specialist` › references/agent-connections.md (the permission block: both forms open with
  the line); web/README.md (`AgentsEnvironment.showsProposalEyebrow` in the environment list, the role in
  "Design-language roles"); the widget's own `ExtendConnectionPermissionConversationWidget.md` ("The line naming the
  agent").

## New symbols

None: no public symbol is new since v1.0.0. `showsProposalEyebrow` is a new optional field of the exported interface
`AgentsEnvironment` (entries `.` and `./provider`), named by web/README.md and interaction-contracts.md.
`AgentProposalEyebrow`, `AGENT_PROPOSAL_EYEBROW_COLOR`, `findAgentDisplayName()` and `showsProposalEyebrow()` are
internal to the web package (no entry exports them).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill and no description change. The widgets skill's
  description already routes the question ("takes the host's look (--agents-* roles) per page or surface"); the tools
  skill's ("connection permissions") routes the permission widget itself.
- References and READMEs updated: in the feature commit (see the entries above); this pass found no gap. Checked in the
  code: the line renders in both forms (`ExtendConnectionPermissionConversationWidget.tsx` simple notice,
  `ExtendConnectionPermissionLadder.tsx`), `showsProposalEyebrow()` is `!== false` (default shown), the colour is
  `var(--agents-proposal-eyebrow-color, var(--agents-fg-light))`, both keys are in `i18n-keys.json`
  (`scripts/i18n-keys.mjs --check` fresh, run by `pnpm build` in CI). host-duties.md ("`ExtendConnectionPermission`
  needs nothing more") still holds: the line needs no host wiring.
- Stale knowledge removed: none; no symbol renamed or removed.
- `ddd-standards`: not touched (no token, secret, foreign input or logging).
- Public repository: the diff names no application, person or local path (test names "Ada", "Anna (Google)" are
  neutral examples).
- Trigger questions (a fresh session picks the right skill):
  - "Our brand wants the 'Ada suggests' line above the permission widget in our accent colour, or gone. How?" →
    `ddd-module-agents-widgets-specialist` (interaction-contracts.md: `--agents-proposal-eyebrow-color`,
    `AgentsEnvironment.showsProposalEyebrow: false`).
  - "The extend-permission widget says 'Suggested by the agent' instead of our agent's name." →
    `ddd-module-agents-widgets-specialist` (interaction-contracts.md; web/README.md: set
    `AgentsEnvironment.agentDisplayName`), with `ddd-module-agents-tools-specialist` › agent-connections.md for the
    widget's block.
