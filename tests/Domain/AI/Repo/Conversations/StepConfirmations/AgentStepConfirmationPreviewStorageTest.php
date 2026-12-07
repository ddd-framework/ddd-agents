<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The step's typed preview has no column of its own: the repository keeps it under a key of the `targetText` JSON
 * column, so a host needs no schema change. A step maps its preview there and reads it back; a row stored without the
 * key reads `preview = null` with its target text intact; a free target line with a preview reads `targetText = null`;
 * the model maps no `preview` column.
 */
class AgentStepConfirmationPreviewStorageTest extends UnitTestCase
{
    public function testTheModelMapsNoPreviewColumn(): void
    {
        self::assertFalse(property_exists(DBAgentStepConfirmationModel::class, 'preview'));
        self::assertTrue(property_exists(DBAgentStepConfirmationModel::class, 'targetText'));
    }

    public function testAStepRoundTripsItsPreviewBesideItsTargetText(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->targetText = OwnerConsentLine::of('rename %name%', ['name' => 'Offer.pdf']);
        $agentStepConfirmation->preview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['newName' => 'Angebot.pdf', 'item' => ['name' => 'Offer.pdf']]);

        $storedTargetText = $this->mapToModel($agentStepConfirmation)->targetText;
        self::assertSame('rename %name%', $storedTargetText['template']);
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $storedTargetText[DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY]['kind']);

        $readStep = $this->mapToEntity($storedTargetText);
        self::assertSame(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, $readStep->preview?->kind);
        self::assertSame('Angebot.pdf', $readStep->preview->data['newName']);
        self::assertSame('Offer.pdf', $readStep->preview->data['item']['name']);
        self::assertSame('rename %name%', $readStep->targetText?->template);
        self::assertSame(['name' => 'Offer.pdf'], $readStep->targetText->replacements);
    }

    public function testAFreeTargetLineWithAPreviewReadsNoTargetText(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->targetText = null;
        $agentStepConfirmation->preview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['newName' => 'Angebot.pdf']);

        $storedTargetText = $this->mapToModel($agentStepConfirmation)->targetText;
        self::assertSame([DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY], array_keys($storedTargetText));

        $readStep = $this->mapToEntity($storedTargetText);
        self::assertNull($readStep->targetText ?? null);
        self::assertSame('Angebot.pdf', $readStep->preview?->data['newName']);
    }

    public function testAStepWithoutPreviewStoresNoKeyAndALegacyRowReadsNull(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->targetText = OwnerConsentLine::of('rename %name%', ['name' => 'Offer.pdf']);
        $agentStepConfirmation->preview = null;
        $storedTargetText = $this->mapToModel($agentStepConfirmation)->targetText;
        self::assertArrayNotHasKey(DBAgentStepConfirmation::TARGET_TEXT_STEP_PREVIEW_KEY, $storedTargetText);

        // a row written before the preview existed: the target text alone, as a JSON string or an array
        $legacyStep = $this->mapToEntity('{"template":"rename %name%","replacements":{"name":"Offer.pdf"}}');
        self::assertNull($legacyStep->preview);
        self::assertSame('rename %name%', $legacyStep->targetText?->template);

        $legacyStepWithoutTargetText = $this->mapToEntity(null);
        self::assertNull($legacyStepWithoutTargetText->preview);
    }

    protected function buildStep(): AgentStepConfirmation
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = 7;
        $agentStepConfirmation->accountId = 1;
        $agentStepConfirmation->aiConversationId = 71;
        $agentStepConfirmation->toolName = 'renameFile';
        $agentStepConfirmation->targetLine = 'rename Offer.pdf';
        return $agentStepConfirmation;
    }

    protected function mapToModel(AgentStepConfirmation $agentStepConfirmation): DBAgentStepConfirmationModel
    {
        $repository = new DBAgentStepConfirmation();
        $repository->mapToRepository($agentStepConfirmation);
        /** @var DBAgentStepConfirmationModel $model */
        $model = $repository->getOrmInstance();
        return $model;
    }

    protected function mapToEntity(mixed $storedTargetText): AgentStepConfirmation
    {
        $model = new DBAgentStepConfirmationModel();
        $model->id = 7;
        $model->accountId = 1;
        $model->aiConversationId = 71;
        $model->toolName = 'renameFile';
        $model->status = AgentStepConfirmation::STATUS_OPEN;
        $model->targetText = $storedTargetText;
        $repository = new DBAgentStepConfirmation();
        (new \ReflectionProperty($repository, 'ormInstance'))->setValue($repository, $model);
        $readStep = $repository->mapToEntity(false);
        self::assertInstanceOf(AgentStepConfirmation::class, $readStep);
        self::assertSame($storedTargetText, $model->targetText, 'the model keeps the stored value');
        return $readStep;
    }
}
