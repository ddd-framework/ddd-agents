<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The deliverables a turn produced that the owner never got a card for: a package that commits files at the turn's
 * end (a sandbox's `out/` folder saved into the drive) hands their references here, and every file no `DriveFiles`
 * card of the current turn shows gets one card written by the platform — after a normal end and after a budget close
 * alike (a reply that ended at its step limit could no longer call `showFiles`). Best effort: a failed write is
 * traced, never thrown.
 */
class AgentTurnDeliverablesService extends Service
{
    use AITraceLogTrait;

    /** @var string The platform reason of the card row */
    public const string DELIVERABLES_CARD_REASON = 'turnEndDeliverables';

    /**
     * Write ONE `DriveFiles` card of the files of `$fileReferences` no card of the current turn shows; null when every
     * file was shown, no file is named, or the conversation is a sub-agent (its parent shows what it delivers).
     *
     * @param string[] $fileReferences the files committed at the turn's end (`drive/812`), in order
     */
    public function showFilesCommittedAtTurnEnd(AIConversation $conversation, string $storeName, array $fileReferences, ?string $title = null): ?ConversationWidgetDelivery
    {
        if ($fileReferences === [] || !isset($conversation->id) || $conversation->isDelegation()) {
            return null;
        }
        try {
            $currentTurnInitiatorIndex = isset($conversation->messages) ? ($conversation->messages->getNewestInitiatorMessageIndex() ?? -1) : -1;
            $driveFilesWidget = $this->buildCardOfFilesNotShown(
                $storeName,
                $fileReferences,
                $this->findReferencesShownInCardsSince($this->messagesService()->findWidgetAndReactionRows($conversation), $currentTurnInitiatorIndex),
                $title
            );
            if ($driveFilesWidget === null) {
                return null;
            }
            $driveFilesWidget->widgetSelfHydrationKey = isset($conversation->agentSpace) ? $conversation->agentSpace->getWidgetSelfHydrationKey() : null;
            return $this->messagesService()->appendPlatformWidget($conversation, $driveFilesWidget, self::DELIVERABLES_CARD_REASON);
        } catch (Throwable $cardError) {
            $this->aiTrace('turn.deliverablesCard.failed', ['conversationId' => $conversation->id ?? null, 'error' => mb_substr($cardError->getMessage(), 0, 300)]);
            return null;
        }
    }

    /**
     * The card of the files not shown yet; null when none is left
     *
     * @param string[] $fileReferences
     * @param string[] $shownReferences
     */
    public function buildCardOfFilesNotShown(string $storeName, array $fileReferences, array $shownReferences, ?string $title): ?DriveFilesConversationWidget
    {
        $shownReferenceLookup = array_fill_keys($shownReferences, true);
        $referencesNotShown = [];
        foreach ($fileReferences as $fileReference) {
            if (is_string($fileReference) && $fileReference !== '' && !isset($shownReferenceLookup[$fileReference]) && !in_array($fileReference, $referencesNotShown, true)) {
                $referencesNotShown[] = $fileReference;
            }
        }
        if ($referencesNotShown === []) {
            return null;
        }
        $driveFilesWidget = new DriveFilesConversationWidget();
        $driveFilesWidget->store = $storeName;
        $driveFilesWidget->references = array_slice($referencesNotShown, 0, DriveFilesConversationWidget::getMaxFilesPerCard());
        $driveFilesWidget->title = $title !== null && trim($title) !== '' ? mb_substr(trim($title), 0, 160) : null;
        return $driveFilesWidget;
    }

    /**
     * @return string[] the references the `DriveFiles` cards of the rows at or after `$fromMessageIndex` show
     */
    public function findReferencesShownInCardsSince(?AIConversationMessages $widgetRows, int $fromMessageIndex): array
    {
        $shownReferences = [];
        foreach ($widgetRows?->getElements() ?? [] as $widgetRow) {
            if ((int)($widgetRow->indexInConversation ?? -1) < $fromMessageIndex
                || !str_contains((string)($widgetRow->message ?? ''), DriveFilesConversationWidget::WIDGET_TYPE)
            ) {
                continue;
            }
            foreach (WidgetBlocks::fromMarkdown((string)$widgetRow->message)->getWidgetJsons() as $widgetJson) {
                $widgetFields = WidgetBlocks::decodeJsonKeepingEmptyObjects($widgetJson);
                if (!is_array($widgetFields) || ($widgetFields['type'] ?? null) !== DriveFilesConversationWidget::WIDGET_TYPE) {
                    continue;
                }
                foreach (is_array($widgetFields['references'] ?? null) ? $widgetFields['references'] : [] as $reference) {
                    if (is_string($reference) && $reference !== '') {
                        $shownReferences[] = $reference;
                    }
                }
            }
        }
        return $shownReferences;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }
}
