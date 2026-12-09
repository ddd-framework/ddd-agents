<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One closing block the owner used in sent mails, found in code (never written by the model): its lines exactly as
 * sent, how often and when, and how it differs from the proposed variant. Since 0.41.0.
 */
class AgentConnectionMailSignatureVariant extends ValueObject
{
    /** @var string[] The lines as the newest mail carrying it has them (the owner's own words) */
    public array $lines = [];

    /** @var bool The variant the derivation proposes: the newest one used at least twice, else the newest */
    public bool $isProposed = false;

    public AgentConnectionMailSignatureEvidence $evidence;

    /** @var string[] Lines this variant has and the proposed one lacks, each starting with `+ `, and the reverse with `- ` */
    public array $differencesToProposed = [];

    public function __construct()
    {
        $this->evidence = new AgentConnectionMailSignatureEvidence();
        parent::__construct();
    }

    public function getText(): string
    {
        return implode("\n", $this->lines);
    }
}
