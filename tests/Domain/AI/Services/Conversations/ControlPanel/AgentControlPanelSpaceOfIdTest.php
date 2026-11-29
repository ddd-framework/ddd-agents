<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaces;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelSpacesService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The control panel finds the space of a row by its id ({@see AgentControlPanelSpacesService::findAgentSpaceOfId()}),
 * also when the application subclasses AgentSpace: a unique key built through the package class never matched the
 * application's elements, so every space row showed its bare id instead of its name, kind, owner and time zone.
 */
class AgentControlPanelSpaceOfIdTest extends IntegrationTestCase
{
    public function testASpaceOfTheApplicationsSubclassIsFoundByItsId(): void
    {
        $agentSpaces = AgentSpaces::newInstance();
        $applicationAgentSpace = new ApplicationAgentSpaceDouble();
        $applicationAgentSpace->id = 7;
        $agentSpaces->add($applicationAgentSpace);

        $agentControlPanelSpacesService = new AgentControlPanelSpacesService();

        $this->assertSame($applicationAgentSpace, $agentControlPanelSpacesService->findAgentSpaceOfId($agentSpaces, 7));
        $this->assertNull($agentControlPanelSpacesService->findAgentSpaceOfId($agentSpaces, 8));
    }
}

/**
 * An application's subclass of AgentSpace, as a host declares it at the same path.
 */
class ApplicationAgentSpaceDouble extends AgentSpace
{
}
