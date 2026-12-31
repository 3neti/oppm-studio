<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use TCPDF;

final class SheetPdf extends TCPDF
{
    public static function fontCache(): string
    {
        return storage_path('framework/cache/oppm-arimo-1-opensans-1/');
    }

    /** @return list<string> */
    protected function fileAllowedPaths(): array
    {
        $directory = self::fontCache();
        File::ensureDirectoryExists($directory);

        return [...parent::fileAllowedPaths(), realpath($directory) ?: $directory];
    }
}
