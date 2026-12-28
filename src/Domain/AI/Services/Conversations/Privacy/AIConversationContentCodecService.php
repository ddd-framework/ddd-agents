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
    /**
     * @var array<int, true> Conversations made private in this process ({@see noteContentPrivacyChangeOfConversation()}):
     *      an object of such a conversation loaded before the switch is treated as private too
     */
    protected static array $conversationIdsMadePrivateInThisProcess = [];

    /**
     * @var array<int, bool> The target state of the conversations whose content privacy is being changed right now
     *      ({@see enterContentPrivacyChangeOfConversation()}): it wins over {@see isConversationContentPrivate()} for
     *      every write path of the codec while the change runs. Never serialised, never returned.
     */
    protected static array $contentPrivacyTargetsOfChangesInProgress = [];

    /** @var string The prefix of an encoded text (a version for a later format) */
    public const string STORED_FORM_PREFIX = 'ddd-private:v1:';

    /** @var int The length of the keyed hash of a memory ({@see calculateMemoryContentKeyHash()}): the column holds 32 */
    public const int MEMORY_CONTENT_KEY_HASH_LENGTH = 32;

    /**
     * Whether the conversation's content is private: the setting of a loaded conversation, else one read of its row.
     */
    /**
     * Whether private conversations are in use in this application: it replaced this service with a codec of its own
     * (a subclass). Without one no private text can be stored at all, so the package reads no privacy setting from the
     * database (open conversations pay nothing); a loaded conversation that says it is private is still treated as
     * private (and locked: the default codec encrypts nothing).
     */
    public function isPrivateContentInUse(): bool
    {
        return get_class($this) !== self::class;
    }

    public function isConversationContentPrivate(AIConversation|int $conversation): bool
    {
        $contentPrivacyTarget = static::findContentPrivacyTargetOfChangeInProgress(static::getConversationId($conversation));
        if ($contentPrivacyTarget !== null) {
            return $contentPrivacyTarget;
        }
        // a conversation made private in this process (e.g. by a tool in the middle of a turn) is private for every
        // object of it, also one loaded before the switch
        if (isset(static::$conversationIdsMadePrivateInThisProcess[static::getConversationId($conversation)])) {
            return true;
        }
        if ($conversation instanceof AIConversation) {
            return $conversation->isContentPrivate();
        }
        if (!$this->isPrivateContentInUse()) {
            return false;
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
     * Notes a switch of a conversation's privacy in this process ({@see AIConversation::setContentPrivate()}): from a
     * switch to private on, every object of the conversation counts as private, also one loaded before; a switch back
     * removes the note.
     */
    public static function noteContentPrivacyChangeOfConversation(int $conversationId, bool $isContentPrivate): void
    {
        if ($isContentPrivate) {
            static::$conversationIdsMadePrivateInThisProcess[$conversationId] = true;
            return;
        }
        unset(static::$conversationIdsMadePrivateInThisProcess[$conversationId]);
    }

    /**
     * Forgets every switch noted in this process ({@see noteContentPrivacyChangeOfConversation()}): a Messenger worker
     * calls it before each job (the row carries the setting), tests call it in `tearDown()`.
     */
    public static function forgetContentPrivacyChangesOfThisProcess(): void
    {
        static::$conversationIdsMadePrivateInThisProcess = [];
    }

    /**
     * Tells the codec the target state of a conversation whose content privacy is being changed
     * ({@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService}): until
     * {@see restoreContentPrivacyChangeOfConversation()} every write path of the codec ({@see resolveContentPrivacyOfConversation()},
     * the entity mapping of the package's repositories included) follows `$makeContentPrivate`, whatever an
     * application's {@see isConversationContentPrivate()} answers meanwhile. Returns the target noted before (null =
     * none), to pass to the restore in `finally`.
     */
    public static function enterContentPrivacyChangeOfConversation(int $conversationId, bool $makeContentPrivate): ?bool
    {
        $contentPrivacyTargetBefore = static::$contentPrivacyTargetsOfChangesInProgress[$conversationId] ?? null;
        static::$contentPrivacyTargetsOfChangesInProgress[$conversationId] = $makeContentPrivate;
        return $contentPrivacyTargetBefore;
    }

    /** Puts back the target noted before {@see enterContentPrivacyChangeOfConversation()} (null = none) */
    public static function restoreContentPrivacyChangeOfConversation(int $conversationId, ?bool $contentPrivacyTargetBefore): void
    {
        if ($contentPrivacyTargetBefore === null) {
            unset(static::$contentPrivacyTargetsOfChangesInProgress[$conversationId]);
            return;
        }
        static::$contentPrivacyTargetsOfChangesInProgress[$conversationId] = $contentPrivacyTargetBefore;
    }

    /** The target state of a content privacy change running now for the conversation; null = no change runs */
    public static function findContentPrivacyTargetOfChangeInProgress(int $conversationId): ?bool
    {
        return static::$contentPrivacyTargetsOfChangesInProgress[$conversationId] ?? null;
    }

    /**
     * Whether the content of the conversation is written private now: the target of a content privacy change that
     * runs for it ({@see enterContentPrivacyChangeOfConversation()}), else {@see isConversationContentPrivate()}. Every
     * write path of the codec and of the package's entity mapping asks this, so an application that overrides
     * {@see isConversationContentPrivate()} (and switched its own binding before or after the change) never makes the
     * change write the wrong form.
     */
    public function resolveContentPrivacyOfConversation(AIConversation|int $conversation): bool
    {
        return static::findContentPrivacyTargetOfChangeInProgress(static::getConversationId($conversation))
            ?? $this->isConversationContentPrivate($conversation);
    }

    /**
     * Throws {@see AIConversationContentLockedException} unless the application holds the key of the conversation
     * now, whatever its privacy says: a content privacy change needs the key in both directions (to encode, to
     * decode).
     *
     * @throws AIConversationContentLockedException
     */
    public function assertContentKeyOfConversationAvailable(int $conversationId): void
    {
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
    }

    /**
     * The stored form of a text of a conversation being made private: encoded, whatever the conversation's privacy
     * answers now. '' and a stored form of this conversation stay as they are (never encoded twice).
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeTextForContentPrivacyChange(int $conversationId, string $text, string $contentField): string
    {
        if ($text === '' || $this->isStoredFormOfConversation($conversationId, $text, $contentField)) {
            return $text;
        }
        $this->assertContentKeyOfConversationAvailable($conversationId);
        return self::STORED_FORM_PREFIX . $this->encryptContentOfConversation($conversationId, $text, $contentField);
    }

    /**
     * A JSON document (decoded) of a conversation being made private, encoded by the rule of
     * {@see encodeJsonContent()}, whatever the conversation's privacy answers now; values encoded already stay.
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeJsonContentForContentPrivacyChange(int $conversationId, mixed $document, string $contentField): mixed
    {
        if ($document === null) {
            return null;
        }
        $this->assertContentKeyOfConversationAvailable($conversationId);
        return $this->encodeJsonContentValue($conversationId, $document, $contentField, AIConversationContentFields::KEY_ROLE_STRUCTURAL, '');
    }

    /**
     * The keyed hash a private conversation stores for a key built from text ({@see calculateContentKeyHash()} of a
     * private conversation), whatever the conversation's privacy answers now.
     */
    public function calculateKeyedContentHashForContentPrivacyChange(int $conversationId, string $text): string
    {
        return $this->calculateKeyedHashOfConversationContent($conversationId, $text);
    }

    /**
     * Whether the application can read and write the content of a private conversation now (it holds the key). An
     * open conversation is always unlocked.
     */
    public function isConversationContentUnlocked(AIConversation|int $conversation): bool
    {
        if (!$this->resolveContentPrivacyOfConversation($conversation)) {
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
        if ($plainText === null || $plainText === '' || !$this->resolveContentPrivacyOfConversation($conversation)) {
            return $plainText;
        }
        $conversationId = static::getConversationId($conversation);
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        // a stored form of this conversation is not encoded twice; a text that only looks like one is encoded
        if ($this->isStoredFormOfConversation($conversationId, $plainText, $contentField)) {
            return $plainText;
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
        if ($plainJson === null || !$this->resolveContentPrivacyOfConversation($conversation)) {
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
     * every string value is encoded unless it stands under a control key at the top or inside a structural key, or on
     * a control path of the column ({@see AIConversationContentFields::findRoleOfKey()}); below a content key (tool
     * arguments, a result) every string is encoded whatever its key is called. Numbers, booleans, null and the
     * property names stay readable. For an open conversation the document is returned as it is.
     *
     * @throws AIConversationContentLockedException
     */
    public function encodeJsonContent(AIConversation|int $conversation, mixed $document, string $contentField): mixed
    {
        if ($document === null || !$this->resolveContentPrivacyOfConversation($conversation)) {
            return $document;
        }
        $conversationId = static::getConversationId($conversation);
        if (!$this->isContentOfConversationUnlocked($conversationId)) {
            throw AIConversationContentLockedException::forConversation($conversationId);
        }
        return $this->encodeJsonContentValue($conversationId, $document, $contentField, AIConversationContentFields::KEY_ROLE_STRUCTURAL, '');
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
        } elseif ($document instanceof \stdClass) {
            // a decoded JSON object stays an object (an empty one too), so the document reads back byte for byte
            foreach (get_object_vars($document) as $documentKey => $documentValue) {
                $document->$documentKey = $this->decodeJsonContent($conversation, $documentValue, $contentField);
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
        if ($plainJson === null || !$this->resolveContentPrivacyOfConversation($conversation)) {
            return $plainJson;
        }
        $document = json_decode($plainJson, false);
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
        $document = json_decode($storedJson, false);
        if (!is_array($document) && !is_object($document) && !is_string($document)) {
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
        if ($value === null || !$this->resolveContentPrivacyOfConversation($conversation)) {
            return $value;
        }
        return $this->encodeJsonContent($conversation, [$pathKey => $value], $contentField)[$pathKey];
    }

    /**
     * Walks one value of a JSON document: `$keyRole` is the role of the key it stands under
     * ({@see AIConversationContentFields::KEY_ROLE_STRUCTURAL} at the top), `$documentPath` its dotted path.
     */
    protected function encodeJsonContentValue(int $conversationId, mixed $value, string $contentField, string $keyRole, string $documentPath): mixed
    {
        if (is_string($value)) {
            if ($keyRole === AIConversationContentFields::KEY_ROLE_CONTROL || $value === ''
                || ($keyRole === AIConversationContentFields::KEY_ROLE_CONTENT && AIConversationContentFields::isControlPathOfContentField($contentField, $documentPath))
                || $this->isStoredFormOfConversation($conversationId, $value, $contentField)
            ) {
                return $value;
            }
            return self::STORED_FORM_PREFIX . $this->encryptContentOfConversation($conversationId, $value, $contentField);
        }
        if ($value instanceof \stdClass) {
            // a decoded JSON object stays an object (an empty one too)
            foreach (get_object_vars($value) as $valueKey => $nestedValue) {
                // a numbered entry (a map keyed by run number) takes the role of the key it stands under, as a list element
                $nestedKeyRole = $keyRole === AIConversationContentFields::KEY_ROLE_STRUCTURAL && !is_int($valueKey) && !ctype_digit((string)$valueKey)
                    ? AIConversationContentFields::findRoleOfKey($contentField, (string)$valueKey)
                    : $keyRole;
                $value->$valueKey = $this->encodeJsonContentValue($conversationId, $nestedValue, $contentField, $nestedKeyRole, $documentPath === '' ? (string)$valueKey : $documentPath . '.' . $valueKey);
            }
            return $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $valueKey => $nestedValue) {
            $nestedDocumentPath = $documentPath === '' ? (string)$valueKey : $documentPath . '.' . $valueKey;
            $nestedKeyRole = match (true) {
                // a list element (or a numbered entry) takes the role of the key the list stands under
                is_int($valueKey) || ctype_digit((string)$valueKey) => $keyRole,
                // a key counts by its name only at the top and inside a structural key
                $keyRole === AIConversationContentFields::KEY_ROLE_STRUCTURAL => AIConversationContentFields::findRoleOfKey($contentField, (string)$valueKey),
                default => $keyRole,
            };
            $value[$valueKey] = $this->encodeJsonContentValue($conversationId, $nestedValue, $contentField, $nestedKeyRole, $nestedDocumentPath);
        }
        return $value;
    }

    /**
     * Whether a text is a stored form this codec wrote for the conversation (the prefix, and the application decrypts
     * it): a text that only begins like one (typed by a person) is encoded like any other text.
     *
     * @throws AIConversationContentLockedException
     */
    protected function isStoredFormOfConversation(int $conversationId, string $text, string $contentField): bool
    {
        if (!static::isEncodedText($text)) {
            return false;
        }
        try {
            $this->decryptContentOfConversation($conversationId, substr($text, strlen(self::STORED_FORM_PREFIX)), $contentField);
            return true;
        } catch (AIConversationContentLockedException $aiConversationContentLockedException) {
            throw $aiConversationContentLockedException;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A keyed hash of a text of a private conversation for a dedupe or subject key built from text (the same text gives
     * the same key; the text cannot be guessed from it): {@see calculateKeyedHashOfConversationContent()}. An open
     * conversation keeps the given fallback hash (the key as before).
     */
    public function calculateContentKeyHash(AIConversation|int $conversation, string $text, string $fallbackHash): string
    {
        if (!$this->resolveContentPrivacyOfConversation($conversation)) {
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

    /**
     * The keyed hash of a memory of a private conversation (its `contentHash`, the dedupe key): keyed per agent space,
     * not per conversation, so two private conversations of one space find the same fact as one memory. 32 characters
     * (the column). `$normalizedContent` is {@see \DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory::normalizeContentForHash()}.
     */
    public function calculateMemoryContentKeyHash(int $agentSpaceId, string $normalizedContent): string
    {
        return substr($this->calculateKeyedHashOfAgentSpaceMemoryContent($agentSpaceId, $normalizedContent), 0, self::MEMORY_CONTENT_KEY_HASH_LENGTH);
    }

    /**
     * The application's keyed hash of a memory text of a private conversation of a space (an HMAC with a key of its
     * own; equal for equal text in one space). Default: the package's fingerprint of the space and the text
     * ({@see \DDD\Infrastructure\Libs\Encrypt::calculateKeyedFingerprint()}).
     */
    protected function calculateKeyedHashOfAgentSpaceMemoryContent(int $agentSpaceId, string $normalizedContent): string
    {
        return \DDD\Infrastructure\Libs\Encrypt::calculateKeyedFingerprint('ddd-agents.private-memory-key', $agentSpaceId . '|' . $normalizedContent);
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
