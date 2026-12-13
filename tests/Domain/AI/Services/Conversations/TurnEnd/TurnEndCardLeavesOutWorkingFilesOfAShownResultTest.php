<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\TurnEnd;

use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnDeliverablesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The model built a result in `out/<task>/` — resized pictures in `out/<task>/img/`, the source beside the document —
 * and showed the document with `showFiles`: the turn-end card leaves out every other file of that `out/<task>/`
 * subtree. Files of another `out/` folder still get their card.
 */
class TurnEndCardLeavesOutWorkingFilesOfAShownResultTest extends UnitTestCase
{
    public function testTheWorkingFilesBesideAShownDocumentGetNoCard(): void
    {
        $pathsByReference = [
            'drive/10' => '/workspace/out/cards/cards.pdf',
            'drive/11' => '/workspace/out/cards/cards.typ',
            'drive/12' => '/workspace/out/cards/img/a.png',
            'drive/13' => '/workspace/out/cards/img/b.png',
            'drive/20' => '/workspace/out/report/report.pdf',
            'drive/30' => '/workspace/out/notes.md',
        ];
        $fileReferences = array_keys($pathsByReference);

        $referencesLeftOut = AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownPaths($pathsByReference, $fileReferences, ['drive/10']);
        self::assertSame(['drive/10', 'drive/11', 'drive/12', 'drive/13'], $referencesLeftOut);

        $card = (new AgentTurnDeliverablesService())->buildCardOfFilesNotShown('drive', $fileReferences, ['drive/10', ...$referencesLeftOut], null);
        self::assertNotNull($card);
        self::assertSame(['drive/20', 'drive/30'], $card->references);
    }

    public function testAPictureShownInAGalleryLeavesOutItsWorkFolder(): void
    {
        $pathsByReference = ['drive/12' => 'out/cards/img/a.png', 'drive/13' => 'out/cards/img/b.png', 'drive/11' => 'out/cards/cards.typ'];

        self::assertSame(
            ['drive/13', 'drive/11'],
            AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownPaths($pathsByReference, ['drive/13', 'drive/11'], ['drive/12'])
        );
    }

    public function testAShownFileOutsideAnOutSubfolderLeavesNothingOut(): void
    {
        $pathsByReference = ['drive/30' => '/workspace/out/notes.md', 'drive/31' => '/workspace/out/other.md', 'drive/40' => '/docs/cards/a.pdf', 'drive/41' => '/docs/cards/b.pdf'];

        self::assertSame([], AgentTurnDeliverablesService::findReferencesInOutFoldersOfShownPaths($pathsByReference, ['drive/31', 'drive/41'], ['drive/30', 'drive/40']));
        self::assertNull(AgentTurnDeliverablesService::findOutFolderOfPath('/workspace/out/notes.md'));
        self::assertSame('/ws/out/cards/', AgentTurnDeliverablesService::findOutFolderOfPath('/ws/out/cards/img/a.png'));
        self::assertNull(AgentTurnDeliverablesService::findOutFolderOfPath('/ws/layout/cards/a.png'), 'a folder that only ends in "out" is no out folder');
    }
}
