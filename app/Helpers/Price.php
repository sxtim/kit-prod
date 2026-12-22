<?php

namespace App\Helpers;

class Price
{
    public const APARTMENT_PRICE_SQL = 'CASE WHEN sale_price > 0 THEN sale_price ELSE base_price END';

    public static function getBaseFormat($price): string
    {
        return number_format((int) $price, 0, '.', ' ');
    }
}