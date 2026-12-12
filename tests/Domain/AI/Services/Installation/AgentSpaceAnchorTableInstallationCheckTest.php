<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFindings;
use DDD\Domain\AI\Services\Installation\AgentFeatureTableConditionProviderService;
use DDD\Domain\AI\Services\Installation\AgentInstallationCheckService;
use DDD\Domain\Base\Repo\DB\Database\DatabaseModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Code before schema: the anchor table of the anchored agent spaces is required only while a kind is switched on
 * (`AI.agentSpaceAnchors`). With every kind off a missing table is not named; with a kind on it is BLOCKING.
 */
class AgentSpaceAnchorTableInstallationCheckTest extends IntegrationTestCase
{
    /** @var array<string, mixed> The config tree before the test */
    protected array $configValuesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configValuesBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
    }

    protected function onTearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
    }

    public function testWhileEveryKindIsOffAMissingAnchorTableIsNotNamed(): void
    {
        self::assertSame(0, $this->findAnchorTableFindings([])->count());
        self::assertSame(0, $this->findAnchorTableFindings(['shared' => ['enabled' => false], 'personal' => ['enabled' => false]])->count());
    }

    public function testTheReservedRecordKindAloneRequiresNoTable(): void
    {
        self::assertSame(0, $this->findAnchorTableFindings(['record' => ['enabled' => true]])->count());
    }

    #[DataProvider('provideEnabledKinds')]
    public function testWhileAKindIsOnAMissingAnchorTableIsBlocking(string $kindKey): void
    {
        $anchorTableFindings = $this->findAnchorTableFindings([$kindKey => ['enabled' => true]]);

        self::assertSame(1, $anchorTableFindings->count());
        self::assertSame(AgentInstallationFinding::SEVERITY_BLOCKING, $anchorTableFindings->first()->severity);
    }

    /** @return array<string, array{string}> */
    public static function provideEnabledKinds(): array
    {
        return ['shared' => ['shared'], 'personal' => ['personal']];
    }

    /**
     * The findings of the missing-tables check (no live table) about the anchor table under `$anchorsConfiguration`.
     *
     * @param array<string, mixed> $anchorsConfiguration
     */
    protected function findAnchorTableFindings(array $anchorsConfiguration): AgentInstallationFindings
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
        $configValues['AI']['agentSpaceAnchors'] = $anchorsConfiguration;
        $configValues['AI']['installationCheck'] = [
            'skippedChecks' => array_values(array_diff(array_keys(AgentInstallationCheckService::BUILT_IN_CHECK_METHOD_NAMES), [AgentInstallationCheckService::CHECK_MISSING_TABLES])),
        ];
        $configTree->setValue(null, $configValues);
        $anchorTableName = (string)DatabaseModel::fromEntityClass(AgentSpaceAnchor::class)?->sqlTableName;
        self::assertNotSame('', $anchorTableName);
        $agentInstallationCheckService = new AgentInstallationCheckWithFixtureTablesDouble();
        $agentInstallationCheckService->fixtureLiveTableNames = [];
        $agentInstallationCheckService->setAgentFeatureTableConditionProviders([new AgentFeatureTableConditionProviderService()]);
        $agentInstallationCheckService->setAgentInstallationChecks([]);
        $anchorTableFindings = new AgentInstallationFindings();
        foreach ($agentInstallationCheckService->findInstallationFindings(null)->getElements() as $agentInstallationFinding) {
            if ($agentInstallationFinding->subject === $anchorTableName) {
                $anchorTableFindings->add($agentInstallationFinding);
            }
        }
        return $anchorTableFindings;
    }
}
