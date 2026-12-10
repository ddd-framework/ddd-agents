<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The answer of the tab "Arbeitsbereich": a page of the conversation's files under the filters, the counts per round
 * (all filters but the round applied), the totals and the state split for the head tile, and the files the calls did not
 * store.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectConversationFilesPage extends ValueObject
{
    public AgentInspectConversationFiles $files;

    /** @var int The files matching the filters (all pages) */
    public int $totalCount = 0;

    /** @var int Every file of the conversation, without filters (each file once): the head tile and the tab's counter */
    public int $allFileCount = 0;

    /** @var int The bytes of every file of the conversation */
    public int $allByteCount = 0;

    /** @var int Files the drive released (for the reader) */
    public int $releasedCount = 0;

    /** @var int Files waiting for the scan (for the reader) */
    public int $pendingScanCount = 0;

    /** @var int Files blocked or quarantined (for the reader) */
    public int $blockedCount = 0;

    /** @var int Files without a state for the reader ("nur Name und Quelle") */
    public int $withoutStateCount = 0;

    /** @var int The bytes of the files matching the filters (a round's strip: the round's size) */
    public int $matchingByteCount = 0;

    /** @var int Released files among those matching the filters (for the reader) */
    public int $matchingReleasedCount = 0;

    /** @var int Files waiting for the scan among those matching the filters (for the reader) */
    public int $matchingPendingScanCount = 0;

    /** @var int Blocked or quarantined files among those matching the filters (for the reader) */
    public int $matchingBlockedCount = 0;

    /**
     * @var AgentInspectRoundCounts The files per round, all filters but the round applied. A file counts once, in the
     *      round of the first step that stored or named it: the same count as the round summary, its steps and the head
     */
    public AgentInspectRoundCounts $roundCounts;

    public AgentInspectMissingFiles $missingFiles;

    public int $limit = 0;

    public int $offset = 0;

    /** @var bool Whether the scan state is shown to every reader (the switch, {@see \DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService}) */
    public bool $isScanStateShownToEveryReader = false;

    /** @var AgentInspectStepOutcomes The outcomes of the steps the files of this page belong to (the group heads) */
    public AgentInspectStepOutcomes $stepOutcomes;

    public function __construct()
    {
        parent::__construct();
        $this->files = new AgentInspectConversationFiles();
        $this->roundCounts = new AgentInspectRoundCounts();
        $this->missingFiles = new AgentInspectMissingFiles();
        $this->stepOutcomes = new AgentInspectStepOutcomes();
    }
}
