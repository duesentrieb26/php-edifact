<?php

declare(strict_types=1);

namespace Duesentrieb26\PhpEdifact\Tests;

use PHPUnit\Framework\TestCase;

final class ReadmeTest extends TestCase
{
    /** The German README is the English one in another language: the same sections, lists and tables, and the same code. */
    public function testBothLanguagesHaveTheSameStructureAndTheSameCode(): void
    {
        $shape = static function (string $file): array {
            $text = (string) file_get_contents(__DIR__ . '/../' . $file);
            preg_match_all('/^```\w*\n(.*?)^```/ms', $text, $blocks);

            return [
                'sections' => preg_match_all('/^## /m', $text),
                'list items' => preg_match_all('/^(- |\d+\. )/m', $text),
                'table rows' => preg_match_all('/^\|/m', $text),
                // comments are translated, the code is not
                'code' => array_map(static fn (string $block): string => (string) preg_replace('~\s*(//|#) .*$~m', '', $block), $blocks[1]),
            ];
        };

        self::assertSame($shape('README.md'), $shape('README.de.md'));
    }
}
