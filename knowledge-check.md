# Knowledge check 0.26.2

Version: 0.26.2
Since: v0.26.1

Patch: four fixes from a host's evaluation of the connection skills (Calendar, Overview, Mail, Contacts on an
evaluation account with a default mailbox). One new class (`FakeMailSearchQuery`, the fake mailbox's query reader),
one new protected method and three constants on `AgentEvalJudgedRunService`; no route, config key, table or column.
Changed texts: `MAIL_THREAD_SHOWN`, `LOWER_LEVEL_NOTE_GUIDANCE_LINE`, the skills `Agent.Connections.Contacts`,
`Agent.Connections` (Overview) and `Agent.Connections.Mail`, and the evaluation prompt `Driver.md`.

## Changelog entries

- **Fixed: the fake mailbox reads the Gmail operators of the Mail skill.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("Adapters by capability": the fake mailbox's operators, `FakeMailSearchQuery`)
- **Fixed: the agent may quote a mail it read when the owner asks.** — `ddd-module-agents-tools-specialist`
  references/agent-connections.md (the mail tools paragraph: `bodyText` in the result, `MAIL_THREAD_SHOWN`); the Mail
  skill file
- **Fixed: "who is X" and "X's address" reach the connection contacts beside a host's own person skills.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Routing between the sub-skills", "Routing
  against the host's own person skills"); `ddd-module-agents-skills-and-purposes-specialist`
  references/writing-good-agent-skills.md ("Host person skills beside the connection contacts")
- **Fixed: a capability OFF in this conversation still offers the owner the switch.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("A capability OFF here")
- **Fixed: a simulated owner's click on a step never shown is reported, not sent.** —
  `ddd-module-agents-observability-specialist` references/building-evaluation-in-the-host.md (`runSim` row:
  `resolveOwnerStepClickOfDriverReply()`, `DRIVER_OWNER_STEP_CLICK_REFUSED`; the `Driver.md` rules)

## New symbols

- `DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeMailSearchQuery` — references/agent-connections.md
- `AgentEvalJudgedRunService::resolveOwnerStepClickOfDriverReply()`, `DRIVER_OWNER_STEP_CLICK_REFUSED` —
  references/building-evaluation-in-the-host.md; `DRIVER_CLICK_WITHOUT_WAITING_STEP` and `DRIVER_CLICK_UNKNOWN_BUTTON`
  are the two reasons of that line (named by the constant's docblock)
- Test probe `ResultRenderingToolExecutor::callBuildToolResultOfResponse()` (tests only)

## Knowledge pass (a fresh session, not the one that built the change)

Pending.
