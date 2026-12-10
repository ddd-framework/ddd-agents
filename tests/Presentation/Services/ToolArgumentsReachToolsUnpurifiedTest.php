<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarEvent;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeHydrationOverridingRequestDto;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeMarkupArgumentsMCPController;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeMarkupArgumentsMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeShellCommandRequestDto;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeWorkspaceFileWriteRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tool arguments reach the tool byte for byte: the executor hydrates a tool's request DTO without the framework's
 * HTML purification (which emptied every SVG, HTML, XML or JSX string), on the agent loop's path and on the HTTP-MCP
 * mount. The sinks keep their own output guard, and a browser request to an HTTP endpoint is still purified.
 */
class ToolArgumentsReachToolsUnpurifiedTest extends UnitTestCase
{
    protected const string SVG_CONTENT = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><circle cx="32" cy="32" r="30" fill="#e33"/><script>alert(1)</script></svg>';

    protected const string HTML_CONTENT = "<!DOCTYPE html>\n<html><head><style>p { color: red; }</style></head><body><p onclick=\"go()\">A &amp; B</p></body></html>";

    protected const string XML_CONTENT = "<?xml version=\"1.0\"?>\n<feed><entry id=\"1\">Tom &amp; Jerry</entry></feed>";

    protected const string JSX_CONTENT = "export function Logo() {\n  return <div className=\"logo\" onClick={() => go()}>{'<b>'} & co</div>;\n}";

    /**
     * @return array<string, array{0: string}>
     */
    public static function markupContents(): array
    {
        return [
            'svg' => [self::SVG_CONTENT],
            'html' => [self::HTML_CONTENT],
            'xml' => [self::XML_CONTENT],
            'jsx' => [self::JSX_CONTENT],
        ];
    }

    #[DataProvider('markupContents')]
    public function testAFileWriteReceivesItsContentByteIdentical(string $markupContent): void
    {
        $arguments = ['path' => 'out/logo.svg', 'content' => $markupContent];
        $methodArguments = (new MCPToolExecutorService())->buildMethodArguments(new ReflectionMethod(ProbeMarkupArgumentsMCPPackage::class, 'writeProbeWorkspaceFile'), $arguments);

        /** @var ProbeWorkspaceFileWriteRequestDto $requestDto */
        $requestDto = $methodArguments[0];
        self::assertInstanceOf(ProbeWorkspaceFileWriteRequestDto::class, $requestDto);
        self::assertSame($markupContent, $requestDto->content);
        self::assertSame('out/logo.svg', $requestDto->path);
    }

    #[DataProvider('markupContents')]
    public function testAShellHeredocReceivesItsBodyByteIdentical(string $markupContent): void
    {
        $command = "cat > out/file <<'EOF'\n" . $markupContent . "\nEOF";
        $arguments = ['command' => $command, 'workingFolder' => '<work>/', 'runLabel' => '<b>label</b>'];
        $methodArguments = (new MCPToolExecutorService())->buildMethodArguments(new ReflectionMethod(ProbeMarkupArgumentsMCPPackage::class, 'runProbeShellCommand'), $arguments);

        /** @var ProbeShellCommandRequestDto $requestDto */
        $requestDto = $methodArguments[0];
        self::assertSame($command, $requestDto->command);
        // the copies of the arguments in the query and the headers are not purified either
        self::assertSame('<work>/', $requestDto->workingFolder);
        self::assertSame('<b>label</b>', $requestDto->runLabel);
    }

    #[DataProvider('markupContents')]
    public function testADtoWithItsOwnHydrationStepKeepsItAndReceivesTheContentByteIdentical(string $markupContent): void
    {
        $methodArguments = (new MCPToolExecutorService())->buildMethodArguments(new ReflectionMethod(ProbeMarkupArgumentsMCPPackage::class, 'writeProbeFileThroughOwnHydration'), ['content' => $markupContent]);

        /** @var ProbeHydrationOverridingRequestDto $requestDto */
        $requestDto = $methodArguments[0];
        self::assertTrue($requestDto->isOwnHydrationStepRun);
        self::assertSame($markupContent, $requestDto->content);
    }

    public function testARequiredArgumentThatIsMissingIsStillRefused(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('workingFolder');
        (new MCPToolExecutorService())->buildMethodArguments(new ReflectionMethod(ProbeMarkupArgumentsMCPPackage::class, 'runProbeShellCommand'), ['command' => 'ls']);
    }

    public function testTheHttpMcpMountHandsOnTheArgumentsAsSent(): void
    {
        $requestBody = json_encode([
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'tools/call',
            'params' => ['name' => 'writeProbeWorkspaceFile', 'arguments' => ['path' => 'logo.svg', 'content' => self::SVG_CONTENT]],
        ], JSON_THROW_ON_ERROR);
        $request = new Request([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], $requestBody);
        /** @var ProbeMarkupArgumentsMCPController $mcpController */
        $mcpController = self::instantiateWithoutConstructor(ProbeMarkupArgumentsMCPController::class);

        $arguments = self::invokeMethod($mcpController, 'findToolCallArgumentsAsSent', [$request]);
        self::assertSame(['path' => 'logo.svg', 'content' => self::SVG_CONTENT], $arguments);

        $emptyArgumentsRequest = new Request([], [], [], [], [], [], '{"method": "tools/call", "params": {"name": "x", "arguments": {}}}');
        self::assertSame([], self::invokeMethod($mcpController, 'findToolCallArgumentsAsSent', [$emptyArgumentsRequest]));
        self::assertNull(self::invokeMethod($mcpController, 'findToolCallArgumentsAsSent', [new Request([], [], [], [], [], [], 'not json')]));
    }

    public function testABrowserRequestToAnHttpEndpointIsStillPurified(): void
    {
        $requestBody = json_encode(['path' => 'logo.svg', 'content' => '<p>Hello</p><script>alert(1)</script><img src="x" onerror="alert(2)">'], JSON_THROW_ON_ERROR);
        $request = new Request([], [], [], [], [], ['CONTENT_TYPE' => 'application/json'], $requestBody);
        $requestDto = new ProbeWorkspaceFileWriteRequestDto();
        $requestDto->setPropertiesFromRequest($request);

        self::assertStringContainsString('Hello', (string)$requestDto->content);
        self::assertStringNotContainsString('<script', (string)$requestDto->content);
        self::assertStringNotContainsString('onerror', (string)$requestDto->content);
    }

    public function testAnHtmlMailBodyArgumentIsSanitisedAtOutput(): void
    {
        $bodyText = "Hello **team**, [open](javascript:alert(4))\n\n<script>alert(1)</script><a href=\"javascript:alert(2)\">x</a><img src=\"https://tracker.example/p.gif\"><div onmouseover=\"alert(3)\">y</div>";
        $htmlBody = AgentConnectionMimeMessageBuilder::buildHtmlBody($bodyText);

        self::assertStringContainsString('<strong>team</strong>', $htmlBody);
        // markup the model wrote is text in the mail, never an element
        self::assertStringNotContainsString('<script', $htmlBody);
        self::assertDoesNotMatchRegularExpression('/<a\s[^>]*href="javascript:/i', $htmlBody);
        self::assertStringNotContainsString('<img', $htmlBody);
        self::assertStringNotContainsString('<div', $htmlBody);
        self::assertStringContainsString('&lt;script&gt;', $htmlBody);
    }

    public function testACalendarDescriptionWithMarkupIsSanitisedAtOutputAndPlainTextStaysAsWritten(): void
    {
        $calendarEvent = new AgentConnectionCalendarEvent();
        $calendarEvent->description = '<b>Agenda</b><script>alert(1)</script><img src="x" onerror="alert(2)">';
        $providerDescription = (string)$calendarEvent->buildDescriptionForProvider();
        self::assertStringContainsString('<b>Agenda</b>', $providerDescription);
        self::assertStringNotContainsString('<script', $providerDescription);
        self::assertStringNotContainsString('onerror', $providerDescription);

        $calendarEvent->description = "Bring snacks & drinks.\nRoom \"Blue\"";
        self::assertSame("Bring snacks & drinks.\nRoom \"Blue\"", $calendarEvent->buildDescriptionForProvider());
        $calendarEvent->description = null;
        self::assertNull($calendarEvent->buildDescriptionForProvider());
    }
}
