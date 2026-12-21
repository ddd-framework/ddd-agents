<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Interfaces\ChronicleAreaInterface;

/** An area source of a test: a fixed name and description, one section with one number, one record and one candidate. */
class ChronicleAreaSourceDouble implements ChronicleAreaInterface
{
    /** @var ChroniclePeriod[] The periods the writer asked for */
    public array $askedPeriods = [];

    public function __construct(public string $areaName, public string $areaDescription = 'Orders and their deliveries.')
    {
    }

    public function getAreaName(): string
    {
        return $this->areaName;
    }

    public function getAreaDescription(): string
    {
        return $this->areaDescription;
    }

    public function composeFactSheet(ChronicleFactSheet $chronicleFactSheet, ChroniclePeriod $chroniclePeriod): void
    {
        $this->askedPeriods[] = $chroniclePeriod;
        $chronicleFactSheet->addFactWithLine('Orders', 'orders', 'orders placed', 14);
        $chronicleFactSheet->references->addReference('ORDER', 812, 'Order 812');
        $chronicleFactSheet->addAttentionCandidate('order #812 was refunded twice');
    }
}
