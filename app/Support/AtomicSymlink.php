<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Points a symlink at a new target without a moment where it is missing: the new link is
 * created under a temporary name and rename(2) replaces the old one in a single step.
 */
final class AtomicSymlink
{
    /**
     * @param  string  $link  the symlink to (re)point
     * @param  string  $target  the target, stored as given (relative to the link's directory)
     *
     * @throws RuntimeException when the link cannot be created or swapped in
     */
    public static function point(string $link, string $target): void
    {
        $tmp = $link.'.'.bin2hex(random_bytes(4));

        if (! @symlink($target, $tmp)) {
            throw new RuntimeException("could not create the swap symlink at {$tmp}");
        }

        if (! @rename($tmp, $link)) {
            @unlink($tmp);

            throw new RuntimeException("could not swap the symlink at {$link}");
        }
    }
}
