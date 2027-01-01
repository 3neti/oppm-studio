<?php

namespace App\Services;

use App\Data\OppmData;

final class BoardSnapshot
{
    /** @param list<array<string,mixed>> $decisions
     * @return array{origin:string,data:string}
     */
    public static function capture(OppmData $plan, array $decisions, string $date, bool $reconstructed = false): array
    {
        $items = array_values(array_filter($decisions, fn (array $item): bool => $item['date'] <= $date));
        $json = json_encode([$plan->toArray(), $items], JSON_THROW_ON_ERROR);

        return ['origin' => $reconstructed ? 'Reconstructed' : 'Captured', 'data' => base64_encode(gzencode($json))];
    }

    /** @param array{origin:string,data:string} $snapshot
     * @return array{OppmData,list<array<string,mixed>>}
     */
    public static function restore(array $snapshot): array
    {
        [$sheet,$items] = json_decode(gzdecode(base64_decode($snapshot['data'], true)), true, 512, JSON_THROW_ON_ERROR);

        return [OppmData::from($sheet), $items];
    }
}
