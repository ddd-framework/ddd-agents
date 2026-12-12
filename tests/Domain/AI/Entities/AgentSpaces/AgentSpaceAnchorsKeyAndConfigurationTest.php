<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchorsConfiguration;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The wire key of an anchored space and the configuration of the kinds: only well-formed keys parse (a client's text
 * is never trusted), the record kind is reserved and never enabled, a malformed audience key falls back to the default.
 */
class AgentSpaceAnchorsKeyAndConfigurationTest extends UnitTestCase
{
    public function testTheThreeKeyFormsParseAndPrintBack(): void
    {
        self::assertSame('shared:INTERNAL_ADMINS', AgentSpaceKey::fromString('shared:INTERNAL_ADMINS')?->toString());
        self::assertSame(AgentSpaceAnchor::KIND_PERSONAL, AgentSpaceKey::fromString(' personal ')?->kind);
        $recordKey = AgentSpaceKey::fromString('record:order:42');
        self::assertSame([AgentSpaceAnchor::KIND_RECORD, 'order', 42], [$recordKey?->kind, $recordKey?->recordKind, $recordKey?->recordId]);
    }

    public function testEveryOtherTextIsNoKey(): void
    {
        foreach (['', 'shared', 'shared:', 'shared:a b', 'shared:x:y', 'personal:7', 'record:order', 'record:order:0', 'record:Order;drop:1', 'world:7', str_repeat('a', 200)] as $agentSpaceKeyText) {
            self::assertNull(AgentSpaceKey::fromString($agentSpaceKeyText), $agentSpaceKeyText);
        }
        self::assertNull(AgentSpaceKey::fromString(null));
    }

    public function testTheKindsAreOffByDefaultAndTheRecordKindIsNeverEnabled(): void
    {
        $defaultConfiguration = AgentSpaceAnchorsConfiguration::fromArray([]);
        self::assertFalse($defaultConfiguration->isAnyKindEnabled());
        self::assertSame('INTERNAL_ADMINS', $defaultConfiguration->getSharedAudienceKey());

        $configuration = AgentSpaceAnchorsConfiguration::fromArray([
            'shared' => ['enabled' => true, 'audienceKey' => 'bad key!'],
            'personal' => ['enabled' => true],
            'record' => ['enabled' => true],
        ]);
        self::assertTrue($configuration->isKindEnabled(AgentSpaceAnchor::KIND_SHARED));
        self::assertTrue($configuration->isKindEnabled(AgentSpaceAnchor::KIND_PERSONAL));
        self::assertFalse($configuration->isKindEnabled(AgentSpaceAnchor::KIND_RECORD), 'reserved for a later release');
        self::assertFalse($configuration->isKindEnabled('SOMETHING'));
        self::assertSame('INTERNAL_ADMINS', $configuration->getSharedAudienceKey(), 'a malformed key falls back');
    }

    public function testAnAnchorKnowsItsKindOnlyWhenItsColumnsMatch(): void
    {
        $sharedAnchor = AgentSpaceAnchor::newInstance();
        $sharedAnchor->kind = AgentSpaceAnchor::KIND_SHARED;
        $sharedAnchor->sharedAudienceKey = 'INTERNAL_ADMINS';
        self::assertSame(AgentSpaceAnchor::KIND_SHARED, $sharedAnchor->findKind());
        $personalWithoutOwner = AgentSpaceAnchor::newInstance();
        $personalWithoutOwner->kind = AgentSpaceAnchor::KIND_PERSONAL;
        self::assertNull($personalWithoutOwner->findKind(), 'a personal anchor without its owner is no kind');
        $recordAnchor = AgentSpaceAnchor::newInstance();
        $recordAnchor->kind = AgentSpaceAnchor::KIND_RECORD;
        $recordAnchor->recordKind = 'order';
        $recordAnchor->recordId = 1;
        self::assertFalse($recordAnchor->isShared() || $recordAnchor->isPersonal(), 'a record anchor is neither shared nor personal');
    }
}
