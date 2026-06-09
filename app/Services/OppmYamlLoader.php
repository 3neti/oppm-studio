<?php

namespace App\Services;

use App\Data\OppmData;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

class OppmYamlLoader
{
    public function load(string $path): OppmData
    {
        if (! file_exists($path)) {
            throw new InvalidArgumentException("OPPM YAML file not found: {$path}");
        }

        $parsed = Yaml::parseFile($path);

        $root = Arr::get($parsed, 'oppm')
            ?? Arr::get($parsed, 'opmm'); // temporary support for current YAML typo

        if (! is_array($root)) {
            throw new InvalidArgumentException('Invalid OPPM YAML. Expected root key [oppm] or [opmm].');
        }

        return OppmData::fromArray($root);
    }
}
