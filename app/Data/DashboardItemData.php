<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class DashboardItemData extends Data
{
    public const CURRENCIES = ['USD', 'AED', 'AUD', 'BDT', 'BRL', 'CAD', 'CHF', 'CNY', 'CZK', 'DKK', 'EGP', 'EUR', 'GBP', 'HKD', 'HUF', 'IDR', 'ILS', 'INR', 'JPY', 'KES', 'KRW', 'MXN', 'MYR', 'NGN', 'NOK', 'NZD', 'PHP', 'PKR', 'PLN', 'QAR', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'TWD', 'VND', 'ZAR'];

    public static function prefix(bool $money, ?string $code): string
    {
        return $money ? ($code && $code !== 'USD' ? $code.' ' : '$') : '';
    }

    /** @return array{currency:bool,currency_code?:string} */
    public static function unit(string $target): array
    {
        $code = substr($target, 0, 3);
        if (in_array($code, self::CURRENCIES, true) && str_starts_with($target, $code.' ')) {
            return ['currency' => true, 'currency_code' => $code];
        }

        return ['currency' => str_starts_with($target, '$')];
    }

    public function __construct(
        public string $label,
        public ?string $target = null,
        public ?string $current = null,
    ) {}

    public static function amount(?string $value): float
    {
        if (! preg_match('/[0-9][0-9,]*(?:\.[0-9]+)?/', $value ?? '', $matches)) {
            return 0;
        }

        return (float) str_replace(',', '', $matches[0]);
    }
}
