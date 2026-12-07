<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * A new name for an item of a connected drive (a new file, folder or document, a rename, a copy) that holds a control,
 * text-direction or invisible character, or only joiners and blanks ({@see UnsafeNameCharacters::findUnsafeNameCharactersReason()}):
 * refused before any card or provider call. `reasonCode` is `NAME_UNSAFE_CHARACTERS`
 * ({@see UnsafeNameCharacters::REASON_CODE}), the code the drive packages use; the message writes the characters as
 * `<U+202E>`.
 *
 * @phpstan-consistent-constructor
 */
class AgentConnectionUnsafeNameException extends AgentConnectionRefusedException
{
    /** @var string The code a screen decides by: {@see UnsafeNameCharacters::REASON_CODE} */
    public string $reasonCode = UnsafeNameCharacters::REASON_CODE;

    /**
     * The refusal of `$name` when it breaks the character rule of new names; null when it does not
     *
     * @param string $messagePrefix put in front of the reason (`newName refused: `); empty for none
     */
    public static function findForNewName(string $name, string $messagePrefix = ''): ?static
    {
        $unsafeNameCharactersReason = UnsafeNameCharacters::findUnsafeNameCharactersReason($name);
        return $unsafeNameCharactersReason !== null ? new static($messagePrefix . $unsafeNameCharactersReason . '; nothing was written.') : null;
    }

    /**
     * The refusal of a relative path of new names (folders below a target, then a file's name): the reason of its first
     * segment that breaks the rule; null when every segment passes
     */
    public static function findForNewPath(string $relativePath, string $messagePrefix = ''): ?static
    {
        foreach (preg_split('#/+#', trim($relativePath, '/'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pathSegment) {
            $unsafeNameException = static::findForNewName($pathSegment, $messagePrefix);
            if ($unsafeNameException !== null) {
                return $unsafeNameException;
            }
        }
        return null;
    }
}
