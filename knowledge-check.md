# Knowledge check 0.21.2

Version: 0.21.2
Since: v0.21.1

## Changelog entries

- **Added: an eval case keeps chosen drive mounts writable.** The case key `writableMounts`
  (`AgentEvalCase::KEY_WRITABLE_MOUNTS`, `AgentEvalCase::getWritableMountNamePatterns()`),
  `AgentEvalRunOptions::$writableMountNamePatterns`, `RunSettings::$writableMountNamePatterns` (inherited by
  delegation children), `AgentToolCallProvenance::getWritableMountNamePatterns()` /
  `isMountWritableInEvalWorkspace()`. — `ddd-module-agents-observability-specialist`
  references/evaluation-fixtures.md (case-key table row `writableMounts`, section "The case's own workspace"), SKILL.md
  (task row of the evaluation-fixtures reference); `ddd-module-agents-tools-specialist` references/tool-attributes.md
  (the workspace paragraph after the WORKSPACE table), SKILL.md (task row of the tool-attributes reference)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|

The gate counts no new symbol (no new class, web export or config key). The new PHP members
(`AgentEvalCase::KEY_WRITABLE_MOUNTS`, `AgentEvalCase::getWritableMountNamePatterns()`,
`AgentEvalRunOptions::$writableMountNamePatterns`, `RunSettings::$writableMountNamePatterns`,
`AgentToolCallProvenance::getWritableMountNamePatterns()`, `AgentToolCallProvenance::isMountWritableInEvalWorkspace()`)
are named in evaluation-fixtures.md and tool-attributes.md.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the observability-specialist
  description already routes "an eval case is written or run" and eval fixtures (case keys), the tools-specialist
  description routes tool attributes and the call context. Task rows extended: observability-specialist SKILL.md
  (put files into a case's own workspace with `scratchFiles`, keep a drive mount writable there with
  `writableMounts`), tools-specialist SKILL.md (the workspace of a WORKSPACE tool, a mount kept writable in an eval
  case's workspace with `isMountWritableInEvalWorkspace()`).
- References and READMEs updated in this pass: evaluation-fixtures.md (section "The case's own workspace": a store
  mounts further spaces read-only in a case's workspace, `writableMounts` keeps the named ones writable, how the
  patterns travel and how the store asks; the package only carries them), tool-attributes.md (the store side:
  `isMountWritableInEvalWorkspace()`, false outside a case's workspace). README.md and AGENTS.md need no change (they
  do not describe eval case keys or case workspaces).
- Stale knowledge removed: none found — no reference stated that every further mount is always read-only in a case's
  workspace.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "My eval case copies a file into a host space the eval world owns, and the drive answers read-only — how do I let
    the case write there?" -> ddd-module-agents-observability-specialist -> references/evaluation-fixtures.md (case
    key `writableMounts`, section "The case's own workspace").
  - "Our drive store mounts other spaces into the eval workspace — how does it know which mounts a case keeps
    writable, also for sub-agents?" -> ddd-module-agents-tools-specialist -> references/tool-attributes.md
    (`AgentToolCallProvenance::isMountWritableInEvalWorkspace()`, `RunSettings::$writableMountNamePatterns`).
- Findings and fixes: the key was only in the case-key table; the section on the case's own workspace did not say
  that further mounts are read-only there nor how a store reads the patterns (added); the tools reference on the
  workspace of a call did not name the provenance methods (added); neither SKILL.md task row surfaced the key or the
  methods (added).

## Open points

Not doc fixes, for the maintainer:
- The read-only default for further mounts and the enforcement of `writableMounts` live in the drive store
  (ddd-clouddrive, unreleased entry naming 0.12.4, which guards with `method_exists()`); release ddd-agents 0.21.2
  first, then ddd-clouddrive.
- `writableMounts` given as a string instead of a list is ignored silently (`AgentEvalCase::getWritableMountNamePatterns()`
  keeps lists only); no fixture validation names it.
