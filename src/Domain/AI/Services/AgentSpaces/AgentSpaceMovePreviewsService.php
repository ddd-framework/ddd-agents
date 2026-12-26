<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceMovePreview;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\AttachedFilesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The read-only PREVIEW of a move of a conversation into another space ({@see AgentSpaceMovesService}): what the owner
 * should know before confirming. Nothing is written, no space is created.
 *
 * - WHETHER: the move's own checks ({@see AgentSpaceMovesService::findReasonAgainstMove()},
 *   {@see AgentSpaceMovesService::findReasonAgainstMoveToApplicationAgentSpace()}) without the confirmation: a reason,
 *   or none and whether the sharing must be confirmed. A move that is not possible gets no counts (nothing of the
 *   target is read for it).
 * - FILES: the references the conversation names (the `AttachedFiles` blocks of its messages, the `DriveFiles` widgets
 *   of the agent's answers) that the owner reads in the source space and the target space does not show
 *   ({@see AgentDriveStoresService::findFileCardsUnlessTheStoreFails()} with each space's widget hydration key, under
 *   the owner's rights). A store that fails counts its files as staying behind (`isFileCountComplete` false). A
 *   target not created yet is read as "no space".
 * - CONNECTIONS: the connections the conversation can use in the source space (released to it, or the owner's own
 *   where nobody else reads) that the target does not reach: no release to the target the owner is a member of, and
 *   the owner's own connection only where nobody else reads the target.
 * - MEMORIES never move: the memories of the source space stay with it, the owner's own memories hold everywhere they
 *   held; the preview says so (`sourceSpaceMemoriesStayBehind`).
 *
 * Override points (same-path subclass): {@see self::findFileReferencesOfConversation()},
 * {@see self::findReadableFileReferencesInAgentSpace()}, {@see self::isConnectionUsableInTargetAgentSpace()}.
 */
class AgentSpaceMovePreviewsService extends Service
{
    /** @var string The refusal of a preview that names no target or two (HTTP 400) */
    public const string ONE_TARGET_REQUIRED_MESSAGE = 'Name exactly one target: the key of an anchored space or the id of a space.';

    /** @var int The most messages whose file references are read */
    public const int MAX_MESSAGES_READ = 500;

    /** @var int The most file references compared */
    public const int MAX_FILE_REFERENCES = 500;

    /**
     * The preview of moving `$aIConversation` of `$account` into `$targetAgentSpaceKey` (an anchored space) or
     * `$targetAgentSpaceId` (an application space) — exactly one of them.
     *
     * @throws BadRequestException no target or two
     * @throws ForbiddenException `feature_not_available`
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function buildMovePreview(AIConversation $aIConversation, Account $account, ?AgentSpaceKey $targetAgentSpaceKey, ?int $targetAgentSpaceId): AgentSpaceMovePreview
    {
        if (($targetAgentSpaceKey === null) === ($targetAgentSpaceId === null || $targetAgentSpaceId < 1)) {
            throw new BadRequestException(static::ONE_TARGET_REQUIRED_MESSAGE);
        }
        $agentSpaceMovePreview = new AgentSpaceMovePreview();
        $agentSpaceMovePreview->aiConversationId = (int)$aIConversation->id;
        $agentSpaceMovePreview->targetAgentSpaceKey = $targetAgentSpaceKey?->toString();
        $agentSpaceMovesService = $this->getAgentSpaceMovesService();
        $sharingNotConfirmedMessages = [
            AgentSpaceMovesService::SHARING_NOT_CONFIRMED_MESSAGE,
            AgentSpaceMovesService::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE,
            AgentSpaceMovesService::SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE,
        ];
        $reasonAgainstMove = $targetAgentSpaceKey !== null
            ? $agentSpaceMovesService->findReasonAgainstMove($aIConversation, $account, $targetAgentSpaceKey, false)
            : $agentSpaceMovesService->findReasonAgainstMoveToApplicationAgentSpace($aIConversation, $account, (int)$targetAgentSpaceId, false);
        if ($reasonAgainstMove !== null && in_array($reasonAgainstMove, $sharingNotConfirmedMessages, true)) {
            $agentSpaceMovePreview->isSharingConfirmationRequired = true;
            $reasonAgainstMove = null;
        }
        $agentSpaceMovePreview->reasonAgainstMove = $reasonAgainstMove;
        $sourceAgentSpaceId = isset($aIConversation->agentSpaceId) ? (int)$aIConversation->agentSpaceId : null;
        $agentSpaceMovePreview->sourceSpaceMemoriesStayBehind = $sourceAgentSpaceId !== null;
        if ($reasonAgainstMove !== null) {
            return $agentSpaceMovePreview;
        }
        $targetAgentSpace = $targetAgentSpaceKey !== null
            ? $this->findExistingAgentSpaceOfKey($account, $targetAgentSpaceKey)
            : $this->findAgentSpacePastRights((int)$targetAgentSpaceId);
        $agentSpaceMovePreview->targetAgentSpaceId = $targetAgentSpace !== null && isset($targetAgentSpace->id) ? (int)$targetAgentSpace->id : null;
        $agentSpaceMovePreview->isTargetReadByOthers = $targetAgentSpaceKey !== null ? $targetAgentSpaceKey->kind !== AgentSpaceAnchor::KIND_PERSONAL : true;
        $sourceAgentSpace = $sourceAgentSpaceId !== null ? $this->findAgentSpacePastRights($sourceAgentSpaceId) : null;

        $this->countFileReferencesStayingBehind($agentSpaceMovePreview, $aIConversation, $sourceAgentSpace, $targetAgentSpace);
        $agentSpaceMovePreview->connectionNamesNotUsableInTarget = $this->findConnectionNamesNotUsableInTarget(
            $aIConversation,
            $account,
            $sourceAgentSpaceId,
            $agentSpaceMovePreview->targetAgentSpaceId,
            $agentSpaceMovePreview->isTargetReadByOthers
        );
        return $agentSpaceMovePreview;
    }

    /**
     * Sets the count of the files that stay behind on `$agentSpaceMovePreview` (see the class comment).
     */
    protected function countFileReferencesStayingBehind(
        AgentSpaceMovePreview $agentSpaceMovePreview,
        AIConversation $aIConversation,
        ?AgentSpace $sourceAgentSpace,
        ?AgentSpace $targetAgentSpace
    ): void {
        try {
            $fileReferencesByStoreName = $this->findFileReferencesOfConversation((int)$aIConversation->id);
        } catch (AIConversationContentLockedException) {
            // a private conversation whose content is locked: its widgets cannot be read, the count is not complete
            $agentSpaceMovePreview->isFileCountComplete = false;
            return;
        }
        $sourceHydrationKey = $sourceAgentSpace?->getWidgetSelfHydrationKey();
        $targetHydrationKey = $targetAgentSpace?->getWidgetSelfHydrationKey();
        $referencesStayingBehind = [];
        foreach ($fileReferencesByStoreName as $storeName => $fileReferences) {
            $sourceReadableReferences = $this->findReadableFileReferencesInAgentSpace((string)$storeName, $fileReferences, $sourceHydrationKey);
            if ($sourceReadableReferences === null || $sourceReadableReferences === []) {
                continue;
            }
            $targetReadableReferences = $this->findReadableFileReferencesInAgentSpace((string)$storeName, $sourceReadableReferences, $targetHydrationKey);
            if ($targetReadableReferences === null) {
                $agentSpaceMovePreview->isFileCountComplete = false;
                $targetReadableReferences = [];
            }
            foreach (array_diff($sourceReadableReferences, $targetReadableReferences) as $referenceStayingBehind) {
                $referencesStayingBehind[$referenceStayingBehind] = true;
            }
        }
        $agentSpaceMovePreview->fileReferencesStayingBehindCount = count($referencesStayingBehind);
    }

    /**
     * OVERRIDE POINT: the file references `$aIConversationId` names, by drive store: the references of the
     * `DriveFiles` widgets under their store, the references of the `AttachedFiles` blocks under every store (a store
     * answers only its own). Read raw from the conversation's newest {@see self::MAX_MESSAGES_READ} messages that carry
     * such a block; at most {@see self::MAX_FILE_REFERENCES} references. The texts of a private conversation are stored
     * encoded and no LIKE matches them: they are read page by page, decoded and narrowed in PHP
     * ({@see self::findDecodedWidgetMessageTextsOfPrivateConversation()}).
     *
     * @return array<string, string[]>
     * @throws AIConversationContentLockedException the conversation is private and locked
     */
    protected function findFileReferencesOfConversation(int $aIConversationId): array
    {
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        if ($aIConversationContentCodecService->isConversationContentPrivate($aIConversationId)) {
            $messageTexts = $this->findDecodedWidgetMessageTextsOfPrivateConversation($aIConversationId);
        } else {
            $sqlDialect = EntityManagerFactory::getDialect();
            /** @var DBAIConversationMessageModel $messageModelClass the application's model of the table, when it derived one */
            $messageModelClass = AIConversationMessage::getRepoClassInstance()::BASE_ORM_MODEL;
            $messageTable = $sqlDialect->quote($messageModelClass::getTableName());
            $messageColumn = $sqlDialect->quote('message');
            $messageTexts = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
                'SELECT ' . $messageColumn . ' FROM ' . $messageTable
                . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND (' . $messageColumn . ' LIKE ? OR ' . $messageColumn . ' LIKE ?)'
                . ' ORDER BY ' . $sqlDialect->quote('id') . ' DESC LIMIT ' . (int)static::MAX_MESSAGES_READ,
                [$aIConversationId, '%' . AttachedFilesConversationWidget::WIDGET_TYPE . '%', '%' . DriveFilesConversationWidget::WIDGET_TYPE . '%']
            );
        }
        $driveStoreNames = $this->getAgentDriveStoresService()->findDriveStoreNames();
        $fileReferencesByStoreName = [];
        $referenceCount = 0;
        foreach ($messageTexts as $messageText) {
            foreach (WidgetBlocks::fromMarkdown((string)$messageText)->getElements() as $widgetBlock) {
                $fields = $widgetBlock->getFieldsAsArray() ?? [];
                $storeNames = [];
                $references = [];
                if ($widgetBlock->isOfType(DriveFilesConversationWidget::WIDGET_TYPE)) {
                    $storeNames = is_string($fields['store'] ?? null) && $fields['store'] !== '' ? [$fields['store']] : [];
                    $references = is_array($fields['references'] ?? null) ? $fields['references'] : [];
                } elseif ($widgetBlock->isOfType(AttachedFilesConversationWidget::WIDGET_TYPE)) {
                    $storeNames = $driveStoreNames;
                    foreach (is_array($fields['files'] ?? null) ? $fields['files'] : [] as $attachedFile) {
                        if (is_array($attachedFile) && is_string($attachedFile['reference'] ?? null)) {
                            $references[] = $attachedFile['reference'];
                        }
                    }
                }
                foreach ($references as $reference) {
                    if (!is_string($reference) || $reference === '' || $referenceCount >= static::MAX_FILE_REFERENCES) {
                        continue;
                    }
                    $referenceCount++;
                    foreach ($storeNames as $storeName) {
                        $fileReferencesByStoreName[$storeName][$reference] = $reference;
                    }
                }
            }
        }
        foreach ($fileReferencesByStoreName as $storeName => $fileReferences) {
            $fileReferencesByStoreName[$storeName] = array_values($fileReferences);
        }
        return $fileReferencesByStoreName;
    }

    /** @var int The pages of {@see self::MAX_MESSAGES_READ} rows a private conversation's preview reads at most */
    public const int PRIVATE_CONVERSATION_MAX_MESSAGE_PAGES_READ = 10;

    /**
     * The decoded texts of a private conversation's newest messages that name a file widget (`AttachedFiles`,
     * `DriveFiles`), newest first, at most {@see self::MAX_MESSAGES_READ}: the rows are read by id descending in pages,
     * at most {@see self::PRIVATE_CONVERSATION_MAX_MESSAGE_PAGES_READ}, and narrowed after the decode (the LIKE of an
     * open conversation cannot match an encoded text).
     *
     * @return string[]
     * @throws AIConversationContentLockedException
     */
    protected function findDecodedWidgetMessageTextsOfPrivateConversation(int $aIConversationId): array
    {
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        $sqlDialect = EntityManagerFactory::getDialect();
        /** @var DBAIConversationMessageModel $messageModelClass the application's model of the table, when it derived one */
        $messageModelClass = AIConversationMessage::getRepoClassInstance()::BASE_ORM_MODEL;
        $messageTable = $sqlDialect->quote($messageModelClass::getTableName());
        $idColumn = $sqlDialect->quote('id');
        $widgetMessageTexts = [];
        $belowMessageId = PHP_INT_MAX;
        for ($pageNumber = 0; $pageNumber < static::PRIVATE_CONVERSATION_MAX_MESSAGE_PAGES_READ; $pageNumber++) {
            $messageRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
                'SELECT ' . $idColumn . ', ' . $sqlDialect->quote('message') . ' FROM ' . $messageTable
                . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND ' . $idColumn . ' < ? AND ' . $sqlDialect->quote('message') . ' IS NOT NULL'
                . ' ORDER BY ' . $idColumn . ' DESC LIMIT ' . (int)static::MAX_MESSAGES_READ,
                [$aIConversationId, $belowMessageId]
            );
            foreach ($messageRows as $messageRow) {
                $belowMessageId = (int)$messageRow['id'];
                $decodedText = (string)$aIConversationContentCodecService->decodeText($aIConversationId, (string)$messageRow['message'], AIConversationContentFields::MESSAGE_TEXT);
                if (str_contains($decodedText, AttachedFilesConversationWidget::WIDGET_TYPE) || str_contains($decodedText, DriveFilesConversationWidget::WIDGET_TYPE)) {
                    $widgetMessageTexts[] = $decodedText;
                    if (count($widgetMessageTexts) >= static::MAX_MESSAGES_READ) {
                        return $widgetMessageTexts;
                    }
                }
            }
            if (count($messageRows) < static::MAX_MESSAGES_READ) {
                break;
            }
        }
        return $widgetMessageTexts;
    }

    /**
     * OVERRIDE POINT: of `$fileReferences`, those the store `$storeName` shows the viewer in the space whose widget
     * hydration key is `$widgetSelfHydrationKey` (null = no space); null when the store is not installed or failed.
     *
     * @param string[] $fileReferences
     * @return string[]|null
     */
    protected function findReadableFileReferencesInAgentSpace(string $storeName, array $fileReferences, ?int $widgetSelfHydrationKey): ?array
    {
        if ($fileReferences === []) {
            return [];
        }
        $agentDriveFiles = $this->getAgentDriveStoresService()->findFileCardsUnlessTheStoreFails($storeName, $fileReferences, $widgetSelfHydrationKey);
        if ($agentDriveFiles === null) {
            return null;
        }
        $readableReferences = [];
        foreach ($agentDriveFiles->getElements() as $agentDriveFile) {
            if ($agentDriveFile->reference !== '' && in_array($agentDriveFile->reference, $fileReferences, true)) {
                $readableReferences[$agentDriveFile->reference] = $agentDriveFile->reference;
            }
        }
        return array_values($readableReferences);
    }

    /**
     * The names of the connections the conversation can use in `$sourceAgentSpaceId` that `$targetAgentSpaceId` does not
     * reach (see the class comment); sorted, none while connections are off.
     *
     * @return string[]
     */
    protected function findConnectionNamesNotUsableInTarget(
        AIConversation $aIConversation,
        Account $account,
        ?int $sourceAgentSpaceId,
        ?int $targetAgentSpaceId,
        bool $isTargetReadByOthers
    ): array {
        $ownerAccountId = (int)($aIConversation->accountId ?? $account->id ?? 0);
        $agentConnectionsService = $this->getAgentConnectionsService();
        $sourceReach = AgentConnectionReach::inSpace($sourceAgentSpaceId);
        $sourceReach->aIConversationId = (int)$aIConversation->id;
        try {
            $candidateConnections = $agentConnectionsService->findUsableConnectionsOfAccount($ownerAccountId, $sourceReach);
        } catch (Throwable) {
            return [];
        }
        $connectionNames = [];
        foreach ($candidateConnections->getElements() as $agentConnection) {
            try {
                if ($agentConnectionsService->getAccessOfAccount($agentConnection, $ownerAccountId, $sourceReach) === null) {
                    continue;
                }
                if (!$this->isConnectionUsableInTargetAgentSpace($agentConnection, $ownerAccountId, $targetAgentSpaceId, $isTargetReadByOthers)) {
                    $connectionNames[$agentConnection->getLabel()] = $agentConnection->getLabel();
                }
            } catch (Throwable) {
                // a connection whose access cannot be read is not named
            }
        }
        sort($connectionNames);
        return array_values($connectionNames);
    }

    /**
     * OVERRIDE POINT: whether the owner `$ownerAccountId` reaches `$agentConnection` in the target space: its own
     * connection where nobody else reads the target, else an active release to the target space the owner is a member
     * of. A target not created yet has no release.
     */
    protected function isConnectionUsableInTargetAgentSpace(AgentConnection $agentConnection, int $ownerAccountId, ?int $targetAgentSpaceId, bool $isTargetReadByOthers): bool
    {
        $isOwnersOwnConnection = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $ownerAccountId;
        if ($isOwnersOwnConnection && !$isTargetReadByOthers) {
            return true;
        }
        if ($targetAgentSpaceId === null) {
            return false;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection, $targetAgentSpaceId)->getElements() as $agentConnectionRelease) {
            if ((int)($agentConnectionRelease->agentSpaceId ?? 0) === $targetAgentSpaceId) {
                return $agentConnectionsService->findMemberAgentSpaceIds($ownerAccountId, [$targetAgentSpaceId]) !== [];
            }
        }
        return false;
    }

    /** The anchored space of `$agentSpaceKey` for `$account` when it exists; never created here */
    protected function findExistingAgentSpaceOfKey(Account $account, AgentSpaceKey $agentSpaceKey): ?AgentSpace
    {
        $agentSpaceAnchorsService = $this->getAgentSpaceAnchorsService();
        return match ($agentSpaceKey->kind) {
            AgentSpaceAnchor::KIND_PERSONAL => $agentSpaceAnchorsService->findPersonalAgentSpaceOfAccount($account),
            AgentSpaceAnchor::KIND_SHARED => $agentSpaceAnchorsService->findSharedAgentSpace((string)$agentSpaceKey->sharedAudienceKey),
            default => null,
        };
    }

    protected function findAgentSpacePastRights(int $agentSpaceId): ?AgentSpace
    {
        if ($agentSpaceId < 1) {
            return null;
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $agentSpacesService->find($agentSpaceId, false);
        } catch (Throwable) {
            $agentSpace = null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    protected function getAgentSpaceMovesService(): AgentSpaceMovesService
    {
        /** @var AgentSpaceMovesService $agentSpaceMovesService */
        $agentSpaceMovesService = DDDService::instance()->getService(AgentSpaceMovesService::class);
        return $agentSpaceMovesService;
    }

    protected function getAgentSpaceAnchorsService(): AgentSpaceAnchorsService
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService;
    }

    protected function getAgentDriveStoresService(): AgentDriveStoresService
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        return $agentDriveStoresService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
