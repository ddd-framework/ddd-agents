<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the model reads after the description of one argument of one tool in a conversation: a fact of the
 * conversation's account (e.g. the run purposes a schedule tool may pick,
 * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findDescriptionSuffixesOfToolArgumentsOfConversation()}).
 * Only the emitted schema carries it ({@see ToolDefinition::toOpenAiToolSchema()}); the tool definition stays as it is.
 *
 * @phpstan-consistent-constructor
 */
class ToolArgumentDescriptionSuffix extends ValueObject
{
    /** @var string The name of the tool on the wire */
    public string $toolName = '';

    /** @var string The name of the argument */
    public string $argumentName = '';

    /** @var string The text after the argument's own description */
    public string $text = '';

    public static function create(string $toolName, string $argumentName, string $text): static
    {
        $toolArgumentDescriptionSuffix = new static();
        $toolArgumentDescriptionSuffix->toolName = $toolName;
        $toolArgumentDescriptionSuffix->argumentName = $argumentName;
        $toolArgumentDescriptionSuffix->text = $text;
        return $toolArgumentDescriptionSuffix;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->toolName . '.' . $this->argumentName);
    }
}
