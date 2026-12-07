<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The step's preview against the database, on both engines: stored under a key of the `targetText` JSON column (the
 * table has no `preview` column), read back with the step; a row written without the key reads `preview = null`.
 */
class AgentStepConfirmationPreviewDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 100;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAStepRoundTripsItsPreviewWithoutAColumnOfItsOwn(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->targetText = OwnerConsentLine::of('rename %name%', ['name' => 'Offer.pdf']);
        $agentStepConfirmation->preview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['newName' => 'Angebot.pdf', 'item' => ['name' => 'Offer.pdf']]);
        $agentStepConfirmation = $agentStepConfirmation->update();
        $stepId = (int)$agentStepConfirmation->id;

        $storedRow = $this->findStoredRow(DBAgentStepConfirmationModel::getTableName(), $stepId);
        self::assertArrayNotHasKey('preview', $storedRow);
        $storedTargetText = json_decode((string)$storedRow['targetText'], true);
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $storedTargetText[DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY]['kind']);

        $readStep = (new DBAgentStepConfirmation())->find($stepId, false);
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $readStep?->preview?->kind);
        self::assertSame('Offer.pdf', $readStep->preview->data['item']['name']);
        self::assertSame('rename %name%', $readStep->targetText?->template);

        // a later full write of the loaded step keeps its preview; a status write leaves the column alone
        $readStep->status = AgentStepConfirmation::STATUS_DISCARDED;
        $readStep->update();
        $readStep->updatePartialIgnoringRights('status');
        $rereadStep = (new DBAgentStepConfirmation())->find($stepId, false);
        self::assertSame(AgentStepConfirmation::STATUS_DISCARDED, $rereadStep?->status);
        self::assertSame('Angebot.pdf', $rereadStep->preview?->data['newName']);
    }

    public function testAPreviewWrittenWithoutTheLoadedTargetTextKeepsTheStoredTargetLineKey(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->targetText = OwnerConsentLine::of('rename %name%', ['name' => 'Offer.pdf']);
        $agentStepConfirmation = $agentStepConfirmation->update();
        $stepId = (int)$agentStepConfirmation->id;

        $previewOnlyStep = AgentStepConfirmation::newInstance();
        $previewOnlyStep->id = $stepId;
        $previewOnlyStep->preview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['newName' => 'Angebot.pdf']);
        $previewOnlyStep->updatePartialIgnoringRights('preview');

        $rereadStep = (new DBAgentStepConfirmation())->find($stepId, false);
        self::assertSame('rename %name%', $rereadStep?->targetText?->template, 'the stored target line key stays');
        self::assertSame('Angebot.pdf', $rereadStep->preview?->data['newName']);

        // a full write of a step whose select left the target line out merges as well
        unset($rereadStep->targetText);
        $rereadStep->preview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['newName' => 'Offerte.pdf']);
        $rereadStep->update();
        $lastReadStep = (new DBAgentStepConfirmation())->find($stepId, false);
        self::assertSame('rename %name%', $lastReadStep?->targetText?->template);
        self::assertSame('Offerte.pdf', $lastReadStep->preview?->data['newName']);
    }

    public function testARowWrittenWithoutThePreviewKeyReadsNull(): void
    {
        $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
            'id' => 9,
            'accountId' => 1,
            'aiConversationId' => self::CONVERSATION_ID,
            'toolName' => 'renameFile',
            'status' => AgentStepConfirmation::STATUS_OPEN,
            'targetText' => '{"template":"rename %name%","replacements":{"name":"Offer.pdf"}}',
        ]);
        $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
            'id' => 10,
            'accountId' => 1,
            'aiConversationId' => self::CONVERSATION_ID,
            'toolName' => 'renameFile',
            'status' => AgentStepConfirmation::STATUS_OPEN,
        ]);

        $legacyStep = (new DBAgentStepConfirmation())->find(9, false);
        self::assertNull($legacyStep?->preview);
        self::assertSame('rename %name%', $legacyStep->targetText?->template);
        $legacyStepWithoutTargetText = (new DBAgentStepConfirmation())->find(10, false);
        self::assertNull($legacyStepWithoutTargetText?->preview);
    }

    protected function buildStep(): AgentStepConfirmation
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->accountId = 1;
        $agentStepConfirmation->aiConversationId = self::CONVERSATION_ID;
        $agentStepConfirmation->toolName = 'renameFile';
        $agentStepConfirmation->targetLine = 'rename Offer.pdf';
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
        return $agentStepConfirmation;
    }
}
