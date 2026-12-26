<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The one codec every text of a private conversation passes ({@see AIConversation::isContentPrivate()}) where the
 * package writes or reads it past the entity mapping (raw SQL, JSON merges): the application encrypts, the package
 * stores. The package only decides WHEN; the application decides HOW and holds the keys.
 *
 * An application with private conversations replaces this service with a same-name subclass in
 * `App\Domain\AI\Services\Conversations\Privacy` and overrides {@see encryptContentOfConversation()},
 * {@see decryptContentOfConversation()} and {@see isContentOfConversationUnlocked()}. The defaults encrypt nothing
 * and report every private conversation as locked: a conversation marked private without a codec never writes plain
 * text, it is skipped instead.
 *
 * Stored form: an encoded text is {@see STORED_FORM_PREFIX} followed by the application's ciphertext; in a JSON column
 * it is that text as one JSON string, so the column stays valid JSON. Decoding reads the prefix, not the setting: a
 * text written before a switch to private stays readable as it is, and a private text stays readable after a switch
 * back. Status fields, ids and times are never encoded (the SQL conditions read them).
 */
class AIConversationContentCodecService extends Service
{
    /** @var string The prefix of an encoded text (a version for a later format) */
    public const string STORED_FORM_PREFIX = 'ddd-private:v1:';

    /**
     * Whether the conversation's content is private: the setting of a loaded conversation, else one read of its row.
     */
    public function isConversationContentPrivate(AIConversation|int $conversation): bool
    {
        if ($conversation instanceof AIConversation) {
            return $conversation->isContentPrivate();
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $storedSettings = $connection->fetchOne(
            'SELECT `contextRetentionSettings` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :conversationId',
            ['conversationId' => $conversation]
        );
        if (!is_string($storedSettings) || $storedSettings === '') {
            return false;
        }
        $decodedSettings = json_decode($storedSettings, true);
        return is_array($decodedSettings) && ($decodedSettings['isContentPrivate'] ?? null) === true;
    }

    /**
     * Whether the application can read and write the content of a private conversation now (it holds the key). An
     * open conversation is always unlocked.
     */
    public function isConversationContentUnlocked(AIConversation|int $conversation): bool
    {
        if (!$this->isConversationContentPrivate($conversation)) {
            return true;
        }
        return $this->isContentOfConversationUnlocked(static::getConversationId($conversation));
    }

    /**
     * Throws {@see AIConversationContentLockedException} when the conversation is private and locked; the run, the
     * reaper and the jobs call it before they touch the content.
     *
     * @throws AIConversationContentLockedException
     */
    public function assertConversationContentUnlocked(AIConversation|int $conversation): void
    {
        if (!$this->isConversationContentUnlocked($conversation)) {
            throw AIConversationContentLockedException::forConversation(static::getConversationId($conversation));
        }
    }

    /**
     * The stored form of a text: for a private conversation the encoded text ({@see STORED_FORM_PREFIX} + ciphertext),
     * for an open one the text itself. Null and '' are stored as they are.
     *
     * @param string $contentField Which column the text goes to ({@see \DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields})
     * @throws AIConversationContentLockedException the conversation is private and locked
     */
    public function encodeText(AIConversation|int $conversation, ?string $plainText, string $contentField): ?string
    {
        if ($plainText === null || $plainText === '' || static::isEncodedText($plainText)
            || !$this->isConversationContentPrivate($conversation)
        ) {
            return $plainText;
        }
        $conversationId = static::getConversationId($conversation);
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        return self::STORED_FORM_PREFIX . $this->encryptContentOfConversation($conversationId, $plainText, $contentField);
    }

    /**
     * The text of a stored form: an encoded text decrypted by the application, any other text as it is.
     *
     * @throws AIConversationContentLockedException the text is encoded and the conversation is locked
     */
    public function decodeText(AIConversation|int $conversation, ?string $storedText, string $contentField): ?string
    {
        if ($storedText === null || !static::isEncodedText($storedText)) {
            return $storedText;
        }
        $conversationId = static::getConversationId($conversation);
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        return $this->decryptContentOfConversation($conversationId, substr($storedText, strlen(self::STORED_FORM_PREFIX)), $contentField);
    }

    /**
     * The stored form of a JSON document: for a private conversation the encoded document as one JSON string, for an
     * open one the document itself. Null is stored as it is.
     *
     * @param string|null $plainJson The JSON text of the document
     * @throws AIConversationContentLockedException
     */
    public function encodeJson(AIConversation|int $conversation, ?string $plainJson, string $contentField): ?string
    {
        if ($plainJson === null || !$this->isConversationContentPrivate($conversation)) {
            return $plainJson;
        }
        if (static::isEncodedJson($plainJson)) {
            return $plainJson;
        }
        return json_encode($this->encodeText($conversation, $plainJson, $contentField), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The JSON text of a stored document: an encoded document decrypted, any other document as it is.
     *
     * @throws AIConversationContentLockedException
     */
    public function decodeJson(AIConversation|int $conversation, ?string $storedJson, string $contentField): ?string
    {
        if ($storedJson === null || !static::isEncodedJson($storedJson)) {
            return $storedJson;
        }
        return $this->decodeText($conversation, json_decode($storedJson, true), $contentField);
    }

    /**
     * A JSON document (decoded: arrays, scalars) with its content encoded, fail-closed: for a private conversation
     * every string value is encoded unless its key is a control key of the column
     * ({@see AIConversationContentFields::isControlKeyOfContentField()}: ids, states, tool and skill names, times); numbers, booleans and null stay as they are, keys (property names) stay readable, a control key holding
     * an object or list is walked by the same rule. For an open conversation the document is returned as it is.
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeJsonContent(AIConversation|int $conversation, mixed $document, string $contentField): mixed
    {
        if ($document === null || !$this->isConversationContentPrivate($conversation)) {
            return $document;
        }
        $conversationId = static::getConversationId($conversation);
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        return $this->encodeJsonContentValue($conversationId, $document, $contentField, false);
    }

    /**
     * A JSON document (decoded) with every encoded string value decoded, wherever it is (by its prefix, without a key
     * list): a document written before a switch, and a private document after a switch back, read the same way.
     *
     * @throws AIConversationContentLockedException an encoded value of a locked conversation
     */
    public function decodeJsonContent(AIConversation|int $conversation, mixed $document, string $contentField): mixed
    {
        if (is_string($document)) {
            return static::isEncodedText($document) ? $this->decodeText($conversation, $document, $contentField) : $document;
        }
        if (is_array($document)) {
            foreach ($document as $documentKey => $documentValue) {
                $document[$documentKey] = $this->decodeJsonContent($conversation, $documentValue, $contentField);
            }
        }
        return $document;
    }

    /**
     * {@see encodeJsonContent()} on a JSON text: the stored JSON text of a document. Null stays null; a text that is no
     * JSON is encoded as one text.
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeJsonDocument(AIConversation|int $conversation, ?string $plainJson, string $contentField): ?string
    {
        if ($plainJson === null || !$this->isConversationContentPrivate($conversation)) {
            return $plainJson;
        }
        $document = json_decode($plainJson, true);
        if ($document === null && trim($plainJson) !== 'null') {
            return json_encode($this->encodeText($conversation, $plainJson, $contentField), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        return json_encode($this->encodeJsonContent($conversation, $document, $contentField), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * {@see decodeJsonContent()} on a stored JSON text.
     *
     * @throws AIConversationContentLockedException
     */
    public function decodeJsonDocument(AIConversation|int $conversation, ?string $storedJson, string $contentField): ?string
    {
        if ($storedJson === null || !str_contains($storedJson, self::STORED_FORM_PREFIX)) {
            return $storedJson;
        }
        $document = json_decode($storedJson, true);
        if (!is_array($document) && !is_string($document)) {
            return $storedJson;
        }
        $decodedDocument = $this->decodeJsonContent($conversation, $document, $contentField);
        return is_string($document) ? (string)$decodedDocument : json_encode($decodedDocument, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The stored form of ONE value a statement writes into a JSON column by path (`$.result`, `$.liveNote`): encoded
     * by {@see encodeJsonContent()}'s rule for the key the path ends in.
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeJsonPathValue(AIConversation|int $conversation, mixed $value, string $contentField, string $pathKey): mixed
    {
        if ($value === null || !$this->isConversationContentPrivate($conversation)) {
            return $value;
        }
        return $this->encodeJsonContent($conversation, [$pathKey => $value], $contentField)[$pathKey];
    }

    protected function encodeJsonContentValue(int $conversationId, mixed $value, string $contentField, bool $isUnderControlKey): mixed
    {
        if (is_string($value)) {
            if ($isUnderControlKey || $value === '' || static::isEncodedText($value)) {
                return $value;
            }
            return self::STORED_FORM_PREFIX . $this->encryptContentOfConversation($conversationId, $value, $contentField);
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $valueKey => $nestedValue) {
            // a list element takes the rule of the key the list stands under
            $nestedIsUnderControlKey = is_int($valueKey) ? $isUnderControlKey : AIConversationContentFields::isControlKeyOfContentField($contentField, (string)$valueKey);
            $value[$valueKey] = $this->encodeJsonContentValue($conversationId, $nestedValue, $contentField, $nestedIsUnderControlKey);
        }
        return $value;
    }

    /**
     * A keyed hash of a text of a private conversation for a dedupe or subject key built from text (the same text gives
     * the same key; the text cannot be guessed from it): {@see calculateKeyedHashOfConversationContent()}. An open
     * conversation keeps the given fallback hash (the key as before).
     */
    public function calculateContentKeyHash(AIConversation|int $conversation, string $text, string $fallbackHash): string
    {
        if (!$this->isConversationContentPrivate($conversation)) {
            return $fallbackHash;
        }
        return $this->calculateKeyedHashOfConversationContent(static::getConversationId($conversation), $text);
    }

    /**
     * The application's keyed hash of a text of a private conversation (an HMAC with a key of its own). Default: an
     * HMAC-SHA256 with the package's fingerprint of the text ({@see \DDD\Infrastructure\Libs\Encrypt::calculateKeyedFingerprint()}).
     */
    protected function calculateKeyedHashOfConversationContent(int $conversationId, string $text): string
    {
        return \DDD\Infrastructure\Libs\Encrypt::calculateKeyedFingerprint('ddd-agents.private-content-key', $text);
    }

    /** Whether a stored text is encoded ({@see STORED_FORM_PREFIX}) */
    public static function isEncodedText(?string $storedText): bool
    {
        return $storedText !== null && str_starts_with($storedText, self::STORED_FORM_PREFIX);
    }

    /** Whether a stored JSON document is an encoded one (a JSON string holding an encoded text) */
    public static function isEncodedJson(?string $storedJson): bool
    {
        if ($storedJson === null || !str_starts_with(ltrim($storedJson), '"')) {
            return false;
        }
        $decodedValue = json_decode($storedJson, true);
        return is_string($decodedValue) && static::isEncodedText($decodedValue);
    }

    /**
     * The SQL predicate that keeps private conversations out of a search or report: `$conversationIdSql` (a column
     * holding a conversation id) does not name a private conversation.
     */
    public static function buildConversationIsNotContentPrivateSqlPredicate(string $conversationIdSql): string
    {
        $conversationsTableName = DBAIConversationModel::getTableName();
        return '(' . $conversationIdSql . ' IS NULL OR ' . $conversationIdSql . ' NOT IN (SELECT `privateConversation`.`id` FROM `'
            . $conversationsTableName . '` `privateConversation` WHERE ' . DBAIConversations::buildIsContentPrivatePredicate('privateConversation') . '))';
    }

    /**
     * Opens the issues log's private content scope when the conversation is private
     * ({@see IssuesLogService::enterPrivateContentScope()}): an error inside is logged with its class and place only.
     * Returns the state to restore with {@see restorePrivateContentScopeOf()} in `finally`; null = nothing opened. A
     * throwable that leaves the work is passed to {@see markPrivateContentThrowableOf()} before it is rethrown, so its
     * later logging keeps no text either.
     */
    public function enterPrivateContentScopeOf(AIConversation|int $conversation): ?bool
    {
        if (!$this->isConversationContentPrivate($conversation)) {
            return null;
        }
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        return $issuesLogService->enterPrivateContentScope();
    }

    /** Puts the issues log's scope back after {@see enterPrivateContentScopeOf()} (null = nothing was opened) */
    public function restorePrivateContentScopeOf(?bool $privateContentScopeOpenBefore): void
    {
        if ($privateContentScopeOpenBefore === null) {
            return;
        }
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $issuesLogService->restorePrivateContentScope($privateContentScopeOpenBefore);
    }

    /** Marks a throwable that leaves work on a private conversation ({@see IssuesLogService::markPrivateContentThrowable()}) */
    public function markPrivateContentThrowableOf(AIConversation|int $conversation, Throwable $throwable): void
    {
        if ($this->isConversationContentPrivate($conversation)) {
            IssuesLogService::markPrivateContentThrowable($throwable);
        }
    }

    /**
     * The application's encryption of one text of a private conversation. Default: none available — the conversation
     * counts as locked ({@see isContentOfConversationUnlocked()}), so this is not reached.
     *
     * @param string $contentField The column, stable per column: bind it into the ciphertext (additional data)
     * @throws AIConversationContentLockedException
     */
    protected function encryptContentOfConversation(int $conversationId, string $plainText, string $contentField): string
    {
        throw AIConversationContentLockedException::forConversation($conversationId);
    }

    /**
     * The application's decryption of one text of a private conversation (the ciphertext without the prefix). Throw
     * {@see AIConversationContentLockedException} when the key is not available.
     *
     * @throws AIConversationContentLockedException
     */
    protected function decryptContentOfConversation(int $conversationId, string $storedText, string $contentField): string
    {
        throw AIConversationContentLockedException::forConversation($conversationId);
    }

    /**
     * Whether the application holds the key of a private conversation now. Default false: without an application
     * codec a private conversation is locked.
     */
    protected function isContentOfConversationUnlocked(int $conversationId): bool
    {
        return false;
    }

    protected static function getConversationId(AIConversation|int $conversation): int
    {
        return $conversation instanceof AIConversation ? (int)$conversation->id : $conversation;
    }
}
