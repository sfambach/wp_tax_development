<?php declare(strict_types=1);

namespace TaxmodDevelopment\Core\Template;

/**
 * The checksum a generated section remembers of the text it was made from (§7 of the concept).
 *
 * Whitespace and line ends do not count, so a text that was only reflowed is not «outdated».
 */
final class Checksum
{
    public static function of(string $text): string
    {
        $normal = preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)) ?? $text;

        return substr(hash('sha256', trim($normal)), 0, 16);
    }

    /**
     * Compares a section of the post with the project's text now.
     *
     * @param string $stored  the checksum the block carries (of the project text when it was taken over)
     * @param string $inPost  the text the block holds now
     * @param string $project the project's text now
     * @return 'current'|'outdated'|'edited'|'edited_outdated'
     */
    public static function state(string $stored, string $inPost, string $project): string
    {
        $edited   = self::of($inPost) !== $stored;
        $outdated = self::of($project) !== $stored;

        return match (true) {
            $edited && $outdated => 'edited_outdated',
            $edited              => 'edited',
            $outdated            => 'outdated',
            default              => 'current',
        };
    }
}
