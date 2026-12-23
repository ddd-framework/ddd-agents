<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpaces;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentCostPerBucketByOrigin;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentBudgetMetersService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelSpacesService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentBudgetsGetResponseDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentControlPanelStatisticsGetRequestDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentControlPanelStatisticsGetResponseDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentRuntimeSettingsGetResponseDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentRuntimeSettingsPostRequestDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentSpacesGetRequestDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentSpacesGetResponseDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentToolResponseSamplesGetRequestDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentToolResponseSamplesGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The control panel endpoints of an admin API: the statistics of a range (usage, conversations, active accounts,
 * tools, the costliest conversations, scheduled runs, error rate), the largest responses of one tool, the runtime
 * settings of the environment (read and store), the agent spaces of a period and the budget meters. An application
 * mounts them with one controller of its own, which sets the path prefix, the tag and the access:
 *
 *     #[Route('/ai/agentControlPanel')]
 *     #[Tag(group: 'AI', name: 'AgentControlPanel', description: 'Statistics, settings and budgets of the agent')]
 *     class AdminAgentControlPanelController extends AdminController
 *     {
 *         use AdminAgentControlPanelTrait;
 *
 *         protected function throwForbiddenUnlessAgentControlPanelAllowed(): void { … the oversight role … }
 *         protected function findAIUsagePerBucket(DateTime $from, DateTime $to, string $granularity): AgentAIUsagePerBucket { … the usage log … }
 *     }
 *
 * ACCESS. Every route calls {@see self::throwForbiddenUnlessAgentControlPanelAllowed()} first, which refuses by
 * default: the figures are fleet-wide. Storing settings passes
 * {@see self::throwForbiddenUnlessAgentRuntimeSettingsChangeAllowed()} as well.
 *
 * WHOSE CONVERSATIONS. Statistics, spaces and budgets count one population
 * ({@see AgentConversationPopulation}): the conversations of the environment of the process, evaluation runs left
 * out. The quality reads and the inspection count the same one.
 *
 * WHAT THE APPLICATION ADDS. The package reads its own tables. The AI usage per bucket
 * ({@see self::findAIUsagePerBucket()}), the cost by origin from a usage log
 * ({@see self::findAICostPerBucketByOrigin()}), the name, kind, owner and time zone of a space
 * ({@see self::describeAgentSpace()}, {@see self::findKindOfAgentSpace()}, {@see self::describeOwnerOfAgentSpace()},
 * {@see self::findTimezoneOfAgentSpace()}), the budget caps or the whole spend ({@see self::findAgentBudgets()}), the
 * names of the accounts with a meter ({@see self::findBudgetAccountLabels()}), the name of the environment in words
 * ({@see self::describeAgentRuntimeEnvironment()}) and the retention of stored request payloads
 * ({@see self::findRequestSnapshotRetentionDays()}) come from the application; each hook has an empty default, and
 * the panel shows that part empty.
 *
 * ONE COST SOURCE. An application whose statistics take their cost from a usage log
 * ({@see AgentAIUsagePerBucket::$isFromUsageLog}) supplies the spend of its budget meters from the same log
 * ({@see AgentBudgetMeters::$isSpendOfTheApplication}); without a usage log both come from the message rows of the
 * population.
 *
 * SHORT-LIVED CACHE. The assembled statistics, spaces and budgets are served from the cache for
 * {@see self::findAgentControlPanelCacheSeconds()} seconds per range and options
 * ({@see AgentAdminReadCacheService}); the list of spaces also per signed-in account, because it is labelled under
 * that account's rights; the statistics also per reader partition
 * ({@see self::buildAgentControlPanelStatisticsReaderPartitionKey()}: one entry shared by the readers of all agent
 * rows, else one per account), because the costliest conversations show another account's title, account and space
 * only to a reader who may see them ({@see AgentControlPanelStatisticsService::isReaderOfOtherAccountsConversationDetails()}).
 * A host whose `isAccountReaderOfAllAgentRows()` is wide (true for every agent user) must override that hook with its
 * oversight right, otherwise every agent user sees other accounts' titles again.
 *
 * RUNTIME SETTINGS. They act on conversations created after the change, in the current environment; a running
 * conversation keeps what it was created with. Another process sees a change within
 * {@see AgentRuntimeSettingsService::SETTINGS_CACHE_SECONDS} seconds.
 */
trait AdminAgentControlPanelTrait
{
    /**
     * The statistics of one range.
     *
     * @param AdminAgentControlPanelStatisticsGetRequestDto $requestDto
     * @return AdminAgentControlPanelStatisticsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/statistics')]
    #[Summary('AgentControlPanel Statistics')]
    public function getAgentControlPanelStatistics(AdminAgentControlPanelStatisticsGetRequestDto $requestDto): AdminAgentControlPanelStatisticsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to);
        $agentConversationPopulation = AgentConversationPopulation::ofCurrentEnvironment();
        $responseDto = new AdminAgentControlPanelStatisticsGetResponseDto();
        $cacheKey = AgentAdminReadCacheService::buildCacheKey('controlPanel.statistics', [
            'from' => $agentControlPanelRange->fromDay->format('Y-m-d'),
            'to' => $agentControlPanelRange->toDay->format('Y-m-d'),
            'granularity' => $requestDto->granularity,
            'excludeTestUsers' => $requestDto->excludeTestUsers,
            'topConversationsOrderBy' => $requestDto->topConversationsOrderBy,
            'population' => $agentConversationPopulation->buildCacheKeyPart(),
            'reader' => $this->buildAgentControlPanelStatisticsReaderPartitionKey(),
        ]);
        $cachedStatistics = $this->readAgentControlPanelCache($cacheKey);
        if ($cachedStatistics instanceof AgentControlPanelStatistics) {
            $responseDto->statistics = $cachedStatistics;
            return $responseDto;
        }
        $aiUsagePerBucket = $this->findAIUsagePerBucket($agentControlPanelRange->from, $agentControlPanelRange->to, $requestDto->granularity);
        $precedingRange = $agentControlPanelRange->buildPrecedingRange();
        $responseDto->statistics = $this->getAgentControlPanelStatisticsServiceOfEndpoints()->buildStatistics(
            $agentControlPanelRange,
            $requestDto->granularity,
            $requestDto->excludeTestUsers,
            $aiUsagePerBucket,
            $this->findAICostPerBucketByOrigin($agentControlPanelRange->from, $agentControlPanelRange->to, $requestDto->granularity),
            $requestDto->topConversationsOrderBy,
            $agentConversationPopulation,
            // the cost of the range before comes from the same source as the cost of the range
            $aiUsagePerBucket->isSuppliedByTheApplication()
                ? $this->findAIUsagePerBucket($precedingRange->from, $precedingRange->to, AgentControlPanelStatistics::GRANULARITY_DAY)
                : null
        );
        $this->writeAgentControlPanelCache($cacheKey, $responseDto->statistics);
        return $responseDto;
    }

    /**
     * The largest responses of one tool in a range: the drill-down of one row of the tool statistics.
     *
     * @param AdminAgentToolResponseSamplesGetRequestDto $requestDto
     * @return AdminAgentToolResponseSamplesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/statistics/toolResponseSamples')]
    #[Summary('AgentControlPanel Tool Response Samples')]
    public function getAgentToolResponseSamples(AdminAgentToolResponseSamplesGetRequestDto $requestDto): AdminAgentToolResponseSamplesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        $toolName = trim($requestDto->toolName);
        if ($toolName === '') {
            throw new BadRequestException('`toolName` is required.');
        }
        $responseDto = new AdminAgentToolResponseSamplesGetResponseDto();
        $responseDto->toolName = $toolName;
        $responseDto->samples = $this->getAgentControlPanelStatisticsServiceOfEndpoints()->findLargestToolResponseSamples(
            $toolName,
            AgentControlPanelRange::forDays($requestDto->from, $requestDto->to),
            $requestDto->limit
        );
        return $responseDto;
    }

    /**
     * The runtime settings of the current environment, what applies where a setting is empty, what may be chosen and
     * the newest changes.
     *
     * @return AdminAgentRuntimeSettingsGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/settings')]
    #[Summary('AgentRuntimeSettings Details')]
    public function getAgentRuntimeSettings(): AdminAgentRuntimeSettingsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        return $this->buildAgentRuntimeSettingsResponse();
    }

    /**
     * Stores the runtime settings of the current environment and records each changed setting with the signed-in
     * account. Every setting is stored as sent; an omitted one is put back to its default.
     *
     * @param AdminAgentRuntimeSettingsPostRequestDto $requestDto
     * @return AdminAgentRuntimeSettingsGetResponseDto
     * @throws BadRequestException a value that is not allowed, or an installation without the settings table
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     * @throws Throwable when the write fails
     */
    #[Post('/settings')]
    #[Summary('AgentRuntimeSettings Update')]
    public function updateAgentRuntimeSettings(AdminAgentRuntimeSettingsPostRequestDto $requestDto): AdminAgentRuntimeSettingsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        $this->throwForbiddenUnlessAgentRuntimeSettingsChangeAllowed();
        $authAccount = AuthService::instance()->getAccount();
        $this->getAgentRuntimeSettingsServiceOfEndpoints()->updateSettings(
            $requestDto->buildValues(),
            $authAccount instanceof Account ? $authAccount : null
        );
        return $this->buildAgentRuntimeSettingsResponse();
    }

    /**
     * The agent spaces conversations were started for in a period, the busiest first, in this environment.
     *
     * @param AdminAgentSpacesGetRequestDto $requestDto
     * @return AdminAgentSpacesGetResponseDto
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/spaces')]
    #[Summary('AgentControlPanel Spaces List')]
    public function listAgentControlPanelSpaces(AdminAgentSpacesGetRequestDto $requestDto): AdminAgentSpacesGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        $agentControlPanelRange = AgentControlPanelRange::forDays($requestDto->from, $requestDto->to);
        $agentConversationPopulation = AgentConversationPopulation::ofCurrentEnvironment();
        $responseDto = new AdminAgentSpacesGetResponseDto();
        $responseDto->rangeFrom = $agentControlPanelRange->fromDay;
        $responseDto->rangeTo = $agentControlPanelRange->toDay;
        $authAccount = AuthService::instance()->getAccount();
        $cacheKey = AgentAdminReadCacheService::buildCacheKey('controlPanel.spaces', [
            'from' => $agentControlPanelRange->fromDay->format('Y-m-d'),
            'to' => $agentControlPanelRange->toDay->format('Y-m-d'),
            'limit' => $requestDto->limit,
            'population' => $agentConversationPopulation->buildCacheKeyPart(),
            // the spaces are read and labelled under the rights of the signed-in account
            'accountId' => $authAccount instanceof Account ? ($authAccount->id ?? null) : null,
        ]);
        $cachedSpaces = $this->readAgentControlPanelCache($cacheKey);
        if ($cachedSpaces instanceof AgentControlPanelSpaces) {
            $responseDto->spaces = $cachedSpaces;
            return $responseDto;
        }
        $agentControlPanelSpacesService = $this->getAgentControlPanelSpacesServiceOfEndpoints();
        $agentControlPanelSpaces = $agentControlPanelSpacesService->findSpacesWithConversationCounts($agentControlPanelRange, $requestDto->limit, $agentConversationPopulation);
        $agentSpaces = $agentControlPanelSpacesService->findAgentSpacesOfRows($agentControlPanelSpaces);
        foreach ($agentControlPanelSpaces->getElements() as $agentControlPanelSpace) {
            $agentSpace = $agentControlPanelSpace->agentSpaceId !== null ? $agentControlPanelSpacesService->findAgentSpaceOfId($agentSpaces, $agentControlPanelSpace->agentSpaceId) : null;
            if (!$agentSpace instanceof AgentSpace) {
                continue;
            }
            $agentControlPanelSpace->label = $this->describeAgentSpace($agentSpace);
            $agentControlPanelSpace->kind = $this->findKindOfAgentSpace($agentSpace);
            $agentControlPanelSpace->ownerAccountId = $agentSpace->accountId ?? null;
            $agentControlPanelSpace->ownerLabel = $this->describeOwnerOfAgentSpace($agentSpace);
            $agentControlPanelSpace->timezone = $this->findTimezoneOfAgentSpace($agentSpace);
        }
        $responseDto->spaces = $agentControlPanelSpaces;
        // an empty list is stored too: a period without a conversation is an answer
        $this->writeAgentControlPanelCache($cacheKey, $agentControlPanelSpaces);
        return $responseDto;
    }

    /**
     * The budget meters of the current period (read-only): the spend the package sees, with the caps and figures of
     * the application ({@see self::findAgentBudgets()}), or the application's spend alone when it supplies the whole
     * of it. Every meter names its period; an account meter carries the application's label of the account
     * ({@see self::findBudgetAccountLabels()}).
     *
     * @return AdminAgentBudgetsGetResponseDto
     * @throws ForbiddenException
     * @throws InternalErrorException
     * @throws \Doctrine\DBAL\Exception
     */
    #[Get('/budgets')]
    #[Summary('AgentControlPanel Budgets')]
    public function getAgentBudgets(): AdminAgentBudgetsGetResponseDto
    {
        $this->throwForbiddenUnlessAgentControlPanelAllowed();
        $responseDto = new AdminAgentBudgetsGetResponseDto();
        $agentConversationPopulation = AgentConversationPopulation::ofCurrentEnvironment();
        $cacheKey = AgentAdminReadCacheService::buildCacheKey('controlPanel.budgets', ['population' => $agentConversationPopulation->buildCacheKeyPart()]);
        $cachedBudgets = $this->readAgentControlPanelCache($cacheKey);
        if ($cachedBudgets instanceof AgentBudgetMeters) {
            $responseDto->budgets = $cachedBudgets;
            return $responseDto;
        }
        $agentBudgetMeters = $this->getAgentBudgetMetersServiceOfEndpoints()->buildBudgetMeters(
            $this->findAgentBudgets(),
            AgentBudgetMetersService::DEFAULT_TOP_ACCOUNTS,
            $agentConversationPopulation
        );
        $accountIdsOfMeters = $agentBudgetMeters->getAccountIdsOfMeters();
        $agentBudgetMeters->applyPeriodAndAccountLabelsToMeters($accountIdsOfMeters === [] ? [] : $this->findBudgetAccountLabels($accountIdsOfMeters));
        $responseDto->budgets = $agentBudgetMeters;
        $this->writeAgentControlPanelCache($cacheKey, $agentBudgetMeters);
        return $responseDto;
    }

    /**
     * The access hook of every control panel route, called first. Refuses by default: the figures cover every
     * account. The application overrides it and returns for the accounts that may see them.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentControlPanelAllowed(): void
    {
        throw new ForbiddenException('The agent control panel is not available for this account.');
    }

    /**
     * The second access hook of the route that stores runtime settings, called after
     * {@see self::throwForbiddenUnlessAgentControlPanelAllowed()}. Empty by default: whoever may read the panel may
     * change the settings. An application that lets fewer accounts change them throws here.
     *
     * @return void
     * @throws ForbiddenException
     */
    protected function throwForbiddenUnlessAgentRuntimeSettingsChangeAllowed(): void
    {
    }

    /**
     * The AI usage (input tokens, output tokens, cached tokens, cost) per bucket of a range, from the application's
     * usage log. It is called for the asked range and, when it supplied figures for that one, for the range of equal
     * length before it. Default: empty sequences — the package has no usage log, and the statistics take their cost
     * from the message rows.
     *
     * What the application counts must be the population of the statistics: the calls of this environment, without
     * the ones of evaluation runs. It sets {@see AgentAIUsagePerBucket::$isFromUsageLog} and, where it knows it,
     * {@see AgentAIUsagePerBucket::$dataAvailableFrom}.
     *
     * @param DateTime $from the start of the first day
     * @param DateTime $to the end of the last day
     * @param string $granularity `DAY` or `WEEK`
     * @return AgentAIUsagePerBucket
     */
    protected function findAIUsagePerBucket(DateTime $from, DateTime $to, string $granularity): AgentAIUsagePerBucket
    {
        return new AgentAIUsagePerBucket();
    }

    /**
     * The cost per bucket apart for chat, scheduled runs and voice, from the application's usage log. Default: null —
     * the statistics then carry the sums of the conversations' message rows
     * ({@see AgentCostPerBucketByOrigin::$isFromMessageRows}).
     *
     * @param DateTime $from the start of the first day
     * @param DateTime $to the end of the last day
     * @param string $granularity `DAY` or `WEEK`
     * @return AgentCostPerBucketByOrigin|null
     */
    protected function findAICostPerBucketByOrigin(DateTime $from, DateTime $to, string $granularity): ?AgentCostPerBucketByOrigin
    {
        return null;
    }

    /**
     * The label of a space in the list of spaces. Default: its id.
     *
     * @param AgentSpace $agentSpace
     * @return string
     */
    protected function describeAgentSpace(AgentSpace $agentSpace): string
    {
        return (string)$agentSpace->id;
    }

    /**
     * The kind of thing a space stands for, as the application names it. Default: null — the package knows no kinds.
     *
     * @param AgentSpace $agentSpace
     * @return string|null
     */
    protected function findKindOfAgentSpace(AgentSpace $agentSpace): ?string
    {
        return null;
    }

    /**
     * How the application names the owner of a space (an account's name, an organisation). Default: null — none.
     *
     * @param AgentSpace $agentSpace
     * @return string|null
     */
    protected function describeOwnerOfAgentSpace(AgentSpace $agentSpace): ?string
    {
        return null;
    }

    /**
     * The IANA time zone of a space. Default: the one stored on the space, null without one. An application whose
     * spaces fall back to a zone of its own (the zone of the thing a space stands for, the platform's zone) answers
     * that one.
     *
     * @param AgentSpace $agentSpace
     * @return string|null
     */
    protected function findTimezoneOfAgentSpace(AgentSpace $agentSpace): ?string
    {
        return $agentSpace->findTimezone()?->identifier;
    }

    /**
     * The application's budget meters: the caps of the current period (total, per account, scheduled runs) and, where
     * the application books spend the package does not see, that spend. An application whose statistics take their
     * cost from a usage log returns the whole spend from that log and sets
     * {@see AgentBudgetMeters::$isSpendOfTheApplication}. Default: empty — the meters show the spend of the message
     * rows without a cap.
     *
     * @return AgentBudgetMeters
     */
    protected function findAgentBudgets(): AgentBudgetMeters
    {
        return new AgentBudgetMeters();
    }

    /**
     * The names of the accounts that have a budget meter, as the application shows an account. Default: none — the
     * client names an account meter by its id.
     *
     * @param int[] $accountIds
     * @return array<int, string> account id => label; an account without a label is left out
     */
    protected function findBudgetAccountLabels(array $accountIds): array
    {
        return [];
    }

    /**
     * The environment of the process in words, for the settings screen. Default: its name. An application that knows
     * more than the name (which database the process works on, whether it is a development workspace) says so here:
     * the name alone is what conversations are stamped with and may be the same on every installation.
     *
     * @param string $environment the name conversations of this process are stamped with
     * @return string
     */
    protected function describeAgentRuntimeEnvironment(string $environment): string
    {
        return $environment;
    }

    /**
     * The reader part of the cache key of the statistics: readers who may see different details of the top
     * conversations never share an entry. Default: the statistics service's partition
     * ({@see AgentControlPanelStatisticsService::buildReaderPartitionKey()}: one shared entry for readers of other
     * accounts' conversation details, else one per account). An application that filters the statistics further per
     * reader returns its own partition here (e.g. a tenant id), never an empty string for readers that see different
     * figures.
     */
    protected function buildAgentControlPanelStatisticsReaderPartitionKey(): string
    {
        return $this->getAgentControlPanelStatisticsServiceOfEndpoints()->buildReaderPartitionKey();
    }

    /**
     * For how many seconds the assembled statistics, spaces and budgets are served from the cache. Default:
     * {@see AgentAdminReadCacheService::FIGURES_TTL_SECONDS}; 0 = every request reads the tables.
     *
     * @return int
     */
    protected function findAgentControlPanelCacheSeconds(): int
    {
        return AgentAdminReadCacheService::FIGURES_TTL_SECONDS;
    }

    /**
     * The cached answer of a control panel read; null on a miss or with the cache switched off.
     *
     * @param string $cacheKey
     * @return mixed
     */
    protected function readAgentControlPanelCache(string $cacheKey): mixed
    {
        if ($this->findAgentControlPanelCacheSeconds() < 1) {
            return null;
        }
        return $this->getAgentAdminReadCacheServiceOfEndpoints()->read($cacheKey);
    }

    /**
     * Stores the answer of a control panel read for {@see self::findAgentControlPanelCacheSeconds()} seconds.
     *
     * @param string $cacheKey
     * @param mixed $answer
     * @return void
     */
    protected function writeAgentControlPanelCache(string $cacheKey, mixed $answer): void
    {
        $this->getAgentAdminReadCacheServiceOfEndpoints()->write($cacheKey, $answer, $this->findAgentControlPanelCacheSeconds());
    }

    /**
     * After how many days the application removes stored request payloads (the option of its scheduled removal
     * command). Shown on the settings screen only. Default: null — not named.
     *
     * @return int|null
     */
    protected function findRequestSnapshotRetentionDays(): ?int
    {
        return null;
    }

    /**
     * The answer of both settings routes.
     *
     * @return AdminAgentRuntimeSettingsGetResponseDto
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws \Doctrine\DBAL\Exception
     */
    protected function buildAgentRuntimeSettingsResponse(): AdminAgentRuntimeSettingsGetResponseDto
    {
        $agentRuntimeSettingsService = $this->getAgentRuntimeSettingsServiceOfEndpoints();
        $environment = AIConversationsService::currentEnvironment();
        $responseDto = new AdminAgentRuntimeSettingsGetResponseDto();
        $responseDto->environment = $environment;
        $responseDto->environmentLabel = $this->describeAgentRuntimeEnvironment($environment);
        $responseDto->isSettingsTableAvailable = $agentRuntimeSettingsService->isSettingsTableAvailable();
        $responseDto->settings = $agentRuntimeSettingsService->findSettings($environment);
        $responseDto->effectiveDefaults = $agentRuntimeSettingsService->buildEffectiveDefaults();
        $responseDto->selectableModelNames = $agentRuntimeSettingsService->findSelectableModelNames();
        $responseDto->selectableReasoningEfforts = AgentDecisionModelSettings::REASONING_EFFORTS;
        $responseDto->requestSnapshotRetentionDays = $this->findRequestSnapshotRetentionDays();
        $responseDto->recentChanges = $agentRuntimeSettingsService->findRecentChanges($environment);
        return $responseDto;
    }

    protected function getAgentAdminReadCacheServiceOfEndpoints(): AgentAdminReadCacheService
    {
        /** @var AgentAdminReadCacheService $agentAdminReadCacheService */
        $agentAdminReadCacheService = DDDService::instance()->getService(AgentAdminReadCacheService::class);
        return $agentAdminReadCacheService;
    }

    protected function getAgentControlPanelStatisticsServiceOfEndpoints(): AgentControlPanelStatisticsService
    {
        /** @var AgentControlPanelStatisticsService $agentControlPanelStatisticsService */
        $agentControlPanelStatisticsService = DDDService::instance()->getService(AgentControlPanelStatisticsService::class);
        return $agentControlPanelStatisticsService;
    }

    protected function getAgentRuntimeSettingsServiceOfEndpoints(): AgentRuntimeSettingsService
    {
        /** @var AgentRuntimeSettingsService $agentRuntimeSettingsService */
        $agentRuntimeSettingsService = DDDService::instance()->getService(AgentRuntimeSettingsService::class);
        return $agentRuntimeSettingsService;
    }

    protected function getAgentControlPanelSpacesServiceOfEndpoints(): AgentControlPanelSpacesService
    {
        /** @var AgentControlPanelSpacesService $agentControlPanelSpacesService */
        $agentControlPanelSpacesService = DDDService::instance()->getService(AgentControlPanelSpacesService::class);
        return $agentControlPanelSpacesService;
    }

    protected function getAgentBudgetMetersServiceOfEndpoints(): AgentBudgetMetersService
    {
        /** @var AgentBudgetMetersService $agentBudgetMetersService */
        $agentBudgetMetersService = DDDService::instance()->getService(AgentBudgetMetersService::class);
        return $agentBudgetMetersService;
    }
}
