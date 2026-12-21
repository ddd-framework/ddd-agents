<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DateTimeImmutable;
use Throwable;

/**
 * The chronicle part of the agent's local situation
 * ({@see \DDD\Domain\AI\Services\Conversations\Situations\AgentSituationalContextService::composeLocalSituationText()}):
 * the newest overall DAY and WEEK entry with the attention items of the day, plus a line for an area only when its day
 * was urgent (an account that does not read OVERALL: its own areas' newest DAY and WEEK entries), at most
 * `AI.chronicle.situationMaxCharacters`. The text changes once a day (a new entry in the morning), so the cached prefix
 * breaks once a day. No text without an area source, with `AI.chronicle.situation` false, for an account without a
 * readable area, and while no entry exists.
 */
class ChronicleSituationService extends Service
{
    /** @var int The whole block, about 300 tokens, when the setting names no length */
    public const int DEFAULT_MAX_SITUATION_CHARACTERS = 1200;

    /** @var int An area's newest DAY entry from this importance on gets its own line beside OVERALL */
    public const int URGENT_IMPORTANCE = 4;

    /** @var int Attention items of one DAY entry in the block */
    public const int MAX_ATTENTION_ITEMS_PER_AREA = 2;

    /** @var int An attention item in the block */
    public const int MAX_ATTENTION_ITEM_CHARACTERS = 180;

    /** @var int DAY and WEEK entries read: the newest of each per area lie in the newest weeks */
    public const int ROWS_TO_READ = 60;

    /** @var string The first line of the block */
    public const string SITUATION_HEADER = 'Chronicle (written each morning for the days before; areas, ranges, other periods, waves around one case: skill Agent.Chronicle; today is not in it):';

    /**
     * @param Account|null $account The account the conversation runs for
     * @return string|null The block; null when there is nothing to say
     */
    public function composeSituationTextForAccount(?Account $account): ?string
    {
        if (!$account instanceof Account || !$this->isSituationActive()) {
            return null;
        }
        $chronicleAreasService = $this->getAreasService();
        $readableAreaNames = $chronicleAreasService->findReadableAreaNamesOfAccount($account);
        if ($readableAreaNames === []) {
            return null;
        }
        try {
            $newestNodes = $this->findNewestDayAndWeekNodes($readableAreaNames);
        } catch (Throwable $throwable) {
            // a chronicle table that does not exist yet (code before schema): no situation, the turn runs on
            DDDService::instance()->getLogger()->warning('ChronicleSituationService: the newest chronicle entries could not be read: ' . $throwable->getMessage());
            return null;
        }
        if ($newestNodes === []) {
            return null;
        }
        return $this->composeSituationText($newestNodes, $readableAreaNames);
    }

    /**
     * @return bool Whether the block is composed at all: an area source is registered and `AI.chronicle.situation` is
     *     not false (no database read)
     */
    public function isSituationActive(): bool
    {
        return Config::getSetting('AI.chronicle.situation') !== false && $this->getAreasService()->isChronicleActive();
    }

    /**
     * @param string[] $readableAreaNames
     * @return ChronicleNode[] The newest DAY and WEEK entry per area, keyed `<area>|<interval>`
     */
    protected function findNewestDayAndWeekNodes(array $readableAreaNames): array
    {
        /** @var ChronicleNodesService $chronicleNodesService */
        $chronicleNodesService = DDDService::instance()->getService(ChronicleNodesService::class);
        $dddService = DDDService::instance();
        $dddService->deactivateEntityRightsRestrictions();
        try {
            $chronicleNodes = $chronicleNodesService->findByCriteria(
                $readableAreaNames,
                [ChronicleNode::INTERVAL_DAY, ChronicleNode::INTERVAL_WEEK],
                null,
                null,
                static::ROWS_TO_READ
            );
        } finally {
            $dddService->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $newestNodes = [];
        foreach ($chronicleNodes->getElements() as $chronicleNode) {
            $newestKey = $chronicleNode->area . '|' . $chronicleNode->periodType;
            if (!isset($newestNodes[$newestKey])) {
                $newestNodes[$newestKey] = $chronicleNode;
            }
        }
        return $newestNodes;
    }

    /**
     * The block: OVERALL's newest DAY and WEEK entry with the day's attention items, plus one line per area whose
     * newest DAY entry is urgent ({@see self::URGENT_IMPORTANCE}). An account without OVERALL reads its own areas'
     * newest DAY and WEEK entries instead.
     *
     * @param ChronicleNode[] $newestNodes keyed `<area>|<interval>`
     * @param string[] $readableAreaNames
     * @return string
     */
    public function composeSituationText(array $newestNodes, array $readableAreaNames): string
    {
        $lines = [static::SITUATION_HEADER];
        $readsOverall = in_array(ChronicleNode::AREA_OVERALL, $readableAreaNames, true)
            && (isset($newestNodes[ChronicleNode::AREA_OVERALL . '|' . ChronicleNode::INTERVAL_DAY]) || isset($newestNodes[ChronicleNode::AREA_OVERALL . '|' . ChronicleNode::INTERVAL_WEEK]));
        if ($readsOverall) {
            $this->addDayAndWeekLines($lines, ChronicleNode::AREA_OVERALL, $newestNodes);
            foreach ($readableAreaNames as $area) {
                $dayNode = $newestNodes[$area . '|' . ChronicleNode::INTERVAL_DAY] ?? null;
                if ($area === ChronicleNode::AREA_OVERALL || !$dayNode instanceof ChronicleNode || ($dayNode->importance ?? 0) < static::URGENT_IMPORTANCE) {
                    continue;
                }
                $lines[] = '- urgent in ' . $area . ' ' . $dayNode->describePeriod() . ' #' . $dayNode->id . ': ' . trim((string)($dayNode->headline ?? ''));
                foreach (array_slice($dayNode->getAttentionItems(), 0, 1) as $attentionItem) {
                    $lines[] = '  ! ' . mb_substr(trim($attentionItem), 0, static::MAX_ATTENTION_ITEM_CHARACTERS);
                }
            }
        } else {
            foreach ($readableAreaNames as $area) {
                if ($area !== ChronicleNode::AREA_OVERALL) {
                    $this->addDayAndWeekLines($lines, $area, $newestNodes);
                }
            }
        }
        $maxCharacters = $this->getMaxSituationCharacters();
        $situationText = '';
        foreach ($lines as $line) {
            if (mb_strlen($situationText) + mb_strlen($line) + 1 > $maxCharacters) {
                break;
            }
            $situationText .= ($situationText === '' ? '' : "\n") . $line;
        }
        return $situationText;
    }

    /**
     * @return int The longest block (`AI.chronicle.situationMaxCharacters`)
     */
    public function getMaxSituationCharacters(): int
    {
        $maxCharacters = Config::getSetting('AI.chronicle.situationMaxCharacters');
        return is_int($maxCharacters) && $maxCharacters > 0 ? $maxCharacters : static::DEFAULT_MAX_SITUATION_CHARACTERS;
    }

    /**
     * @param string[] $lines
     * @param string $area
     * @param ChronicleNode[] $newestNodes keyed `<area>|<interval>`
     * @return void
     */
    protected function addDayAndWeekLines(array &$lines, string $area, array $newestNodes): void
    {
        $dayNode = $newestNodes[$area . '|' . ChronicleNode::INTERVAL_DAY] ?? null;
        $weekNode = $newestNodes[$area . '|' . ChronicleNode::INTERVAL_WEEK] ?? null;
        if ($dayNode instanceof ChronicleNode) {
            $line = '- ' . $area . ' ' . $dayNode->describePeriod() . ' #' . $dayNode->id . ': ' . trim((string)($dayNode->headline ?? ''));
            $today = new DateTimeImmutable(ChroniclePeriod::today());
            $daysOld = (int)$today->diff(new DateTimeImmutable($dayNode->periodTo->format('Y-m-d')))->days;
            if ($daysOld > 1) {
                $line .= ' (newest day entry, ' . $daysOld . ' days ago: the days after it are missing)';
            }
            $lines[] = $line;
            foreach (array_slice($dayNode->getAttentionItems(), 0, static::MAX_ATTENTION_ITEMS_PER_AREA) as $attentionItem) {
                $lines[] = '  ! ' . mb_substr(trim($attentionItem), 0, static::MAX_ATTENTION_ITEM_CHARACTERS);
            }
        }
        if ($weekNode instanceof ChronicleNode) {
            $lines[] = '- ' . $area . ' week ' . $weekNode->describePeriod() . ' #' . $weekNode->id . ': ' . trim((string)($weekNode->headline ?? ''));
        }
    }

    protected function getAreasService(): ChronicleAreasService
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        return $chronicleAreasService;
    }
}
