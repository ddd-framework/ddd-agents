# The agent's chronicle

**Reader:** host developer

Contents: what it is · switching it on (area sources) · the writer · settings · rights · the tools and the situation
block · the admin endpoints and screens · the commands and the daily run · tables · traps.

## What it is

The chronicle is the team's diary the agent reads: one entry (`ChronicleNode`, table `ChronicleNodes`) per area and
period — a day, an ISO week, a calendar month, a year on the chronicle's calendar (`ChroniclePeriod`, zone
`AI.chronicle.timezone`). The period, the numbers (`ChronicleFacts` of `ChronicleFact`) and the records
(`ChronicleReferences` of `ChronicleReference`) come from the database through the host's area sources; the model
writes only the headline, the prose (`summaryText`), the attention items (`ChronicleAttention`) and the importance
(1–5), once per entry. `OVERALL` (`ChronicleNode::AREA_OVERALL`) is the package's entry across the areas, written after
them from their entries. A WEEK, MONTH and YEAR entry is a roll-up: it also reads the entries of the shorter interval it
covers (`ChronicleNode::CHILD_INTERVALS`).

## Switching it on: area sources

A host registers one service per area implementing `ChronicleAreaInterface` (`DDD\Domain\AI\Interfaces`). An
autoconfigured service gets its tag `ai.chronicle.area` by itself (the module registers its `Interfaces` namespaces,
`AgentsModule::INCLUDED_FRAMEWORK_EXCLUDE_PATTERNS`; before 3.6.1 the host had to tag each area); a tag written by
hand as well stays one tag:

```php
class SupportChronicleArea implements ChronicleAreaInterface
{
    public function getAreaName(): string { return 'SUPPORT'; }
    public function getAreaDescription(): string { return 'Support tickets: what came in, what was solved, what waits.'; }

    public function composeFactSheet(ChronicleFactSheet $chronicleFactSheet, ChroniclePeriod $chroniclePeriod): void
    {
        $ticketCount = /* one query between $chroniclePeriod->getStartUtc() and getEndUtcExclusive() */ 14;
        $chronicleFactSheet->addFactWithLine('Tickets', 'tickets', 'tickets created', $ticketCount);
        $chronicleFactSheet->references->addReference('TICKET', 812, 'Login fails after the update');
        $chronicleFactSheet->addAttentionCandidate('ticket #812 was reopened three times');
    }
}
```

- The name is stable (stored on every entry), upper case, at most 32 characters, never `OVERALL`
  (`ChronicleAreasService::isValidAreaSourceName()`); an invalid or repeated name is left out. The registration order
  is the write order. With autoconfiguration that order is the container's: a host that drops its hand-written tags
  and needs a fixed order puts `#[AsTaggedItem(priority: …)]` (Symfony) on each area class (higher first).
- The source only reads. What it cannot read is a gap (`ChronicleFactSheet::addGap()`), not a throw; a throw fails only
  that area's entry of the period. A model call of its own may follow the writer's model
  (`ChronicleWriterService::getAIModelName()`), and is skipped in a dry run: while
  `ChronicleWriterService::isComposingFactSheetsForDryRun()` answers true (`app:agent:chronicle:write --dryRun` sets it
  with `ChronicleWriterService::setComposingFactSheetsForDryRun()` and restores it), the source adds a gap instead of
  calling a model or another paid service. The dry run is model-free only when every area does this.
- `ChronicleFactSheet` holds sections (`ChronicleFactSheetSections` of `ChronicleFactSheetSection`, by title:
  `addLines()`), numbers (`addFactWithLine()`, `ChronicleFacts::addFact()`, `findValue()`), records
  (`ChronicleReferences::addReference()`, `addReferenceWithReasonCodes()` for a record that stands out, at most
  `ChronicleReferences::MAX_REFERENCES`), attention candidates (`addAttentionCandidate()`) and gaps;
  `toModelText()` is what the model reads.
- Without any source the chronicle is off (`ChronicleAreasService::isChronicleActive()`): the skill `Agent.Chronicle`
  is not offered (`AgentChronicleMCPPackage::isAvailable()`), the situation block is empty, nothing reads the table.

## The writer

`ChronicleWriterService`: `writeNode()` (one area and period; refuses an unknown area and a period that is not over;
an existing entry is answered unchanged unless `$rewrite`) → `ChronicleNodeWriteResult` (`nodeId`, `written`,
`error`, `toLine()`); `writeNodeAndReport()` (a failure becomes the result's `error`, the run goes on);
`writeDueNodes()` (the DAY entries of the last `AI.chronicle.catchUpDays` days up to yesterday, then the finished WEEK,
MONTH and YEAR, per period the areas then OVERALL) and `listDueNodes()` (the same without writing) →
`ChronicleNodeWriteResults` (`countWritten()`, `countFailed()`, `countExisting()`); `findDuePeriods()`,
`composeFactSheet()`, `composeOverallFactSheet()` (from the area entries only; a missing one is a gap, none at all is
refused), `describeNodeForModel()`. The model's part is `writeNodeText()` (override point) on
`ArgusChronicleNodeText` (`ChronicleNodeText`: prompt `AgentAIPromptNames::APP_AI_CHRONICLE_NODE_TEXT`, usage scope
`AgentAIUsageScope::AI_CHRONICLE_WRITE_NODE`; `useAIModelName()`); an answer without headline or prose stores nothing.
The entries are stored as the system (`ChronicleNodesService::storeNode()`); `ChronicleNodesService` also reads with
the caller's rights (`findOrFail()`, `findByCriteria()`, `countByCriteria()`) and as the system for the writer
(`findByCoverageAsSystem()`, `findInsidePeriodAsSystem()`, `findPreviousAsSystem()`), and deletes an evaluation's
entries (`deleteNodesAsSystem()`).

## Settings (`config/app/AI/chronicle.php`, each key a setting)

| Key | Default | Effect |
|---|---|---|
| `timezone` | `UTC` | the calendar of days, weeks, months, years (`ChroniclePeriod::getTimezone()`; an unknown zone is UTC) |
| `language` | `English` | the language the entries are written in |
| `platformDescription` | empty | one phrase for the prompt: what the platform is |
| `aiModelName` | null | the model of the prose (the commands take `--model`) |
| `catchUpDays` | 7 | days back the due run fills missing DAY entries |
| `overallEntry` | true | whether OVERALL is written (`ChronicleAreasService::isOverallEntryWritten()`) |
| `situation`, `situationMaxCharacters` | true, 1200 | the situation block and its length |
| `scheduleTimezone`, `scheduleCron` | `UTC`, `30 5 * * *` | the slot `app:agent:chronicle:install-schedule` gives the daily run |
| `scheduleTitle` | `Write the chronicle` | the title that command gives a new schedule (`AgentChronicleInstallScheduleCommand::findScheduleTitle()`); an existing one is found by it too |

## Rights

`DBChronicleNode` reads the areas `ChronicleAreasService::findReadableAreaNamesOfAccount()` answers: per area
`AgentAccountRightsService::isAccountReaderOfChronicleArea()` — by default a reader of every agent row reads every area,
anyone else none. A host that lets a team read its own area answers per area there (OVERALL tells every area: keep it
with the readers of all of them). No account writes an entry with its own rights. The tools need the account right
`AgentAccountRights::USE_AGENT_CHRONICLE` (`useAgentChronicle`, mapped to the superadmins by default); writing needs
`operatePlatform` and a scheduled run.

## The tools and the situation block

`AgentChronicleMCPPackage` (skill `Agent.Chronicle`, `AISkill::AGENT_CHRONICLE`, package id `agent.chronicle`): `listChronicleNodes` (area,
interval, `from`/`to`, window; the first line names the readable areas), `getChronicleNode` (by id, or area + interval +
a day), `writeDueChronicleNodes` (only in a scheduled run, a background job; an evaluation replay writes nothing and
answers what it would write). Request DTOs `ChronicleNodesListRequestDto`, `ChronicleNodeGetRequestDto`,
`ChronicleNodesWriteDueRequestDto`.

The local situation (`AgentSituationalContextService::composeLocalSituationText()`) carries the chronicle block by
default (`ChronicleSituationService`: `isSituationActive()`, `composeSituationTextForAccount()`,
`composeSituationText()`, `getMaxSituationCharacters()`): OVERALL's newest DAY and WEEK entry with the day's attention,
a line per area whose newest day reached `ChronicleSituationService::URGENT_IMPORTANCE`; an account without OVERALL reads
its own areas. It changes once a day, so the cached prefix breaks once a day. A host with a situation of its own
overrides the method and may append the block.

## Admin endpoints and screens

`ChronicleNodesControllerTrait` (`DDD\Presentation\Api\Admin\Chronicles`): `GET /areas` (`ChronicleAreasGetResponseDto`:
the readable areas as `ChronicleAreas` of `ChronicleArea`, and the zone), `GET /list` (QueryOptions,
`ChronicleNodesGetRequestDto` → `ChronicleNodesGetResponseDto`), `GET /{chronicleNodeId}` (`ChronicleNodeGetRequestDto` →
`ChronicleNodeGetResponseDto`); access hook `throwForbiddenUnlessChronicleAccessAllowed()` (empty by default: the rows'
rights restrict). The web screens are `AgentChronicleScreen` and `AgentChronicleEntryScreen` of
`@mgamadeus/ddd-agents/admin` on `createAgentChronicleApi()` (entry skill, admin-exports reference).

## Commands and the daily run

| Command | What it does |
|---|---|
| `app:agent:chronicle:write` | `--due`, or one `--interval` for the period of `--date`; `--areas`, `--rewrite`, `--model`; `--dryRun`: per entry the fact sheet the model would read (`AgentChronicleWriteCommand::printFactSheetsOfPeriods()` over a `ChroniclePeriods` set, the existing entries as `ChronicleNodeWriteResults`; `printFactSheets()` with arrays is deprecated; `ChronicleFactSheet::toModelText()`), no model call, nothing written (with `--due`: the due entries that do not exist yet). `--due --rewrite` is refused before any work (`AgentChronicleWriteCommand::DUE_WITH_REWRITE_REFUSAL`, exit INVALID): the due run only writes what is missing; rewrite one period with `--interval` / `--date` or a range with `app:agent:chronicle:backfill --rewrite`. A roll-up or OVERALL sheet of the dry run reads only the entries that exist: the real run writes the days and areas first, so its sheet can hold more; an OVERALL sheet without any area entry (an empty chronicle, a first installation: `ChronicleAreaEntriesMissingException` from `ChronicleWriterService::composeFactSheet()`) is printed as a NOTICE and does not fail the dry run, every other sheet that cannot be built is FAILED (exit 1) |
| `app:agent:chronicle:backfill` | a past range `--from`/`--to`: DAY entries, then the roll-ups inside it; `--rollupsOnly`, `--noRollups` |
| `app:agent:chronicle:install-schedule` | the daily scheduled task (`--accountId`, a reader of every agent row; `--approvedByAccountId` approves its order; `--fireNow`); idempotent: the existing schedule is found among the live schedules (`AgentChronicleInstallScheduleCommand::LIVE_SCHEDULE_STATUSES`: active, pending approval, paused; a done, expired, cancelled or archived one never counts) of the targeted account and space (`AgentChronicleInstallScheduleCommand::findChronicleScheduleOfScope()`) by its title (`scheduleTitle` or the package title), else by its task calling `writeDueChronicleNodes` (`AgentChronicleInstallScheduleCommand::findChronicleSchedule()`, `SCHEDULE_TASK_MARKER`), so a host may rename it without subclassing; a found schedule keeps its title; its task text is replaced by `SCHEDULE_TASK` only when it is empty, does not call `writeDueChronicleNodes` or is an earlier package text (`AgentChronicleInstallScheduleCommand::PREVIOUS_SCHEDULE_TASKS`), a host's own text that calls the tool stays (`AgentChronicleInstallScheduleCommand::findReplacementTaskText()`); `--replaceTask` (`AgentChronicleInstallScheduleCommand::OPTION_REPLACE_TASK`) replaces it with `SCHEDULE_TASK` too, e.g. a host text that still names a removed skill (`AgentChronicleInstallScheduleCommand::findReplacementTaskTextOfReinstall()`) |
| `app:agent:chronicle:show-situation` | prints the block an account reads |

The write commands share `ChronicleCommandTrait` (the `--areas` option, the result table) and run as the default console account in one usage envelope
(`AgentAIUsageScope::ENVELOPE_AI_CHRONICLE_WRITE`). The daily run is a schedule, not a cron line: the host's existing
`app:agent:fire-due-schedules` cron fires it.

## Tables

`ChronicleNodes` (shipped model `DBChronicleNodeModel`): create it before registering an area source
(`app:entity:show-sql ChronicleNode`). Without a source the code never reads it; the situation block also survives a
missing table (one warning, no block).

## Traps

- **A roll-up before its days**: a week written before its days reads none and says so in a gap; write the days first
  (`writeDueNodes()` orders them).
- **OVERALL before the areas** is refused ("write the areas first").
- **A period that is not over** is never written: today's entry does not exist; the tools say so.
