<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

/**
 * Pictures and the edit files photo apps keep beside them (sidecar files: `.xmp` of Lightroom and darktable, `.aae`
 * of Apple Photos, …) in a list of drive files. A sidecar file holds edit settings, never a photo; a folder of them
 * holds no pictures to look at or put on slides. The tools name it plainly ({@see buildPictureCountLine()}), so the
 * model counts the photos, not the files.
 */
class AgentPictureFileKinds
{
    /** @var string[] Extensions of edit (sidecar) files of photo apps, lower case */
    public const array SIDECAR_FILE_EXTENSIONS = ['xmp', 'aae', 'thm', 'dop', 'pp3', 'on1'];

    /** @var string[] Extensions of pictures, lower case (a file without a type is counted by these) */
    public const array PICTURE_FILE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'tif', 'tiff', 'bmp', 'dng'];

    /** Whether the name is an edit (sidecar) file of a photo app */
    public static function isSidecarFileName(string $fileName): bool
    {
        return in_array(static::findExtension($fileName), static::SIDECAR_FILE_EXTENSIONS, true);
    }

    /** Whether the file is a picture: its type says `image/…`, or, without a type, its extension */
    public static function isPictureFile(string $fileName, ?string $contentType): bool
    {
        if (static::isSidecarFileName($fileName)) {
            return false;
        }
        if ($contentType !== null && $contentType !== '') {
            return str_starts_with(strtolower($contentType), 'image/');
        }
        return in_array(static::findExtension($fileName), static::PICTURE_FILE_EXTENSIONS, true);
    }

    /**
     * The fact line of a list that holds edit files of photo apps: how many pictures it holds and how many files are
     * edit files only; null when the list holds no such file (then nothing needs saying).
     */
    public static function buildPictureCountLine(AgentDriveFiles $agentDriveFiles): ?string
    {
        $pictureCount = 0;
        $sidecarExtensions = [];
        $sidecarCount = 0;
        foreach ($agentDriveFiles->getElements() as $agentDriveFile) {
            if ($agentDriveFile->isFolder) {
                continue;
            }
            if (static::isSidecarFileName($agentDriveFile->name)) {
                $sidecarCount++;
                $sidecarExtensions['.' . static::findExtension($agentDriveFile->name)] = true;
            } elseif (static::isPictureFile($agentDriveFile->name, $agentDriveFile->contentType)) {
                $pictureCount++;
            }
        }
        if ($sidecarCount === 0) {
            return null;
        }
        $extensionList = implode(', ', array_keys($sidecarExtensions));
        if ($pictureCount === 0) {
            return sprintf('No pictures here: the %d file(s) %s are edit files of photo apps, not photos.', $sidecarCount, $extensionList);
        }
        return sprintf('Only %d picture(s) here; %d further file(s) %s are edit files of photo apps, not photos.', $pictureCount, $sidecarCount, $extensionList);
    }

    protected static function findExtension(string $fileName): string
    {
        return strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION));
    }
}
