<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTrait;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTraits;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;

/**
 * Installation check `oversightAdminTraits`: the admin endpoint traits that read or act across every account — the
 * sandboxes (`SandboxesControllerTrait` of the sandbox package), the browser sessions (`BrowserSessionsControllerTrait`
 * of the browser package), the quality view ({@see \DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait}) and the
 * eval runs ({@see \DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait}) — are documented for the operators only.
 * A host that mounts one behind its general agent gate opens it to every agent user. The check finds the controllers of
 * the application's routes that use such a trait and calls the trait's access hook once per probe account (an account
 * with only the role `login`, for the operator traits also one with the role `admin`) — no request, nothing read or
 * written by the check itself:
 *
 * - WARNING when the hook lets a probe account through (also the trait's empty default: then only the firewall's
 *   `access_control` guards the path, which the check cannot see);
 * - WARNING when the hook cannot be called outside a request (it needs a service, a request, a database): the finding
 *   names the trait and the access it needs, for a look by hand;
 * - nothing when every probe account is refused.
 *
 * A host whose oversight role differs (e.g. its admins are its operators) accepts the finding in
 * `config/app/AI/installationCheck.php`. Override points: {@see buildOversightAdminTraits()} (the traits, an
 * application's own), {@see findControllerClassNamesOfRoutes()} (where the controllers come from),
 * {@see buildProbeAccount()}.
 */
class AgentOversightAdminTraitsInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'oversightAdminTraits';

    /** @var int The id of a probe account (no stored account has it) */
    public const int PROBE_ACCOUNT_ID = -1;

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        $installedOversightAdminTraits = AgentOversightAdminTraits::newInstance();
        foreach ($this->buildOversightAdminTraits()->getElements() as $agentOversightAdminTrait) {
            if (trait_exists($agentOversightAdminTrait->traitClassName)) {
                $installedOversightAdminTraits->add($agentOversightAdminTrait);
            }
        }
        if ($installedOversightAdminTraits->count() === 0) {
            return $agentInstallationFindings;
        }
        foreach ($this->findControllerClassNamesOfRoutes() as $controllerClassName) {
            $traitClassNamesOfController = $this->findTraitClassNamesOfClass($controllerClassName);
            foreach ($installedOversightAdminTraits->getElements() as $agentOversightAdminTrait) {
                if (in_array($agentOversightAdminTrait->traitClassName, $traitClassNamesOfController, true)) {
                    $this->addFindingsOfMountedTrait($agentInstallationFindings, $controllerClassName, $agentOversightAdminTrait);
                }
            }
        }
        return $agentInstallationFindings;
    }

    /**
     * The traits the check looks for. Override point: an application adds its own oversight traits (call the parent
     * and add to the set).
     */
    protected function buildOversightAdminTraits(): AgentOversightAdminTraits
    {
        $operatorAccess = 'the operators only (a superadmin): it reads or acts across every account';
        $agentOversightAdminTraits = AgentOversightAdminTraits::newInstance();
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(
            'DDD\Presentation\Api\Admin\Sandbox\SandboxesControllerTrait',
            'throwForbiddenUnlessSandboxesAccessAllowed',
            $operatorAccess . ' (the sandboxes and workspaces of every account)',
            [Role::LOGIN, Role::ADMIN]
        );
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(
            'DDD\Presentation\Api\Admin\Browser\BrowserSessionsControllerTrait',
            'throwForbiddenUnlessBrowserAccessAllowed',
            $operatorAccess . ' (the browser sessions of every account)',
            [Role::LOGIN, Role::ADMIN]
        );
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(
            'DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait',
            'throwForbiddenUnlessAgentQualityAllowed',
            'the oversight role: the quality figures and failures of every account\'s conversations',
            [Role::LOGIN]
        );
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(
            'DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait',
            'throwForbiddenUnlessAgentEvalsAllowed',
            'the oversight role: the eval runs and cases of every account',
            [Role::LOGIN]
        );
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        return $agentOversightAdminTraits;
    }

    /**
     * The controller classes of the application's routes (`_controller` of every route of the router), each once;
     * empty when the router or its routes cannot be read (outside a kernel, a kernel without routes). Override point.
     *
     * @return string[]
     */
    protected function findControllerClassNamesOfRoutes(): array
    {
        try {
            $router = DDDService::instance()->getService('router');
        } catch (Throwable) {
            return [];
        }
        if (!$router instanceof RouterInterface) {
            return [];
        }
        try {
            $routes = $router->getRouteCollection()->all();
        } catch (Throwable) {
            return [];
        }
        $controllerClassNames = [];
        foreach ($routes as $route) {
            $controller = $route->getDefault('_controller');
            $controllerClassName = is_string($controller) ? explode('::', $controller, 2)[0] : (is_array($controller) && is_string($controller[0] ?? null) ? $controller[0] : null);
            if ($controllerClassName !== null && $controllerClassName !== '' && class_exists($controllerClassName)) {
                $controllerClassNames[$controllerClassName] = $controllerClassName;
            }
        }
        return array_values($controllerClassNames);
    }

    /**
     * Every trait a class uses: its own, its parents', and the traits those traits use.
     *
     * @return string[]
     */
    protected function findTraitClassNamesOfClass(string $className): array
    {
        $traitClassNames = [];
        $classNamesToRead = [$className, ...array_values(class_parents($className) ?: [])];
        while ($classNamesToRead !== []) {
            $classNameToRead = array_shift($classNamesToRead);
            foreach (class_uses($classNameToRead) ?: [] as $traitClassName) {
                if (!isset($traitClassNames[$traitClassName])) {
                    $traitClassNames[$traitClassName] = $traitClassName;
                    $classNamesToRead[] = $traitClassName;
                }
            }
        }
        return array_values($traitClassNames);
    }

    /** The findings of one controller that mounts an oversight trait (see the class). */
    protected function addFindingsOfMountedTrait(
        AgentInstallationFindings $agentInstallationFindings,
        string $controllerClassName,
        AgentOversightAdminTrait $agentOversightAdminTrait
    ): void {
        $subject = $controllerClassName . ' (' . $agentOversightAdminTrait->getTraitShortName() . ')';
        $hookIsTheTraitsOwn = $this->isMethodDeclaredByTrait($controllerClassName, $agentOversightAdminTrait);
        foreach ($agentOversightAdminTrait->refusedProbeRoleNames as $probeRoleName) {
            try {
                $isProbeAccountRefused = $this->isProbeAccountRefusedByAccessHook($controllerClassName, $agentOversightAdminTrait->accessHookMethodName, $probeRoleName);
            } catch (Throwable $throwable) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    $subject,
                    "The controller mounts {$agentOversightAdminTrait->getTraitShortName()}, which needs {$agentOversightAdminTrait->requiredAccess}; "
                    . "whether its access hook {$agentOversightAdminTrait->accessHookMethodName}() refuses other accounts could not be determined ("
                    . get_class($throwable) . ').',
                    'Check by hand that the hook (and the firewall\'s access_control of the path) admits only that access, then accept the finding in config/app/AI/installationCheck.php.'
                );
                return;
            }
            if ($isProbeAccountRefused) {
                continue;
            }
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                $subject,
                "The controller mounts {$agentOversightAdminTrait->getTraitShortName()}, which needs {$agentOversightAdminTrait->requiredAccess}, but its access hook "
                . "{$agentOversightAdminTrait->accessHookMethodName}() lets an account with only the role '$probeRoleName' through"
                . ($hookIsTheTraitsOwn ? ' (the trait\'s empty default: only the firewall\'s access_control guards the path).' : '.'),
                "Override {$agentOversightAdminTrait->accessHookMethodName}() in the controller and throw a ForbiddenException for every account without that access; "
                . 'a path that access_control already restricts to it: accept the finding in config/app/AI/installationCheck.php.'
            );
            return;
        }
    }

    /**
     * Whether the access hook refuses a probe account with the one role `$probeRoleName`: true when it throws a refusal
     * (403 or 401), false when it returns.
     *
     * @throws Throwable any other throwable of the hook (it cannot be judged outside a request)
     */
    protected function isProbeAccountRefusedByAccessHook(string $controllerClassName, string $accessHookMethodName, string $probeRoleName): bool
    {
        $controller = (new ReflectionClass($controllerClassName))->newInstanceWithoutConstructor();
        $accessHookMethod = new ReflectionMethod($controllerClassName, $accessHookMethodName);
        $authService = AuthService::instance();
        $accountBefore = $authService->getAccount();
        $probeAccount = $this->buildProbeAccount($probeRoleName);
        $authService->setAccount($probeAccount);
        try {
            $accessHookMethod->invoke($controller);
            return false;
        } catch (ForbiddenException|UnauthorizedException|AccessDeniedException|AccessDeniedHttpException) {
            return true;
        } finally {
            $authService->setAccount($accountBefore);
        }
    }

    /** A probe account (never stored) with the one role `$roleName`. Override point. */
    protected function buildProbeAccount(string $roleName): Account
    {
        $role = Role::newInstance();
        $role->setName($roleName);
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = static::PROBE_ACCOUNT_ID;
        $account->roles = $roles;
        return $account;
    }

    /** Whether the controller's access hook is still the one the trait declares (not overridden) */
    protected function isMethodDeclaredByTrait(string $controllerClassName, AgentOversightAdminTrait $agentOversightAdminTrait): bool
    {
        try {
            $controllerMethod = new ReflectionMethod($controllerClassName, $agentOversightAdminTrait->accessHookMethodName);
            $traitMethod = new ReflectionMethod($agentOversightAdminTrait->traitClassName, $agentOversightAdminTrait->accessHookMethodName);
        } catch (Throwable) {
            return false;
        }
        return $controllerMethod->getFileName() === $traitMethod->getFileName() && $controllerMethod->getStartLine() === $traitMethod->getStartLine();
    }
}
