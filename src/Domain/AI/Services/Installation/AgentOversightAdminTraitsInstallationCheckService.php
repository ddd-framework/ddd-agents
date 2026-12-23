<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTrait;
use DDD\Domain\AI\Entities\Installation\AgentOversightAdminTraits;
use DDD\Domain\AI\Entities\Installation\AgentOversightProbeAccount;
use DDD\Domain\AI\Entities\Installation\AgentOversightProbeAccounts;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use DDD\Infrastructure\Libs\Config;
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
 * the application's routes that use such a trait and calls the trait's access hook once per probe account
 * ({@see buildProbeAccountsForOversightCheck()}: an account with only the role `login`, one with only the role `admin`,
 * and the accounts that may use the agent without the oversight right, {@see buildAgentUserProbeAccountsWithoutOversightRight()})
 * — no request, nothing read or written by the check itself:
 *
 * - WARNING when the hook lets a probe account through (also the trait's empty default: then only the firewall's
 *   `access_control` guards the path, which the check cannot see);
 * - WARNING when the hook cannot be called outside a request (it needs a service, a request, a database): the finding
 *   names the trait and the access it needs, for a look by hand;
 * - nothing when every probe account is refused;
 * - one WARNING (subject {@see SUBJECT_UNCOVERED_AGENT_USER_PROBE}) when a trait is mounted and its probes include no
 *   account that may use the agent without the oversight right: a hook behind the general agent gate (every agent
 *   user passes) refuses the role probes and is not found. The package knows no right for "may use the agent" (the
 *   host's hooks decide it); the host names the roles of such an account in {@see SETTING_AGENT_USER_PROBE_ROLE_NAMES}
 *   or overrides {@see buildAgentUserProbeAccountsWithoutOversightRight()}.
 *
 * A host whose oversight role differs (e.g. its admins are its operators) accepts a trait in
 * {@see SETTING_ACCEPTED_OVERSIGHT_ADMIN_TRAITS} of `config/app/AI/installationCheck.php` (its short name or class
 * name: the trait is not probed and reported, like every accepted name of the installation check), and the uncovered
 * case with {@see ACCEPTED_NAME_UNCOVERED_AGENT_USER_PROBE}. Override points: {@see buildOversightAdminTraits()} (the traits, an
 * application's own), {@see findControllerClassNamesOfRoutes()} (where the controllers come from),
 * {@see buildProbeAccountsForOversightCheck()}, {@see buildAgentUserProbeAccountsWithoutOversightRight()},
 * {@see buildProbeAccount()}, {@see isProbeAccountRefusedByAccessHook()} (the role probes),
 * {@see isProbeAccountRefusedByAccessHookOfController()} (every probe), {@see isOversightAdminTraitAccepted()}.
 */
class AgentOversightAdminTraitsInstallationCheckService extends Service implements AgentInstallationCheckInterface
{
    public const string CHECK_NAME = 'oversightAdminTraits';

    /** @var int The id of a probe account (no stored account has it) */
    public const int PROBE_ACCOUNT_ID = -1;

    /**
     * @var string The setting (string[]): the roles of an account that may use the agent and lacks the oversight right
     *             (e.g. `['login', 'agentUser']`); empty = the check builds no such probe account and says so
     */
    public const string SETTING_AGENT_USER_PROBE_ROLE_NAMES = 'AI.installationCheck.oversightAgentUserProbeRoleNames';

    /** @var string The subject of the finding that the probes include no account that may use the agent without the oversight right */
    public const string SUBJECT_UNCOVERED_AGENT_USER_PROBE = 'probe accounts';

    /**
     * @var string The setting (string[]): the accepted findings of the check — trait short names or class names
     *             (`BrowserSessionsControllerTrait`; the trait is not probed or reported) and
     *             {@see ACCEPTED_NAME_UNCOVERED_AGENT_USER_PROBE} (the uncovered case is not reported)
     */
    public const string SETTING_ACCEPTED_OVERSIGHT_ADMIN_TRAITS = 'AI.installationCheck.acceptedOversightAdminTraits';

    /** @var string The accepted name of the finding that the probes include no account that may use the agent without the oversight right */
    public const string ACCEPTED_NAME_UNCOVERED_AGENT_USER_PROBE = 'probeAccounts';

    public function getInstallationCheckName(): string
    {
        return static::CHECK_NAME;
    }

    public function findInstallationFindings(): AgentInstallationFindings
    {
        $agentInstallationFindings = AgentInstallationFindings::newInstance();
        $installedOversightAdminTraits = AgentOversightAdminTraits::newInstance();
        foreach ($this->buildOversightAdminTraits()->getElements() as $agentOversightAdminTrait) {
            if (trait_exists($agentOversightAdminTrait->traitClassName) && !$this->isOversightAdminTraitAccepted($agentOversightAdminTrait)) {
                $installedOversightAdminTraits->add($agentOversightAdminTrait);
            }
        }
        if ($installedOversightAdminTraits->count() === 0) {
            return $agentInstallationFindings;
        }
        $uncoveredTraitShortNames = [];
        foreach ($this->findControllerClassNamesOfRoutes() as $controllerClassName) {
            $traitClassNamesOfController = $this->findTraitClassNamesOfClass($controllerClassName);
            foreach ($installedOversightAdminTraits->getElements() as $agentOversightAdminTrait) {
                if (!in_array($agentOversightAdminTrait->traitClassName, $traitClassNamesOfController, true)) {
                    continue;
                }
                $agentOversightProbeAccounts = $this->buildProbeAccountsForOversightCheck($agentOversightAdminTrait);
                if (!$agentOversightProbeAccounts->hasAgentUserWithoutOversightRight()) {
                    $uncoveredTraitShortNames[$agentOversightAdminTrait->getTraitShortName()] = $agentOversightAdminTrait->getTraitShortName();
                }
                $this->addFindingsOfMountedTrait($agentInstallationFindings, $controllerClassName, $agentOversightAdminTrait);
            }
        }
        if ($uncoveredTraitShortNames !== [] && !in_array(static::ACCEPTED_NAME_UNCOVERED_AGENT_USER_PROBE, $this->readAcceptedOversightAdminTraitNames(), true)) {
            $agentInstallationFindings->addFinding(
                static::CHECK_NAME,
                AgentInstallationFinding::SEVERITY_WARNING,
                static::SUBJECT_UNCOVERED_AGENT_USER_PROBE,
                'The probes did not include an account that may use the agent without the oversight right (mounted: '
                . implode(', ', array_values($uncoveredTraitShortNames))
                . '): an access hook that admits every agent user (the general agent gate) is not found by this check.',
                'Name the roles of such an account in ' . static::SETTING_AGENT_USER_PROBE_ROLE_NAMES
                . " of config/app/AI/installationCheck.php (e.g. ['login', '<the agent role>']), or override "
                . 'buildAgentUserProbeAccountsWithoutOversightRight() of ' . self::class . ' in a same-path subclass; a host that checks these hooks '
                . "otherwise lists '" . static::ACCEPTED_NAME_UNCOVERED_AGENT_USER_PROBE . "' in acceptedOversightAdminTraits of config/app/AI/installationCheck.php."
            );
        }
        return $agentInstallationFindings;
    }

    /**
     * The probe accounts the access hook of `$agentOversightAdminTrait` must refuse, in the order they are tried: one
     * per role of {@see AgentOversightAdminTrait::$refusedProbeRoleNames} (an account with only that role), then
     * {@see buildAgentUserProbeAccountsWithoutOversightRight()}. Override point (call the parent and add to the set).
     */
    protected function buildProbeAccountsForOversightCheck(AgentOversightAdminTrait $agentOversightAdminTrait): AgentOversightProbeAccounts
    {
        $agentOversightProbeAccounts = AgentOversightProbeAccounts::newInstance();
        foreach ($agentOversightAdminTrait->refusedProbeRoleNames as $probeRoleName) {
            $agentOversightProbeAccount = AgentOversightProbeAccount::create(
                $this->buildProbeAccount($probeRoleName),
                "an account with only the role '$probeRoleName'",
                false,
                $probeRoleName
            );
            $agentOversightProbeAccounts->add($agentOversightProbeAccount);
        }
        foreach ($this->buildAgentUserProbeAccountsWithoutOversightRight()->getElements() as $agentOversightProbeAccount) {
            $agentOversightProbeAccounts->add($agentOversightProbeAccount);
        }
        return $agentOversightProbeAccounts;
    }

    /**
     * The probe accounts that may use the agent and lack the oversight right ({@see AgentOversightProbeAccount::$isAgentUserWithoutOversightRight}).
     * The package declares no right for using the agent (the host's hooks decide it), so the default builds one only
     * from the setting {@see SETTING_AGENT_USER_PROBE_ROLE_NAMES} (an account with exactly those roles); without it the
     * set is empty and the check reports the uncovered case. Override point: a host whose agent use is a right of its
     * own (not a role) builds such an account here.
     */
    protected function buildAgentUserProbeAccountsWithoutOversightRight(): AgentOversightProbeAccounts
    {
        $agentOversightProbeAccounts = AgentOversightProbeAccounts::newInstance();
        $configuredRoleNames = Config::getSetting(static::SETTING_AGENT_USER_PROBE_ROLE_NAMES);
        $roleNames = is_array($configuredRoleNames)
            ? array_values(array_unique(array_filter($configuredRoleNames, static fn (mixed $roleName): bool => is_string($roleName) && $roleName !== '')))
            : [];
        if ($roleNames === []) {
            return $agentOversightProbeAccounts;
        }
        $agentOversightProbeAccount = AgentOversightProbeAccount::create(
            $this->buildProbeAccountWithRoles($roleNames),
            "an account that may use the agent without the oversight right (the roles '" . implode("', '", $roleNames) . "')",
            true
        );
        $agentOversightProbeAccounts->add($agentOversightProbeAccount);
        return $agentOversightProbeAccounts;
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
            [Role::LOGIN, Role::ADMIN]
        );
        $agentOversightAdminTraits->add($agentOversightAdminTrait);
        $agentOversightAdminTrait = AgentOversightAdminTrait::create(
            'DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait',
            'throwForbiddenUnlessAgentEvalsAllowed',
            'the oversight role: the eval runs and cases of every account',
            [Role::LOGIN, Role::ADMIN]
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

    /**
     * The findings of one controller that mounts an oversight trait (see the class), with the probe accounts of
     * {@see buildProbeAccountsForOversightCheck()}.
     */
    protected function addFindingsOfMountedTrait(
        AgentInstallationFindings $agentInstallationFindings,
        string $controllerClassName,
        AgentOversightAdminTrait $agentOversightAdminTrait
    ): void {
        $this->addFindingsOfMountedTraitForProbeAccounts(
            $agentInstallationFindings,
            $controllerClassName,
            $agentOversightAdminTrait,
            $this->buildProbeAccountsForOversightCheck($agentOversightAdminTrait)
        );
    }

    /**
     * The findings of one controller that mounts an oversight trait, probed with `$agentOversightProbeAccounts` in their
     * order: the first account the hook lets through, or the first hook call that cannot be judged, is the one finding.
     * A role probe ({@see AgentOversightProbeAccount::$probeRoleName}) is judged by {@see isProbeAccountRefusedByAccessHook()},
     * every other probe by {@see isProbeAccountRefusedByAccessHookOfController()}.
     */
    protected function addFindingsOfMountedTraitForProbeAccounts(
        AgentInstallationFindings $agentInstallationFindings,
        string $controllerClassName,
        AgentOversightAdminTrait $agentOversightAdminTrait,
        AgentOversightProbeAccounts $agentOversightProbeAccounts
    ): void {
        $subject = $controllerClassName . ' (' . $agentOversightAdminTrait->getTraitShortName() . ')';
        $hookIsTheTraitsOwn = $this->isMethodDeclaredByTrait($controllerClassName, $agentOversightAdminTrait);
        $acceptHint = "list '{$agentOversightAdminTrait->getTraitShortName()}' in acceptedOversightAdminTraits of config/app/AI/installationCheck.php.";
        foreach ($agentOversightProbeAccounts->getElements() as $agentOversightProbeAccount) {
            try {
                $isProbeAccountRefused = $agentOversightProbeAccount->probeRoleName !== null
                    ? $this->isProbeAccountRefusedByAccessHook($controllerClassName, $agentOversightAdminTrait->accessHookMethodName, $agentOversightProbeAccount->probeRoleName)
                    : $this->isProbeAccountRefusedByAccessHookOfController($controllerClassName, $agentOversightAdminTrait->accessHookMethodName, $agentOversightProbeAccount->account);
            } catch (Throwable $throwable) {
                $agentInstallationFindings->addFinding(
                    static::CHECK_NAME,
                    AgentInstallationFinding::SEVERITY_WARNING,
                    $subject,
                    "The controller mounts {$agentOversightAdminTrait->getTraitShortName()}, which needs {$agentOversightAdminTrait->requiredAccess}; "
                    . "whether its access hook {$agentOversightAdminTrait->accessHookMethodName}() refuses other accounts could not be determined ("
                    . get_class($throwable) . ').',
                    'Check by hand that the hook (and the firewall\'s access_control of the path) admits only that access, then ' . $acceptHint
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
                . "{$agentOversightAdminTrait->accessHookMethodName}() lets {$agentOversightProbeAccount->description} through"
                . ($hookIsTheTraitsOwn ? ' (the trait\'s empty default: only the firewall\'s access_control guards the path).' : '.'),
                "Override {$agentOversightAdminTrait->accessHookMethodName}() in the controller and throw a ForbiddenException for every account without that access; "
                . 'a path that access_control already restricts to it (or a host whose oversight role differs): ' . $acceptHint
            );
            return;
        }
    }

    /**
     * Whether the access hook refuses a probe account with the one role `$probeRoleName` ({@see buildProbeAccount()}):
     * true when it throws a refusal (403 or 401), false when it returns. Judges the role probes; override point.
     *
     * @throws Throwable any other throwable of the hook (it cannot be judged outside a request)
     */
    protected function isProbeAccountRefusedByAccessHook(string $controllerClassName, string $accessHookMethodName, string $probeRoleName): bool
    {
        return $this->isProbeAccountRefusedByAccessHookOfController($controllerClassName, $accessHookMethodName, $this->buildProbeAccount($probeRoleName));
    }

    /**
     * Whether the access hook refuses `$probeAccount` (signed in only for the call): true when it throws a refusal (403
     * or 401), false when it returns. The signed-in account is put back.
     *
     * @throws Throwable any other throwable of the hook (it cannot be judged outside a request)
     */
    protected function isProbeAccountRefusedByAccessHookOfController(string $controllerClassName, string $accessHookMethodName, Account $probeAccount): bool
    {
        $controller = (new ReflectionClass($controllerClassName))->newInstanceWithoutConstructor();
        $accessHookMethod = new ReflectionMethod($controllerClassName, $accessHookMethodName);
        $authService = AuthService::instance();
        $accountBefore = $authService->getAccount();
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
        return $this->buildProbeAccountWithRoles([$roleName]);
    }

    /**
     * A probe account (never stored) with exactly the roles `$roleNames`. Override point.
     *
     * @param string[] $roleNames
     */
    protected function buildProbeAccountWithRoles(array $roleNames): Account
    {
        $roles = Roles::newInstance();
        foreach ($roleNames as $roleName) {
            $role = Role::newInstance();
            $role->setName($roleName);
            $roles->add($role);
        }
        $account = Account::newInstance();
        $account->id = static::PROBE_ACCOUNT_ID;
        $account->roles = $roles;
        return $account;
    }

    /**
     * Whether the host accepts the findings of `$agentOversightAdminTrait`: its short name or its class name is listed
     * in {@see SETTING_ACCEPTED_OVERSIGHT_ADMIN_TRAITS}. Override point.
     */
    protected function isOversightAdminTraitAccepted(AgentOversightAdminTrait $agentOversightAdminTrait): bool
    {
        $acceptedNames = $this->readAcceptedOversightAdminTraitNames();
        return in_array($agentOversightAdminTrait->getTraitShortName(), $acceptedNames, true)
            || in_array(ltrim($agentOversightAdminTrait->traitClassName, '\\'), $acceptedNames, true);
    }

    /**
     * The names of {@see SETTING_ACCEPTED_OVERSIGHT_ADMIN_TRAITS} (class names without a leading backslash); [] when unset.
     *
     * @return string[]
     */
    protected function readAcceptedOversightAdminTraitNames(): array
    {
        $configuredNames = Config::getSetting(static::SETTING_ACCEPTED_OVERSIGHT_ADMIN_TRAITS);
        if (!is_array($configuredNames)) {
            return [];
        }
        $acceptedNames = [];
        foreach ($configuredNames as $configuredName) {
            if (is_string($configuredName) && $configuredName !== '') {
                $acceptedNames[] = ltrim($configuredName, '\\');
            }
        }
        return $acceptedNames;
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
