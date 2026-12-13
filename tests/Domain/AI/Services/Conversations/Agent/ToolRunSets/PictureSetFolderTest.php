<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunSets;

use DDD\Domain\AI\Entities\Files\Images\AgentImageSetItem;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A picture set with a `folder`: each picture lands in the own drive's folder as exactly `<label>.png` (a label used
 * twice gets ` (2)`), the start result names every path, the folder is checked as a folder of the own drive.
 */
class PictureSetFolderTest extends TestCase
{
    /** @param string[] $labels */
    protected function buildSetRequest(array $labels, ?string $folder): AgentImageSetGenerateRequestDto
    {
        $agentImageSetGenerateRequestDto = new AgentImageSetGenerateRequestDto();
        $agentImageSetGenerateRequestDto->sharedDescription = 'Flat watercolour';
        $agentImageSetGenerateRequestDto->folder = $folder;
        foreach ($labels as $label) {
            $agentImageSetItem = new AgentImageSetItem();
            $agentImageSetItem->label = $label;
            $agentImageSetItem->prompt = 'a ' . $label;
            $agentImageSetGenerateRequestDto->items[] = $agentImageSetItem;
        }
        return $agentImageSetGenerateRequestDto;
    }

    public function testEveryPictureOfAFolderSetHasItsExactPathInTheStartResult(): void
    {
        $delegationTasks = AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($this->buildSetRequest(['lion', 'Lion', 'zebra/foal', "tiger\u{202E}"], '/work/flashcards/img/'));

        self::assertSame('work/flashcards/img', $delegationTasks[0]['toolArguments']['folder']);
        $picturePaths = AgentImageGenerationMCPPackage::buildPicturePathsOfSet($delegationTasks);
        self::assertSame(['work/flashcards/img/lion.png', 'work/flashcards/img/Lion (2).png', 'work/flashcards/img/zebra foal.png', 'work/flashcards/img/tiger.png'], $picturePaths);
        $startText = AgentImageGenerationMCPPackage::buildImageSetStartText(4, false, $picturePaths);
        self::assertStringContainsString('Use that minute: do now every part of the work that does not need the finished pictures', $startText);
        self::assertStringContainsString('Do not view, copy or check anything of the set before it ended. When nothing else is left, end the step', $startText);
        self::assertStringContainsString('work/flashcards/img/Lion (2).png', $startText);
        self::assertStringNotContainsString('End this step now', $startText);
    }

    public function testASetWithoutAFolderKeepsTheImagesFolderNaming(): void
    {
        $delegationTasks = AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($this->buildSetRequest(['lion', 'lion'], null));

        self::assertArrayNotHasKey('folder', $delegationTasks[0]['toolArguments']);
        self::assertSame('lion', $delegationTasks[1]['toolArguments']['fileName']);
        self::assertSame([], AgentImageGenerationMCPPackage::buildPicturePathsOfSet($delegationTasks));
    }

    /** @return array<string, array{0: string}> */
    public static function provideFoldersOutsideTheOwnDrive(): array
    {
        return [
            'a connected drive' => ['external/7/img'],
            'a parent level' => ['work/../secrets'],
            'a text-direction character' => ["work/img\u{202E}gnp"],
            'too deep' => ['a/b/c/d/e/f/g/h/i'],
        ];
    }

    #[DataProvider('provideFoldersOutsideTheOwnDrive')]
    public function testAFolderOutsideTheOwnDriveIsRefusedBeforeAnythingRuns(string $folder): void
    {
        $this->expectException(BadRequestException::class);
        AgentImageGenerationService::normalizeFolderOfPictures($folder);
    }
}
