<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;

/**
 * The world the FAKE connections read while one evaluation case runs (`fakeConnectionWorld`): mails, files, chat,
 * calendars and contacts of {@see \DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter}, so a
 * case brings its own mailbox (a partner's mail with a ZIP and a spreadsheet) instead of growing the shared fixture.
 *
 * The block, one of:
 * ```
 * {"file": "config/evals/mailboxes/partner-logos.json", "mode": "merge"}
 * {"mails": [ … ], "mode": "replace"}
 * ```
 * `file` is a JSON file of the application (relative to its project directory) holding the world; else the block's
 * own keys (`mails`, `files`, `chat`, `calendars`, `events`, `contacts`, `users`) are the world. `mode` `merge`
 * (default) appends the case's lists to the configured fixture (`AI.agentConnections.adapters.FAKE.fixture`), keyed
 * maps (`users`) are merged; `replace` uses the case's world alone. A mail attachment may name `contentFile` (relative
 * to the world file's folder, or to the project directory for an inline block): its bytes become `contentBase64` and
 * `sizeBytes`, so binary attachments stay files beside the fixture.
 *
 * The runner seeds the adapter before the case's run and resets it after
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunnerService::seedFakeConnectionWorldOfCase()}). The seed lives in the
 * process that drives the agent: a tool call another process runs reads the configured fixture.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalFakeConnectionWorld extends ValueObject
{
    /** @var string Append the case's world to the configured fixture */
    public const string MODE_MERGE = 'merge';

    /** @var string Use the case's world alone */
    public const string MODE_REPLACE = 'replace';

    /** @var string[] The list keys of a world that a merge appends */
    public const array LIST_KEYS = ['mails', 'files', 'chat', 'calendars', 'events', 'contacts'];

    /** @var int The largest attachment file a world may name (bytes) */
    public const int MAX_CONTENT_FILE_BYTES = 25 * 1024 * 1024;

    /** @var array<string, mixed> The decoded block as the case states it */
    public array $fakeConnectionWorldBlock = [];

    /** @var string `merge` or `replace` */
    public string $mode = self::MODE_MERGE;

    /** The world of a case's `fakeConnectionWorld` block. */
    public static function fromCaseBlock(array $fakeConnectionWorldBlock): static
    {
        $agentEvalFakeConnectionWorld = static::newInstance();
        $agentEvalFakeConnectionWorld->fakeConnectionWorldBlock = $fakeConnectionWorldBlock;
        $agentEvalFakeConnectionWorld->mode = ($fakeConnectionWorldBlock['mode'] ?? '') === static::MODE_REPLACE ? static::MODE_REPLACE : static::MODE_MERGE;
        return $agentEvalFakeConnectionWorld;
    }

    /**
     * The world the adapter is seeded with: the case's world (its file or its own keys), attachment files resolved,
     * merged onto `$configuredWorld` unless the mode is `replace`.
     *
     * @param array<string, mixed> $configuredWorld the configured fixture
     * @return array<string, mixed>
     * @throws BadRequestException When the file is missing or no JSON object, or an attachment file cannot be read
     */
    public function buildWorld(array $configuredWorld): array
    {
        $caseWorld = $this->readCaseWorld();
        $contentFileBaseDirectory = $this->findContentFileBaseDirectory();
        $caseWorld = $this->resolveAttachmentContentFiles($caseWorld, $contentFileBaseDirectory);
        if ($this->mode === static::MODE_REPLACE) {
            return $caseWorld;
        }
        $mergedWorld = $configuredWorld;
        foreach ($caseWorld as $worldKey => $worldValue) {
            if (in_array($worldKey, static::LIST_KEYS, true) && is_array($worldValue)) {
                $mergedWorld[$worldKey] = [...array_values(is_array($mergedWorld[$worldKey] ?? null) ? $mergedWorld[$worldKey] : []), ...array_values($worldValue)];
                continue;
            }
            if (is_array($worldValue) && is_array($mergedWorld[$worldKey] ?? null)) {
                $mergedWorld[$worldKey] = array_replace($mergedWorld[$worldKey], $worldValue);
                continue;
            }
            $mergedWorld[$worldKey] = $worldValue;
        }
        return $mergedWorld;
    }

    /**
     * The folder the case's attachment files are relative to: the world file's folder, else the project directory.
     */
    protected function findContentFileBaseDirectory(): string
    {
        $worldPath = $this->findWorldFilePath();
        return $worldPath !== null ? dirname($worldPath) : rtrim(DDDService::instance()->getRootDir(), '/');
    }

    /** The path of the case's world file; null when the case states its world inline */
    protected function findWorldFilePath(): ?string
    {
        $worldFile = trim((string)($this->fakeConnectionWorldBlock['file'] ?? ''));
        if ($worldFile === '') {
            return null;
        }
        return str_starts_with($worldFile, '/') ? $worldFile : rtrim(DDDService::instance()->getRootDir(), '/') . '/' . $worldFile;
    }

    /**
     * The case's own world: the inline block, or the decoded world file.
     *
     * @return array<string, mixed>
     */
    protected function readCaseWorld(): array
    {
        $worldPath = $this->findWorldFilePath();
        if ($worldPath === null) {
            $caseWorld = $this->fakeConnectionWorldBlock;
            unset($caseWorld['mode']);
            return $caseWorld;
        }
        $worldFile = trim((string)($this->fakeConnectionWorldBlock['file'] ?? ''));
        if (!is_file($worldPath)) {
            throw new BadRequestException(sprintf('fakeConnectionWorld: the file %s does not exist', $worldFile));
        }
        $decodedWorld = json_decode((string)file_get_contents($worldPath), true);
        if (!is_array($decodedWorld)) {
            throw new BadRequestException(sprintf('fakeConnectionWorld: the file %s holds no JSON object', $worldFile));
        }
        return $decodedWorld;
    }

    /**
     * Every mail attachment's `contentFile` read into `contentBase64` and `sizeBytes`.
     *
     * @param array<string, mixed> $caseWorld
     * @return array<string, mixed>
     * @throws BadRequestException When a file cannot be read or is too large
     */
    protected function resolveAttachmentContentFiles(array $caseWorld, string $contentFileBaseDirectory): array
    {
        foreach (is_array($caseWorld['mails'] ?? null) ? $caseWorld['mails'] : [] as $mailIndex => $mail) {
            if (!is_array($mail) || !is_array($mail['attachments'] ?? null)) {
                continue;
            }
            foreach ($mail['attachments'] as $attachmentIndex => $attachment) {
                $contentFile = is_array($attachment) ? trim((string)($attachment['contentFile'] ?? '')) : '';
                if ($contentFile === '') {
                    continue;
                }
                $contentPath = str_starts_with($contentFile, '/') ? $contentFile : $contentFileBaseDirectory . '/' . $contentFile;
                if (!is_file($contentPath) || filesize($contentPath) > static::MAX_CONTENT_FILE_BYTES) {
                    throw new BadRequestException(sprintf('fakeConnectionWorld: the attachment file %s is missing or larger than %d bytes', $contentFile, static::MAX_CONTENT_FILE_BYTES));
                }
                $bytes = (string)file_get_contents($contentPath);
                unset($attachment['contentFile'], $attachment['content']);
                $attachment['contentBase64'] = base64_encode($bytes);
                $attachment['sizeBytes'] = strlen($bytes);
                $attachment['fileName'] ??= basename($contentPath);
                $caseWorld['mails'][$mailIndex]['attachments'][$attachmentIndex] = $attachment;
            }
        }
        return $caseWorld;
    }

    /**
     * The block as the case states it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->fakeConnectionWorldBlock;
    }
}
