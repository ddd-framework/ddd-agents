<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolJsonTextArguments;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeListArgumentsMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeListArgumentsRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/**
 * A list or object argument sent as the TEXT of a JSON array or object (a model that encoded the value twice:
 * `{"files": "[\"drive/28752\"]"}`) reaches every tool as that list or object; a string property keeps its text.
 */
class ToolArgumentsSentAsJsonTextTest extends UnitTestCase
{
    public function testAListAndAnObjectSentAsJsonTextReachTheRequestDto(): void
    {
        $methodArguments = (new MCPToolExecutorService())->buildMethodArguments(
            new ReflectionMethod(ProbeListArgumentsMCPPackage::class, 'probeViewFiles'),
            ['files' => ' ["drive/28752", "drive/28753"]', 'options' => '{"label": "cards"}', 'caption' => '["kept as text"]']
        );

        /** @var ProbeListArgumentsRequestDto $requestDto */
        $requestDto = $methodArguments[0];
        self::assertSame(['drive/28752', 'drive/28753'], $requestDto->files);
        self::assertSame('cards', $requestDto->options?->label);
        self::assertSame('["kept as text"]', $requestDto->caption, 'a string property keeps its text');
    }

    public function testAnArrayParameterSentAsJsonTextIsTheList(): void
    {
        $methodArguments = (new MCPToolExecutorService())->buildMethodArguments(
            new ReflectionMethod(ProbeListArgumentsMCPPackage::class, 'probeTagFiles'),
            ['tags' => '["a","b"]', 'label' => '[x]']
        );

        self::assertSame([['a', 'b'], '[x]'], $methodArguments);
    }

    public function testOnlyAJsonArrayOrObjectTextIsDecoded(): void
    {
        self::assertNull(MCPToolJsonTextArguments::decodeJsonArrayOrObjectText('drive/1'));
        self::assertNull(MCPToolJsonTextArguments::decodeJsonArrayOrObjectText('[not json'));
        self::assertNull(MCPToolJsonTextArguments::decodeJsonArrayOrObjectText('"[]"'));
        self::assertSame(['a' => 1], MCPToolJsonTextArguments::decodeJsonArrayOrObjectText('{"a":1}'));
        self::assertSame(
            ['files' => 'not json', 'caption' => '[1]'],
            MCPToolJsonTextArguments::decodeForRequestClass(ProbeListArgumentsRequestDto::class, ['files' => 'not json', 'caption' => '[1]'])
        );
    }
}
