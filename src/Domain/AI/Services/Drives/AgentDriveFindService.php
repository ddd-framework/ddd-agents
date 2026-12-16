<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResultSet;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResultSets;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountFindOutcome;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountFindOutcomes;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearches;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearch;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearches;
use DDD\Domain\AI\Entities\Drives\AgentDrivePlaceLine;
use DDD\Domain\AI\Entities\Drives\AgentDriveSearchedPlace;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedPlace;
use DDD\Domain\AI\Entities\Drives\AgentDriveSourceSelection;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Libs\Connections\ParallelSearches\AgentDriveInProcessGroupedMountSearch;
use DDD\Domain\AI\Libs\Connections\ParallelSearches\AgentDriveInProcessMountSearch;
use DDD\Infrastructure\Services\Service;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;
use Throwable;

/**
 * `findFiles` over the drives of a call, place by place. A PLACE is our drive (the own drive and every space of ours,
 * searched with one grouped request where the store offers it) or one connected root; places are independent of each
 * other. One mount: its finder ({@see AgentDriveFileFinder}) is asked directly. Several mounts: the first pages of all
 * places go out side by side ({@see findInMountsSideBySide()}: the mounts whose store prepares its search as one
 * request through Argus, the others in this process meanwhile, the roots of one connection as one provider search
 * through {@see AgentDriveGroupedFileFinder}), each under the deadline ({@see SETTING_MOUNT_DEADLINE_SECONDS}).
 * Every place answers its own result set ({@see AgentDriveFindResultSet}): its heading, its hits cut at the limit (the
 * limit applies per place), its count, "more" and its own continuation, which pages that place alone. There is no
 * merged list and no combined continuation. A place whose store has no search, a filter a store could not apply, a
 * refused place and a place not (completely) searched in time are named, never dropped silently; the others stand.
 */
class AgentDriveFindService extends Service
{
    /** The platform note beside a place that did not apply every filter (the place and the filters are named in the result). */
    public const string UNAPPLIED_FILTERS_GUIDANCE_LINE = 'A place named as not filtering by a filter returned hits without that filter: check those hits against it yourself.';

    /** The platform note beside the places a search could not cover (named in the result). */
    public const string PLACES_WITHOUT_SEARCH_GUIDANCE_LINE = 'A place that is not searchable here can be listed with listFiles.';

    public const int DEFAULT_LIMIT = 20;
    public const int MAXIMUM_LIMIT = 100;

    /** @var string A place of the continuation that has no further page */
    public const string CONTINUATION_DONE = '-';

    /** @var string A place of the continuation not asked yet */
    public const string CONTINUATION_START = '';

    /** @var string The setting of the seconds every mount of a search over several mounts has ({@see DEFAULT_MOUNT_DEADLINE_SECONDS}) */
    public const string SETTING_MOUNT_DEADLINE_SECONDS = 'AI.drives.findFiles.mountDeadlineSeconds';

    /** @var float The seconds every mount of a search over several mounts has when the setting gives none */
    public const float DEFAULT_MOUNT_DEADLINE_SECONDS = 8.0;

    /**
     * @var float Seconds the answers of the Argus calls are still read after the deadline: an answer that arrived while
     *     a search ran in this process lies in the socket and is read by the next ticks
     */
    public const float ARGUS_RECEIVE_GRACE_SECONDS = 0.3;

    /** @var float The most seconds the Argus requests get to be written before a search in this process blocks the process */
    public const float ARGUS_REQUEST_WRITE_SECONDS = 1.0;

    /**
     * @var float The seconds requests WITHOUT a body (a GET search) get before the searches in this process start: the
     *     transport counts such a request as written only when its answer starts, so waiting for "written" would hold
     *     every other place back for a whole round trip; connect and the few request bytes fit into this budget, and
     *     the parallel run moves the calls on after every round
     */
    public const float ARGUS_BODILESS_REQUEST_WRITE_SECONDS = 0.1;

    /** @var string Key prefix of the continuation: hits of a mount's page already shown (the mount key follows) */
    public const string CONTINUATION_SKIP_KEY_PREFIX = 'skip:';

    /** @var string The note of a place that did not answer in time; %1$s the place, %2$s the seconds */
    public const string TIMED_OUT_NOTE = '%1$s: not searched within %2$s s.';

    /**
     * @var array<string, string> The note of a place whose result lacks a part because it answered slowly, by
     *     `AgentDriveFindResult::$partialReason`; %1$s the place
     */
    public const array PARTIAL_NOTES_BY_REASON = [
        AgentDriveFindResult::PARTIAL_REASON_PASSAGES_NOT_LOADED => '%1$s: content passages not loaded in time (the hits are listed without them).',
        AgentDriveFindResult::PARTIAL_REASON_NAMES_ONLY => '%1$s: content not searched in time; the hits were found by their names only.',
    ];

    /** The platform note beside a place whose result lacks a part (no retry offered: the place answered, slowly) */
    public const string PARTIAL_GUIDANCE_LINE = 'A place named with a part not loaded in time answered slowly: the same search again does not help; open a hit to read it, or narrow the search (`in`, `kinds`, other words).';

    /** @var string The note of a place searched until the deadline; %1$s the place, %2$s the seconds */
    public const string CUT_BY_DEADLINE_NOTE = '%1$s: not searched completely within %2$s s (the hits found until then are listed).';

    /** @var string The note of a place searched without a hit worth showing; %1$s the place, %2$s why (`3 weak hits left out`) */
    public const string NOTHING_FOUND_NOTE = '%1$s: searched, nothing found (%2$s).';

    /** @var string The platform note beside a place that was not (completely) searched in time */
    public const string DEADLINE_GUIDANCE_LINE = 'A place named as not searched (completely) in time may hold more: pass the continuation, or search that place alone with `sources`.';

    /**
     * @param AgentDriveMounts $searchedMounts the mounts to search, in order (every mount, or the ones the call selects)
     * @throws BadRequestException a continuation that is not one of findFiles
     */
    public function findAcrossMounts(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMounts $searchedMounts,
        AgentDriveFindRequest $agentDriveFindRequest,
        ?string $continuation
    ): AgentDriveFindAnswer {
        $searchStartedAt = hrtime(true);
        $searchedAt = DateTime::fromTimestamp(time());
        $limit = max(1, min(static::MAXIMUM_LIMIT, $agentDriveFindRequest->limit));
        $continuationByMountKey = $continuation !== null && $continuation !== '' ? static::decodeContinuation($this->resolveContinuation($callProvenance, $continuation)) : null;
        $continuationResolvedAt = hrtime(true);
        $agentDriveMountFindOutcomes = new AgentDriveMountFindOutcomes();
        foreach ($searchedMounts->getElements() as $agentDriveMount) {
            $agentDriveMountFindOutcome = new AgentDriveMountFindOutcome();
            $agentDriveMountFindOutcome->agentDriveMount = $agentDriveMount;
            $mountKey = $agentDriveMount->uniqueKey();
            $agentDriveMountFindOutcome->askedContinuation = $continuationByMountKey !== null ? ($continuationByMountKey[$mountKey] ?? static::CONTINUATION_DONE) : static::CONTINUATION_START;
            $agentDriveMountFindOutcome->askedSkipCount = $continuationByMountKey !== null ? max(0, (int)($continuationByMountKey[static::CONTINUATION_SKIP_KEY_PREFIX . $mountKey] ?? 0)) : 0;
            $agentDriveMountFindOutcome->isDone = $agentDriveMountFindOutcome->askedContinuation === static::CONTINUATION_DONE;
            $agentDriveMountFindOutcomes->add($agentDriveMountFindOutcome);
        }
        if ($agentDriveMountFindOutcomes->countAsked() > 1) {
            $mountDeadlineSeconds = $this->getMountDeadlineSeconds();
            $this->findInMountsSideBySide($agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcomes, $agentDriveFindRequest, $limit, $searchStartedAt + (int)round($mountDeadlineSeconds * 1e9));
            $mergeStartedAt = hrtime(true);
            $agentDriveFindAnswer = $this->mergeMountFindOutcomesPerPlace($agentDriveMountFindOutcomes, $limit, $mountDeadlineSeconds);
        } else {
            $stageStartedAt = hrtime(true);
            foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
                if (!$agentDriveMountFindOutcome->isDone) {
                    $this->findInMount($agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcome, $agentDriveFindRequest, $limit);
                }
            }
            $mergeStartedAt = $agentDriveMountFindOutcomes->addStageTiming('inProcess', $stageStartedAt);
            $agentDriveFindAnswer = $this->mergeMountFindOutcomesPerPlace($agentDriveMountFindOutcomes, $limit, 0.0);
        }
        // the stages add up to the call's `search`: continuation, the stages of the mounts' search, merge, short
        // continuations; the places' own stages (`place<n>-…`) are details inside `answers`, `complete` and `inProcess`
        if ($continuationByMountKey !== null) {
            $agentDriveFindAnswer->addSearchTimingMilliseconds('continuation', (int)round(($continuationResolvedAt - $searchStartedAt) / 1_000_000));
        }
        $agentDriveFindAnswer->addStoreSearchTimings('', $agentDriveMountFindOutcomes->stageTimings);
        $stageStartedAt = $agentDriveFindAnswer->addSearchTiming('merge', $mergeStartedAt);
        $this->addStoreSearchTimingsOfPlaces($agentDriveFindAnswer, $agentDriveMountFindOutcomes);
        foreach ($agentDriveFindAnswer->resultSets->getElements() as $agentDriveFindResultSet) {
            if ($agentDriveFindResultSet->continuation !== null) {
                $agentDriveFindResultSet->continuation = $this->issueShortContinuation($callProvenance, $agentDriveFindResultSet->continuation);
            }
        }
        $agentDriveFindAnswer->addSearchTiming('shortContinuations', $stageStartedAt);
        // the continuation of the answer is the one of its only place; several places: each set carries its own
        $agentDriveFindAnswer->continuation = $agentDriveFindAnswer->resultSets->count() === 1 ? $agentDriveFindAnswer->resultSets->first()?->continuation : null;
        $agentDriveFindAnswer->lines = $this->buildLinesOfResultSets($agentDriveFindAnswer->resultSets);
        $agentDriveFindAnswer->searchedAt = $searchedAt;
        $agentDriveFindAnswer->durationMilliseconds = (int)round((hrtime(true) - $searchStartedAt) / 1_000_000);
        return $agentDriveFindAnswer;
    }

    /**
     * The stages the stores measured of each place they searched ({@see AgentDriveFindResult::$searchTimings}), in
     * the order of the places, prefixed `place<n>-` (n counts from 1 in that order)
     */
    protected function addStoreSearchTimingsOfPlaces(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes): void
    {
        $placeNumber = 0;
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            $placeNumber++;
            $agentDriveFindAnswer->addStoreSearchTimings('place' . $placeNumber . '-', $agentDriveMountFindOutcome->agentDriveFindResult?->searchTimings);
        }
    }

    /**
     * Every mount still to ask, side by side: a mount whose store prepares its search as ONE request
     * ({@see AgentDriveMountSearchLoader}) goes out through Argus ({@see ArgusAgentDriveMountSearches}) first; while those
     * calls travel the other mounts are searched in this process side by side ({@see findInProcessMountsSideBySide()}); then
     * the Argus answers are received with the deadline (calls still pending are cancelled) and read back by their
     * loaders. Every place is asked for its own `limit` and answers its own result set: nothing is merged or cut
     * across places.
     */
    protected function findInMountsSideBySide(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr
    ): void {
        $stageStartedAt = hrtime(true);
        $argusAgentDriveMountSearches = ArgusAgentDriveMountSearches::newInstance();
        $argusAgentDriveMountSearches->getArgusSettings()->keepFulfilledCallsWhenOneIsRejected = true;
        $argusAgentDriveMountSearches->getArgusSettings()->timeout = max(1.0, ($deadlineHr - hrtime(true)) / 1e9);
        $loadersByMountKey = [];
        $inProcessOutcomes = [];
        // the first page of two or more mounts of a store that searches them with ONE request: one Argus call for them
        $groupKeyByMountKey = $this->addGroupedMountSearches($agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcomes, $agentDriveFindRequest, $limit, $deadlineHr, $argusAgentDriveMountSearches, $loadersByMountKey);
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->isDone || isset($groupKeyByMountKey[$agentDriveMountFindOutcome->agentDriveMount->uniqueKey()])
                || $agentDriveMountFindOutcome->refusalMessage !== null) {
                continue;
            }
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            $agentDriveMountSearchLoader = $agentDriveStoresService->findFileFinderOfMount($agentDriveMount) !== null ? $agentDriveStoresService->findMountSearchLoaderOfMount($agentDriveMount) : null;
            $agentDriveMountSearch = null;
            if ($agentDriveMountSearchLoader !== null) {
                try {
                    $agentDriveMountSearch = $agentDriveMountSearchLoader->buildMountSearch($callProvenance, $agentDriveMount, $this->buildMountRequest($agentDriveFindRequest, $agentDriveMountFindOutcome, $limit, $deadlineHr));
                } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
                    $agentDriveMountFindOutcome->refusalMessage = $refused->getMessage();
                    continue;
                }
            }
            if ($agentDriveMountSearch === null) {
                $inProcessOutcomes[] = $agentDriveMountFindOutcome;
                continue;
            }
            $argusAgentDriveMountSearch = ArgusAgentDriveMountSearch::fromMountSearch($agentDriveMountSearch);
            $argusAgentDriveMountSearch->mountKey = $agentDriveMount->uniqueKey();
            $argusAgentDriveMountSearch->applyPreparedRequest();
            $argusAgentDriveMountSearches->add($argusAgentDriveMountSearch);
            $loadersByMountKey[$agentDriveMount->uniqueKey()] = $agentDriveMountSearchLoader;
        }
        $stageStartedAt = $agentDriveMountFindOutcomes->addStageTiming('prepare', $stageStartedAt);
        $isArgusLoadInFlight = false;
        if ($argusAgentDriveMountSearches->count() > 0) {
            $argusAgentDriveMountSearches->setPropertiesToLoad(ArgusAgentDriveMountSearch::class);
            // false: the load ran to its end already (a recorded run, more than one call round)
            $isArgusLoadInFlight = $argusAgentDriveMountSearches->sendArgusLoadRequests(false, false, false);
            if ($isArgusLoadInFlight && $inProcessOutcomes !== []) {
                // the remote side works on its own once the requests are written; the searches below block this process
                $argusAgentDriveMountSearches->advanceArgusLoadRequestsUntilWritten(min($this->findArgusRequestWriteSeconds($argusAgentDriveMountSearches), max(0.0, ($deadlineHr - hrtime(true)) / 1e9)));
            }
        }
        $stageStartedAt = $agentDriveMountFindOutcomes->addStageTiming('send', $stageStartedAt);
        $this->findInProcessMountsSideBySide($agentDriveStoresService, $callProvenance, $inProcessOutcomes, $agentDriveFindRequest, $limit, $deadlineHr, $isArgusLoadInFlight ? $argusAgentDriveMountSearches : null);
        $stageStartedAt = $agentDriveMountFindOutcomes->addStageTiming('inProcess', $stageStartedAt);
        if ($argusAgentDriveMountSearches->count() === 0) {
            return;
        }
        if ($isArgusLoadInFlight) {
            $argusAgentDriveMountSearches->receiveArgusLoadResponses(max($deadlineHr, hrtime(true) + (int)round(static::ARGUS_RECEIVE_GRACE_SECONDS * 1e9)));
        }
        $stageStartedAt = $agentDriveMountFindOutcomes->addStageTiming('wait', $stageStartedAt);
        $searchesByLoader = [];
        foreach ($argusAgentDriveMountSearches->getElements() as $argusAgentDriveMountSearch) {
            $loaderObjectId = spl_object_id($loadersByMountKey[$argusAgentDriveMountSearch->mountKey]);
            $searchesByLoader[$loaderObjectId] ??= new AgentDriveMountSearches();
            $searchesByLoader[$loaderObjectId]->add($argusAgentDriveMountSearch);
        }
        foreach ($loadersByMountKey as $agentDriveMountSearchLoader) {
            $loaderObjectId = spl_object_id($agentDriveMountSearchLoader);
            if (isset($searchesByLoader[$loaderObjectId])) {
                $agentDriveMountSearchLoader->acceptMountSearchAnswers($callProvenance, $searchesByLoader[$loaderObjectId]);
                unset($searchesByLoader[$loaderObjectId]);
            }
        }
        $stageStartedAt = $agentDriveMountFindOutcomes->addStageTiming('answers', $stageStartedAt);
        try {
            $this->completeArgusMountSearches($callProvenance, $agentDriveMountFindOutcomes, $agentDriveFindRequest, $limit, $deadlineHr, $argusAgentDriveMountSearches, $loadersByMountKey, $groupKeyByMountKey);
        } finally {
            $agentDriveMountFindOutcomes->addStageTiming('complete', $stageStartedAt);
        }
    }

    /**
     * Every mount searched through Argus completed by its loader with its answer (a mount of a group with the group's
     * answer); a mount still unanswered at the deadline gets the store's quick answer or is timed out
     *
     * @param array<string, AgentDriveMountSearchLoader> $loadersByMountKey method-local map of the caller
     * @param array<string, string> $groupKeyByMountKey method-local map of the caller
     */
    protected function completeArgusMountSearches(
        AgentToolCallProvenance $callProvenance,
        AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr,
        ArgusAgentDriveMountSearches $argusAgentDriveMountSearches,
        array $loadersByMountKey,
        array $groupKeyByMountKey
    ): void {
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            $mountKey = $groupKeyByMountKey[$agentDriveMount->uniqueKey()] ?? $agentDriveMount->uniqueKey();
            $agentDriveMountSearch = $argusAgentDriveMountSearches->findByMountKey($mountKey);
            if ($agentDriveMountSearch === null || $agentDriveMountFindOutcome->agentDriveFindResult !== null || $agentDriveMountFindOutcome->refusalMessage !== null) {
                continue;
            }
            if (!$agentDriveMountSearch->isAnswered && hrtime(true) >= $deadlineHr) {
                // a store that can answer something quickly (names only) does: the place is searched with a part
                // missing, not timed out
                $quickFindResult = $this->completeTimedOutMountSearch($loadersByMountKey[$mountKey], $callProvenance, $agentDriveMount, $this->buildMountRequest($agentDriveFindRequest, $agentDriveMountFindOutcome, $limit, $deadlineHr), $agentDriveMountSearch);
                if ($quickFindResult !== null) {
                    $agentDriveMountFindOutcome->agentDriveFindResult = static::dropShownHits($quickFindResult, $agentDriveMountFindOutcome->askedSkipCount);
                    continue;
                }
                $agentDriveMountFindOutcome->isTimedOut = true;
                continue;
            }
            try {
                $agentDriveFindResult = $loadersByMountKey[$mountKey]->completeMountSearch($callProvenance, $agentDriveMount, $this->buildMountRequest($agentDriveFindRequest, $agentDriveMountFindOutcome, $limit, $deadlineHr), $agentDriveMountSearch);
                $agentDriveMountFindOutcome->agentDriveFindResult = static::dropShownHits($agentDriveFindResult, $agentDriveMountFindOutcome->askedSkipCount);
            } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
                $agentDriveMountFindOutcome->refusalMessage = $refused->getMessage();
            }
        }
    }

    /**
     * The quick answer of a store for a mount whose search passed the deadline ({@see AgentDriveTimedOutMountSearchCompleter});
     * null when the store has none or it failed (the place is then timed out). Never throws.
     */
    protected function completeTimedOutMountSearch(AgentDriveMountSearchLoader $agentDriveMountSearchLoader, AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $mountRequest, AgentDriveMountSearch $agentDriveMountSearch): ?AgentDriveFindResult
    {
        if (!$agentDriveMountSearchLoader instanceof AgentDriveTimedOutMountSearchCompleter) {
            return null;
        }
        try {
            return $agentDriveMountSearchLoader->completeTimedOutMountSearch($callProvenance, $agentDriveMount, $mountRequest, $agentDriveMountSearch);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The mounts searched in this process (connected drives walked over their provider's API) side by side: each in a
     * fiber of {@see AgentDriveParallelSearchesService}, whose provider requests go out together as one Argus round per
     * step (in lock-step), all under the one deadline (the connected drives' walk reads it before every provider round
     * trip). A mount whose search waits for an answer at the deadline is timed out.
     *
     * @param AgentDriveMountFindOutcome[] $inProcessOutcomes method-local list of the caller
     */
    protected function findInProcessMountsSideBySide(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        array $inProcessOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr,
        ?ArgusAgentDriveMountSearches $argusLoadInFlight
    ): void {
        if ($inProcessOutcomes === []) {
            return;
        }
        $searchRunnersByKey = [];
        $outcomesByKey = [];
        // the first pages of mounts a store searches with ONE provider search (the roots of one connection): one fiber each group
        $groupedOutcomesByKey = $this->groupInProcessOutcomes($agentDriveStoresService, $callProvenance, $inProcessOutcomes, $agentDriveFindRequest, $limit, $deadlineHr);
        $groupedMountKeys = [];
        foreach ($groupedOutcomesByKey as $groupOutcomes) {
            foreach ($groupOutcomes->getElements() as $groupOutcome) {
                $groupedMountKeys[$groupOutcome->agentDriveMount->uniqueKey()] = true;
            }
        }
        $singleOutcomes = array_values(array_filter($inProcessOutcomes, static fn (AgentDriveMountFindOutcome $agentDriveMountFindOutcome): bool => $agentDriveMountFindOutcome->refusalMessage === null && !isset($groupedMountKeys[$agentDriveMountFindOutcome->agentDriveMount->uniqueKey()])));
        foreach ($groupedOutcomesByKey as $groupKey => $groupOutcomes) {
            $searchKey = static::GROUPED_SEARCH_KEY_PREFIX . $groupKey;
            $groupedFileFinder = $agentDriveStoresService->findFileFinderOfMount($groupOutcomes->first()->agentDriveMount);
            if (!$groupedFileFinder instanceof AgentDriveGroupedFileFinder) {
                continue;
            }
            $outcomesByKey[$searchKey] = $groupOutcomes;
            $searchRunnersByKey[$searchKey] = new AgentDriveInProcessGroupedMountSearch($this, $agentDriveStoresService, $callProvenance, $groupedFileFinder, $groupOutcomes, $agentDriveFindRequest, $limit, $deadlineHr);
        }
        foreach ($singleOutcomes as $agentDriveMountFindOutcome) {
            $searchKey = $agentDriveMountFindOutcome->agentDriveMount->uniqueKey();
            $outcomesByKey[$searchKey] = $agentDriveMountFindOutcome;
            $searchRunnersByKey[$searchKey] = new AgentDriveInProcessMountSearch($this, $agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcome, $agentDriveFindRequest, $limit, $deadlineHr);
        }
        // one deadline for every walk of the run (each search's own setting of it restores this value)
        $agentConnectionDriveScopeService = $this->getAgentConnectionDriveScopeService();
        $searchDeadlineHrBefore = $agentConnectionDriveScopeService?->setSearchDeadlineHr($deadlineHr);
        try {
            $timedOutKeys = $this->getAgentDriveParallelSearchesService()->runSideBySide(
                $searchRunnersByKey,
                $deadlineHr,
                $argusLoadInFlight
            );
        } finally {
            $agentConnectionDriveScopeService?->setSearchDeadlineHr($searchDeadlineHrBefore);
        }
        foreach ($timedOutKeys as $timedOutKey) {
            $timedOutOutcomes = $outcomesByKey[$timedOutKey] ?? null;
            foreach ($timedOutOutcomes instanceof AgentDriveMountFindOutcomes ? $timedOutOutcomes->getElements() : ($timedOutOutcomes !== null ? [$timedOutOutcomes] : []) as $timedOutOutcome) {
                if ($timedOutOutcome->agentDriveFindResult === null && $timedOutOutcome->refusalMessage === null) {
                    $timedOutOutcome->isTimedOut = true;
                }
            }
        }
    }

    /**
     * The groups of the in-process searches a {@see AgentDriveGroupedFileFinder} searches together (first pages of two
     * or more mounts with the same group key), by group key; every other mount is searched alone. A refusal of the group
     * key is that mount's refusal (set on its outcome).
     *
     * @param AgentDriveMountFindOutcome[] $inProcessOutcomes method-local list of the caller
     * @return array<string, AgentDriveMountFindOutcomes> method-local map for the caller
     */
    protected function groupInProcessOutcomes(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        array $inProcessOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr
    ): array {
        $groupedOutcomesByKey = [];
        foreach ($inProcessOutcomes as $agentDriveMountFindOutcome) {
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            $agentDriveFileFinder = $agentDriveStoresService->findFileFinderOfMount($agentDriveMount);
            $groupKey = null;
            if ($agentDriveFileFinder instanceof AgentDriveGroupedFileFinder && $agentDriveMountFindOutcome->askedContinuation === static::CONTINUATION_START && $agentDriveMountFindOutcome->askedSkipCount === 0) {
                try {
                    $groupKey = $agentDriveFileFinder->findGroupKeyOfMount($callProvenance, $agentDriveMount, $this->buildMountRequest($agentDriveFindRequest, $agentDriveMountFindOutcome, $limit, $deadlineHr));
                } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
                    $agentDriveMountFindOutcome->refusalMessage = $refused->getMessage();
                    continue;
                }
            }
            if ($groupKey === null || $groupKey === '') {
                continue;
            }
            $groupKey = spl_object_id($agentDriveFileFinder) . ':' . $groupKey;
            $groupedOutcomesByKey[$groupKey] ??= new AgentDriveMountFindOutcomes();
            $groupedOutcomesByKey[$groupKey]->add($agentDriveMountFindOutcome);
        }
        foreach ($groupedOutcomesByKey as $groupKey => $groupOutcomes) {
            if ($groupOutcomes->count() < 2) {
                unset($groupedOutcomesByKey[$groupKey]);
            }
        }
        return $groupedOutcomesByKey;
    }

    /**
     * A group of mounts searched with ONE provider search in this process ({@see AgentDriveGroupedFileFinder}, a search
     * of a parallel run): every mount gets its own result; a mount the answer leaves without one is searched alone.
     */
    public function searchMountGroupInThisProcess(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveGroupedFileFinder $agentDriveGroupedFileFinder,
        AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr
    ): void {
        $agentDriveMounts = new AgentDriveMounts();
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            $agentDriveMounts->add($agentDriveMount);
        }
        $firstOutcome = $agentDriveMountFindOutcomes->first();
        try {
            $agentDriveFindResults = $agentDriveGroupedFileFinder->findFilesInMounts($callProvenance, $agentDriveMounts, $this->buildMountRequest($agentDriveFindRequest, $firstOutcome, $limit, $deadlineHr));
        } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
            foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
                $agentDriveMountFindOutcome->refusalMessage = $refused->getMessage();
            }
            return;
        }
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            $agentDriveFindResult = $agentDriveFindResults->findByMountKey($agentDriveMountFindOutcome->agentDriveMount->uniqueKey());
            if ($agentDriveFindResult !== null) {
                $agentDriveMountFindOutcome->agentDriveFindResult = $agentDriveFindResult;
                continue;
            }
            $this->findInMount($agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcome, $agentDriveFindRequest, $limit, $deadlineHr);
        }
    }

    /**
     * The seconds the prepared requests get to be written before the searches in this process start:
     * {@see ARGUS_REQUEST_WRITE_SECONDS} when one carries a body, {@see ARGUS_BODILESS_REQUEST_WRITE_SECONDS} when none does
     */
    protected function findArgusRequestWriteSeconds(ArgusAgentDriveMountSearches $argusAgentDriveMountSearches): float
    {
        foreach ($argusAgentDriveMountSearches->getElements() as $argusAgentDriveMountSearch) {
            if ($argusAgentDriveMountSearch->requestBody !== null && $argusAgentDriveMountSearch->requestBody !== '') {
                return static::ARGUS_REQUEST_WRITE_SECONDS;
            }
        }
        return static::ARGUS_BODILESS_REQUEST_WRITE_SECONDS;
    }

    protected function getAgentDriveParallelSearchesService(): AgentDriveParallelSearchesService
    {
        /** @var AgentDriveParallelSearchesService $agentDriveParallelSearchesService */
        $agentDriveParallelSearchesService = DDDService::instance()->getService(AgentDriveParallelSearchesService::class);
        return $agentDriveParallelSearchesService;
    }

    /** The walk of the connected drives (its deadline); null without the connections part */
    protected function getAgentConnectionDriveScopeService(): ?AgentConnectionDriveScopeService
    {
        /** @var AgentConnectionDriveScopeService|null $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        return $agentConnectionDriveScopeService;
    }

    /** @var string The prefix of the Argus key of a grouped search (the loader's object id follows) */
    public const string GROUPED_SEARCH_KEY_PREFIX = 'group:';

    /**
     * The grouped searches of the call ({@see AgentDriveGroupedMountSearchLoader}): per loader that groups, its mounts
     * on their first page (two or more), and its mounts that continue from the same continuation the loader groups
     * ({@see isGroupableContinuation()}), each as ONE prepared request added to `$argusAgentDriveMountSearches`; a refusal of
     * the group is the refusal of each of its mounts. Answers the group key by mount key of the grouped mounts.
     *
     * @param array<string, AgentDriveMountSearchLoader> $loadersByMountKey method-local map of the caller, the group key added
     * @return array<string, string>
     */
    protected function addGroupedMountSearches(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        int $deadlineHr,
        ArgusAgentDriveMountSearches $argusAgentDriveMountSearches,
        array &$loadersByMountKey
    ): array {
        $outcomesByLoaderId = [];
        $groupingLoaders = [];
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->isDone || $agentDriveMountFindOutcome->askedSkipCount > 0) {
                continue;
            }
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            if ($agentDriveStoresService->findFileFinderOfMount($agentDriveMount) === null) {
                continue;
            }
            $agentDriveMountSearchLoader = $agentDriveStoresService->findMountSearchLoaderOfMount($agentDriveMount);
            if (!$agentDriveMountSearchLoader instanceof AgentDriveGroupedMountSearchLoader || !$agentDriveMountSearchLoader->isGroupableMount($agentDriveMount)
                || !static::isGroupableContinuation($agentDriveMountSearchLoader, $agentDriveMountFindOutcome->askedContinuation)) {
                continue;
            }
            // a group is one loader and one continuation (the first page, or the same continued page of every mount)
            $loaderObjectId = spl_object_id($agentDriveMountSearchLoader);
            $groupingLoaders[$loaderObjectId] = $agentDriveMountSearchLoader;
            $outcomesByLoaderId[$loaderObjectId . "\n" . $agentDriveMountFindOutcome->askedContinuation][] = $agentDriveMountFindOutcome;
        }
        $groupKeyByMountKey = [];
        foreach ($outcomesByLoaderId as $loaderAndContinuationKey => $groupOutcomes) {
            if (count($groupOutcomes) < 2) {
                continue;
            }
            $loaderObjectId = (int)explode("\n", (string)$loaderAndContinuationKey)[0];
            $groupMounts = new AgentDriveMounts();
            foreach ($groupOutcomes as $groupOutcome) {
                $groupMounts->add($groupOutcome->agentDriveMount);
            }
            $groupingLoader = $groupingLoaders[$loaderObjectId];
            try {
                $groupedMountSearch = $groupingLoader->buildGroupedMountSearch($callProvenance, $groupMounts, $this->buildMountRequest($agentDriveFindRequest, $groupOutcomes[0], $limit, $deadlineHr));
            } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
                foreach ($groupOutcomes as $groupOutcome) {
                    $groupOutcome->refusalMessage = $refused->getMessage();
                }
                continue;
            }
            if ($groupedMountSearch === null) {
                continue;
            }
            $groupKey = static::GROUPED_SEARCH_KEY_PREFIX . $loaderObjectId . ($groupOutcomes[0]->askedContinuation !== static::CONTINUATION_START ? ':' . hash('crc32b', $groupOutcomes[0]->askedContinuation) : '');
            $argusAgentDriveMountSearch = ArgusAgentDriveMountSearch::fromMountSearch($groupedMountSearch);
            $argusAgentDriveMountSearch->mountKey = $groupKey;
            $argusAgentDriveMountSearch->applyPreparedRequest();
            $argusAgentDriveMountSearches->add($argusAgentDriveMountSearch);
            $loadersByMountKey[$groupKey] = $groupingLoader;
            foreach ($groupOutcomes as $groupOutcome) {
                $groupKeyByMountKey[$groupOutcome->agentDriveMount->uniqueKey()] = $groupKey;
            }
        }
        return $groupKeyByMountKey;
    }

    /**
     * Whether a mount may join a group with this continuation: the first page always; a continued page only when the
     * loader says it searches that continuation for several mounts at once (its optional public method
     * `isGroupableContinuation(string $continuation): bool`, {@see AgentDriveGroupedMountSearchLoader}); mounts with the
     * same continuation then go out as one request
     */
    public static function isGroupableContinuation(AgentDriveGroupedMountSearchLoader $agentDriveGroupedMountSearchLoader, string $askedContinuation): bool
    {
        if ($askedContinuation === static::CONTINUATION_START) {
            return true;
        }
        return method_exists($agentDriveGroupedMountSearchLoader, 'isGroupableContinuation') && $agentDriveGroupedMountSearchLoader->isGroupableContinuation($askedContinuation) === true;
    }

    /** {@see findInMount()} for a search of a parallel run ({@see AgentDriveInProcessMountSearch}) */
    public function searchMountInThisProcess(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMountFindOutcome $agentDriveMountFindOutcome,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        ?int $deadlineHr = null
    ): void {
        $this->findInMount($agentDriveStoresService, $callProvenance, $agentDriveMountFindOutcome, $agentDriveFindRequest, $limit, $deadlineHr);
    }

    /** One mount searched by its finder in this process (the only mount of a call, or a mount without a prepared request) */
    protected function findInMount(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMountFindOutcome $agentDriveMountFindOutcome,
        AgentDriveFindRequest $agentDriveFindRequest,
        int $limit,
        ?int $deadlineHr = null
    ): void {
        $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
        $agentDriveFileFinder = $agentDriveStoresService->findFileFinderOfMount($agentDriveMount);
        if ($agentDriveFileFinder === null) {
            $agentDriveMountFindOutcome->isWithoutSearch = true;
            return;
        }
        try {
            $agentDriveFindResult = $agentDriveFileFinder->findFiles($callProvenance, $agentDriveMount, $this->buildMountRequest($agentDriveFindRequest, $agentDriveMountFindOutcome, $limit, $deadlineHr));
            $agentDriveMountFindOutcome->agentDriveFindResult = static::dropShownHits($agentDriveFindResult, $agentDriveMountFindOutcome->askedSkipCount);
        } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
            $agentDriveMountFindOutcome->refusalMessage = $refused->getMessage();
        }
    }

    /** The request one mount gets: the limit plus the hits of its page already shown, its own continuation, the deadline */
    protected function buildMountRequest(AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountFindOutcome $agentDriveMountFindOutcome, int $limit, ?int $deadlineHr): AgentDriveFindRequest
    {
        $mountRequest = clone $agentDriveFindRequest;
        $mountRequest->limit = $limit + $agentDriveMountFindOutcome->askedSkipCount;
        $mountRequest->continuation = $agentDriveMountFindOutcome->askedContinuation !== static::CONTINUATION_START ? $agentDriveMountFindOutcome->askedContinuation : null;
        $mountRequest->searchDeadlineHr = $deadlineHr;
        return $mountRequest;
    }

    /** The result without its first `$skipCount` hits (shown by the previous call) */
    public static function dropShownHits(AgentDriveFindResult $agentDriveFindResult, int $skipCount): AgentDriveFindResult
    {
        if ($skipCount <= 0) {
            return $agentDriveFindResult;
        }
        $keptFiles = new AgentDriveFiles();
        foreach (array_slice(array_values($agentDriveFindResult->agentDriveFiles->getElements()), $skipCount) as $agentDriveFile) {
            $keptFiles->add($agentDriveFile);
        }
        $agentDriveFindResult->agentDriveFiles = $keptFiles;
        return $agentDriveFindResult;
    }

    /**
     * The answer of the mounts in their order: each place's hits under its identity line until the limit; a place cut
     * at the limit goes on in the continuation where its hits stopped (its page and the hits of it shown), a place not
     * reached starts where it stood; refusals, places without a search and places not (completely) searched in time
     * are named.
     */
    protected function mergeMountFindOutcomes(AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes, int $limit, float $mountDeadlineSeconds): AgentDriveFindAnswer
    {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $nextContinuationByMountKey = [];
        $placesWithoutSearch = [];
        $deadlineText = rtrim(rtrim(number_format($mountDeadlineSeconds, 1, '.', ''), '0'), '.');
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->isDone) {
                continue;
            }
            $agentDriveMount = $agentDriveMountFindOutcome->agentDriveMount;
            $mountKey = $agentDriveMount->uniqueKey();
            $remaining = $limit - $agentDriveFindAnswer->hitCount;
            if ($agentDriveMountFindOutcome->isWithoutSearch) {
                $placesWithoutSearch[] = $agentDriveMount->getPathPrefix() !== '' ? rtrim($agentDriveMount->getPathPrefix(), '/') : $agentDriveMount->title;
                $agentDriveSkippedPlace = AgentDriveSkippedPlace::of($this->namePlace($agentDriveMount), 'Its files can be listed but not searched.', AgentDriveSkippedPlace::REASON_KIND_NOT_SEARCHABLE);
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
                continue;
            }
            if ($agentDriveMountFindOutcome->refusalMessage !== null) {
                $agentDriveFindAnswer->notes[] = sprintf('%s: %s', $this->describePlace($agentDriveMount), $agentDriveMountFindOutcome->refusalMessage);
                $agentDriveSkippedPlace = AgentDriveSkippedPlace::of($this->namePlace($agentDriveMount), $agentDriveMountFindOutcome->refusalMessage, AgentDriveSkippedPlace::REASON_KIND_REFUSED);
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
                continue;
            }
            if ($agentDriveMountFindOutcome->isTimedOut) {
                $timedOutNote = sprintf(static::TIMED_OUT_NOTE, $this->describePlace($agentDriveMount), $deadlineText);
                $agentDriveFindAnswer->notes[] = $timedOutNote;
                $agentDriveSkippedPlace = AgentDriveSkippedPlace::of($this->namePlace($agentDriveMount), sprintf('Not searched within %s s.', $deadlineText), AgentDriveSkippedPlace::REASON_KIND_TIMED_OUT);
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
                static::addGuidanceLineOnce($agentDriveFindAnswer, static::DEADLINE_GUIDANCE_LINE);
                static::keepAskedContinuation($nextContinuationByMountKey, $agentDriveMountFindOutcome);
                continue;
            }
            $agentDriveFindResult = $agentDriveMountFindOutcome->agentDriveFindResult;
            if ($agentDriveFindResult === null) {
                // not asked (one mount at a time never leaves one unasked; kept for overrides)
                static::keepAskedContinuation($nextContinuationByMountKey, $agentDriveMountFindOutcome);
                continue;
            }
            $agentDriveSearchedPlace = AgentDriveSearchedPlace::of($this->namePlace($agentDriveMount), rtrim($agentDriveMount->getPathPrefix(), '/'), $agentDriveMount->storeName);
            $agentDriveSearchedPlace->belowCutCount = max(0, $agentDriveFindResult->belowCutCount);
            $agentDriveSearchedPlace->scope = $agentDriveFindResult->scope;
            $agentDriveFindAnswer->belowCutCount += $agentDriveSearchedPlace->belowCutCount;
            if ($agentDriveFindResult->placeLine !== '' && !$agentDriveMount->isOwnDrive) {
                $agentDrivePlaceLine = AgentDrivePlaceLine::of(rtrim($agentDriveMount->getPathPrefix(), '/'), $agentDriveFindResult->placeLine);
                $agentDriveFindAnswer->placeLines->add($agentDrivePlaceLine);
            }
            $hits = array_values($agentDriveFindResult->agentDriveFiles->getElements());
            $shownHitCount = max(0, min(count($hits), $remaining));
            if ($shownHitCount > 0) {
                $agentDriveFindAnswer->lines[] = '## ' . ($agentDriveFindResult->placeLine !== '' ? $agentDriveFindResult->placeLine : $this->describePlace($agentDriveMount));
                foreach (array_slice($hits, 0, $shownHitCount) as $agentDriveFile) {
                    $agentDriveFindAnswer->lines[] = '- ' . $agentDriveFile->buildLlmLine();
                    $agentDriveFindAnswer->hits->add($agentDriveFile);
                    $agentDriveFindAnswer->hitCount++;
                    $agentDriveSearchedPlace->hitCount++;
                }
            }
            $agentDriveFindAnswer->searchedPlaces->add($agentDriveSearchedPlace);
            if (count($hits) === 0 && $agentDriveFindResult->nothingFoundNote !== null && $agentDriveFindResult->nothingFoundNote !== '') {
                // searched with no hit worth showing: named as searched, never as refused
                $agentDriveFindAnswer->notes[] = sprintf(static::NOTHING_FOUND_NOTE, $this->describePlace($agentDriveMount), $agentDriveFindResult->nothingFoundNote);
            }
            if ($agentDriveFindResult->unappliedFilters !== []) {
                // the fact in the result, the advice beside it: inside the screened result it reads as an instruction
                $agentDriveFindAnswer->notes[] = sprintf('%s does not filter by %s.', $this->describePlace($agentDriveMount), implode(', ', $agentDriveFindResult->unappliedFilters));
                static::addGuidanceLineOnce($agentDriveFindAnswer, static::UNAPPLIED_FILTERS_GUIDANCE_LINE);
            }
            if ($agentDriveFindResult->isCutByDeadline) {
                $agentDriveFindAnswer->notes[] = sprintf(static::CUT_BY_DEADLINE_NOTE, $this->describePlace($agentDriveMount), $deadlineText);
                static::addGuidanceLineOnce($agentDriveFindAnswer, static::DEADLINE_GUIDANCE_LINE);
            }
            if ($agentDriveFindResult->partialReason !== null && isset(static::PARTIAL_NOTES_BY_REASON[$agentDriveFindResult->partialReason])) {
                // the place answered slowly: say what is missing; the same search again would not help
                $agentDriveFindAnswer->notes[] = sprintf(static::PARTIAL_NOTES_BY_REASON[$agentDriveFindResult->partialReason], $this->describePlace($agentDriveMount));
                static::addGuidanceLineOnce($agentDriveFindAnswer, static::PARTIAL_GUIDANCE_LINE);
            }
            if ($shownHitCount < count($hits)) {
                // cut at the limit inside this place's page: the next call asks the same page and leaves out what is shown
                $nextContinuationByMountKey[$mountKey] = $agentDriveMountFindOutcome->askedContinuation;
                $nextContinuationByMountKey[static::CONTINUATION_SKIP_KEY_PREFIX . $mountKey] = (string)($agentDriveMountFindOutcome->askedSkipCount + $shownHitCount);
            } elseif ($agentDriveFindResult->continuation !== null) {
                $nextContinuationByMountKey[$mountKey] = $agentDriveFindResult->continuation;
            }
        }
        if ($nextContinuationByMountKey !== []) {
            $agentDriveFindAnswer->continuation = static::encodeContinuation($nextContinuationByMountKey);
            $agentDriveFindAnswer->notes[] = sprintf(static::CUT_AT_LIMIT_NOTE, $limit);
        }
        if ($placesWithoutSearch !== []) {
            $agentDriveFindAnswer->notes[] = 'Not searchable here: ' . implode(', ', $placesWithoutSearch) . '.';
            $agentDriveFindAnswer->guidanceLines[] = static::PLACES_WITHOUT_SEARCH_GUIDANCE_LINE;
        }
        return $agentDriveFindAnswer;
    }

    /** @var string The note of a place cut at the limit (removed from the answer: the set says "more exist") */
    public const string CUT_AT_LIMIT_NOTE = 'Cut at %d hits; more exist.';

    /** @var string The name of our drive as one place when it holds several spaces */
    public const string OUR_DRIVE_PLACE_NAME = 'our drive';

    /** @var string The heading of a result set; %1$d its number, %2$d the number of sets, %3$s the place, %4$s its state */
    public const string RESULT_SET_HEADING = '## Place %1$d of %2$d: %3$s · %4$s';

    /**
     * @var string The state of a set with hits and more whose total is unknown; %1$d the hits, %2$s its continuation
     *     (the total is said to be unknown, so the model never pages just to count)
     */
    public const string RESULT_SET_MORE_STATE = '%1$d hits, more exist, total unknown (continuation of this place only: %2$s)';

    /**
     * @var string The state of a set with hits and more whose store knows the total; %1$d the hits, %2$s its
     *     continuation, %3$s the total ({@see RESULT_SET_TOTAL_AT_LEAST} for a lower bound)
     */
    public const string RESULT_SET_MORE_WITH_TOTAL_STATE = '%1$d of %3$s hits, more exist (continuation of this place only: %2$s)';

    /** @var string A total that is a lower bound; %d the count */
    public const string RESULT_SET_TOTAL_AT_LEAST = 'at least %d';

    /** @var string The state of a set without more; %1$d the hits */
    public const string RESULT_SET_DONE_STATE = '%1$d hits, no more';

    /** @var string The state of a place that missed the deadline; %1$s its continuation (searches it again) */
    public const string RESULT_SET_TIMED_OUT_STATE = 'not searched in time (continuation of this place only: %1$s)';

    /** The result set a mount's hits belong to: `own` for every mount of ours, the mount path for a connected root */
    public static function findPlaceKeyOfMount(AgentDriveMount $agentDriveMount): string
    {
        if (!$agentDriveMount->isConnectedDrive) {
            return AgentDriveFindResultSet::PLACE_KEY_OWN;
        }
        $mountPath = rtrim($agentDriveMount->getPathPrefix(), '/');
        return $mountPath !== '' ? $mountPath : $agentDriveMount->uniqueKey();
    }

    /**
     * The answer of the mounts, place by place ({@see findPlaceKeyOfMount()}): each place merged on its own
     * ({@see mergeMountFindOutcomes()}: its mounts in order, cut at the limit, its own continuation) into one result
     * set; the answer's lists (hits, places searched and skipped, notes) are the places' lists one after another.
     */
    protected function mergeMountFindOutcomesPerPlace(AgentDriveMountFindOutcomes $agentDriveMountFindOutcomes, int $limit, float $mountDeadlineSeconds): AgentDriveFindAnswer
    {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $outcomesByPlaceKey = [];
        foreach ($agentDriveMountFindOutcomes->getElements() as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->isDone) {
                continue;
            }
            $placeKey = static::findPlaceKeyOfMount($agentDriveMountFindOutcome->agentDriveMount);
            $outcomesByPlaceKey[$placeKey] ??= new AgentDriveMountFindOutcomes();
            $outcomesByPlaceKey[$placeKey]->add($agentDriveMountFindOutcome);
        }
        $cutAtLimitNote = sprintf(static::CUT_AT_LIMIT_NOTE, $limit);
        foreach ($outcomesByPlaceKey as $placeKey => $placeOutcomes) {
            $placeAnswer = $this->mergeMountFindOutcomes($placeOutcomes, $limit, $mountDeadlineSeconds);
            $placeNotes = array_values(array_filter($placeAnswer->notes, static fn (string $note): bool => $note !== $cutAtLimitNote));
            $agentDriveFindResultSet = $this->buildResultSetOfPlace((string)$placeKey, $placeOutcomes, $placeAnswer, $placeNotes);
            if ($agentDriveFindResultSet !== null) {
                $agentDriveFindAnswer->resultSets->add($agentDriveFindResultSet);
            }
            foreach ($placeAnswer->hits->getElements() as $agentDriveFile) {
                $agentDriveFindAnswer->hits->add($agentDriveFile);
            }
            $agentDriveFindAnswer->hitCount += $placeAnswer->hitCount;
            $agentDriveFindAnswer->belowCutCount += $placeAnswer->belowCutCount;
            foreach ($placeAnswer->searchedPlaces->getElements() as $agentDriveSearchedPlace) {
                $agentDriveSearchedPlace->placeKey = (string)$placeKey;
                $agentDriveSearchedPlace->isConnectedDrive = $placeKey !== AgentDriveFindResultSet::PLACE_KEY_OWN;
                $agentDriveFindAnswer->searchedPlaces->add($agentDriveSearchedPlace);
            }
            foreach ($placeAnswer->skippedPlaces->getElements() as $agentDriveSkippedPlace) {
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
            }
            foreach ($placeAnswer->placeLines->getElements() as $agentDrivePlaceLine) {
                $agentDriveFindAnswer->placeLines->add($agentDrivePlaceLine);
            }
            array_push($agentDriveFindAnswer->notes, ...$placeNotes);
            foreach ($placeAnswer->guidanceLines as $guidanceLine) {
                static::addGuidanceLineOnce($agentDriveFindAnswer, $guidanceLine);
            }
        }
        return $agentDriveFindAnswer;
    }

    /**
     * The result set of one place from its merged answer; null when none of its mounts was searched or timed out (a
     * place refused or without a search is named among the skipped places only)
     *
     * @param string[] $placeNotes
     */
    protected function buildResultSetOfPlace(string $placeKey, AgentDriveMountFindOutcomes $placeOutcomes, AgentDriveFindAnswer $placeAnswer, array $placeNotes): ?AgentDriveFindResultSet
    {
        $searchedOutcomes = [];
        $timedOutOutcomes = [];
        foreach ($placeOutcomes->getElements() as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->agentDriveFindResult !== null && $agentDriveMountFindOutcome->refusalMessage === null) {
                $searchedOutcomes[] = $agentDriveMountFindOutcome;
            } elseif ($agentDriveMountFindOutcome->isTimedOut) {
                $timedOutOutcomes[] = $agentDriveMountFindOutcome;
            }
        }
        if ($searchedOutcomes === [] && $timedOutOutcomes === []) {
            return null;
        }
        $placeMounts = [];
        foreach ([...$searchedOutcomes, ...$timedOutOutcomes] as $agentDriveMountFindOutcome) {
            $placeMounts[] = $agentDriveMountFindOutcome->agentDriveMount;
        }
        $firstMount = $placeMounts[0];
        $isConnectedDrive = $placeKey !== AgentDriveFindResultSet::PLACE_KEY_OWN;
        $placeName = match (true) {
            $isConnectedDrive || count($placeMounts) === 1 => $this->namePlace($firstMount),
            default => static::OUR_DRIVE_PLACE_NAME,
        };
        $agentDriveFindResultSet = AgentDriveFindResultSet::ofPlace($placeKey, $placeName, $isConnectedDrive ? rtrim($firstMount->getPathPrefix(), '/') : '', $firstMount->storeName, $isConnectedDrive);
        $agentDriveFindResultSet->status = $searchedOutcomes === [] ? AgentDriveFindResultSet::STATUS_TIMED_OUT : AgentDriveFindResultSet::STATUS_SEARCHED;
        foreach ($searchedOutcomes as $agentDriveMountFindOutcome) {
            if ($agentDriveMountFindOutcome->agentDriveFindResult->isCutByDeadline) {
                $agentDriveFindResultSet->isCutByDeadline = true;
            }
            $agentDriveFindResultSet->partialReason ??= $agentDriveMountFindOutcome->agentDriveFindResult->partialReason;
            if ($isConnectedDrive && $agentDriveFindResultSet->placeLine === '' && $agentDriveMountFindOutcome->agentDriveFindResult->placeLine !== '') {
                $agentDriveFindResultSet->placeLine = $agentDriveMountFindOutcome->agentDriveFindResult->placeLine;
            }
        }
        foreach ($placeAnswer->hits->getElements() as $agentDriveFile) {
            $agentDriveFindResultSet->hits->add($agentDriveFile);
        }
        $agentDriveFindResultSet->hitCount = $placeAnswer->hitCount;
        $agentDriveFindResultSet->belowCutCount = $placeAnswer->belowCutCount;
        $agentDriveFindResultSet->continuation = $placeAnswer->continuation;
        $agentDriveFindResultSet->hasMore = $placeAnswer->continuation !== null;
        $agentDriveFindResultSet->notes = $placeNotes;
        $this->applyTotalHitCountOfPlace($agentDriveFindResultSet, $searchedOutcomes, $timedOutOutcomes);
        $agentDriveFindResultSet->setLlmLines($placeAnswer->lines);
        return $agentDriveFindResultSet;
    }

    /**
     * The total of a place over every page: the sum of its mounts' totals ({@see AgentDriveFindResult::$totalHitCount})
     * when every searched mount told one and none missed the deadline; else unknown (null). A total below the hits
     * already shown is no total (left unknown).
     *
     * @param AgentDriveMountFindOutcome[] $searchedOutcomes
     * @param AgentDriveMountFindOutcome[] $timedOutOutcomes
     */
    protected function applyTotalHitCountOfPlace(AgentDriveFindResultSet $agentDriveFindResultSet, array $searchedOutcomes, array $timedOutOutcomes): void
    {
        $agentDriveFindResultSet->totalHitCount = null;
        $agentDriveFindResultSet->isTotalHitCountAtLeast = false;
        if ($searchedOutcomes === [] || $timedOutOutcomes !== []) {
            return;
        }
        $totalHitCount = 0;
        $isTotalHitCountAtLeast = false;
        foreach ($searchedOutcomes as $agentDriveMountFindOutcome) {
            $agentDriveFindResult = $agentDriveMountFindOutcome->agentDriveFindResult;
            if ($agentDriveFindResult->totalHitCount === null || $agentDriveFindResult->isCutByDeadline) {
                return;
            }
            $totalHitCount += max(0, $agentDriveFindResult->totalHitCount);
            $isTotalHitCountAtLeast = $isTotalHitCountAtLeast || $agentDriveFindResult->isTotalHitCountAtLeast;
        }
        if ($totalHitCount < $agentDriveFindResultSet->hitCount) {
            return;
        }
        $agentDriveFindResultSet->totalHitCount = $totalHitCount;
        $agentDriveFindResultSet->isTotalHitCountAtLeast = $isTotalHitCountAtLeast;
    }

    /**
     * The answer's lines: per set its heading (place, hits, "more" with its continuation, or not searched in time),
     * then the place's own lines (identity lines of its mounts as `###`, the hits)
     *
     * @return string[]
     */
    protected function buildLinesOfResultSets(AgentDriveFindResultSets $agentDriveFindResultSets): array
    {
        $lines = [];
        $setCount = $agentDriveFindResultSets->count();
        $setNumber = 0;
        foreach ($agentDriveFindResultSets->getElements() as $agentDriveFindResultSet) {
            $setNumber++;
            $placeText = $agentDriveFindResultSet->name . ($agentDriveFindResultSet->mountPath !== '' && $agentDriveFindResultSet->mountPath !== $agentDriveFindResultSet->name ? ' (' . $agentDriveFindResultSet->mountPath . ')' : '');
            $stateText = match (true) {
                $agentDriveFindResultSet->isTimedOut() => sprintf(static::RESULT_SET_TIMED_OUT_STATE, (string)$agentDriveFindResultSet->continuation),
                $agentDriveFindResultSet->hasMore && $agentDriveFindResultSet->totalHitCount !== null => sprintf(
                    static::RESULT_SET_MORE_WITH_TOTAL_STATE,
                    $agentDriveFindResultSet->hitCount,
                    (string)$agentDriveFindResultSet->continuation,
                    $agentDriveFindResultSet->isTotalHitCountAtLeast ? sprintf(static::RESULT_SET_TOTAL_AT_LEAST, $agentDriveFindResultSet->totalHitCount) : (string)$agentDriveFindResultSet->totalHitCount
                ),
                $agentDriveFindResultSet->hasMore => sprintf(static::RESULT_SET_MORE_STATE, $agentDriveFindResultSet->hitCount, (string)$agentDriveFindResultSet->continuation),
                default => sprintf(static::RESULT_SET_DONE_STATE, $agentDriveFindResultSet->hitCount),
            };
            $lines[] = sprintf(static::RESULT_SET_HEADING, $setNumber, $setCount, $placeText, $stateText);
            foreach ($agentDriveFindResultSet->getLlmLines() as $placeLine) {
                // a place's own headings (the identity line of each of its mounts) sit below the set's heading
                $lines[] = str_starts_with($placeLine, '## ') ? '#' . $placeLine : $placeLine;
            }
        }
        return $lines;
    }

    /**
     * @param array<string, string> $nextContinuationByMountKey method-local map of the caller
     */
    protected static function keepAskedContinuation(array &$nextContinuationByMountKey, AgentDriveMountFindOutcome $agentDriveMountFindOutcome): void
    {
        $mountKey = $agentDriveMountFindOutcome->agentDriveMount->uniqueKey();
        $nextContinuationByMountKey[$mountKey] = $agentDriveMountFindOutcome->askedContinuation;
        if ($agentDriveMountFindOutcome->askedSkipCount > 0) {
            $nextContinuationByMountKey[static::CONTINUATION_SKIP_KEY_PREFIX . $mountKey] = (string)$agentDriveMountFindOutcome->askedSkipCount;
        }
    }

    protected static function addGuidanceLineOnce(AgentDriveFindAnswer $agentDriveFindAnswer, string $guidanceLine): void
    {
        if (!in_array($guidanceLine, $agentDriveFindAnswer->guidanceLines, true)) {
            $agentDriveFindAnswer->guidanceLines[] = $guidanceLine;
        }
    }

    /** The setting {@see SETTING_MOUNT_DEADLINE_SECONDS} (unset or not above 0: {@see DEFAULT_MOUNT_DEADLINE_SECONDS}) */
    public function getMountDeadlineSeconds(): float
    {
        $mountDeadlineSeconds = (float)(Config::getSetting(static::SETTING_MOUNT_DEADLINE_SECONDS) ?? static::DEFAULT_MOUNT_DEADLINE_SECONDS);
        return $mountDeadlineSeconds > 0 ? $mountDeadlineSeconds : static::DEFAULT_MOUNT_DEADLINE_SECONDS;
    }

    /**
     * The mounts a search covers: every mount, or the mount of `in` alone.
     */
    public function findSearchedMounts(AgentDriveMounts $agentDriveMounts, ?AgentDriveMount $inMount): AgentDriveMounts
    {
        if ($inMount === null) {
            return $agentDriveMounts;
        }
        $searchedMounts = new AgentDriveMounts();
        $searchedMounts->add($inMount);
        return $searchedMounts;
    }

    /** @var string The source of every place, connected drives included */
    public const string SOURCE_ALL = 'all';

    /** @var string The source of our drive: the own drive and every mounted space (no connected drive) */
    public const string SOURCE_OWN = 'own';

    /** @var string[] The values of the setting {@see SETTING_DEFAULT_SOURCES} */
    public const array DEFAULT_SOURCE_VALUES = [self::SOURCE_ALL, self::SOURCE_OWN];

    /** @var string The setting of the source `findFiles` searches without `sources` and `spaces`: `all` (default) or `own` */
    public const string SETTING_DEFAULT_SOURCES = 'AI.drives.findFiles.defaultSources';

    /** The setting {@see SETTING_DEFAULT_SOURCES}; an unknown value: `all` */
    public function getDefaultSource(): string
    {
        $defaultSource = strtolower(trim((string)(Config::getSetting(static::SETTING_DEFAULT_SOURCES) ?? static::SOURCE_ALL)));
        return in_array($defaultSource, static::DEFAULT_SOURCE_VALUES, true) ? $defaultSource : static::SOURCE_ALL;
    }

    /** @var string The separator of a context line of a place (`drivespaces/<name> · Google Drive "…" · connection …`) */
    public const string PLACE_CONTEXT_SEPARATOR = ' · ';

    /**
     * @var array<string, string[]> Words that name every mounted root of a provider in `sources`, by provider (compared
     *     after {@see normalizeAliasText()}); the provider key and its drive's name (`connectionProviderName`) count too
     */
    public const array PROVIDER_SOURCE_ALIASES = [
        'GOOGLE' => ['google', 'gdrive', 'google drive', 'googledrive', 'drivespaces google drive', 'google docs'],
    ];

    /** @var string[] Quote characters a model may wrap a place in; stripped from both ends */
    public const array PLACE_QUOTE_CHARACTERS = ['"', "'", '`', '“', '”', '„', '‚', '‘', '’', '«', '»'];

    /** @var string[] Words of a state line a model may copy in front of a place (`mount drivespaces/<name>`, `drive <title>`) */
    public const array PLACE_LINE_PREFIXES = ['mount ', 'drive '];

    /**
     * The `sources` and `spaces` of a `findFiles` call as the search reads them; pure, nothing logged:
     * - an entry loses quotes around it, a context suffix a model copied from the place lines (from ` · ` on, or a
     *   trailing ` (…)`) and a leading `mount ` / `drive `, where only that makes it name a place;
     * - a space of ours in `sources` (`drivespaces/<space>`, its name, the own drive's title) becomes source `own` plus
     *   that space in `spaces` (`own` for the own drive); beside `own` or `all` it adds nothing;
     * - a list that covers every mounted place (our drive whole, and every mounted connected drive) is `all`;
     * - an entry that names nothing mounted stays as given (suffix stripped): {@see findMountsOfSources()} refuses it
     *   with the valid names, or resolves a space the call did not mount.
     *
     * @param string[] $sourceArguments
     * @param string[] $spaceArguments
     */
    public static function normalizeSourceArguments(AgentDriveMounts $agentDriveMounts, array $sourceArguments, array $spaceArguments): AgentDriveSourceSelection
    {
        $agentDriveSourceSelection = new AgentDriveSourceSelection();
        $includesAllSource = false;
        $includesOwnSource = false;
        $sources = [];
        $spacesNamedInSources = [];
        $hasUnmatchedSource = false;
        foreach ($sourceArguments as $sourceArgument) {
            $placeArgument = static::cleanPlaceArgument((string)$sourceArgument);
            if ($placeArgument === '') {
                continue;
            }
            $namedPlace = static::findPlaceNamedByArgument($agentDriveMounts, $placeArgument);
            if ($namedPlace === static::SOURCE_ALL) {
                $includesAllSource = true;
            } elseif ($namedPlace === static::SOURCE_OWN) {
                $includesOwnSource = true;
            } elseif ($namedPlace instanceof AgentDriveMount && $namedPlace->isConnectedDrive) {
                $sources[] = rtrim($namedPlace->getPathPrefix(), '/');
            } elseif ($namedPlace instanceof AgentDriveMount) {
                $spacesNamedInSources[] = $namedPlace->isOwnDrive ? static::SOURCE_OWN : rtrim($namedPlace->getPathPrefix(), '/');
            } else {
                $aliasedMounts = static::findConnectedMountsOfAlias($agentDriveMounts, static::stripPlaceContextSuffix($placeArgument));
                if ($aliasedMounts !== []) {
                    // a provider or connection named as a source: every mounted root of it
                    foreach ($aliasedMounts as $aliasedMount) {
                        $sources[] = rtrim($aliasedMount->getPathPrefix(), '/');
                    }
                    continue;
                }
                $sources[] = static::stripPlaceContextSuffix($placeArgument);
                $hasUnmatchedSource = true;
            }
        }
        $spaces = [];
        $hasUnmatchedSpace = false;
        foreach ($spaceArguments as $spaceArgument) {
            $placeArgument = static::cleanPlaceArgument((string)$spaceArgument);
            if ($placeArgument === '') {
                continue;
            }
            $namedPlace = static::findPlaceNamedByArgument($agentDriveMounts, $placeArgument);
            if ($namedPlace === static::SOURCE_OWN || ($namedPlace instanceof AgentDriveMount && $namedPlace->isOwnDrive)) {
                $spaces[] = static::SOURCE_OWN;
            } elseif ($namedPlace instanceof AgentDriveMount && !$namedPlace->isConnectedDrive) {
                $spaces[] = rtrim($namedPlace->getPathPrefix(), '/');
            } else {
                // `all`, a connected drive or nothing mounted: findMountsOfSources() refuses or resolves it
                $spaces[] = $namedPlace instanceof AgentDriveMount ? rtrim($namedPlace->getPathPrefix(), '/') : static::stripPlaceContextSuffix($placeArgument);
                $hasUnmatchedSpace = true;
            }
        }
        $explicitSpaces = $spaces;
        if (!$includesAllSource && !$includesOwnSource && $spacesNamedInSources !== []) {
            // a space of ours named as a source: our drive, narrowed to that space
            $includesOwnSource = true;
            $spaces = [...$spaces, ...$spacesNamedInSources];
        }
        $sources = array_values(array_unique($sources));
        $spaces = array_values(array_unique($spaces));

        // a list of every mounted place is `all`
        $connectedMountPaths = [];
        $ourMountPaths = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            if ($agentDriveMount->isConnectedDrive) {
                $connectedMountPaths[] = rtrim($agentDriveMount->getPathPrefix(), '/');
            } else {
                $ourMountPaths[] = $agentDriveMount->isOwnDrive ? static::SOURCE_OWN : rtrim($agentDriveMount->getPathPrefix(), '/');
            }
        }
        $coversOurDrive = $includesOwnSource && ($spaces === [] || ($ourMountPaths !== [] && array_diff($ourMountPaths, $spaces) === []));
        $coversConnectedDrives = array_diff($connectedMountPaths, $sources) === [];
        $namesPlacesOneByOne = $connectedMountPaths !== [] || $spacesNamedInSources !== [] || $explicitSpaces !== [];
        if (!$includesAllSource && $coversOurDrive && $coversConnectedDrives && $namesPlacesOneByOne && !$hasUnmatchedSource && !$hasUnmatchedSpace) {
            $includesAllSource = true;
            $spaces = [];
        }

        if ($includesAllSource) {
            $agentDriveSourceSelection->sources = [static::SOURCE_ALL, ...array_values(array_filter($sources, static fn (string $source): bool => !in_array($source, $connectedMountPaths, true)))];
            $agentDriveSourceSelection->spaces = $spaces;
            return $agentDriveSourceSelection;
        }
        $agentDriveSourceSelection->sources = $includesOwnSource ? [static::SOURCE_OWN, ...$sources] : $sources;
        $agentDriveSourceSelection->spaces = $spaces;
        return $agentDriveSourceSelection;
    }

    /** Lower case, `drivespaces/` dropped, every run of spaces, `-`, `_`, `/`, `.` and `·` one space */
    public static function normalizeAliasText(string $text): string
    {
        $text = mb_strtolower(trim($text));
        return trim((string)preg_replace('/[\s\-_\/.·]+/u', ' ', $text));
    }

    /**
     * The mounted connected drives a provider or connection alias names (`google`, `gdrive`, `Google Drive`,
     * `drivespaces/google-drive`, the provider key or name, a connection's title): every mounted root of that provider
     * or connection. A connected drive whose store tells no provider counts as Google Drive (the only drive provider
     * so far). Empty when the text is no alias.
     *
     * @return AgentDriveMount[]
     */
    public static function findConnectedMountsOfAlias(AgentDriveMounts $agentDriveMounts, string $aliasText): array
    {
        $normalizedAlias = static::normalizeAliasText($aliasText);
        $normalizedWithoutFolder = static::normalizeAliasText((string)preg_replace('#^' . AgentDriveMount::MOUNTED_SPACES_FOLDER . '/#i', '', trim($aliasText)));
        if ($normalizedAlias === '') {
            return [];
        }
        $aliasedMounts = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isConnectedDrive) {
                continue;
            }
            $provider = strtoupper($agentDriveMount->connectionProvider ?? 'GOOGLE');
            $mountAliases = array_map([static::class, 'normalizeAliasText'], static::PROVIDER_SOURCE_ALIASES[$provider] ?? []);
            $mountAliases[] = static::normalizeAliasText($provider);
            if ($agentDriveMount->connectionProviderName !== null) {
                $mountAliases[] = static::normalizeAliasText($agentDriveMount->connectionProviderName);
            }
            if ($agentDriveMount->connectionTitle !== null && trim($agentDriveMount->connectionTitle) !== '') {
                $mountAliases[] = static::normalizeAliasText($agentDriveMount->connectionTitle);
            }
            if (in_array($normalizedAlias, $mountAliases, true) || in_array($normalizedWithoutFolder, $mountAliases, true)) {
                $aliasedMounts[] = $agentDriveMount;
            }
        }
        return $aliasedMounts;
    }

    /** A place argument without quotes and outer spaces */
    public static function cleanPlaceArgument(string $placeArgument): string
    {
        $cleanedArgument = trim($placeArgument);
        do {
            $previousArgument = $cleanedArgument;
            foreach (static::PLACE_QUOTE_CHARACTERS as $quoteCharacter) {
                if (str_starts_with($cleanedArgument, $quoteCharacter)) {
                    $cleanedArgument = trim(substr($cleanedArgument, strlen($quoteCharacter)));
                }
                if (str_ends_with($cleanedArgument, $quoteCharacter)) {
                    $cleanedArgument = trim(substr($cleanedArgument, 0, -strlen($quoteCharacter)));
                }
            }
        } while ($cleanedArgument !== $previousArgument);
        return $cleanedArgument;
    }

    /** A place argument without what a model copied after it from a place line: from ` · ` on, then quotes */
    public static function stripPlaceContextSuffix(string $placeArgument): string
    {
        $separatorPosition = strpos($placeArgument, static::PLACE_CONTEXT_SEPARATOR);
        return static::cleanPlaceArgument($separatorPosition === false ? $placeArgument : substr($placeArgument, 0, $separatorPosition));
    }

    /**
     * What a cleaned place argument names among the call's mounts: {@see SOURCE_ALL}, {@see SOURCE_OWN}, a mount, or
     * null. Tried as given first (an own drive's title may hold ` · `), then without a context suffix (` · …`, a
     * trailing ` (…)`) and without a leading `mount ` / `drive `.
     */
    public static function findPlaceNamedByArgument(AgentDriveMounts $agentDriveMounts, string $placeArgument): AgentDriveMount|string|null
    {
        $candidates = [$placeArgument, static::stripPlaceContextSuffix($placeArgument)];
        if (preg_match('/^(.+?)\s+\([^()]*\)$/u', $candidates[1], $matches) === 1) {
            $candidates[] = static::cleanPlaceArgument($matches[1]);
        }
        foreach ($candidates as $candidate) {
            foreach (static::PLACE_LINE_PREFIXES as $placeLinePrefix) {
                if (str_starts_with(strtolower($candidate), $placeLinePrefix)) {
                    $candidates[] = static::cleanPlaceArgument(substr($candidate, strlen($placeLinePrefix)));
                }
            }
        }
        foreach (array_unique($candidates) as $candidate) {
            $namedPlace = static::findPlaceNamedExactly($agentDriveMounts, $candidate);
            if ($namedPlace !== null) {
                return $namedPlace;
            }
        }
        return null;
    }

    /** What exactly this text names: `all`, `own`, the own drive by its title, a mount by `drivespaces/<name>` or its name (without case) */
    protected static function findPlaceNamedExactly(AgentDriveMounts $agentDriveMounts, string $candidate): AgentDriveMount|string|null
    {
        $candidate = trim(str_replace('\\', '/', $candidate), " \t/");
        if ($candidate === '') {
            return null;
        }
        $lowerCandidate = mb_strtolower($candidate);
        if ($lowerCandidate === static::SOURCE_ALL || $lowerCandidate === static::SOURCE_OWN) {
            return $lowerCandidate;
        }
        $mountName = str_starts_with($lowerCandidate, AgentDriveMount::MOUNTED_SPACES_FOLDER . '/') ? substr($candidate, strlen(AgentDriveMount::MOUNTED_SPACES_FOLDER) + 1) : $candidate;
        if (!str_contains($mountName, '/')) {
            foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
                if (!$agentDriveMount->isOwnDrive && mb_strtolower($agentDriveMount->mountName) === mb_strtolower($mountName)) {
                    return $agentDriveMount;
                }
            }
        }
        $ownDrive = $agentDriveMounts->findOwnDrive();
        if ($ownDrive !== null && !str_contains($candidate, '/') && AgentDriveStoresService::isTitleOfMount($ownDrive, $candidate)) {
            return $ownDrive;
        }
        return null;
    }

    /**
     * The mounts a search over `sources` and `spaces` covers, in the order of the call's mounts (spaces the call did
     * not mount, resolved by the stores, after them). `sources`: `all` every mount, `own` every mount that is no
     * connected drive, else a place by its path (`drivespaces/<name>`), its name or the own drive's title. `spaces`
     * narrows our drive to those spaces (`own` = the own drive); without `sources` only they are searched. Neither
     * given: the setting {@see SETTING_DEFAULT_SOURCES}.
     *
     * @param string[] $sourceArguments
     * @param string[] $spaceArguments
     * @throws BadRequestException a source or space that names no place, a folder instead of a place, a connected drive as a space
     */
    public function findMountsOfSources(
        AgentDriveStoresService $agentDriveStoresService,
        AgentDriveMounts $agentDriveMounts,
        array $sourceArguments,
        array $spaceArguments,
        ?AgentToolCallProvenance $callProvenance = null
    ): AgentDriveMounts {
        $sourceArguments = array_values(array_filter(array_map('trim', $sourceArguments), static fn (string $argument): bool => $argument !== ''));
        $spaceArguments = array_values(array_filter(array_map('trim', $spaceArguments), static fn (string $argument): bool => $argument !== ''));
        if ($sourceArguments === [] && $spaceArguments === []) {
            $sourceArguments = [$this->getDefaultSource()];
        }
        $selectedMountsByKey = [];
        $includesOwnSource = false;
        foreach ($sourceArguments as $sourceArgument) {
            $normalizedSource = strtolower($sourceArgument);
            if ($normalizedSource === static::SOURCE_ALL) {
                foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
                    $selectedMountsByKey[$agentDriveMount->uniqueKey()] = $agentDriveMount;
                }
                $includesOwnSource = true;
                continue;
            }
            if ($normalizedSource === static::SOURCE_OWN) {
                $includesOwnSource = true;
                continue;
            }
            $agentDriveMount = $this->resolvePlaceArgument($agentDriveStoresService, $agentDriveMounts, $sourceArgument, 'sources', $callProvenance);
            $selectedMountsByKey[$agentDriveMount->uniqueKey()] = $agentDriveMount;
        }
        if ($spaceArguments !== []) {
            foreach ($spaceArguments as $spaceArgument) {
                $agentDriveMount = strtolower($spaceArgument) === static::SOURCE_OWN ? $agentDriveMounts->findOwnDrive() : $this->resolvePlaceArgument($agentDriveStoresService, $agentDriveMounts, $spaceArgument, 'spaces', $callProvenance);
                if ($agentDriveMount === null) {
                    throw new BadRequestException('`spaces` names `own`, but this conversation has no own drive.');
                }
                if ($agentDriveMount->isConnectedDrive) {
                    throw new BadRequestException(sprintf('"%s" is a connected drive, no space of ours: name it in `sources`.', $spaceArgument));
                }
                $selectedMountsByKey[$agentDriveMount->uniqueKey()] = $agentDriveMount;
            }
            if ($sourceArguments !== [] && in_array(static::SOURCE_ALL, array_map('strtolower', $sourceArguments), true)) {
                // `all` with spaces: the connected drives and only the named spaces of ours
                foreach ($selectedMountsByKey as $mountKey => $agentDriveMount) {
                    if (!$agentDriveMount->isConnectedDrive && !in_array($mountKey, $this->findMountKeysOfSpaces($agentDriveStoresService, $agentDriveMounts, $spaceArguments, $callProvenance), true)) {
                        unset($selectedMountsByKey[$mountKey]);
                    }
                }
            }
        } elseif ($includesOwnSource) {
            foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
                if (!$agentDriveMount->isConnectedDrive) {
                    $selectedMountsByKey[$agentDriveMount->uniqueKey()] = $agentDriveMount;
                }
            }
        }
        $searchedMounts = new AgentDriveMounts();
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            if (isset($selectedMountsByKey[$agentDriveMount->uniqueKey()])) {
                $searchedMounts->add($agentDriveMount);
                unset($selectedMountsByKey[$agentDriveMount->uniqueKey()]);
            }
        }
        foreach ($selectedMountsByKey as $agentDriveMount) {
            $searchedMounts->add($agentDriveMount);
        }
        return $searchedMounts;
    }

    /**
     * @param string[] $spaceArguments
     * @return string[] the mount keys of the spaces
     */
    protected function findMountKeysOfSpaces(AgentDriveStoresService $agentDriveStoresService, AgentDriveMounts $agentDriveMounts, array $spaceArguments, ?AgentToolCallProvenance $callProvenance): array
    {
        $mountKeys = [];
        foreach ($spaceArguments as $spaceArgument) {
            $agentDriveMount = strtolower($spaceArgument) === static::SOURCE_OWN ? $agentDriveMounts->findOwnDrive() : $this->resolvePlaceArgument($agentDriveStoresService, $agentDriveMounts, $spaceArgument, 'spaces', $callProvenance);
            if ($agentDriveMount !== null) {
                $mountKeys[] = $agentDriveMount->uniqueKey();
            }
        }
        return $mountKeys;
    }

    /**
     * The mount a place argument names: `drivespaces/<name>`, the bare name of a mount, or the own drive's title
     * (whole or its last part). A path below a mount is refused: a folder goes into `in`.
     *
     * @throws BadRequestException
     */
    public function resolvePlaceArgument(AgentDriveStoresService $agentDriveStoresService, AgentDriveMounts $agentDriveMounts, string $placeArgument, string $parameterName, ?AgentToolCallProvenance $callProvenance = null): AgentDriveMount
    {
        try {
            return $this->resolvePlaceArgumentAsGiven($agentDriveStoresService, $agentDriveMounts, $placeArgument, $parameterName, $callProvenance);
        } catch (BadRequestException $refused) {
            if ($parameterName !== 'sources' || $agentDriveMounts->hasConnectedDrive() || str_contains($refused->getMessage(), 'put a folder into `in`')) {
                throw $refused;
            }
            // a source naming nothing while no connected drive is mounted: most likely a connected drive that is
            // not released to this conversation's space
            throw new BadRequestException(sprintf(static::NO_CONNECTED_DRIVE_MOUNTED_MESSAGE, $placeArgument, implode(', ', static::buildValidSourceNames($agentDriveMounts))));
        }
    }

    /** @var string The refusal of a source that names nothing while no connected drive is mounted; %1$s the source, %2$s the valid names */
    public const string NO_CONNECTED_DRIVE_MOUNTED_MESSAGE = '"%1$s" names no place. No connected drive is mounted in this conversation (a connection may not be released to this space). Valid sources: %2$s; a mounted connected drive also by its provider (google, gdrive, google drive) or its connection\'s name.';

    /**
     * The names `sources` takes in this call: `own`, `all` and every mounted place by its path
     *
     * @return string[]
     */
    public static function buildValidSourceNames(AgentDriveMounts $agentDriveMounts): array
    {
        $validSourceNames = [static::SOURCE_OWN, static::SOURCE_ALL];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isOwnDrive) {
                $validSourceNames[] = rtrim($agentDriveMount->getPathPrefix(), '/');
            }
        }
        return $validSourceNames;
    }

    /** {@see resolvePlaceArgument()} without the refusal text of a missing connected drive */
    protected function resolvePlaceArgumentAsGiven(AgentDriveStoresService $agentDriveStoresService, AgentDriveMounts $agentDriveMounts, string $placeArgument, string $parameterName, ?AgentToolCallProvenance $callProvenance = null): AgentDriveMount
    {
        $normalizedArgument = trim(str_replace('\\', '/', trim($placeArgument)), '/');
        $ownDrive = $agentDriveMounts->findOwnDrive();
        if ($ownDrive !== null && !str_contains($normalizedArgument, '/') && $agentDriveMounts->findByMountName($normalizedArgument) === null
            && AgentDriveStoresService::isTitleOfMount($ownDrive, $normalizedArgument)) {
            return $ownDrive;
        }
        if (!str_starts_with($normalizedArgument, AgentDriveMount::MOUNTED_SPACES_FOLDER . '/')) {
            $normalizedArgument = AgentDriveMount::MOUNTED_SPACES_FOLDER . '/' . $normalizedArgument;
        }
        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, $normalizedArgument, $callProvenance);
        if ($agentDrivePath->agentDriveMount === null || ($agentDrivePath->pathInMount ?? '') !== '' || $agentDrivePath->reference !== null) {
            throw new BadRequestException(sprintf('`%s` names places (a mount, `own` or `all`), "%s" is a folder: put a folder into `in`.', $parameterName, $placeArgument));
        }
        return $agentDrivePath->agentDriveMount;
    }

    /** @var string The note of a search restricted by `sources` / `spaces`: the mounted places it left out; %s the places */
    public const string NOT_SEARCHED_PLACES_NOTE = 'Not searched (left out by `sources`/`spaces`): %s.';

    /** The platform note beside a restricted search that found nothing while other places are mounted */
    public const string NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE = 'Nothing found in the places `sources`/`spaces` named; the places named as not searched may hold it. Search every place (omit `sources` and `spaces`) before you tell the owner nothing was found.';

    /** The platform note beside a restricted search with hits while other places are mounted */
    public const string NOT_SEARCHED_WITH_HITS_GUIDANCE_LINE = 'The hits come only from the places `sources`/`spaces` named: when the owner did not name the place, say which places you searched.';

    /** @var string The name of our drive (the own drive and every space of ours) among the places not searched */
    public const string NOT_SEARCHED_OUR_DRIVE_NAME = 'our drive';

    /**
     * The mounted places a search restricted by `sources` / `spaces` left out, as people read them: `our drive` when
     * no mount of ours was searched, else each space of ours left out; each connected root left out as
     * `<title> (drivespaces/<name>)`. Empty when every mounted place was searched.
     *
     * @return string[]
     */
    public function buildNotSearchedPlaceNames(AgentDriveMounts $agentDriveMounts, AgentDriveMounts $searchedMounts): array
    {
        $searchedMountKeys = [];
        foreach ($searchedMounts->getElements() as $searchedMount) {
            $searchedMountKeys[$searchedMount->uniqueKey()] = true;
        }
        $ownMountCount = 0;
        $searchedOwnMountCount = 0;
        $notSearchedOwnPlaceNames = [];
        $notSearchedConnectedPlaceNames = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            $isSearched = isset($searchedMountKeys[$agentDriveMount->uniqueKey()]);
            if (!$agentDriveMount->isConnectedDrive) {
                $ownMountCount++;
                if ($isSearched) {
                    $searchedOwnMountCount++;
                } else {
                    $notSearchedOwnPlaceNames[] = $this->namePlaceWithPath($agentDriveMount);
                }
                continue;
            }
            if (!$isSearched) {
                $notSearchedConnectedPlaceNames[] = $this->namePlaceWithPath($agentDriveMount);
            }
        }
        if ($ownMountCount > 1 && $searchedOwnMountCount === 0) {
            $notSearchedOwnPlaceNames = [static::NOT_SEARCHED_OUR_DRIVE_NAME];
        }
        return [...$notSearchedOwnPlaceNames, ...$notSearchedConnectedPlaceNames];
    }

    /**
     * Names the mounted places a search restricted by `sources` / `spaces` left out ({@see buildNotSearchedPlaceNames()})
     * in the answer's notes; the platform note asks to search every place before telling the owner nothing was found
     * (no hits) or to say which places were searched (hits). Nothing when every place was searched.
     */
    public function addNotSearchedPlaces(AgentDriveFindAnswer $agentDriveFindAnswer, AgentDriveMounts $agentDriveMounts, AgentDriveMounts $searchedMounts): void
    {
        $notSearchedPlaceNames = $this->buildNotSearchedPlaceNames($agentDriveMounts, $searchedMounts);
        if ($notSearchedPlaceNames === []) {
            return;
        }
        $agentDriveFindAnswer->notes[] = sprintf(static::NOT_SEARCHED_PLACES_NOTE, implode(', ', $notSearchedPlaceNames));
        static::addGuidanceLineOnce(
            $agentDriveFindAnswer,
            $agentDriveFindAnswer->hits->isEmpty() ? static::NOT_SEARCHED_NOTHING_FOUND_GUIDANCE_LINE : static::NOT_SEARCHED_WITH_HITS_GUIDANCE_LINE
        );
    }

    /** The place as people read it with its path: `<title> (drivespaces/<name>)`, `own drive` for the own drive */
    protected function namePlaceWithPath(AgentDriveMount $agentDriveMount): string
    {
        if ($agentDriveMount->isOwnDrive) {
            return 'own drive';
        }
        $mountPath = rtrim($agentDriveMount->getPathPrefix(), '/');
        return $agentDriveMount->title !== '' && $agentDriveMount->title !== $mountPath ? $agentDriveMount->title . ' (' . $mountPath . ')' : $mountPath;
    }

    /** The place as people read it: `own drive`, else the mount's title (its path when it has none) */
    protected function namePlace(AgentDriveMount $agentDriveMount): string
    {
        if ($agentDriveMount->isOwnDrive) {
            return 'own drive';
        }
        return $agentDriveMount->title !== '' ? $agentDriveMount->title : rtrim($agentDriveMount->getPathPrefix(), '/');
    }

    protected function describePlace(AgentDriveMount $agentDriveMount): string
    {
        if ($agentDriveMount->isOwnDrive) {
            return 'own drive';
        }
        return rtrim($agentDriveMount->getPathPrefix(), '/') . ($agentDriveMount->title !== '' ? ' (' . $agentDriveMount->title . ')' : '');
    }

    /** @var string The first character of a short continuation id; the rest is {@see SHORT_CONTINUATION_RANDOM_LENGTH} letters and digits */
    public const string SHORT_CONTINUATION_PREFIX = 'f';

    public const int SHORT_CONTINUATION_RANDOM_LENGTH = 10;

    /** @var int How long a short continuation id is kept (seconds): a day */
    public const int SHORT_CONTINUATION_TTL_SECONDS = 86400;

    /** @var string The cache key prefix of a short continuation (conversation id and the id follow) */
    public const string SHORT_CONTINUATION_CACHE_KEY_PREFIX = 'ai.drives.findFiles.continuation.';

    /** @var string The refusal of a short continuation that is not (or no longer) kept for this conversation */
    public const string SHORT_CONTINUATION_UNKNOWN_MESSAGE = 'This continuation of findFiles has expired or belongs to another conversation: start the search again without it.';

    /** Whether the text has the form of a short continuation id (`f` and 10 letters or digits) */
    public static function isShortContinuation(string $continuation): bool
    {
        return preg_match('/^' . static::SHORT_CONTINUATION_PREFIX . '[0-9A-Za-z]{' . static::SHORT_CONTINUATION_RANDOM_LENGTH . '}$/', $continuation) === 1;
    }

    /**
     * The continuation the model gets: a short id (`f` + 10 letters and digits) under which the full state is kept for
     * this conversation for {@see SHORT_CONTINUATION_TTL_SECONDS}; the full state itself when the cache does not keep it
     * (read back right after the write), so paging never breaks
     */
    public function issueShortContinuation(AgentToolCallProvenance $callProvenance, string $fullContinuation): string
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $shortContinuation = static::SHORT_CONTINUATION_PREFIX;
        for ($characterIndex = 0; $characterIndex < static::SHORT_CONTINUATION_RANDOM_LENGTH; $characterIndex++) {
            $shortContinuation .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $cacheKey = $this->buildShortContinuationCacheKey($callProvenance, $shortContinuation);
        if (!$this->storeContinuationText($cacheKey, $fullContinuation, static::SHORT_CONTINUATION_TTL_SECONDS)
            || $this->findStoredContinuationText($cacheKey) !== $fullContinuation) {
            return $fullContinuation;
        }
        return $shortContinuation;
    }

    /**
     * The full continuation of a call's argument: a short id is looked up for this conversation, a long token (issued
     * before short ids, or when the cache kept none) is taken as it is
     *
     * @throws BadRequestException a short id that is not kept (expired, another conversation, mistyped)
     */
    public function resolveContinuation(AgentToolCallProvenance $callProvenance, string $continuation): string
    {
        $continuation = trim($continuation);
        if (!static::isShortContinuation($continuation)) {
            return $continuation;
        }
        $fullContinuation = $this->findStoredContinuationText($this->buildShortContinuationCacheKey($callProvenance, $continuation));
        if ($fullContinuation === null) {
            throw new BadRequestException(static::SHORT_CONTINUATION_UNKNOWN_MESSAGE);
        }
        return $fullContinuation;
    }

    protected function buildShortContinuationCacheKey(AgentToolCallProvenance $callProvenance, string $shortContinuation): string
    {
        $conversationId = $callProvenance->rootConversationId ?? $callProvenance->conversationId ?? $callProvenance->conversation?->id;
        return static::SHORT_CONTINUATION_CACHE_KEY_PREFIX . ($conversationId !== null ? (string)$conversationId : 'none') . '.' . $shortContinuation;
    }

    /** Keeps a continuation's full state; false when the cache refused it. A host with another store overrides both. */
    protected function storeContinuationText(string $cacheKey, string $fullContinuation, int $ttlSeconds): bool
    {
        try {
            $this->getContinuationCache()->set($cacheKey, $fullContinuation, $ttlSeconds);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** The full state kept under the key; null when none (expired, never kept, the cache unavailable) */
    protected function findStoredContinuationText(string $cacheKey): ?string
    {
        try {
            $storedContinuation = $this->getContinuationCache()->get($cacheKey);
        } catch (Throwable) {
            return null;
        }
        return is_string($storedContinuation) && $storedContinuation !== '' ? $storedContinuation : null;
    }

    /** Redis when configured (several workers answer one conversation), else Core's default group */
    protected function getContinuationCache(): Cache
    {
        return Cache::instance(Cache::isGroupConfigured(Cache::CACHE_GROUP_REDIS) ? Cache::CACHE_GROUP_REDIS : null);
    }

    /** @param array<string, string> $continuationByMountKey */
    public static function encodeContinuation(array $continuationByMountKey): string
    {
        return rtrim(strtr(base64_encode((string)json_encode($continuationByMountKey, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
    }

    /**
     * @return array<string, string>
     * @throws BadRequestException
     */
    public static function decodeContinuation(string $continuation): array
    {
        $decoded = json_decode((string)base64_decode(strtr($continuation, '-_', '+/'), true), true);
        if (!is_array($decoded)) {
            throw new BadRequestException('This continuation is no continuation of findFiles: start the search again without it.');
        }
        $continuationByMountKey = [];
        foreach ($decoded as $mountKey => $placeContinuation) {
            if (is_string($mountKey) && is_string($placeContinuation)) {
                $continuationByMountKey[$mountKey] = $placeContinuation;
            }
        }
        return $continuationByMountKey;
    }
}
