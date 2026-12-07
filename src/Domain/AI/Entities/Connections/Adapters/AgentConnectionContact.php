<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One person of a contact source: My Contacts (read/write), Other contacts (saved from mail,
 * read-only) or the directory (read-only). A person is an external record: equal e-mail is a hint, never an identity.
 */
class AgentConnectionContact extends ValueObject
{
    public const string SOURCE_CONTACTS = 'CONTACTS';
    public const string SOURCE_OTHER_CONTACTS = 'OTHER_CONTACTS';
    public const string SOURCE_DIRECTORY = 'DIRECTORY';

    /** @var string[] */
    public const array SOURCES = [self::SOURCE_CONTACTS, self::SOURCE_OTHER_CONTACTS, self::SOURCE_DIRECTORY];

    /** @var string[] The writable sources (only contact-based people can be written) */
    public const array WRITABLE_SOURCES = [self::SOURCE_CONTACTS];

    /** @var array<string, string> Each list of values that carries a type per value => its list of types */
    public const array TYPED_VALUE_FIELDS = [
        'emailAddresses' => 'emailAddressTypes',
        'phoneNumbers' => 'phoneNumberTypes',
        'addresses' => 'addressTypes',
    ];

    /** @var string The provider's resource name (people/c123, otherContacts/c456) */
    public string $contactId = '';
    /** @var string|null The source's stable id (metadata.sources), survives a changed resource name */
    public ?string $sourceId = null;
    /** @var string|null The etag of the read; an update is bound to it (stale → read again, new diff) */
    public ?string $etag = null;
    public string $name = '';
    /** @var string[] */
    public array $emailAddresses = [];
    /**
     * @var string[] The type of each e-mail, by the index of `emailAddresses`: the provider's type (`work`, `home`,
     *     `other`) or the owner's own label; '' = none
     */
    public array $emailAddressTypes = [];
    /** @var string[] */
    public array $phoneNumbers = [];
    /** @var string[] The type of each number, by the index of `phoneNumbers` (`mobile`, `work`, `home`, `main` … or the owner's own label); '' = none */
    public array $phoneNumberTypes = [];
    public ?string $organization = null;
    public ?string $jobTitle = null;
    /** @var string|null Free text written by others (third-party content) */
    public ?string $notes = null;
    /** @var string[] The resource names of the labels (contact groups) the person belongs to */
    public array $labels = [];
    /** @var string[] Postal addresses, each formatted as one line by the provider */
    public array $addresses = [];
    /** @var string[] The type of each address, by the index of `addresses` (`home`, `work`, `other` or the owner's own label); '' = none */
    public array $addressTypes = [];
    /** @var string|null The birthday: `Y-m-d`, or `--m-d` when the provider knows no year */
    public ?string $birthday = null;
    /** @var string[] Websites as the provider stores them (third-party text, never loaded) */
    public array $websites = [];
    /** @var string|null The person's page at the provider (own contacts only); null when there is none */
    public ?string $webLink = null;
    /** @var string CONTACTS, OTHER_CONTACTS or DIRECTORY; in a search over all connections prefixed with the connection's name */
    public string $source = self::SOURCE_CONTACTS;
    /** @var bool Whether the person has a photo (the photo itself never leaves the backend) */
    public bool $hasPhoto = false;
    /** @var string|null Set in a result when other hits share an e-mail with this one (their names): a hint, not yet one person */
    public ?string $sameEmailAs = null;
    /**
     * @var string|null Set in a result when other hits share an e-mail AND the name (case, accents and whitespace folded)
     *     with this one: the same person, the records are not merged; null when a name is missing on either side
     */
    public ?string $samePersonAs = null;
    /** @var string[] Lines describing host records linked to the person (host hook; empty without one) */
    public array $hostLinks = [];

    /**
     * The type of the value at `$index` of a typed list ({@see TYPED_VALUE_FIELDS}); '' when it has none.
     */
    public function findValueType(string $valuesFieldName, int $index): string
    {
        $typesFieldName = self::TYPED_VALUE_FIELDS[$valuesFieldName] ?? null;
        return $typesFieldName !== null ? trim((string)(($this->{$typesFieldName})[$index] ?? '')) : '';
    }

    /**
     * The type this person gives `$value` in a typed list (the same value compared without case and, for a number,
     * without spaces and punctuation); '' when the value is not in the list or has no type.
     */
    public function findTypeOfValue(string $valuesFieldName, string $value): string
    {
        $normalizedValue = static::normalizeTypedValue($valuesFieldName, $value);
        foreach ($this->{$valuesFieldName} ?? [] as $index => $ownValue) {
            if (static::normalizeTypedValue($valuesFieldName, (string)$ownValue) === $normalizedValue) {
                return $this->findValueType($valuesFieldName, (int)$index);
            }
        }
        return '';
    }

    /**
     * Replaces a typed list ({@see TYPED_VALUE_FIELDS}) with `$values` and keeps the types aligned: a value this person
     * already had keeps its type, else the type one of `$typeSources` gives it (the donor of a merge), else none.
     *
     * @param string[] $values
     */
    public function replaceTypedValues(string $valuesFieldName, array $values, ?AgentConnectionContact $typeSource = null): static
    {
        $typesFieldName = self::TYPED_VALUE_FIELDS[$valuesFieldName];
        $types = [];
        foreach (array_values($values) as $value) {
            $type = $this->findTypeOfValue($valuesFieldName, (string)$value);
            if ($type === '' && $typeSource !== null) {
                $type = $typeSource->findTypeOfValue($valuesFieldName, (string)$value);
            }
            $types[] = $type;
        }
        $this->{$valuesFieldName} = array_values($values);
        $this->{$typesFieldName} = array_filter($types, 'strlen') !== [] ? $types : [];
        return $this;
    }

    /** A value of a typed list as compared: trimmed, lower case; a number also without spaces and punctuation */
    protected static function normalizeTypedValue(string $valuesFieldName, string $value): string
    {
        $normalizedValue = mb_strtolower(trim($value));
        return $valuesFieldName === 'phoneNumbers' ? (string)preg_replace('/[\s().\-\/]/u', '', $normalizedValue) : $normalizedValue;
    }

    public function isWritable(): bool
    {
        return in_array($this->source, self::WRITABLE_SOURCES, true);
    }

    public function describeForApproval(): string
    {
        return implode("\n", array_filter([
            'Contact: ' . $this->name,
            $this->emailAddresses !== [] ? 'E-mail: ' . implode(', ', $this->emailAddresses) : null,
            $this->phoneNumbers !== [] ? 'Phone: ' . implode(', ', $this->phoneNumbers) : null,
            $this->organization !== null ? 'Organization: ' . $this->organization : null,
            $this->jobTitle !== null ? 'Job title: ' . $this->jobTitle : null,
            $this->notes !== null ? 'Notes: ' . $this->notes : null,
            $this->labels !== [] ? 'Labels: ' . implode(', ', $this->labels) : null,
        ]));
    }
}
