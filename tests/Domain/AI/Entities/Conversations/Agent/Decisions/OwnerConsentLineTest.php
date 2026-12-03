<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts\OwnerConsentStepTexts;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The target and the consequence line of a consent step as text keys: the decision model reads the English line, the
 * owner's screen translates the template and fills in the values; the package's own templates are listed in its
 * `i18n/server-messages.json`, so an application's text export finds them.
 */
class OwnerConsentLineTest extends UnitTestCase
{
    public function testTheModelReadsTheEnglishLineAndTheScreenTheTemplateWithItsValues(): void
    {
        $targetLine = OwnerConsentLine::of(OwnerConsentStepTexts::ISSUE_GROUP_STATUS_TARGET_LINE_MESSAGE, [
            'issueGroupId' => 42,
            'environment' => 'production',
            'status' => 'IGNORED',
        ]);
        $consequenceLine = OwnerConsentLine::of(OwnerConsentStepTexts::ISSUE_GROUP_IGNORED_CONSEQUENCE_LINE_MESSAGE, ['issueGroupId' => 42, 'environment' => 'production']);

        $ownerConsentRequest = OwnerConsentRequest::forAction('setIssueGroupStatus', 'ISSUE_GROUP_STATUS', $targetLine, $consequenceLine, 'issueGroup:42:status:IGNORED');

        self::assertSame('set issue group #42 in production to IGNORED', $ownerConsentRequest->targetLine, 'the same English line as before the text keys');
        self::assertSame('IGNORED: #42 in production never alerts again', $ownerConsentRequest->consequenceLine);
        self::assertSame(OwnerConsentStepTexts::ISSUE_GROUP_STATUS_TARGET_LINE_MESSAGE, $ownerConsentRequest->targetText?->template);
        self::assertSame(['issueGroupId' => '42', 'environment' => 'production', 'status' => 'IGNORED'], $ownerConsentRequest->targetText?->replacements);
        self::assertSame(['issueGroupId', 'environment', 'status'], $targetLine->findPlaceholderNames());
    }

    public function testAFreeLineStaysAsItIsWithoutATextKey(): void
    {
        $ownerConsentRequest = OwnerConsentRequest::forAction('deleteProject', 'PROJECT_DELETE', 'delete project #5', 'the project is gone', 'project:5');

        self::assertSame('delete project #5', $ownerConsentRequest->targetLine);
        self::assertNull($ownerConsentRequest->targetText);
        self::assertNull($ownerConsentRequest->consequenceText);
    }

    public function testTheStoredStepCarriesTheTextKeysForTheOwnersScreen(): void
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $ownerConsentRequest = OwnerConsentRequest::forAction(
            'copyFiles',
            'FILES_COPY',
            OwnerConsentLine::of(OwnerConsentStepTexts::COPY_FILES_TARGET_LINE_MESSAGE, ['sourcePaths' => 'a.pdf', 'targetPath' => 'drivespaces/Team/a.pdf', 'spaceTitle' => 'Team']),
            OwnerConsentLine::of(OwnerConsentStepTexts::COPY_FILES_CONSEQUENCE_LINE_MESSAGE),
            'drivespaces/Team/a.pdf|a.pdf'
        );

        AgentStepConfirmationsService::applyRequestLines($agentStepConfirmation, $ownerConsentRequest);

        self::assertSame('copy a.pdf into drivespaces/Team/a.pdf (Team)', $agentStepConfirmation->targetLine);
        self::assertSame('afterwards the people of that space can open and download the files', $agentStepConfirmation->consequenceLine);
        self::assertSame(OwnerConsentStepTexts::COPY_FILES_TARGET_LINE_MESSAGE, $agentStepConfirmation->targetText?->template);
        self::assertSame([], $agentStepConfirmation->consequenceText?->replacements);
    }

    public function testEveryTemplateOfThePackageIsListedForTheTextExport(): void
    {
        $manifest = json_decode((string)file_get_contents(dirname(__DIR__, 7) . '/i18n/server-messages.json'), true);
        $listedKeys = array_column($manifest['keys'], 'key');
        $templates = (new ReflectionClass(OwnerConsentStepTexts::class))->getConstants();

        self::assertNotSame([], $templates);
        foreach ($templates as $constantName => $template) {
            self::assertStringContainsString('MESSAGE', $constantName, 'the export registers `…MESSAGE…` constants only');
            self::assertContains($template, $listedKeys, $constantName . ' is missing in i18n/server-messages.json: run `ddd-server-messages build`');
        }
    }
}
