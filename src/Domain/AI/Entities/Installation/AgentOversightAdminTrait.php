<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Installation;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * An admin endpoint trait whose routes read or act across every account (sandboxes, browser sessions, the quality view,
 * the eval runs): the documented access it needs, the access hook every route calls first, and the roles of the probe
 * accounts the hook must refuse. `app:agent:check-installation` reports a controller that mounts it and lets such a
 * probe account through ({@see \DDD\Domain\AI\Services\Installation\AgentOversightAdminTraitsInstallationCheckService}).
 *
 * @phpstan-consistent-constructor
 */
class AgentOversightAdminTrait extends ValueObject
{
    /** @var string The trait (with namespace); a package that is not installed leaves it out of the check */
    public string $traitClassName = '';

    /** @var string The protected access hook every route of the trait calls first (it throws to refuse) */
    public string $accessHookMethodName = '';

    /** @var string The access the trait needs, in words (`a superadmin only: the sandboxes of every account`) */
    public string $requiredAccess = '';

    /** @var string[] The roles of the probe accounts the hook must refuse (one probe account per role) */
    public array $refusedProbeRoleNames = [];

    /**
     * @param string[] $refusedProbeRoleNames
     */
    public static function create(string $traitClassName, string $accessHookMethodName, string $requiredAccess, array $refusedProbeRoleNames): static
    {
        $agentOversightAdminTrait = new static();
        $agentOversightAdminTrait->traitClassName = ltrim($traitClassName, '\\');
        $agentOversightAdminTrait->accessHookMethodName = $accessHookMethodName;
        $agentOversightAdminTrait->requiredAccess = $requiredAccess;
        $agentOversightAdminTrait->refusedProbeRoleNames = array_values(array_unique(array_map('strval', $refusedProbeRoleNames)));
        return $agentOversightAdminTrait;
    }

    /** The trait's short name (`SandboxesControllerTrait`) */
    public function getTraitShortName(): string
    {
        $namespaceSeparatorPosition = strrpos($this->traitClassName, '\\');
        return $namespaceSeparatorPosition === false ? $this->traitClassName : substr($this->traitClassName, $namespaceSeparatorPosition + 1);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->traitClassName);
    }
}
