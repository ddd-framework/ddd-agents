<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;

/**
 * The people a contacts read found, one row each (name, first e-mail, first number, organization, source): the hits of
 * `findContacts` or the members of a label (`listContactGroupMembers`). A snapshot
 * ({@see ConnectionSnapshotConversationWidget}): written by those tools once per call in an attended run, never by the
 * model, never read again by a client route. A search over every usable connection names no connection in the head;
 * each row names its own ({@see addContact()}). A row carries what the read already returned for the owner's inline
 * expand (`details`, the card body without labels) and, when another listed row shares one of its e-mails, those
 * rows' names (`sameEmailAs`, computed over the listed rows only: a hint shown grouped, not a claim of one person; the
 * model's result says which hits are one person, `samePersonAs`; the records are never merged).
 */
class ContactsListConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'ContactsList';

    public const string SUMMARY = 'The people a contacts search or a label of a connected address book holds, one row each with e-mail, number, organization and source.';

    public const string WHEN_TO_USE = 'Written by `findContacts` and `listContactGroupMembers` only (the owner sees the people they read): write one short line, never the rows again; with several different people ask which one is meant (rows sharing an e-mail are one person only when the result links them by samePersonAs; otherwise ask).';

    /** @var int The most people one list shows */
    public const int MAX_CONTACTS = 25;

    /** @var int The most values of one list field (e-mails, numbers, addresses, websites) a row's details carry */
    public const int MAX_ROW_VALUES = 5;

    /** @var int The longest notes a row's details carry (characters) */
    public const int MAX_ROW_NOTES_CHARACTERS = 280;

    /** @var int The most names one row's `sameEmailAs` hint names */
    public const int MAX_SAME_EMAIL_NAMES = 3;

    /** @var string|null The search the list answers (`findContacts`); null for the members of a label */
    public ?string $query = null;

    /** @var string|null The label whose members the list shows (`listContactGroupMembers`): its resource name */
    public ?string $groupId = null;

    /** @var string|null The label's display name; null when unknown */
    public ?string $groupName = null;

    /**
     * @var array[] The people, each `{contactId, name, primaryEmail?, primaryEmailType?, primaryPhone?,
     *     primaryPhoneType?, organization?, source, connection?, details?, sameEmailAs?}`, at most {@see MAX_CONTACTS}
     */
    public array $contacts = [];

    /** @var bool Whether more people matched than the list shows */
    public bool $hasMore = false;

    /** The list of a search for `$query`. */
    public static function forSearch(string $query): static
    {
        $contactsListWidget = new static();
        $contactsListWidget->query = $query;
        return $contactsListWidget;
    }

    /** The list of the members of one label. */
    public static function forGroup(string $groupId, ?string $groupName): static
    {
        $contactsListWidget = new static();
        $contactsListWidget->groupId = $groupId;
        $groupName = $groupName !== null ? trim($groupName) : '';
        $contactsListWidget->groupName = $groupName !== '' ? $groupName : null;
        return $contactsListWidget;
    }

    /**
     * Adds one person; past {@see MAX_CONTACTS} the list only notes that there are more.
     *
     * @param string|null $connectionName the person's connection, for a list over several connections (no head chip)
     * @return bool Whether the row was added
     */
    public function addContact(AgentConnectionContact $contact, ?string $connectionName = null): bool
    {
        if (count($this->contacts) >= self::MAX_CONTACTS) {
            $this->hasMore = true;
            return false;
        }
        $primaryEmailIndex = static::findFirstValueIndex($contact->emailAddresses);
        $primaryPhoneIndex = static::findFirstValueIndex($contact->phoneNumbers);
        $this->contacts[] = static::withoutNullWidgetFields([
            'contactId' => $contact->contactId,
            'name' => $contact->name,
            'primaryEmail' => $primaryEmailIndex !== null ? trim((string)$contact->emailAddresses[$primaryEmailIndex]) : null,
            'primaryEmailType' => $primaryEmailIndex !== null ? static::typeOrNull($contact->findValueType('emailAddresses', $primaryEmailIndex)) : null,
            'primaryPhone' => $primaryPhoneIndex !== null ? trim((string)$contact->phoneNumbers[$primaryPhoneIndex]) : null,
            'primaryPhoneType' => $primaryPhoneIndex !== null ? static::typeOrNull($contact->findValueType('phoneNumbers', $primaryPhoneIndex)) : null,
            'organization' => $contact->organization !== null && trim($contact->organization) !== '' ? trim($contact->organization) : null,
            'source' => $contact->source,
            'connection' => $connectionName,
            'details' => static::buildRowDetails($contact),
        ]);
        return true;
    }

    /**
     * What the read returned beyond the row, for the owner's inline expand (no read of its own): every e-mail and
     * number with its type, the job title, addresses, birthday, websites, short notes and the provider's page, cut to
     * {@see MAX_ROW_VALUES} per list; null when it adds nothing to the row.
     *
     * @return array<string, mixed>|null
     */
    public static function buildRowDetails(AgentConnectionContact $contact): ?array
    {
        $notes = trim((string)$contact->notes);
        $websites = [];
        foreach ($contact->websites as $website) {
            if (trim((string)$website) !== '' && count($websites) < self::MAX_ROW_VALUES) {
                $websites[] = trim((string)$website);
            }
        }
        $details = static::withoutNullWidgetFields([
            ...ContactCardConversationWidget::buildTypedListFields($contact, 'emailAddresses', self::MAX_ROW_VALUES),
            ...ContactCardConversationWidget::buildTypedListFields($contact, 'phoneNumbers', self::MAX_ROW_VALUES),
            'jobTitle' => $contact->jobTitle !== null && trim($contact->jobTitle) !== '' ? trim($contact->jobTitle) : null,
            ...ContactCardConversationWidget::buildTypedListFields($contact, 'addresses', self::MAX_ROW_VALUES),
            'birthday' => $contact->birthday,
            'websites' => $websites !== [] ? $websites : null,
            'notes' => $notes !== '' ? mb_substr($notes, 0, self::MAX_ROW_NOTES_CHARACTERS) : null,
            'webLink' => $contact->webLink,
        ]);
        $addsToTheRow = count($details['emailAddresses'] ?? []) > 1 || count($details['phoneNumbers'] ?? []) > 1
            || array_diff_key($details, array_flip(['emailAddresses', 'emailAddressTypes', 'phoneNumbers', 'phoneNumberTypes'])) !== [];
        return $addsToTheRow ? $details : null;
    }

    /**
     * The names of the other listed rows that share an e-mail with the row at `$rowIndex` (compared without case), each
     * with its connection when it differs from the row's own, at most {@see MAX_SAME_EMAIL_NAMES}.
     *
     * @return string[]
     */
    public function findSameEmailNames(int $rowIndex): array
    {
        $ownRow = $this->contacts[$rowIndex] ?? null;
        $ownEmailAddresses = $ownRow !== null ? static::findRowEmailAddresses($ownRow) : [];
        $sameEmailNames = [];
        foreach ($this->contacts as $otherRowIndex => $otherRow) {
            if ($otherRowIndex === $rowIndex || $ownEmailAddresses === [] || array_intersect($ownEmailAddresses, static::findRowEmailAddresses($otherRow)) === []) {
                continue;
            }
            $otherConnection = (string)($otherRow['connection'] ?? '');
            $otherName = (string)($otherRow['name'] ?? '');
            if ($otherConnection !== '' && $otherConnection !== (string)($ownRow['connection'] ?? '')) {
                $otherName .= ' (' . $otherConnection . ')';
            }
            if ($otherName !== '' && !in_array($otherName, $sameEmailNames, true) && count($sameEmailNames) < self::MAX_SAME_EMAIL_NAMES) {
                $sameEmailNames[] = $otherName;
            }
        }
        return $sameEmailNames;
    }

    /**
     * Every e-mail of one row, lower case: its details' list, else its first e-mail.
     *
     * @param array<string, mixed> $row
     * @return string[]
     */
    protected static function findRowEmailAddresses(array $row): array
    {
        $emailAddresses = $row['details']['emailAddresses'] ?? [$row['primaryEmail'] ?? ''];
        $normalizedEmailAddresses = [];
        foreach ((array)$emailAddresses as $emailAddress) {
            $normalizedEmailAddress = mb_strtolower(trim((string)$emailAddress));
            if ($normalizedEmailAddress !== '') {
                $normalizedEmailAddresses[] = $normalizedEmailAddress;
            }
        }
        return $normalizedEmailAddresses;
    }

    /**
     * The ids of the people the list shows, in order.
     *
     * @return string[]
     */
    public function getContactIds(): array
    {
        $contactIds = [];
        foreach ($this->contacts as $contactRow) {
            $contactIds[] = (string)($contactRow['contactId'] ?? '');
        }
        return $contactIds;
    }

    /**
     * The fields that tell two lists apart for the once-per-owner-message writer: the connection, and the search or
     * the label (a search and a label list never count for each other).
     *
     * @return array<string, int|string>
     */
    public function buildMatchingFields(): array
    {
        return [
            'connectionId' => $this->connectionId ?? '',
            'query' => $this->query ?? '',
            'groupId' => $this->groupId ?? '',
        ];
    }

    /** @param string[] $values */
    protected static function findFirstValueIndex(array $values): ?int
    {
        foreach ($values as $index => $value) {
            if (trim((string)$value) !== '') {
                return (int)$index;
            }
        }
        return null;
    }

    protected static function typeOrNull(string $type): ?string
    {
        return $type !== '' ? $type : null;
    }

    /**
     * The rows as written: each with `sameEmailAs` when other listed rows share one of its e-mails (recomputed, so a
     * restored list writes the same hint).
     *
     * @return array[]
     */
    protected function buildRowsWithSameEmailHints(): array
    {
        $rows = [];
        foreach (array_values($this->contacts) as $rowIndex => $row) {
            unset($row['sameEmailAs']);
            $sameEmailNames = $this->findSameEmailNames($rowIndex);
            if ($sameEmailNames !== []) {
                $row['sameEmailAs'] = $sameEmailNames;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'query' => $this->query,
            'groupId' => $this->groupId,
            'groupName' => $this->groupName,
            'contacts' => $this->buildRowsWithSameEmailHints(),
            'hasMore' => $this->hasMore,
        ];
    }
}
