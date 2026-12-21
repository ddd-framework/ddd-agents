<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files;

/**
 * A file a tool made and hands to an {@see \DDD\Domain\AI\Services\Files\AgentFileSink} to keep (a generated image, an
 * export): its bytes, the folder of the conversation's own drive it goes to, its name, and what the drive records
 * about it (the version comment, the description, tags, the AI mark).
 *
 * Holds raw binary, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AgentFileToStore
{
    /** @var string The file's bytes */
    public string $bytes = '';

    /** @var string Its type, read from the bytes by the caller (`image/png`) */
    public string $contentType = 'application/octet-stream';

    /** @var string The folder in the own drive, plain segments without a leading slash (`AI images`) */
    public string $folderPath = '';

    /** @var string The wished file name; the sink makes it free in the folder (`name (2).png`) and safe */
    public string $fileName = '';

    /** @var string|null The version comment: where the file came from (the tool, the model, the sources) */
    public ?string $comment = null;

    /** @var string|null The file's description (the prompt, the sources), shown in the drive and read by the agent */
    public ?string $description = null;

    /** @var string[] Tags put on the file (lower case) */
    public array $tags = [];

    /** @var string|null `AIImageKind::GENERATED` or `EDITED` for a picture an AI model made or changed; null = no AI mark */
    public ?string $aiImageKind = null;

    /**
     * @var string|null The name of the AI model that made or changed the picture (`gpt-image-1`); set together with
     *     `aiImageKind`, null for every file without an AI mark. A sink that keeps the mark in its own record keeps the
     *     name beside it (and answers it as `FileFacts::$aiModelName` of its file source); the bytes never carry it
     */
    public ?string $aiModelName = null;

    /** @var bool A third party wrote the bytes (web content); false for what the platform's own model call made */
    public bool $isContentUntrusted = false;

    /** @var int Seconds the sink may wait for the drive's malware scan to release the file (0 = do not wait) */
    public int $scanWaitSeconds = 0;

    public function getSizeBytes(): int
    {
        return strlen($this->bytes);
    }
}
