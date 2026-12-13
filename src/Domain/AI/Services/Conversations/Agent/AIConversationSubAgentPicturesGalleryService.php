<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The ONE gallery of a delegate wave of picture tool runs: a tool run cannot show its pictures (nobody reads a child's
 * chat), it names them on its verdict's pictures line ({@see \DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord::PICTURES_LINE_PREFIX}).
 * Once no tool run of the parent is QUEUED or RUNNING any more, the parent's turn writes one `ImageGallery` of every
 * picture those runs named that no gallery of the parent shows yet, naming the failed picture runs in its title —
 * instead of one gallery per run, or none. Called by the parent's loop at every step head and after the inline runs of a
 * step, under the parent's run.
 *
 * A SET of tool runs ({@see \DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord::$reportsRunEndInOneLine},
 * the pictures of `generateImageSet`) has a gallery of its own, named after the set ({@see buildSetGalleryName()}): the
 * notifier of the set's last end writes it BEFORE the summary that wakes the model ({@see writeGalleryOfEndedSet()}), and
 * a picture that arrives after it (a late run) is added to that same gallery in place. The wave gallery leaves the set's
 * records out.
 */
class AIConversationSubAgentPicturesGalleryService extends Service
{
    use AITraceLogTrait;

    /** @var string The platform reason of the gallery row */
    public const string GALLERY_REASON = 'subAgentPicturesGallery';

    /** @var string The front of a set's gallery name ({@see buildSetGalleryName()}) */
    public const string SET_GALLERY_NAME_PREFIX = 'pictureSet:';

    /** @var int The longest gallery name ({@see ImageGalleryConversationWidget::$name}) */
    public const int GALLERY_NAME_MAX_LENGTH = 80;

    /** The name of the gallery of the set its producing call `$requestedByToolCallId` started */
    public static function buildSetGalleryName(string $requestedByToolCallId): string
    {
        $safeCallId = (string)preg_replace('/[^A-Za-z0-9_.:-]/', '', $requestedByToolCallId);
        return mb_substr(self::SET_GALLERY_NAME_PREFIX . $safeCallId, 0, self::GALLERY_NAME_MAX_LENGTH);
    }

    /**
     * Writes the gallery of the set `$endedRecord` belongs to, once no run of the set is unfinished, or adds the pictures
     * it does not show yet to it in place; returns how many of the set's pictures a gallery of the parent shows now
     * (0: none could be shown — no picture, the owner on the phone line, the write failed). `$writesAsInboundWriter`:
     * the notifier of a run end, which does not drive the parent (no run claim compared); false under the parent's run.
     *
     * @throws AgentRunClaimLostException
     */
    public function writeGalleryOfEndedSet(
        AIConversation $parentConversation,
        DelegationSubAgentRecords $recordsOfParent,
        DelegationSubAgentRecord $endedRecord,
        bool $writesAsInboundWriter
    ): int {
        if ($endedRecord->requestedByToolCallId === null || !$endedRecord->reportsRunEndInOneLine) {
            return 0;
        }
        try {
            $recordsOfSet = $this->buildRecordsOfSet($recordsOfParent, $endedRecord);
            $setGalleryName = self::buildSetGalleryName($endedRecord->requestedByToolCallId);
            // a set a sub-agent started shows in the owner's chat: the tree's root (written as an inbound writer — this
            // process drives neither conversation)
            $ownerChatConversation = $this->findOwnerChatConversationOfSet($parentConversation);
            if ($ownerChatConversation !== $parentConversation) {
                $parentConversation = $ownerChatConversation;
                $writesAsInboundWriter = true;
            }
            $widgetRows = $this->findWidgetRowsOfParent($parentConversation);
            $setGalleryRow = $this->findGalleryRowNamed($widgetRows, $setGalleryName);
            $shownReferences = $this->findReferencesShownInGalleries($widgetRows);
            $imageGalleryWidget = $this->buildGalleryOfEndedSet(
                $recordsOfSet,
                $setGalleryRow !== null ? $this->findReferencesShownInGalleries($this->wrapRow($setGalleryRow)) : [],
                $shownReferences,
                $setGalleryName
            );
            if ($imageGalleryWidget !== null) {
                if ($setGalleryRow !== null) {
                    $this->messagesService()->rewriteWidgetRowText(
                        $parentConversation,
                        $setGalleryRow,
                        trim($imageGalleryWidget->buildWidgetRowEmittedBy(ConversationWidgetOrigin::platform(self::GALLERY_REASON)))
                    );
                } else {
                    $conversationWidgetDelivery = $writesAsInboundWriter
                        ? $this->messagesService()->appendPlatformWidgetAsInboundWriter($parentConversation, $imageGalleryWidget, self::GALLERY_REASON)
                        : $this->messagesService()->appendPlatformWidget($parentConversation, $imageGalleryWidget, self::GALLERY_REASON);
                    if ($conversationWidgetDelivery->type !== ConversationWidgetDelivery::TYPE_WRITTEN) {
                        return $this->countSetReferencesShown($recordsOfSet, $shownReferences);
                    }
                }
                $shownReferences = array_merge($shownReferences, array_column($imageGalleryWidget->files, 'reference'));
            }
            return $this->countSetReferencesShown($recordsOfSet, $shownReferences);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $galleryError) {
            $this->aiTrace('turn.subAgentPicturesGallery.setFailed', ['conversationId' => $parentConversation->id ?? null, 'error' => mb_substr($galleryError->getMessage(), 0, 300)]);
            return 0;
        }
    }

    /**
     * The conversation whose chat shows a set's gallery: the parent itself, or — when the parent is a sub-agent (a
     * delegation child started the set) — the tree's root, the owner's chat (a bare conversation for the row writes)
     */
    protected function findOwnerChatConversationOfSet(AIConversation $parentConversation): AIConversation
    {
        if (!isset($parentConversation->id)) {
            return $parentConversation;
        }
        $rootConversationId = $parentConversation->rootConversationId ?? EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `rootConversationId` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = ?',
            [(int)$parentConversation->id]
        );
        if ($rootConversationId === null || $rootConversationId === false || (int)$rootConversationId === (int)$parentConversation->id) {
            return $parentConversation;
        }
        $ownerChatConversation = AIConversation::newInstance();
        $ownerChatConversation->id = (int)$rootConversationId;
        $ownerChatConversation->messages = AIConversationMessages::newInstance();
        return $ownerChatConversation;
    }

    /**
     * The gallery of a set: null while a run of the set is unfinished or when no picture of it is left to show. With
     * the set's gallery already in the chat (`$filesOfSetGallery` its pictures) it is that gallery with the pictures no
     * gallery shows yet added (the row is rewritten in place); without one, a new gallery of those pictures.
     *
     * @param string[] $filesOfSetGallery the pictures the set's own gallery shows; empty = it has none
     * @param string[] $shownReferences the pictures any gallery of the parent shows
     */
    public function buildGalleryOfEndedSet(DelegationSubAgentRecords $recordsOfSet, array $filesOfSetGallery, array $shownReferences, string $setGalleryName): ?ImageGalleryConversationWidget
    {
        $shownReferenceLookup = array_fill_keys($shownReferences, true);
        $newPictureReferences = [];
        $failedRunCount = 0;
        foreach ($recordsOfSet->getElements() as $delegationSubAgentRecord) {
            if ($delegationSubAgentRecord->hasUnfinishedRun()) {
                return null; // the set still runs: its gallery at its end
            }
            $currentRun = $delegationSubAgentRecord->getCurrentRun();
            if ($currentRun === null || in_array($currentRun->status, DelegationSubAgentRun::FAILED_STATUSES, true)) {
                $failedRunCount++;
                continue;
            }
            foreach ($delegationSubAgentRecord->findPictureReferencesOfCurrentRun() as $pictureReference) {
                if (!isset($shownReferenceLookup[$pictureReference])) {
                    $newPictureReferences[] = $pictureReference;
                    $shownReferenceLookup[$pictureReference] = true;
                }
            }
        }
        if ($newPictureReferences === []) {
            return null;
        }
        $imageGalleryWidget = new ImageGalleryConversationWidget();
        foreach (array_merge($filesOfSetGallery, $newPictureReferences) as $pictureReference) {
            $imageGalleryWidget->addFile($pictureReference);
        }
        $pictureCount = count($imageGalleryWidget->files);
        $imageGalleryWidget->name = $setGalleryName;
        $imageGalleryWidget->title = $pictureCount . ' new picture' . ($pictureCount === 1 ? '' : 's')
            . ($failedRunCount > 0 ? ' · ' . $failedRunCount . ' failed' : '');
        $imageGalleryWidget->layout = ImageGalleryConversationWidget::LAYOUT_LARGE;
        return $imageGalleryWidget;
    }

    /** The records of the set of `$endedRecord` (its producing call), `$endedRecord` in its newest state */
    protected function buildRecordsOfSet(DelegationSubAgentRecords $recordsOfParent, DelegationSubAgentRecord $endedRecord): DelegationSubAgentRecords
    {
        $recordsOfSet = new DelegationSubAgentRecords();
        $hasEndedRecord = false;
        foreach ($recordsOfParent->getOfRequesterToolCallId((string)$endedRecord->requestedByToolCallId)->getElements() as $setRecord) {
            $isEndedRecord = $endedRecord->number !== null && $setRecord->number === $endedRecord->number;
            $keptRecord = $isEndedRecord ? $endedRecord : $setRecord;
            $hasEndedRecord = $hasEndedRecord || $isEndedRecord;
            $recordsOfSet->add($keptRecord);
        }
        if (!$hasEndedRecord) {
            $recordsOfSet->add($endedRecord);
        }
        return $recordsOfSet;
    }

    /** How many pictures of the set's ended runs are among `$shownReferences` */
    protected function countSetReferencesShown(DelegationSubAgentRecords $recordsOfSet, array $shownReferences): int
    {
        $shownReferenceLookup = array_fill_keys($shownReferences, true);
        $shownCount = 0;
        foreach ($recordsOfSet->getElements() as $setRecord) {
            foreach ($setRecord->hasUnfinishedRun() ? [] : $setRecord->findPictureReferencesOfCurrentRun() as $pictureReference) {
                $shownCount += isset($shownReferenceLookup[$pictureReference]) ? 1 : 0;
            }
        }
        return $shownCount;
    }

    /** The parent's widget rows: read from the database for a stored parent, else its loaded rows */
    protected function findWidgetRowsOfParent(AIConversation $parentConversation): ?AIConversationMessages
    {
        if (isset($parentConversation->id)) {
            return $this->messagesService()->findWidgetAndReactionRows($parentConversation);
        }
        return isset($parentConversation->messages) ? $parentConversation->messages : null;
    }

    /** The gallery row whose `ImageGallery` block carries `$galleryName`; null when none */
    public function findGalleryRowNamed(?AIConversationMessages $widgetRows, string $galleryName): ?AIConversationMessage
    {
        foreach ($widgetRows?->getElements() ?? [] as $widgetRow) {
            if (!str_contains((string)($widgetRow->message ?? ''), ImageGalleryConversationWidget::WIDGET_TYPE)) {
                continue;
            }
            foreach (WidgetBlocks::fromMarkdown((string)$widgetRow->message)->getWidgetJsons() as $widgetJson) {
                $widgetFields = is_string($widgetJson) ? WidgetBlocks::decodeJsonKeepingEmptyObjects($widgetJson) : $widgetJson;
                if (is_array($widgetFields) && ($widgetFields['type'] ?? null) === ImageGalleryConversationWidget::WIDGET_TYPE
                    && ($widgetFields['name'] ?? null) === $galleryName
                ) {
                    return $widgetRow;
                }
            }
        }
        return null;
    }

    /** One row as a set (the shown-references reader takes a set) */
    protected function wrapRow(AIConversationMessage $widgetRow): AIConversationMessages
    {
        $widgetRows = AIConversationMessages::newInstance();
        $widgetRows->add($widgetRow);
        return $widgetRows;
    }

    /**
     * Write the wave's gallery when its last picture run ended; null when nothing is to show (a run still going, no
     * picture, every picture shown already).
     *
     * @throws AgentRunClaimLostException
     */
    public function appendGalleryWhenThePictureRunsEnded(AIConversation $parentConversation): ?ConversationWidgetDelivery
    {
        if (!isset($parentConversation->id) || $parentConversation->isDelegation() || !$this->hasRunEndNotificationInCurrentTurn($parentConversation) || !$this->hasLoadedToolRunDelegateRows($parentConversation)) {
            return null;
        }
        try {
            $delegationSubAgentRecords = $this->messagesService()->findSubAgentRecordsOfConversation($parentConversation);
            // the widget rows are read only when a wave ended with pictures
            if ($this->buildGalleryOfEndedPictureRuns($delegationSubAgentRecords, []) === null) {
                return null;
            }
            $imageGalleryWidget = $this->buildGalleryOfEndedPictureRuns(
                $delegationSubAgentRecords,
                $this->findReferencesShownInGalleries($this->messagesService()->findWidgetAndReactionRows($parentConversation))
            );
            if ($imageGalleryWidget === null) {
                return null;
            }
            return $this->messagesService()->appendPlatformWidget($parentConversation, $imageGalleryWidget, self::GALLERY_REASON);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $galleryError) {
            $this->aiTrace('turn.subAgentPicturesGallery.failed', ['conversationId' => $parentConversation->id ?? null, 'error' => mb_substr($galleryError->getMessage(), 0, 300)]);
            return null;
        }
    }

    /**
     * The gallery of the tool runs' pictures not shown yet; null while a tool run is QUEUED or RUNNING, or when no
     * picture is left to show.
     *
     * @param string[] $shownReferences the pictures a gallery of the parent shows already
     */
    public function buildGalleryOfEndedPictureRuns(DelegationSubAgentRecords $delegationSubAgentRecords, array $shownReferences): ?ImageGalleryConversationWidget
    {
        $shownReferenceLookup = array_fill_keys($shownReferences, true);
        $imageGalleryWidget = new ImageGalleryConversationWidget();
        $pictureToolNames = [];
        $failedRunsByToolName = [];
        foreach ($delegationSubAgentRecords->getElements() as $delegationSubAgentRecord) {
            // a set's runs have their own gallery ({@see writeGalleryOfEndedSet()}): neither waited for nor shown here
            if (!$delegationSubAgentRecord->isToolRun() || $delegationSubAgentRecord->reportsRunEndInOneLine) {
                continue;
            }
            if ($delegationSubAgentRecord->hasUnfinishedRun()) {
                return null; // the wave still runs: one gallery at its end
            }
            $toolName = (string)($delegationSubAgentRecord->task->toolName ?? '');
            $currentRun = $delegationSubAgentRecord->getCurrentRun();
            if ($currentRun !== null && in_array($currentRun->status, DelegationSubAgentRun::FAILED_STATUSES, true)) {
                $failedRunsByToolName[$toolName] = ($failedRunsByToolName[$toolName] ?? 0) + 1;
                continue;
            }
            $newPictureReferences = array_values(array_filter(
                $delegationSubAgentRecord->findPictureReferencesOfCurrentRun(),
                static fn (string $pictureReference): bool => !isset($shownReferenceLookup[$pictureReference])
            ));
            if ($newPictureReferences === []) {
                continue;
            }
            $pictureToolNames[$toolName] = true;
            foreach ($newPictureReferences as $pictureReference) {
                $imageGalleryWidget->addFile($pictureReference);
            }
        }
        if ($imageGalleryWidget->files === []) {
            return null;
        }
        $failedPictureRunCount = 0;
        foreach ($failedRunsByToolName as $toolName => $failedRunCount) {
            $failedPictureRunCount += isset($pictureToolNames[$toolName]) ? $failedRunCount : 0;
        }
        $pictureCount = count($imageGalleryWidget->files);
        $imageGalleryWidget->title = $pictureCount . ' new picture' . ($pictureCount === 1 ? '' : 's')
            . ($failedPictureRunCount > 0 ? ' · ' . $failedPictureRunCount . ' failed' : '');
        $imageGalleryWidget->layout = ImageGalleryConversationWidget::LAYOUT_LARGE;
        return $imageGalleryWidget;
    }

    /** @return string[] the file references the parent's `ImageGallery` rows show */
    public function findReferencesShownInGalleries(?AIConversationMessages $widgetRows): array
    {
        $shownReferences = [];
        foreach ($widgetRows?->getElements() ?? [] as $widgetRow) {
            if (!str_contains((string)($widgetRow->message ?? ''), ImageGalleryConversationWidget::WIDGET_TYPE)) {
                continue;
            }
            foreach (WidgetBlocks::fromMarkdown((string)$widgetRow->message)->getWidgetJsons() as $widgetJson) {
                $widgetFields = is_string($widgetJson) ? WidgetBlocks::decodeJsonKeepingEmptyObjects($widgetJson) : $widgetJson;
                if (!is_array($widgetFields) || ($widgetFields['type'] ?? null) !== ImageGalleryConversationWidget::WIDGET_TYPE) {
                    continue;
                }
                foreach (is_array($widgetFields['files'] ?? null) ? $widgetFields['files'] : [] as $galleryFile) {
                    $reference = is_array($galleryFile) ? ($galleryFile['reference'] ?? null) : $galleryFile;
                    if (is_string($reference) && $reference !== '') {
                        $shownReferences[] = $reference;
                    }
                }
            }
        }
        return $shownReferences;
    }

    /**
     * Cheap pre-check: a run-end notification of a sub-agent stands in the current turn — only then can a wave have
     * ended since the last check (bounds the reads to the turns that receive run ends).
     */
    protected function hasRunEndNotificationInCurrentTurn(AIConversation $parentConversation): bool
    {
        if (!isset($parentConversation->messages)) {
            return false;
        }
        foreach ($parentConversation->messages->buildCurrentTurn()->getRows() as $turnRow) {
            if (in_array($turnRow->signalSource ?? null, [AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME], true)) {
                return true;
            }
        }
        return false;
    }

    /** Cheap pre-check on the loaded rows: a `delegate` row of a tool run (a loaded copy may be stale; the records are read fresh) */
    protected function hasLoadedToolRunDelegateRows(AIConversation $parentConversation): bool
    {
        if (!isset($parentConversation->messages)) {
            return false;
        }
        foreach ($parentConversation->messages->buildToolCallHistory()->getDelegateCallRows() as $delegateCallRow) {
            if (isset($delegateCallRow->delegationResults) && !$delegateCallRow->delegationResults->isLegacyMap()
                && $delegateCallRow->delegationResults->subAgent?->isToolRun() === true
            ) {
                return true;
            }
        }
        return false;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }
}
