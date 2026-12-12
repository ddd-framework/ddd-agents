<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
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
 */
class AIConversationSubAgentPicturesGalleryService extends Service
{
    use AITraceLogTrait;

    /** @var string The platform reason of the gallery row */
    public const string GALLERY_REASON = 'subAgentPicturesGallery';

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
            if (!$delegationSubAgentRecord->isToolRun()) {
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
