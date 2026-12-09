# Knowledge check 0.45.1

Version: 0.45.1
Since: v0.45.0

## Changelog entries

- feat(storage): own intermediate material. `Agent.Storage` and `BULK_WORK_RULES`: the agent deletes its own
  intermediate files of the conversation (contact sheets, snapshots, scratch under `.agent/` or its
  `work/<conversation>/`) without asking once nothing depends on them any more (never a contact sheet the owner is
  still choosing from) and names them in one line; anything else only on the owner's request. Bulk web work (website,
  logo) runs in the agent's own turn item after item, never in sub-agents. — `ddd-module-agents-tools-specialist` ›
  references/storage-facts.md (new section "Cleanup and bulk work rules (0.45.1)": the rules in order, the removed
  "never delete lasting files on your own", that ddd-agents enforces nothing and the store that deletes decides, the
  drive's own-file trash from ddd-clouddrive 0.17.6; added in this pass) and SKILL.md › paragraph "Storage facts"
  (names the cleanup and sub-agent rules; added in this pass); the runtime skill `config/app/AI/Skills/Agent/Storage.md`.

## New symbols

None (`AgentStorageFactsService::BULK_WORK_RULES` changed its lines, no new public symbol).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new developer skill. `ddd-module-agents-tools-specialist`
  keeps its description (1,018 characters, no `#`): the trigger "where the agent keeps files" and "storage facts
  (describeStorage, AgentStorageFactsProvider)" route cleanup questions to the storage paragraph. The body stays within
  300 lines (288).
- References and READMEs updated: references/storage-facts.md and SKILL.md (above). No README change: no route,
  command, setting, table or web export. `ddd-standards`: no env variable, setting, token or HMAC.
- Stale knowledge removed: the rule "never delete lasting files on your own" is gone from `BULK_WORK_RULES` and
  `Agent.Storage`; no other agent skill text, developer skill or README repeats it (`grep` for "delete lasting",
  "never delete" over config/, .claude/, README.md, src/: only unrelated task schedules, goals and memories). The
  sibling texts say the same rule: ddd-clouddrive `CloudDrive.Management` (0.17.6), ddd-agent-sandbox
  `Agent.Sandbox.Shell` (0.8.34), ddd-agent-browser `Agent.Web.Downloads` (0.10.9).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Since the update the agent deletes its contact sheets and snapshots after a logo task without asking — where is
    that rule, and what may it never delete unasked?" → `ddd-module-agents-tools-specialist` (storage-facts.md
    "Cleanup and bulk work rules")
  - "For 40 companies the agent no longer spreads the website and logo search over sub-agents — why?" →
    `ddd-module-agents-tools-specialist` (same section: web work in the agent's own turn, sub-agents may not open a
    site without the owner's yes)

## Review findings

Non-blocking (for the builder): the new rule "web work (find the website, the logo) … never in sub-agents" sits beside
`Agent.Web.Search` (config/app/AI/Skills/Agent/Web/Search.md), which still sends several whole sites to ONE `delegate`
call with `parallelTasks`, each sub-agent reading its site with `Agent.Web.Search`. The new rule's reason is the
browser ("sub-agents only for work without a browser"), but its wording "web work" also reads as search and page
reading. Worth a word ("browser work") in `Agent.Storage` / `BULK_WORK_RULES`, or a line in `Agent.Web.Search`, so the
two skills cannot be read as contradicting. No blocking finding.

## Checks

- `php tests/Support/bin/phpunit.php`: 10,263 tests, 1 failure caused by this pass's own first draft (a backticked
  tool name of another package in storage-facts.md, `DeveloperSkillNamesExistTest`), reworded; the test passes now,
  the rest of the suite was green (388 skipped).
- `vendor/bin/ddd-knowledge-check release --since v0.45.0 --dir .` (composer.json version set to 0.45.1 for the run,
  restored after): 0 new symbols, 7,142 symbols and 250 links checked, 0 findings, OK.
