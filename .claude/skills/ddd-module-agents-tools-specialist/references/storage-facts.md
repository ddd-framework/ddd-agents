# Storage facts — the agent's knowledge of its own storage

**Reader:** host developer and package maintainer

Contents
- The port and the place
- A provider of a host or module
- The binding and the storing tools

## The port and the place

The tool `describeStorage` (package `agent.storage`, `AgentStorageMCPPackage`; runtime skill `Agent.Storage`,
`config/app/AI/Skills/Agent/Storage.md`) tells where the agent's tools keep files. Every module that keeps files
states its places through `DDD\Domain\AI\Services\Storage\AgentStorageFactsProvider` (tag
`ai.agent_storage_facts_provider`), read from its LIVE configuration, never written into a skill: an
`AgentStoragePlace` names location, what it holds, lifetime (`lifetimeDays` null = kept until someone deletes it),
scan, hidden, who cleans up and, for a folder of the own drive, `drivePathPrefix`. A place whose files live as a drive
folder (a sandbox zone of a drive workspace, the browser's web root) sets `lifetimeFromDrivePath` instead of a lifetime:
`AgentStoragePlaces::resolveLifetimesFromDrivePaths()` copies the drive place's facts. `AgentStorageFactsService`
collects them (`buildStorageDescription()` for the tool, `describeStoredUnder($folderPath)` for a store's answer:
`Stored under X/: lives …`). The package is available while one provider is registered; ddd-clouddrive (system
folders, trash, versions), ddd-agent-sandbox (zones) and ddd-agent-browser (web root) ship providers.

## A provider of a host or module

A host or module that keeps files of its own implements the interface in a service (autoconfigured by the tag; keep it
cheap: no write, at most one cached read; a setting it cannot read goes into `lifetime`, never left out):

```php
class DemoExportsStorageFactsProvider implements AgentStorageFactsProvider
{
    public function findStoragePlaces(?AgentToolCallProvenance $callProvenance): AgentStoragePlaces
    {
        $agentStoragePlaces = new AgentStoragePlaces();
        $retentionDays = (int)Config::getSetting('Demo.Exports.retentionDays'); // the live setting, never a number in a skill
        $agentStoragePlace = new AgentStoragePlace();
        $agentStoragePlace->system = 'Exports';
        $agentStoragePlace->location = 'exports/<date>/';
        $agentStoragePlace->drivePathPrefix = null;          // no folder of the own drive
        $agentStoragePlace->holds = 'the CSV exports the agent made';
        $agentStoragePlace->lifetime = $retentionDays . ' days after creation';
        $agentStoragePlace->lifetimeDays = $retentionDays;   // null = kept until someone deletes it
        $agentStoragePlace->isScanned = false;
        $agentStoragePlace->cleanedUpBy = 'the nightly exports cleanup';
        $agentStoragePlaces->add($agentStoragePlace);
        return $agentStoragePlaces;                          // empty while the feature is switched off
    }
}
```

**Only the platform's own words.** `describeStorage` declares `MCPToolReturnsTrustedContent`: its
answer is never screened for injections (its rules — "keep …", "never …", "delete … yourself" — scored as instructions
aimed at an AI and the whole result was removed, the turn's answer discarded). A provider keeps it true: a place
names locations as patterns (`drivespaces/<name>/`, `external/<id>`), never the name of a drive, a folder or a file,
never text a third party wrote; a host's facts are host-authored and count as trusted. A place that needs a foreign
name belongs in a tool that stays untrusted.

## The binding and the storing tools

The binding: the package's `skillPackages.php` binds `AISkill::AGENT_STORAGE => [AgentStorageMCPPackage::class]`; a host's
own `skillPackages.php` replaces that file whole, so it re-lists the line to offer the skill, and may add
`AgentStorageMCPPackage::class` beside its own file skills (e.g. a skill that fetches many files) so `describeStorage`
is at hand there too. A tool that stores a file below a folder of the own drive appends
`AgentStorageFactsService::describeStoredUnder($folderPath, $callProvenance)` (null: no place covers it) to its answer.
The answer of `describeStorage` (`AgentStorageFactsService::buildStorageDescription()`) ends with
`AgentStorageFactsService::BULK_WORK_RULES`; `AgentStorageFactsService::findPlaceOfDrivePath()` and
`AgentStoragePlace::describeLine()`, `AgentStoragePlace::isKeptUntilDeleted()`, `AgentStoragePlace::takeLifetimeOf()`,
`AgentStoragePlaces::findPlaceOfDrivePath()` (longest `drivePathPrefix`, a leading `workspace/` dropped) and
`AgentStoragePlaces::describeLines()` are the parts; `AgentStorageFactsService::hasProviders()` decides
`AgentStorageMCPPackage::isAvailable()`. A provider whose places exist only while its feature can run implements
`AgentConditionalStorageFactsProvider` (`isStatingStorage()`, configuration only): while it answers false it does not
count for `hasProviders()`, so `describeStorage` is not offered on its account alone (the images folder of
`AgentImageGenerationStorageFactsProviderService` is one; [image-generation.md](image-generation.md)).

## Cleanup and bulk work rules (0.45.1)

`AgentStorageFactsService::BULK_WORK_RULES` (the tail of `describeStorage`) and the runtime skill `Agent.Storage` say
the same, in this order: plan from the places; web work (find the website, the logo) in the agent's own turn, item
after item, never in sub-agents (they may not open a site without the owner's yes; sub-agents only for work without a
browser); list first, fetch only what the task needs; what must stay goes into its record or a lasting folder the owner
names; never fill the owner's visible folders with material only the agent needs; the agent's OWN intermediate files
of this conversation (contact sheets, snapshots, scratch under `.agent/` or its `work/<conversation>/`) it deletes
itself without asking once nothing depends on them (never a contact sheet the owner is still choosing from) and names
them in one line; anything else (the owner's or other people's files, records, connected drives) only when the owner
asked. The rule "never delete lasting files on your own" is gone. In the own drive the agent removes them with the
shell; in a mounted space ddd-clouddrive 0.17.6 and later lets its trash tool take a file the conversation made
without the consent step (its record of file changes decides; folders, others' files and read-only mounts keep the
old rules). These texts are model-facing only: no tool of ddd-agents enforces "own" — the store that deletes does.
