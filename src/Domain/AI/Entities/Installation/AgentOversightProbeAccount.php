<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Installation;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * One probe account of the installation check `oversightAdminTraits`
 * ({@see \DDD\Domain\AI\Services\Installation\AgentOversightAdminTraitsInstallationCheckService}): an account that is
 * never stored, signed in only while the check calls an access hook, which the hook must refuse. The description names
 * it in a finding (`an account with only the role 'admin'`).
 *
 * @phpstan-consistent-constructor
 */
class AgentOversightProbeAccount extends ValueObject
{
    /** @var Account The account the access hook is called with (never stored) */
    public Account $account;

    /** @var string The account in words, as a finding names it (`an account with only the role 'login'`) */
    public string $description = '';

    /**
     * @var bool Whether the account may use the agent and lacks the oversight right: the probe that finds a hook which
     *           admits every agent user (a general agent gate)
     */
    public bool $isAgentUserWithoutOversightRight = false;

    /**
     * @var string|null The one role of a role probe (an account with only that role, judged by
     *                  `AgentOversightAdminTraitsInstallationCheckService::isProbeAccountRefusedByAccessHook()`); null
     *                  for every other probe
     */
    public ?string $probeRoleName = null;

    public static function create(Account $account, string $description, bool $isAgentUserWithoutOversightRight = false, ?string $probeRoleName = null): static
    {
        $agentOversightProbeAccount = new static();
        $agentOversightProbeAccount->account = $account;
        $agentOversightProbeAccount->description = $description;
        $agentOversightProbeAccount->isAgentUserWithoutOversightRight = $isAgentUserWithoutOversightRight;
        $agentOversightProbeAccount->probeRoleName = $probeRoleName;
        return $agentOversightProbeAccount;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->description);
    }
}
