<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use Google\Service\PeopleService\Person;

/** The Google adapter's mapping of a People API person and back, open to a test (no client, no request). */
class PersonMappingGoogleAgentConnectionAdapter extends GoogleAgentConnectionAdapter
{
    public function mapPerson(Person $person, string $source): ?AgentConnectionContact
    {
        return $this->toContact($person, $source);
    }

    public function buildPerson(AgentConnectionContact $contact): Person
    {
        return $this->toPerson($contact);
    }
}
