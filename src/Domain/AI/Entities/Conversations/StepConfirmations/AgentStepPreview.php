<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\StepConfirmations;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A typed picture of what a stored step changes, beside its two lines: the `OwnerStepConfirmation` widget draws a body
 * per {@see $kind} (the file tile, the old and the new name, from where to where) instead of the two text lines alone.
 * Built by the tool from what it LOADED (never the model's prose), stored on the step
 * ({@see AgentStepConfirmation::$preview}) and read with it (`GET …/stepConfirmations/{id}`). Optional: a step without
 * a preview shows its two lines as before; a kind the frontend does not know falls back to the lines.
 *
 * The data is plain JSON (scalars and lists of them, objects of them); it is shown as data, never translated, never
 * rendered as markup. A kind names its shape; the package's kinds are listed in {@see KINDS}, a host adds its own.
 */
class AgentStepPreview extends ValueObject
{
    /** @var string A change of items of a connected drive: rename, move, trash, a new folder or file, a copy */
    public const string KIND_DRIVE_ITEM_CHANGE = 'DRIVE_ITEM_CHANGE';

    /**
     * @var string A post into a chat channel (`postChatMessage`): `channelId`, `channelLabel`, `threadId`,
     *     `connectionName`, `provider`, `text` (the whole post; `isTextCut` when it was too long to store) and `files`
     *     (each `name`, `sizeBytes`) as the tool resolved them; the chat's approval card names the files by it
     */
    public const string KIND_CHAT_POST = 'CHAT_POST';

    /** @var string[] The kinds the package's frontend draws */
    public const array KINDS = [self::KIND_DRIVE_ITEM_CHANGE, self::KIND_CHAT_POST];

    /** @var int The most bytes the stored data may take (a preview names items and shows a text to confirm, never the content of files) */
    public const int MAX_DATA_BYTES = 16000;

    /** @var string The shape of {@see $data} (e.g. DRIVE_ITEM_CHANGE) */
    public string $kind = '';

    /** @var array<string, mixed> The preview's fields, as the frontend body of the kind reads them */
    public array $data = [];

    /**
     * A preview of one kind; data beyond {@see MAX_DATA_BYTES} as JSON is dropped (the lines still describe the step).
     *
     * @param array<string, mixed> $data
     */
    public static function of(string $kind, array $data): static
    {
        $agentStepPreview = new static();
        $agentStepPreview->kind = $kind;
        $agentStepPreview->data = static::fitsDataLimit($data) ? $data : [];
        return $agentStepPreview;
    }

    /**
     * Whether the data is stored as it is: encodable and at most {@see MAX_DATA_BYTES} as JSON.
     *
     * @param array<string, mixed> $data
     */
    public static function fitsDataLimit(array $data): bool
    {
        $encodedData = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encodedData) && strlen($encodedData) <= static::MAX_DATA_BYTES;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(md5($this->kind . '|' . json_encode($this->data)));
    }
}
