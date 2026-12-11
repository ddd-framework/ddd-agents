<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReference;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\TemporaryApplicationConfigDirectory;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The default: everyone who may see the conversation sees the scan state of its files (default on). A
 * state outside the reader's drive rights carries ONLY the state: no node, no space, no reason (no link, no preview,
 * no download). Switched off: no state outside the reader's rights.
 */
class AgentConversationFileStatesServiceTest extends UnitTestCase
{
    public function testTheScanStateIsShownToEveryReaderByDefaultAndCarriesNothingElse(): void
    {
        $fileStatesProvider = new AgentConversationFileStatesProviderDouble();
        $fileStatesService = new AgentConversationFileStatesServiceWithSwitch();
        $fileStatesService->setAgentConversationFileStatesProviders([$fileStatesProvider]);

        self::assertTrue(AgentConversationFileStatesService::DEFAULT_SCAN_STATE_FOR_EVERY_READER);
        $states = $fileStatesService->findFileStates(new AIConversation(), $this->buildReferences());

        self::assertTrue($fileStatesProvider->askedWithStateOutsideReaderRights, 'the provider is asked for the state outside the reader\'s rights');
        $readableState = $states->findOfReferenceKey('|own.png');
        self::assertSame(AgentConversationFileState::STATE_RELEASED, $readableState?->state);
        self::assertSame(11, $readableState?->driveNodeId, 'a reader with drive rights keeps the node (the link)');
        $foreignState = $states->findOfReferenceKey('secret|Plan.pdf');
        self::assertSame(AgentConversationFileState::STATE_PENDING_SCAN, $foreignState?->state);
        self::assertFalse($foreignState?->isVisibleToReader);
        self::assertNull($foreignState?->driveNodeId);
        self::assertNull($foreignState?->driveSpaceId);
        self::assertNull($foreignState?->refusalReason);
    }

    public function testSwitchedOffAStateOutsideTheReadersRightsIsDropped(): void
    {
        $fileStatesProvider = new AgentConversationFileStatesProviderDouble();
        $fileStatesService = new AgentConversationFileStatesServiceWithSwitch();
        $fileStatesService->isSwitchedOn = false;
        $fileStatesService->setAgentConversationFileStatesProviders([$fileStatesProvider]);

        $states = $fileStatesService->findFileStates(new AIConversation(), $this->buildReferences());

        self::assertFalse($fileStatesProvider->askedWithStateOutsideReaderRights);
        self::assertNull($states->findOfReferenceKey('secret|Plan.pdf')?->state);
        self::assertSame(AgentConversationFileState::STATE_RELEASED, $states->findOfReferenceKey('|own.png')?->state);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testTheSwitchIsReadAsASettingAndAMissingKeyKeepsThePackageDefault(): void
    {
        $fileStatesService = new AgentConversationFileStatesService();

        Config::overrideSettingForTest(AgentConversationFileStatesService::CONFIG_SCAN_STATE_FOR_EVERY_READER, false);
        self::assertFalse($fileStatesService->isScanStateShownToEveryReader(), 'the application value is read');

        Config::overrideSettingForTest(AgentConversationFileStatesService::CONFIG_SCAN_STATE_FOR_EVERY_READER, true);
        self::assertTrue($fileStatesService->isScanStateShownToEveryReader());

        // null takes the application value away: the key is missing, the package default applies
        Config::overrideSettingForTest(AgentConversationFileStatesService::CONFIG_SCAN_STATE_FOR_EVERY_READER, null);
        self::assertSame(AgentConversationFileStatesService::DEFAULT_SCAN_STATE_FOR_EVERY_READER, $fileStatesService->isScanStateShownToEveryReader());
    }

    public function testWithoutAnyConfigFileTheListingKeepsThePackageDefault(): void
    {
        // no override and no conversationFiles.php in any root (the package ships none): no throw, the default
        $temporaryApplicationConfigDirectory = TemporaryApplicationConfigDirectory::create(['AI/unrelated' => ['key' => 1]]);
        try {
            $fileStatesProvider = new AgentConversationFileStatesProviderDouble();
            $fileStatesService = new AgentConversationFileStatesService();
            $fileStatesService->setAgentConversationFileStatesProviders([$fileStatesProvider]);

            self::assertSame(AgentConversationFileStatesService::DEFAULT_SCAN_STATE_FOR_EVERY_READER, $fileStatesService->isScanStateShownToEveryReader());
            $states = $fileStatesService->findFileStates(new AIConversation(), $this->buildReferences());
            self::assertSame(AgentConversationFileState::STATE_RELEASED, $states->findOfReferenceKey('|own.png')?->state);
        } finally {
            $temporaryApplicationConfigDirectory->remove();
        }
    }

    protected function buildReferences(): AgentConversationFileReferences
    {
        $references = new AgentConversationFileReferences();
        $ownReference = AgentConversationFileReference::ofPath(null, 'own.png', 11);
        $references->add($ownReference);
        $foreignReference = AgentConversationFileReference::ofPath('secret', 'Plan.pdf', 12);
        $references->add($foreignReference);
        return $references;
    }
}
