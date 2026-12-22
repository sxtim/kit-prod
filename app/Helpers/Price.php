<?php

namespace App\Helpers;

class Price
{
    public const APARTMENT_PRICE_SQL = 'CASE WHEN sale_price > 0 THEN sale_price ELSE base_price END';

    public static function discounted(float $base, float $percent): int
    {
        // Work in kopecks and hundredths of a percent, then round once to rubles.
        $kopecks = (int) round($base * 100);
        $discount = (int) round($percent * 100);

        return intdiv($kopecks * (10000 - $discount) + 500000, 1000000);
    }

    public static function perSquareMeter(?float $base, ?float $sale, ?float $square): ?int
    {
        $price = $sale > 0 ? $sale : $base;
        $area = round($square ?? 0, 2);

        return $area > 0 && $price > 0 ? (int) round($price / $area) : null;
    }

    public static function getBaseFormat($price): string
    {
        return number_format((int) $price, 0, '.', ' ');
    }
}