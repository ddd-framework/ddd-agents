<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Storage;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlace;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlaces;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The agent's knowledge of its own storage: where each tool keeps what, how long it lives, what is scanned and who
 * cleans up, collected from every {@see AgentStorageFactsProvider} (sandbox, drive, browser, a host's own). Nothing is
 * written into a skill: the numbers come from the live configuration of each package at the moment they are asked.
 */
class AgentStorageFactsService extends Service
{
    /**
     * @var string[] The rules for bulk work over files, the same for every installation (the numbers they depend on are
     *     in the places)
     */
    public const array BULK_WORK_RULES = [
        'Before a task over many items (e.g. 40 companies from a list: find each website, a short description and the logo), plan from these places: what lands where, how long it stays, what must stay.',
        'Do web work (find the website, the logo) in your own turn, item after item, never in sub-agents: they may not open a site without the owner\'s yes. Sub-agents only for work without a browser.',
        'List first, fetch only what the task needs: take the one picture or file you need (the logo, one document), never a whole page or site to get one file.',
        'Put what must stay into the record it belongs to (e.g. a logo into the record\'s picture), or move it out of a folder that expires into a lasting folder the owner names. Everything else may stay where it landed when that place expires on its own; in a place kept until someone deletes it, tell the owner what you left there.',
        'Never fill the owner\'s visible folders with material only you need.',
        'Your own intermediate files of this conversation (contact sheets, snapshots, scratch under .agent/ or your work/<conversation>/) you delete yourself without asking once nothing depends on them any more (never a contact sheet the owner is still choosing from); say in one line what you removed. Anything else (the owner\'s or other people\'s files, records, connected drives) only when the owner asked for it.',
    ];

    /** @var iterable<AgentStorageFactsProvider> */
    protected iterable $agentStorageFactsProviders = [];

    /** @param iterable<AgentStorageFactsProvider> $agentStorageFactsProviders */
    #[Required]
    public function setAgentStorageFactsProviders(
        #[AutowireIterator(AgentStorageFactsProvider::TAG)]
        iterable $agentStorageFactsProviders
    ): void {
        $this->agentStorageFactsProviders = $agentStorageFactsProviders;
    }

    /**
     * Whether any package states its storage; an {@see AgentConditionalStorageFactsProvider} counts only while it
     * states places
     */
    public function hasProviders(): bool
    {
        foreach ($this->agentStorageFactsProviders as $agentStorageFactsProvider) {
            if (!$agentStorageFactsProvider instanceof AgentConditionalStorageFactsProvider || $agentStorageFactsProvider->isStatingStorage()) {
                return true;
            }
        }
        return false;
    }

    /** Every place of every provider, in the order of the providers, each derived lifetime resolved */
    public function findStoragePlaces(?AgentToolCallProvenance $callProvenance = null): AgentStoragePlaces
    {
        $agentStoragePlaces = new AgentStoragePlaces();
        foreach ($this->agentStorageFactsProviders as $agentStorageFactsProvider) {
            foreach ($agentStorageFactsProvider->findStoragePlaces($callProvenance)->getElements() as $agentStoragePlace) {
                $agentStoragePlaces->add($agentStoragePlace);
            }
        }
        $agentStoragePlaces->resolveLifetimesFromDrivePaths();
        return $agentStoragePlaces;
    }

    /** The place of a path of the own drive ({@see AgentStoragePlaces::findPlaceOfDrivePath()}); null when none covers it */
    public function findPlaceOfDrivePath(string $drivePath, ?AgentToolCallProvenance $callProvenance = null): ?AgentStoragePlace
    {
        return $this->findStoragePlaces($callProvenance)->findPlaceOfDrivePath($drivePath);
    }

    /**
     * The sentence a tool adds when it stored files below a folder of the own drive: `Stored under .agent/web/acme.de/:
     * lives 30 days after its last change, hidden from people's file lists, cleaned up by the drive's daily
     * maintenance.`; null when no place covers the folder.
     */
    public function describeStoredUnder(string $folderPath, ?AgentToolCallProvenance $callProvenance = null): ?string
    {
        return $this->findPlaceOfDrivePath($folderPath, $callProvenance)?->describeStoredUnder($folderPath);
    }

    /** The whole answer of `describeStorage`: the places by system, then the rules for bulk work */
    public function buildStorageDescription(?AgentToolCallProvenance $callProvenance = null): string
    {
        $agentStoragePlaces = $this->findStoragePlaces($callProvenance);
        if ($agentStoragePlaces->count() === 0) {
            return 'No tool of this installation keeps files.';
        }
        $lines = [
            '# Where your tools keep files (live configuration, as of now)',
            ...$agentStoragePlaces->describeLines(),
            '',
            '## Planning work over many files',
        ];
        foreach (static::BULK_WORK_RULES as $bulkWorkRule) {
            $lines[] = '- ' . $bulkWorkRule;
        }
        return implode("\n", $lines);
    }
}
