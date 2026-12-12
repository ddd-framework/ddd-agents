<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\RunReportTexts\AgentRunReportTexts;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Entities\Translatable\Translatable;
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
     * @var int The most files the turn-end card lists; with more left it lists these and its title names how many
     *      more lie in the drive ({@see AgentRunReportTexts::TURN_END_FILES_CAPPED_TITLE_MESSAGE}). Measured: a picture
     *      job's card listed 39 files (38 working copies) under a document already shown.
     */
    public const int MAX_FILES_IN_TURN_END_CARD = 8;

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
                $title,
                $conversation->resolveReplyLanguageCode()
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
     * The card of the files not shown yet; null when none is left. With more than {@see getMaxFilesInTurnEndCard()}
     * left it lists the first ones and its title says how many there are ({@see buildCappedCardTitle()}).
     *
     * @param string[] $fileReferences
     * @param string[] $shownReferences
     */
    public function buildCardOfFilesNotShown(string $storeName, array $fileReferences, array $shownReferences, ?string $title, ?string $languageCode = null): ?DriveFilesConversationWidget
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
        $maxFilesInCard = min(static::getMaxFilesInTurnEndCard(), DriveFilesConversationWidget::getMaxFilesPerCard());
        $trimmedTitle = $title !== null && trim($title) !== '' ? trim($title) : null;
        $driveFilesWidget = new DriveFilesConversationWidget();
        $driveFilesWidget->store = $storeName;
        $driveFilesWidget->references = array_slice($referencesNotShown, 0, $maxFilesInCard);
        if (count($referencesNotShown) > $maxFilesInCard) {
            $trimmedTitle = $this->buildCappedCardTitle($trimmedTitle, count($driveFilesWidget->references), count($referencesNotShown), $languageCode);
        }
        $driveFilesWidget->title = $trimmedTitle !== null ? mb_substr($trimmedTitle, 0, 160) : null;
        return $driveFilesWidget;
    }

    /** The most files of the turn-end card ({@see MAX_FILES_IN_TURN_END_CARD}); a host overrides it in a same-path subclass */
    public static function getMaxFilesInTurnEndCard(): int
    {
        return max(1, static::MAX_FILES_IN_TURN_END_CARD);
    }

    /**
     * The title of a capped card: "%shown% of %total% files of this reply — the others are in the drive" in the
     * owner's language, after the caller's title when there is one.
     */
    public function buildCappedCardTitle(?string $title, int $shownFileCount, int $totalFileCount, ?string $languageCode): string
    {
        $placeholders = ['shown' => (string)$shownFileCount, 'total' => (string)$totalFileCount];
        try {
            /** @var AgentOwnerFacingTextTranslationService $agentOwnerFacingTextTranslationService */
            $agentOwnerFacingTextTranslationService = DDDService::instance()->getService(AgentOwnerFacingTextTranslationService::class);
            $cappedLine = $agentOwnerFacingTextTranslationService->translateOwnerFacingText(AgentRunReportTexts::TURN_END_FILES_CAPPED_TITLE_MESSAGE, $languageCode, $placeholders);
        } catch (Throwable) {
            $cappedLine = Translatable::replacePlaceholders(AgentRunReportTexts::TURN_END_FILES_CAPPED_TITLE_MESSAGE, $placeholders);
        }
        return $title !== null ? $title . ' · ' . $cappedLine : $cappedLine;
    }

    /**
     * @return string[] the references the `DriveFiles` cards and the `ImageGallery` blocks of the rows at or after
     *      `$fromMessageIndex` show (a picture the turn showed in a gallery is shown)
     */
    public function findReferencesShownInCardsSince(?AIConversationMessages $widgetRows, int $fromMessageIndex): array
    {
        $shownReferences = [];
        foreach ($widgetRows?->getElements() ?? [] as $widgetRow) {
            $widgetRowText = (string)($widgetRow->message ?? '');
            if ((int)($widgetRow->indexInConversation ?? -1) < $fromMessageIndex
                || (!str_contains($widgetRowText, DriveFilesConversationWidget::WIDGET_TYPE) && !str_contains($widgetRowText, ImageGalleryConversationWidget::WIDGET_TYPE))
            ) {
                continue;
            }
            foreach (WidgetBlocks::fromMarkdown($widgetRowText)->getWidgetJsons() as $widgetJson) {
                $widgetFields = is_string($widgetJson) ? WidgetBlocks::decodeJsonKeepingEmptyObjects($widgetJson) : $widgetJson;
                $widgetType = is_array($widgetFields) ? ($widgetFields['type'] ?? null) : null;
                $shownEntries = match ($widgetType) {
                    DriveFilesConversationWidget::WIDGET_TYPE => $widgetFields['references'] ?? null,
                    ImageGalleryConversationWidget::WIDGET_TYPE => $widgetFields['files'] ?? null,
                    default => null,
                };
                foreach (is_array($shownEntries) ? $shownEntries : [] as $shownEntry) {
                    $reference = is_array($shownEntry) ? ($shownEntry['reference'] ?? null) : $shownEntry;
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
