<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Imap;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionResponseTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * A minimal IMAP4rev1 client over implicit TLS (port 993): LOGIN, SELECT, UID SEARCH, UID FETCH (headers, flags and
 * body structure, the body, one body part), APPEND, LOGOUT. Only
 * what the mail capability needs; literals are sent synchronously. Every string sent to the server is quoted, so a
 * search text cannot inject a command. The host is checked by {@see MailServerEndpointGuard} (public addresses only,
 * port 993) and the connect goes to the checked address. A fetched message is capped at {@see getMaximumMessageBytes()} (the host setting
 * `AI.agentConnections.operationLimits.imapMessageMaxBytes`, default {@see MAXIMUM_MESSAGE_BYTES}); the protocol caps
 * of every other answer ({@see MAXIMUM_RESPONSE_BYTES}) are fixed.
 */
#[Exclude]
class ImapClient
{
    /** @var resource */
    protected $stream;

    protected int $tagCounter = 0;

    /** @var string[] The literals of the last command's answer, as received (bytes, not split into lines) */
    protected array $lastLiterals = [];

    public const int TIMEOUT_SECONDS = 20;

    /**
     * @var int The most bytes of one message read when `operationLimits.imapMessageMaxBytes` is not set (attachments
     *      beyond are cut; the text part comes first in practice)
     */
    public const int MAXIMUM_MESSAGE_BYTES = 10_485_760;

    /**
     * @var int The most bytes of one message read whatever `operationLimits.imapMessageMaxBytes` says (50 MB): the whole
     *      message is held in the worker's memory
     */
    public const int MAXIMUM_MESSAGE_BYTES_CEILING = 52_428_800;

    /** @var int What the answer of a message fetch may carry beyond the message itself (the FETCH line, flags, the tag) */
    public const int MESSAGE_FETCH_OVERHEAD_BYTES = 65_536;

    /** @var int The most bytes of all untagged lines of one command */
    public const int MAXIMUM_RESPONSE_BYTES = 4_000_000;

    /** @throws AgentConnectionRefusedException wrong credentials */
    public static function open(string $host, int $port, string $username, string $password): static
    {
        $imapClient = new static();
        $errorNumber = 0;
        $errorText = '';
        $publicIp = MailServerEndpointGuard::resolvePublicAddress($host, $port, MailServerEndpointGuard::IMAP_PORTS);
        $sslContext = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $stream = @stream_socket_client(MailServerEndpointGuard::buildSocketAddress('ssl', $publicIp, $port), $errorNumber, $errorText, static::TIMEOUT_SECONDS, STREAM_CLIENT_CONNECT, $sslContext);
        if ($stream === false) {
            throw new AgentConnectionProviderException("IMAP connection to $host:$port failed: $errorText");
        }
        stream_set_timeout($stream, static::TIMEOUT_SECONDS);
        $imapClient->stream = $stream;
        $imapClient->readLine();
        [$status] = $imapClient->command('LOGIN ' . static::quote($username) . ' ' . static::quote($password));
        if ($status !== 'OK') {
            throw new AgentConnectionRefusedException('The IMAP server refused the login.');
        }
        return $imapClient;
    }

    public function select(string $mailbox): void
    {
        [$status, , $statusLine] = $this->command('SELECT ' . static::quote($mailbox));
        if ($status !== 'OK') {
            throw new AgentConnectionProviderException('IMAP SELECT failed: ' . $statusLine);
        }
    }

    /** @return int[] */
    public function searchUids(string $text): array
    {
        $criteria = trim($text) === '' ? 'ALL' : 'TEXT ' . static::quote($text);
        [$status, $lines] = $this->command('UID SEARCH CHARSET UTF-8 ' . $criteria);
        if ($status !== 'OK') {
            [$status, $lines] = $this->command('UID SEARCH ' . $criteria);
        }
        $uids = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '* SEARCH')) {
                foreach (preg_split('/\s+/', trim(substr($line, 8))) ?: [] as $uid) {
                    if (ctype_digit($uid)) {
                        $uids[] = (int)$uid;
                    }
                }
            }
        }
        return $uids;
    }

    /** @return array<string, string> lower-case header => value */
    public function fetchHeaders(int $uid): array
    {
        [, $lines] = $this->command("UID FETCH $uid (BODY.PEEK[HEADER.FIELDS (FROM TO CC SUBJECT DATE MESSAGE-ID AUTHENTICATION-RESULTS X-AGENT-COMPOSED)])");
        $headers = [];
        $currentName = null;
        foreach ($lines as $line) {
            if (str_starts_with($line, '*') || $line === ')' || $line === '') {
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $currentName !== null) {
                $headers[$currentName] .= ' ' . trim($line);
                continue;
            }
            $colonPosition = strpos($line, ':');
            if ($colonPosition !== false) {
                $currentName = mb_strtolower(substr($line, 0, $colonPosition));
                if (isset($headers[$currentName]) && $currentName === 'authentication-results') {
                    // only the topmost Authentication-Results counts (the receiving server's); later ones are ignored
                    $currentName = 'ignored-authentication-results';
                }
                $headers[$currentName] = trim(substr($line, $colonPosition + 1));
            }
        }
        return $headers;
    }

    /**
     * The flags and the body structure of a message as the server answers them (the untagged lines joined), read by
     * {@see ImapFetchResponseParser}. Reads no content and sets no flag.
     */
    public function fetchFlagsAndBodyStructure(int $uid): string
    {
        [, $lines] = $this->command("UID FETCH $uid (FLAGS BODYSTRUCTURE)");
        return implode("\r\n", $lines);
    }

    /** The text of a message: the first text/plain part, else the stripped HTML; decoded */
    public function fetchPlainBody(int $uid): string
    {
        $maximumMessageBytes = $this->getMaximumMessageBytes();
        // the answer is the message plus its frame: bounded by the message cap, the other commands keep the protocol cap
        [, $lines] = $this->command("UID FETCH $uid (BODY.PEEK[]<0." . $maximumMessageBytes . '>)', max(static::MAXIMUM_RESPONSE_BYTES, $maximumMessageBytes + static::MESSAGE_FETCH_OVERHEAD_BYTES));
        $messageLines = [];
        foreach ($lines as $line) {
            if (!str_starts_with($line, '* ') && $line !== ')') {
                $messageLines[] = $line;
            }
        }
        return MimeTextExtractor::extractPlainText(implode("\r\n", $messageLines));
    }

    /**
     * The MIME headers of one body part (`BODY.PEEK[<part>.MIME]`): lower-case header => value. Sets no flag.
     *
     * @return array<string, string>
     */
    public function fetchBodyPartMimeHeaders(int $uid, string $partNumber): array
    {
        static::requirePartNumber($partNumber);
        $this->command("UID FETCH $uid (BODY.PEEK[$partNumber.MIME])");
        $headers = [];
        $currentName = null;
        foreach (preg_split('/\r\n/', $this->lastLiterals[0] ?? '') ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $currentName !== null) {
                $headers[$currentName] .= ' ' . trim($line);
                continue;
            }
            $colonPosition = strpos($line, ':');
            if ($colonPosition !== false) {
                $currentName = mb_strtolower(substr($line, 0, $colonPosition));
                $headers[$currentName] = trim(substr($line, $colonPosition + 1));
            }
        }
        return $headers;
    }

    /**
     * The content of one body part as the server stores it (still in its transfer encoding), `BODY.PEEK[<part>]`; sets
     * no flag. An answer over `$maximumEncodedBytes` is refused while it arrives, never cut. Empty when the server
     * sends no literal (the part does not exist).
     *
     * @throws AgentConnectionResponseTooLargeException over the cap
     */
    public function fetchBodyPart(int $uid, string $partNumber, int $maximumEncodedBytes): string
    {
        static::requirePartNumber($partNumber);
        $tag = $this->nextTag();
        fwrite($this->stream, "$tag UID FETCH $uid (BODY.PEEK[$partNumber])\r\n");
        $this->readUntilTag($tag, max(1, $maximumEncodedBytes) + 4096);
        return $this->lastLiterals[0] ?? '';
    }

    /** A body part number of IMAP (`2`, `1.2`): digits and dots only, so it can never carry a command */
    protected static function requirePartNumber(string $partNumber): void
    {
        if (preg_match('/^[0-9]{1,4}(\.[0-9]{1,4}){0,7}$/', $partNumber) !== 1) {
            throw new AgentConnectionRefusedException('An IMAP body part is named by its part number (such as 2 or 1.2).');
        }
    }

    public function append(string $mailbox, string $mimeText, string $flags): void
    {
        $tag = $this->nextTag();
        fwrite($this->stream, "$tag APPEND " . static::quote($mailbox) . " $flags {" . strlen($mimeText) . "}\r\n");
        $continuation = $this->readLine();
        if (!str_starts_with($continuation, '+')) {
            throw new AgentConnectionProviderException('IMAP APPEND refused: ' . $continuation);
        }
        fwrite($this->stream, $mimeText . "\r\n");
        [$status, , $statusLine] = $this->readUntilTag($tag);
        if ($status !== 'OK') {
            throw new AgentConnectionProviderException('IMAP APPEND failed: ' . $statusLine);
        }
    }

    public function logout(): void
    {
        if (is_resource($this->stream)) {
            $this->command('LOGOUT');
            fclose($this->stream);
        }
    }

    /**
     * @param int|null $maximumResponseBytes the most bytes of the answer; null = {@see MAXIMUM_RESPONSE_BYTES}
     * @return array{0: string, 1: string[], 2: string} status, untagged lines, status line
     */
    protected function command(string $command, ?int $maximumResponseBytes = null): array
    {
        $tag = $this->nextTag();
        fwrite($this->stream, "$tag $command\r\n");
        return $this->readUntilTag($tag, $maximumResponseBytes);
    }

    /**
     * The most bytes of one message read: `AI.agentConnections.operationLimits.imapMessageMaxBytes`, 64 KB …
     * {@see MAXIMUM_MESSAGE_BYTES_CEILING}
     */
    public function getMaximumMessageBytes(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::IMAP_MESSAGE_MAX_BYTES, static::MAXIMUM_MESSAGE_BYTES, 65_536, static::MAXIMUM_MESSAGE_BYTES_CEILING);
    }

    /**
     * @param int|null $maximumResponseBytes the most bytes of the answer; null = {@see MAXIMUM_RESPONSE_BYTES}
     * @return array{0: string, 1: string[], 2: string}
     */
    protected function readUntilTag(string $tag, ?int $maximumResponseBytes = null): array
    {
        $maximumResponseBytes ??= static::MAXIMUM_RESPONSE_BYTES;
        $lines = [];
        $this->lastLiterals = [];
        $readBytes = 0;
        while (true) {
            $line = $this->readLine();
            $readBytes += strlen($line);
            if ($readBytes > $maximumResponseBytes) {
                throw new AgentConnectionResponseTooLargeException('The IMAP answer is larger than ' . $maximumResponseBytes . ' bytes.');
            }
            if (str_starts_with($line, $tag . ' ')) {
                $status = strtoupper((string)(explode(' ', $line)[1] ?? ''));
                return [$status, $lines, $line];
            }
            // a literal {n}: read exactly n bytes, then continue
            if (preg_match('/\{(\d+)\}$/', $line, $matches)) {
                if ((int)$matches[1] > $maximumResponseBytes - $readBytes) {
                    throw new AgentConnectionResponseTooLargeException('An IMAP literal is larger than ' . $maximumResponseBytes . ' bytes.');
                }
                $readBytes += (int)$matches[1];
                $lines[] = $line;
                $literal = '';
                while (strlen($literal) < (int)$matches[1]) {
                    $chunk = fread($this->stream, (int)$matches[1] - strlen($literal));
                    if ($chunk === false || $chunk === '') {
                        throw new AgentConnectionProviderException('IMAP connection closed in a literal.');
                    }
                    $literal .= $chunk;
                }
                $this->lastLiterals[] = $literal;
                foreach (preg_split('/\r\n/', $literal) ?: [] as $literalLine) {
                    $lines[] = $literalLine;
                }
                continue;
            }
            $lines[] = $line;
        }
    }

    protected function readLine(): string
    {
        $line = fgets($this->stream);
        if ($line === false) {
            throw new AgentConnectionProviderException('IMAP connection closed.');
        }
        return rtrim($line, "\r\n");
    }

    protected function nextTag(): string
    {
        return 'A' . str_pad((string)++$this->tagCounter, 4, '0', STR_PAD_LEFT);
    }

    public static function quote(string $value): string
    {
        return '"' . str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', ' ', ' '], $value) . '"';
    }
}
