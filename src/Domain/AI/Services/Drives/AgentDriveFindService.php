<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDrivePlaceLine;
use DDD\Domain\AI\Entities\Drives\AgentDriveSearchedPlace;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedPlace;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\Service;

/**
 * `findFiles` over every drive of a call: asks each mount's finder ({@see AgentDriveFileFinder}) in the order of the
 * mounts (own drive first), merges the hits under the identity line of their place, stops at the limit and carries
 * one continuation for every place that has more (a place not asked yet starts from its first page). A place whose
 * store has no search, a filter a store could not apply and a refused place are named, never dropped silently.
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

    /**
     * @param AgentDriveMounts $searchedMounts the mounts to search, in order (every mount, or the one `in` names)
     * @throws BadRequestException a continuation that is not one of findFiles
     */
    public function findAcrossMounts(
        AgentDriveStoresService $agentDriveStoresService,
        AgentToolCallProvenance $callProvenance,
        AgentDriveMounts $searchedMounts,
        AgentDriveFindRequest $agentDriveFindRequest,
        ?string $continuation
    ): AgentDriveFindAnswer {
        $agentDriveFindAnswer = new AgentDriveFindAnswer();
        $searchStartedAt = hrtime(true);
        $agentDriveFindAnswer->searchedAt = DateTime::fromTimestamp(time());
        $limit = max(1, min(static::MAXIMUM_LIMIT, $agentDriveFindRequest->limit));
        $continuationByMountKey = $continuation !== null && $continuation !== '' ? static::decodeContinuation($continuation) : null;
        $nextContinuationByMountKey = [];
        $placesWithoutSearch = [];
        foreach ($searchedMounts->getElements() as $agentDriveMount) {
            $mountKey = $agentDriveMount->uniqueKey();
            $placeContinuation = $continuationByMountKey !== null ? ($continuationByMountKey[$mountKey] ?? static::CONTINUATION_DONE) : static::CONTINUATION_START;
            if ($placeContinuation === static::CONTINUATION_DONE) {
                continue;
            }
            $remaining = $limit - $agentDriveFindAnswer->hitCount;
            if ($remaining <= 0) {
                // not asked: the next call starts this place at its first page (or where the given continuation stood)
                $nextContinuationByMountKey[$mountKey] = $placeContinuation;
                continue;
            }
            $agentDriveFileFinder = $agentDriveStoresService->findFileFinderOfMount($agentDriveMount);
            if ($agentDriveFileFinder === null) {
                $placesWithoutSearch[] = $agentDriveMount->getPathPrefix() !== '' ? rtrim($agentDriveMount->getPathPrefix(), '/') : $agentDriveMount->title;
                $agentDriveSkippedPlace = AgentDriveSkippedPlace::of(
                    $this->namePlace($agentDriveMount),
                    'Its files can be listed but not searched.',
                    AgentDriveSkippedPlace::REASON_KIND_NOT_SEARCHABLE
                );
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
                continue;
            }
            $mountRequest = clone $agentDriveFindRequest;
            $mountRequest->limit = $remaining;
            $mountRequest->continuation = $placeContinuation !== static::CONTINUATION_START ? $placeContinuation : null;
            try {
                $agentDriveFindResult = $agentDriveFileFinder->findFiles($callProvenance, $agentDriveMount, $mountRequest);
            } catch (BadRequestException|ForbiddenException|NotFoundException $refused) {
                $agentDriveFindAnswer->notes[] = sprintf('%s: %s', $this->describePlace($agentDriveMount), $refused->getMessage());
                $agentDriveSkippedPlace = AgentDriveSkippedPlace::of($this->namePlace($agentDriveMount), $refused->getMessage(), AgentDriveSkippedPlace::REASON_KIND_REFUSED);
                $agentDriveFindAnswer->skippedPlaces->add($agentDriveSkippedPlace);
                continue;
            }
            $agentDriveSearchedPlace = AgentDriveSearchedPlace::of(
                $this->namePlace($agentDriveMount),
                rtrim($agentDriveMount->getPathPrefix(), '/'),
                $agentDriveMount->storeName
            );
            $agentDriveSearchedPlace->belowCutCount = max(0, $agentDriveFindResult->belowCutCount);
            $agentDriveSearchedPlace->scope = $agentDriveFindResult->scope;
            $agentDriveFindAnswer->belowCutCount += $agentDriveSearchedPlace->belowCutCount;
            if ($agentDriveFindResult->placeLine !== '' && !$agentDriveMount->isOwnDrive) {
                $agentDrivePlaceLine = AgentDrivePlaceLine::of(rtrim($agentDriveMount->getPathPrefix(), '/'), $agentDriveFindResult->placeLine);
                $agentDriveFindAnswer->placeLines->add($agentDrivePlaceLine);
            }
            $hits = $agentDriveFindResult->agentDriveFiles->getElements();
            if ($hits !== []) {
                $agentDriveFindAnswer->lines[] = '## ' . ($agentDriveFindResult->placeLine !== '' ? $agentDriveFindResult->placeLine : $this->describePlace($agentDriveMount));
                foreach (array_slice($hits, 0, $remaining) as $agentDriveFile) {
                    $agentDriveFindAnswer->lines[] = '- ' . $agentDriveFile->buildLlmLine();
                    $agentDriveFindAnswer->hits->add($agentDriveFile);
                    $agentDriveFindAnswer->hitCount++;
                    $agentDriveSearchedPlace->hitCount++;
                }
            }
            $agentDriveFindAnswer->searchedPlaces->add($agentDriveSearchedPlace);
            if ($agentDriveFindResult->unappliedFilters !== []) {
                // the fact in the result, the advice beside it: inside the screened result it reads as an instruction
                $agentDriveFindAnswer->notes[] = sprintf('%s does not filter by %s.', $this->describePlace($agentDriveMount), implode(', ', $agentDriveFindResult->unappliedFilters));
                if (!in_array(static::UNAPPLIED_FILTERS_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines, true)) {
                    $agentDriveFindAnswer->guidanceLines[] = static::UNAPPLIED_FILTERS_GUIDANCE_LINE;
                }
            }
            if ($agentDriveFindResult->continuation !== null) {
                $nextContinuationByMountKey[$mountKey] = $agentDriveFindResult->continuation;
            }
        }
        if ($nextContinuationByMountKey !== []) {
            $agentDriveFindAnswer->continuation = static::encodeContinuation($nextContinuationByMountKey);
            $agentDriveFindAnswer->notes[] = sprintf('Cut at %d hits; more exist.', $limit);
        }
        if ($placesWithoutSearch !== []) {
            $agentDriveFindAnswer->notes[] = 'Not searchable here: ' . implode(', ', $placesWithoutSearch) . '.';
            $agentDriveFindAnswer->guidanceLines[] = static::PLACES_WITHOUT_SEARCH_GUIDANCE_LINE;
        }
        $agentDriveFindAnswer->durationMilliseconds = (int)round((hrtime(true) - $searchStartedAt) / 1_000_000);
        return $agentDriveFindAnswer;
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
