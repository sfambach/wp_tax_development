<?php declare(strict_types=1);

namespace TaxmodDevelopment\Tests\Core;

use PHPUnit\Framework\TestCase;

/**
 * Stefan 28.12.2026 («ist auf einmal Englisch»): every text the module shows has its German word in languages/, and the file holds
 * no word the code no longer asks for. The source stays English (D-1500).
 */
final class GermanTextsTest extends TestCase
{
    private const DOMAIN = 'taxmod-development';

    public function testEveryShownTextHasItsGermanWord(): void
    {
        $german = (require dirname(__DIR__, 2) . '/languages/taxmod-development-de_DE.l10n.php')['messages'];
        $asked  = self::asked(dirname(__DIR__, 2) . '/src');

        self::assertNotSame([], $asked);
        self::assertSame([], array_values(array_diff($asked, array_keys($german))), 'Texts without a German word');
        self::assertSame([], array_values(array_diff(array_keys($german), $asked)), 'German words the code no longer asks for');
    }

    /** @return list<string> the first argument of every translation call of this module's text domain */
    private static function asked(string $dir): array
    {
        $calls = ['__', '_e', 'esc_html__', 'esc_attr__', 'esc_html_e', 'esc_attr_e', '_n', '_x'];
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with((string) $file, '.php')) {
                continue;
            }

            $tokens = token_get_all((string) file_get_contents((string) $file));

            foreach ($tokens as $i => $token) {
                if (! is_array($token) || $token[0] !== T_STRING || ! in_array($token[1], $calls, true)) {
                    continue;
                }

                $args = self::arguments($tokens, $i + 1);

                if ($args !== null && end($args) === [self::DOMAIN] && ($args[0] ?? []) !== []) {
                    $found[] = implode('', $args[0]);
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * The string literals of each argument of the call whose `(` follows `$at`, or null when no call follows.
     *
     * @param array<int, array{0: int, 1: string}|string> $tokens
     * @return list<list<string>>|null
     */
    private static function arguments(array $tokens, int $at): ?array
    {
        while (is_array($tokens[$at] ?? null) && in_array($tokens[$at][0], [T_WHITESPACE, T_COMMENT], true)) {
            ++$at;
        }

        if (($tokens[$at] ?? null) !== '(') {
            return null;
        }

        $args  = [];
        $parts = [];
        $depth = 0;

        for ($k = $at + 1, $n = count($tokens); $k < $n; ++$k) {
            $t = $tokens[$k];

            if ($t === '(' || $t === '[') {
                ++$depth;
            } elseif ($t === ')' || $t === ']') {
                if ($depth === 0) {
                    $args[] = $parts;

                    return $args;
                }

                --$depth;
            } elseif ($t === ',' && $depth === 0) {
                $args[] = $parts;
                $parts  = [];
            } elseif ($depth === 0 && is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $parts[] = stripcslashes(substr($t[1], 1, -1));
            }
        }

        return null;
    }
}
