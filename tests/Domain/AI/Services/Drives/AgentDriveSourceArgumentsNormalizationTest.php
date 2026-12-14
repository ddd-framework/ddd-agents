<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `findFiles` reads its `sources` and `spaces` tolerantly ({@see AgentDriveFindService::normalizeSourceArguments()}):
 * a context line copied as a source, a space of ours named as a source, and a list of every place are what the model
 * meant; an entry that names nothing mounted stays for the refusal.
 */
class AgentDriveSourceArgumentsNormalizationTest extends TestCase
{
    public const string CONNECTED_DRIVE_LINE = 'drivespaces/google-drive · Google Drive "My Drive" · connection Google';

    /** @return array<string, array{0: string[], 1: string[], 2: string[], 3: string[]}> raw sources, raw spaces, sources, spaces */
    public static function provideArguments(): array
    {
        return [
            'nothing given stays nothing' => [[], [], [], []],
            'own stays own' => [['own'], [], ['own'], []],
            'all stays all' => [['ALL'], [], ['all'], []],
            'a connected drive by path' => [['drivespaces/google-drive'], [], ['drivespaces/google-drive'], []],
            'a connected drive by its whole context line' => [[static::CONNECTED_DRIVE_LINE], [], ['drivespaces/google-drive'], []],
            'quotes and a state-line word' => [['"mount drivespaces/google-drive"'], [], ['drivespaces/google-drive'], []],
            'a trailing parenthesis' => [['drivespaces/sales (space Sales)'], [], ['own'], ['drivespaces/sales']],
            'a space of ours as source moves to spaces' => [['drivespaces/sales'], [], ['own'], ['drivespaces/sales']],
            'a space by its bare name, any case' => [['Sales'], [], ['own'], ['drivespaces/sales']],
            'the own drive by its title is the own space' => [['Acme · Team Docs'], [], ['own'], ['own']],
            'a space beside own adds nothing' => [['own', 'drivespaces/sales'], [], ['own'], []],
            'a space and a connected drive' => [['drivespaces/sales', 'drivespaces/google-drive'], [], ['own', 'drivespaces/google-drive'], ['drivespaces/sales']],
            'every place listed one by one is all' => [['own', 'drivespaces/sales', 'drivespaces/projects', static::CONNECTED_DRIVE_LINE], [], ['all'], []],
            'every place by path is all' => [['drivespaces/sales', 'drivespaces/projects', 'Team Docs', 'drivespaces/google-drive'], [], ['all'], []],
            'own and the connected drive is all' => [['own', 'drivespaces/google-drive'], [], ['all'], []],
            'every space in spaces plus the connected drive is all' => [['own', 'drivespaces/google-drive'], ['own', 'sales', 'projects'], ['all'], []],
            'a narrowed own beside the connected drive stays narrowed' => [['own', 'drivespaces/google-drive'], ['drivespaces/sales'], ['own', 'drivespaces/google-drive'], ['drivespaces/sales']],
            'spaces alone are kept' => [[], ['sales'], [], ['drivespaces/sales']],
            'an unknown source stays for the refusal' => [['drivespaces/archive · old files'], [], ['drivespaces/archive'], []],
            'an unknown source keeps a full list from becoming all' => [['own', 'drivespaces/google-drive', 'archive'], [], ['own', 'drivespaces/google-drive', 'archive'], []],
            'a folder stays for the refusal' => [['drivespaces/sales/Reports'], [], ['drivespaces/sales/Reports'], []],
            'a connected drive in spaces stays for the refusal' => [[], ['drivespaces/google-drive'], [], ['drivespaces/google-drive']],
        ];
    }

    /**
     * @param string[] $rawSources
     * @param string[] $rawSpaces
     * @param string[] $expectedSources
     * @param string[] $expectedSpaces
     */
    #[DataProvider('provideArguments')]
    public function testTheSourcesReadAsTheModelMeantThem(array $rawSources, array $rawSpaces, array $expectedSources, array $expectedSpaces): void
    {
        $agentDriveSourceSelection = AgentDriveFindService::normalizeSourceArguments(static::buildMounts(), $rawSources, $rawSpaces);

        self::assertSame($expectedSources, $agentDriveSourceSelection->sources);
        self::assertSame($expectedSpaces, $agentDriveSourceSelection->spaces);
    }

    public function testOwnStaysOwnWithoutAConnectedDrive(): void
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (static::buildMounts()->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isConnectedDrive) {
                $agentDriveMounts->add($agentDriveMount);
            }
        }

        self::assertSame(['own'], AgentDriveFindService::normalizeSourceArguments($agentDriveMounts, ['own'], [])->sources, 'no list of places: no skipped-drive lines of `all`');
        self::assertSame(['all'], AgentDriveFindService::normalizeSourceArguments($agentDriveMounts, ['drivespaces/sales', 'drivespaces/projects', 'own'], [])->sources);
    }

    /** @return array<string, array{0: string[], 1: string[]}> raw sources, sources */
    public static function provideProviderAliases(): array
    {
        $everyGoogleRoot = ['drivespaces/campaigns', 'drivespaces/templates', 'drivespaces/private-files'];
        return [
            'google' => [['google'], $everyGoogleRoot],
            'Google Drive' => [['Google Drive'], $everyGoogleRoot],
            'gdrive' => [['GDrive'], $everyGoogleRoot],
            'google-drive' => [['google-drive'], $everyGoogleRoot],
            'drivespaces/google-drive' => [['drivespaces/google-drive'], $everyGoogleRoot],
            'drivespaces/google_drive with a context line' => [['drivespaces/google_drive · Google Drive'], $everyGoogleRoot],
            'the provider key' => [['GOOGLE'], $everyGoogleRoot],
            'a connection by its title: its roots only' => [['Team Google'], ['drivespaces/campaigns', 'drivespaces/templates']],
            'a connection title in other case and separators' => [['team-google'], ['drivespaces/campaigns', 'drivespaces/templates']],
            'one root by its path stays that root' => [['drivespaces/templates'], ['drivespaces/templates']],
        ];
    }

    /**
     * @param string[] $rawSources
     * @param string[] $expectedSources
     */
    #[DataProvider('provideProviderAliases')]
    public function testAProviderOrConnectionAliasNamesEveryMountedRootOfIt(array $rawSources, array $expectedSources): void
    {
        $agentDriveSourceSelection = AgentDriveFindService::normalizeSourceArguments(static::buildMountsWithGoogleRoots(), $rawSources, []);

        self::assertSame($expectedSources, $agentDriveSourceSelection->sources);
        self::assertSame([], $agentDriveSourceSelection->spaces);
    }

    public function testGoogleBesideOwnIsEveryPlace(): void
    {
        self::assertSame(['all'], AgentDriveFindService::normalizeSourceArguments(static::buildMountsWithGoogleRoots(), ['own', 'google'], [])->sources);
    }

    public function testTheMountLinesNameProviderAndConnection(): void
    {
        $campaignsMount = static::buildMountsWithGoogleRoots()->findByMountName('campaigns');
        self::assertSame('Google Drive, connection Team Google', $campaignsMount->buildConnectionLabel());
        self::assertStringStartsWith('mount drivespaces/campaigns (Google Drive, connection Team Google) · ', $campaignsMount->buildStateLine());
        self::assertNull(static::buildMountsWithGoogleRoots()->findByMountName('sales')->buildConnectionLabel());
    }

    /** The own drive, the spaces `sales` and `projects`, two Google roots of the connection "Team Google" and one of "Private" */
    public static function buildMountsWithGoogleRoots(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (static::buildMounts()->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isConnectedDrive) {
                $agentDriveMounts->add($agentDriveMount);
            }
        }
        foreach (['campaigns' => 'Team Google', 'templates' => 'Team Google', 'private-files' => 'Private'] as $mountName => $connectionTitle) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'connections';
            $agentDriveMount->mountName = $mountName;
            $agentDriveMount->spaceKey = 'external:' . $mountName;
            $agentDriveMount->title = ucfirst($mountName);
            $agentDriveMount->isConnectedDrive = true;
            $agentDriveMount->connectionProvider = 'GOOGLE';
            $agentDriveMount->connectionProviderName = 'Google Drive';
            $agentDriveMount->connectionTitle = $connectionTitle;
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }

    public function testTheToolArgumentsLeaveEmptyListsOut(): void
    {
        self::assertSame(['sources' => ['all']], AgentDriveFindService::normalizeSourceArguments(static::buildMounts(), ['own', 'drivespaces/google-drive'], [])->toToolArguments());
    }

    /** The own drive "Acme · Team Docs", the spaces `sales` and `projects`, the connected drive `google-drive` */
    public static function buildMounts(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (['own' => 'Acme · Team Docs', 'sales' => 'Sales', 'projects' => 'Projects', 'google-drive' => 'Google Drive "My Drive"'] as $mountName => $title) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = $mountName === 'google-drive' ? 'connections' : 'memory';
            $agentDriveMount->mountName = $mountName === 'own' ? '' : $mountName;
            $agentDriveMount->spaceKey = $mountName;
            $agentDriveMount->title = $title;
            $agentDriveMount->isOwnDrive = $mountName === 'own';
            $agentDriveMount->isConnectedDrive = $mountName === 'google-drive';
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }
}
