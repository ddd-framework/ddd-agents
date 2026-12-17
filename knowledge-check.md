# Knowledge check 3.4.2

Version: 3.4.2
Since: v3.4.1

## Changelog entries

- **fix(tools): a tool's time limit inside a provider call reaches the model as the timeout, not as "internal error".** The connection gate (`AgentConnectionOperationsService::callProvider()`) wrapped `AgentToolExecutionTimeoutException` as `AgentConnectionProviderException` ("answered with an error: tool … exceeded the 60s execution timeout"), an internal error, so the model read "an internal error occurred … retrying will most likely fail again", the timeout counted against the connection and was logged as a provider error. Now the gate rethrows the timeout (also one an adapter wrapped: `AgentToolExecutionTimeoutException::findInChain()`) and a lost run claim as they are; a timeout is audited as FAILED ("aborted by the time limit"), never counted, never logged. The catch-alls that wrapped it on tool paths let it pass too: the Google token refresh, the Slack upload, download and API call, the cron expression checks of the schedule tools. **Hosts:** nothing to change; a host adapter's own catch-all around a remote call rethrows `AgentToolExecutionTimeoutException` before it wraps. — skill `ddd-module-agents-tools-specialist` › references/time-limits-and-parallel-calls.md (a catch-all rethrows, never wraps; `findInChain()`; the connection gate audits FAILED, uncounted, unlogged), references/agent-connections.md (the gate rethrows the time limit and a lost run claim), SKILL.md and references/traps.md (the catch-all trap: rethrow, never wrap; added by the knowledge pass)
- **fix(connections): provider errors no longer merge into one issues group.** `AgentConnectionProviderException` implements Core's `IssuesGroupDiscriminatorInterface`: its group names the classes of its causes and the provider's status (`getIssuesGroupDiscriminator()`), never the message. Existing groups of this exception split once by cause. — skill `ddd-module-agents-tools-specialist` › references/agent-connections.md (the issues group names the causes' classes, at most `AgentConnectionProviderException::MAX_CAUSES_IN_ISSUES_GROUP`, and the provider's status; `getIssuesGroupDiscriminator()`, Core's `IssuesGroupDiscriminatorInterface`)
- **fix(decisions): a refused owner order no longer reads "ordered in this turn".** The ownerConsent turn event of the owner-order decision carries `consentSource` (`orderedInThisTurn`) only when it consented, and the new `askedSource` `ownerOrder` (`OwnerConsentVerdict::$askedSource`, `OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER`) whatever the answer, so a refusal or a failed decision still names the question that ran. Readers of the payload that took `consentSource` as "the order decision ran" read `askedSource` instead. — `ddd-module-agents-tools-specialist` › references/time-limits-and-parallel-calls.md, references/agent-connections.md; `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md — skill `ddd-module-agents-decisions-and-guards-specialist` › SKILL.md (routing row: `consentSource` only on a consent, `askedSource` `ownerOrder`), references/owner-consent.md (the Telemetry row; the Consent row says the source is set only on a consent, added by the knowledge pass)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionProviderException::MAX_CAUSES_IN_ISSUES_GROUP` | src/Domain/AI/Exceptions/Connections/AgentConnectionProviderException.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentToolExecutionTimeoutException::findInChain()` | src/Domain/AI/Exceptions/Conversations/AgentToolExecutionTimeoutException.php | .claude/skills/ddd-module-agents-tools-specialist/SKILL.md |
| `OwnerConsentVerdict::$askedSource` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentVerdict.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentVerdict.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: updated `ddd-module-agents-tools-specialist` (references
  time-limits-and-parallel-calls.md and agent-connections.md with the change; by the knowledge pass the catch-all rule
  in SKILL.md and references/traps.md, which said only "rethrow it", now also says never wrap it and names
  `findInChain()`) and `ddd-module-agents-decisions-and-guards-specialist` (SKILL.md routing row, references/owner-consent.md).
  Descriptions already route both symptoms: tools "a tool times out", decisions "owner consent" / "a tool must not act
  without the owner's yes"; no new skill.
- References and READMEs updated: see the entries above. README and AGENTS.md name neither `consentSource`, the
  provider exception's grouping nor the timeout wrapping (checked); no change needed there.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no text says any more
  that `consentSource` is set on every owner-order verdict: the owner-consent "Consent" row named it without a
  condition and now says "set only when it consents" (fixed by the knowledge pass); the SKILL.md row and the Telemetry
  row were updated with the change. Remaining `consentSource` mentions are `OwnerConsentUse::$consentSource` (a use of a
  consented order, unchanged) and tests. No text says provider errors share one issues group
  (agent-connections.md, agent-files-and-connected-drives.md › "Provider status" checked; the latter speaks of the
  status field only and still holds). web/ reads neither `consentSource` nor `askedSource`. No symbol renamed or removed.
- ddd-standards: no own token, link or HMAC format, no secret, no env variable, no new setting. Error grouping uses
  Core's standard (`IssuesGroupDiscriminatorInterface` of the issues log), no own grouping or log path; the timeout is
  rethrown, not logged.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A Drive tool hit its 60s limit and the model said 'an internal error occurred, retrying will most likely fail
    again', and the connection got an error counted. Why?" → `ddd-module-agents-tools-specialist`
    (references/time-limits-and-parallel-calls.md, references/agent-connections.md: the gate rethrows
    `AgentToolExecutionTimeoutException`; an adapter's catch-all rethrows `findInChain()`).
  - "The turn event of a refused owner order says consentSource orderedInThisTurn — how do I see that the order
    decision ran?" → `ddd-module-agents-decisions-and-guards-specialist` (references/owner-consent.md › Telemetry:
    `askedSource` `ownerOrder`, `consentSource` only on a consent).
