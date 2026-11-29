<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The tools of one skill in both forms ({@see \DDD\Symfony\Commands\Agents\SkillTokenMapCommand::buildSignatureCost()}).
 *
 * @phpstan-consistent-constructor
 */
class AISkillSignatureCost extends ValueObject
{
    /** @var string The skill */
    public string $skill = '';

    /** @var AISkillToolSignatureCosts Its tools */
    public AISkillToolSignatureCosts $tools;

    /** @var int Tokens of the native wire schemas */
    public int $nativeTokens = 0;

    /** @var int Tokens of the callTool signatures */
    public int $signatureTokens = 0;

    public function __construct()
    {
        parent::__construct();
        $this->tools = new AISkillToolSignatureCosts();
    }
}
