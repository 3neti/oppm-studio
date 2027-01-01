<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** Decode TCPDF's embedded glyph IDs using each font's ToUnicode map. */
function pdfPageCommands(string $pdf, int $pageNumber = 1): string
{
    $source = $pdf;
    if ($pageNumber > 1) {
        preg_match_all('~/Contents (\d+) 0 R~', $pdf, $streams);
        $object = $streams[1][$pageNumber - 1];
        $source = explode("\n$object 0 obj", $pdf, 2)[1];
    }
    $page = gzuncompress(explode('endstream', explode("stream\n", $source, 2)[1], 2)[0]);
    preg_match_all('~/Name /(F\d+) /Encoding /Identity-H /ToUnicode (\d+) 0 R~', $pdf, $fonts, PREG_SET_ORDER);
    $maps = [];
    foreach ($fonts as [, $font, $object]) {
        $stream = explode("stream\n", explode("\n$object 0 obj", $pdf, 2)[1], 2)[1];
        $cmap = gzuncompress(explode('endstream', $stream, 2)[0]);
        preg_match_all('/^<([a-f0-9]{4})> <([a-f0-9]+)>$/mi', $cmap, $pairs, PREG_SET_ORDER);
        foreach ($pairs as [, $glyph, $unicode]) {
            $maps[$font][hex2bin($glyph)] = mb_convert_encoding(hex2bin($unicode), 'UTF-8', 'UTF-16BE');
        }
    }

    $page = preg_replace_callback('~(BT (?:/(F\d+) )?[^\n]+? Td \()(.*?)(\) Tj)~s', function (array $match) use ($maps): string {
        $text = stripcslashes($match[3]);
        if (isset($maps[$match[2]])) {
            $text = implode('', array_map(fn (string $id): string => $maps[$match[2]][$id] ?? '�', str_split($text, 2)));
        }

        return $match[1].$text.$match[4];
    }, $page);

    // Normalize path whitespace and the solid black line style before coordinates.
    return preg_replace('/\n\[\] 0\.000000 d\n0\.000000 0\.000000 0\.000000 RG\n(?=[\d.]+ [\d.]+ m)/', "\n", str_replace(" re\n", ' re ', $page));
}
