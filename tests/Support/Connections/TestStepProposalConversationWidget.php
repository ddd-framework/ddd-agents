<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;

/**
 * A proposal widget of the tests only (an event to create): the smallest subclass of the proposal base.
 */
class TestStepProposalConversationWidget extends StepProposalConversationWidget
{
    public const string WIDGET_TYPE = 'TestEventProposal';

    public const string SUMMARY = 'A test proposal.';

    public const array CHANGE_KINDS = ['CREATE'];

    public ?string $title = null;

    protected function getProposalFields(): array
    {
        return ['title' => $this->title];
    }
}
