<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleArea;
use DDD\Domain\AI\Entities\Chronicles\ChronicleAreas;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Interfaces\ChronicleAreaInterface;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The areas of the agent's chronicle: the host's area sources ({@see ChronicleAreaInterface}, registered by their tag)
 * and the overall entry across them ({@see ChronicleNode::AREA_OVERALL}, unless `AI.chronicle.overallEntry` is false).
 * Without an area source the chronicle is off ({@see isChronicleActive()}): nothing reads or writes its table.
 *
 * Who reads which area: {@see AgentAccountRightsService::isAccountReaderOfChronicleArea()} per area.
 */
class ChronicleAreasService extends Service
{
    /** @var string What the overall entry covers */
    public const string OVERALL_AREA_DESCRIPTION = 'The story of the period across every area, written from their entries; read it first.';

    /** @var iterable<ChronicleAreaInterface> The tagged area sources, resolved lazily on each iteration */
    protected iterable $chronicleAreaSources = [];

    /**
     * @param iterable<ChronicleAreaInterface> $chronicleAreaSources
     * @return void
     */
    #[Required]
    public function setChronicleAreaSources(
        #[AutowireIterator(ChronicleAreaInterface::TAG)]
        iterable $chronicleAreaSources
    ): void {
        $this->chronicleAreaSources = $chronicleAreaSources;
    }

    /**
     * @return ChronicleAreaInterface[] The host's area sources with a valid name, in registration order (the write order)
     */
    public function getAreaSources(): array
    {
        $areaSources = [];
        foreach ($this->chronicleAreaSources as $chronicleAreaSource) {
            if (!$chronicleAreaSource instanceof ChronicleAreaInterface) {
                continue;
            }
            $areaName = $chronicleAreaSource->getAreaName();
            if (!static::isValidAreaSourceName($areaName) || isset($areaSources[$areaName])) {
                continue;
            }
            $areaSources[$areaName] = $chronicleAreaSource;
        }
        return array_values($areaSources);
    }

    /**
     * @param string $areaName
     * @return bool Whether a host area may carry the name: upper case letters, digits and `_`, at most
     *     {@see ChronicleNode::AREA_MAX_LENGTH} characters, never {@see ChronicleNode::AREA_OVERALL}
     */
    public static function isValidAreaSourceName(string $areaName): bool
    {
        return $areaName !== ChronicleNode::AREA_OVERALL
            && strlen($areaName) <= ChronicleNode::AREA_MAX_LENGTH
            && preg_match('/^[A-Z][A-Z0-9_]*$/', $areaName) === 1;
    }

    /**
     * @param string $areaName
     * @return ChronicleAreaInterface|null The source of a host area; null for OVERALL and an unknown name
     */
    public function findAreaSource(string $areaName): ?ChronicleAreaInterface
    {
        foreach ($this->getAreaSources() as $chronicleAreaSource) {
            if ($chronicleAreaSource->getAreaName() === $areaName) {
                return $chronicleAreaSource;
            }
        }
        return null;
    }

    /**
     * @return bool Whether the chronicle runs: at least one area source is registered
     */
    public function isChronicleActive(): bool
    {
        return $this->getAreaSources() !== [];
    }

    /**
     * @return bool Whether the overall entry is written (`AI.chronicle.overallEntry`, default true)
     */
    public function isOverallEntryWritten(): bool
    {
        return Config::getSetting('AI.chronicle.overallEntry') !== false;
    }

    /**
     * @return ChronicleAreas Every area in write order: the host's, then OVERALL when it is written; empty without a source
     */
    public function getAreasInWriteOrder(): ChronicleAreas
    {
        $chronicleAreas = new ChronicleAreas();
        foreach ($this->getAreaSources() as $chronicleAreaSource) {
            $chronicleArea = ChronicleArea::create($chronicleAreaSource->getAreaName(), $chronicleAreaSource->getAreaDescription());
            $chronicleAreas->add($chronicleArea);
        }
        if ($chronicleAreas->count() > 0 && $this->isOverallEntryWritten()) {
            $overallArea = ChronicleArea::create(ChronicleNode::AREA_OVERALL, static::OVERALL_AREA_DESCRIPTION);
            $chronicleAreas->add($overallArea);
        }
        return $chronicleAreas;
    }

    /**
     * @return string[] The names of {@see getAreasInWriteOrder()}
     */
    public function getAreaNamesInWriteOrder(): array
    {
        return $this->getAreasInWriteOrder()->getNames();
    }

    /**
     * @param Account|null $account
     * @return ChronicleAreas The areas the account reads, OVERALL first, then the host's in write order
     */
    public function findReadableAreasOfAccount(?Account $account): ChronicleAreas
    {
        $readableAreas = new ChronicleAreas();
        if (!$account instanceof Account) {
            return $readableAreas;
        }
        $agentAccountRightsService = $this->getAgentAccountRightsService();
        $writeOrderAreas = $this->getAreasInWriteOrder()->getElements();
        foreach ($writeOrderAreas as $chronicleArea) {
            if ($chronicleArea->name === ChronicleNode::AREA_OVERALL && $agentAccountRightsService->isAccountReaderOfChronicleArea($account, $chronicleArea->name)) {
                $readableAreas->add($chronicleArea);
            }
        }
        foreach ($writeOrderAreas as $chronicleArea) {
            if ($chronicleArea->name !== ChronicleNode::AREA_OVERALL && $agentAccountRightsService->isAccountReaderOfChronicleArea($account, $chronicleArea->name)) {
                $readableAreas->add($chronicleArea);
            }
        }
        return $readableAreas;
    }

    /**
     * @param Account|null $account
     * @return string[] The names of {@see findReadableAreasOfAccount()}
     */
    public function findReadableAreaNamesOfAccount(?Account $account): array
    {
        return $this->findReadableAreasOfAccount($account)->getNames();
    }

    protected function getAgentAccountRightsService(): AgentAccountRightsService
    {
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService;
    }
}
