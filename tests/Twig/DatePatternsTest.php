<?php

namespace Tests\Base\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The `datetime` filter hands its pattern to ICU, where `YYYY` is the year of the ISO week and `yyyy` the calendar
 * year: a date of the last days of December or the first days of January shown with `YYYY` reads a year off.
 */
final class DatePatternsTest extends TestCase
{
    public function testNoTemplateShowsTheWeeksYear(): void
    {
        $found = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2).'/templates')->name('*.twig') as $file) {
            preg_match_all('/datetime\(([^)]*)\)/', $file->getContents(), $calls);
            foreach ($calls[1] as $arguments) {
                preg_match_all('/"([^"]*)"|\'([^\']*)\'/', $arguments, $patterns, PREG_SET_ORDER);
                foreach ($patterns as $pattern) {
                    if (str_contains(($pattern[1] ?? '').($pattern[2] ?? ''), 'Y')) {
                        $found[] = $file->getRelativePathname().': '.$arguments;
                    }
                }
            }
        }

        self::assertSame([], $found, 'yyyy (the calendar year), not YYYY (the year of the ISO week)');
    }
}
