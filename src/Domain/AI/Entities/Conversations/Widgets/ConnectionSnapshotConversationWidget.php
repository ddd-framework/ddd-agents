<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The base of every widget that shows what a connection tool READ (a mail search, a thread, an agenda, a contact): a
 * SNAPSHOT, data-complete, written by the tool that read the data through the connection gate (its audit row, its
 * release boundary, its audience rule), never by the model ({@see IS_WRITTEN_BY_TOOLS_ONLY}). No client route reads a
 * mailbox, a calendar or a contact list again: a stored conversation shows what the agent read, with the time it was
 * read ({@see $readAt}, the widget's "as of" line).
 *
 * The connection fields name the chip in the widget's head (provider mark, name, address). A widget over several
 * connections (an agenda across calendars) leaves them null and names the connection per row. A read the model named in
 * the owner's words ({@see withTitle()}: "Unread mails · last 7 days", "This week") carries that headline.
 */
abstract class ConnectionSnapshotConversationWidget extends ConversationWidget
{
    public const string OWNER_CONTROL = 'none (read-only snapshot)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var int The longest headline kept */
    public const int MAX_TITLE_CHARACTERS = 120;

    /** @var int|null The connection the data was read through; null for a widget over several connections */
    public ?int $connectionId = null;

    /** @var string|null The connection's name as the owner knows it ({@see AgentConnection::getLabel()}) */
    public ?string $connection = null;

    /** @var string|null The connection's external address (the mailbox, the account) */
    public ?string $connectionAddress = null;

    /** @var string|null The connection's provider (GOOGLE, IMAP, …): the provider mark, and whether a link to the provider exists */
    public ?string $provider = null;

    /** @var string|null When the data was read (ISO 8601 with offset): the "as of" line */
    public ?string $readAt = null;

    /** @var string|null The headline in the owner's words, as the tool call named the read; null = the widget's own */
    public ?string $title = null;

    /** Names the connection the data was read through. */
    public function applyConnection(AgentConnection $agentConnection): static
    {
        $this->connectionId = isset($agentConnection->id) ? (int)$agentConnection->id : null;
        $this->connection = $agentConnection->getLabel();
        $this->connectionAddress = $agentConnection->externalAddress;
        $this->provider = $agentConnection->provider;
        return $this;
    }

    /** Sets the headline in the owner's words (plain text, cut to {@see MAX_TITLE_CHARACTERS}); blank = none. */
    public function withTitle(?string $title): static
    {
        $title = trim(preg_replace('/\s+/u', ' ', (string)$title) ?? '');
        $this->title = $title !== '' ? mb_substr($title, 0, static::MAX_TITLE_CHARACTERS) : null;
        return $this;
    }

    /** Stamps when the data was read; now by default. */
    public function stampReadAt(?DateTime $readAt = null): static
    {
        $this->readAt = ($readAt ?? new DateTime())->format(DateTime::ATOM);
        return $this;
    }

    /**
     * The widget's own fields, flat next to the connection fields, in block order; null fields are left out.
     *
     * @return array<string, mixed>
     */
    abstract protected function getSnapshotFields(): array;

    /** The connection fields first, then the headline, the widget's own fields and the "as of" time. */
    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields(array_merge(
            [
                'connectionId' => $this->connectionId,
                'connection' => $this->connection,
                'connectionAddress' => $this->connectionAddress,
                'provider' => $this->provider,
                'title' => $this->title,
            ],
            $this->getSnapshotFields(),
            ['readAt' => $this->readAt]
        ));
    }
}
