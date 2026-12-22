<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FilterBuilder
{
    private static function prepareRequest(): array
    {
        $request = request();
        $requestFilter = $request->get('data');

        if (!$requestFilter) {
            return [];
        }

        $requestFilter = json_decode($requestFilter, true);

        if ($requestFilter === null) {
            return [];
        }

        foreach ($requestFilter as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $subValue) {
                    if ($subValue === 'any') {
                        unset($requestFilter[$key]);
                    }
                }
            }
        }

        return $requestFilter;
    }

    public static function setApartments(Builder $builder, array $requestFilter): void
    {
        if (!empty($requestFilter['features'])) {
            // MySQL requires every selected feature to be present in the JSON array.
            $builder->whereJsonContains('features', $requestFilter['features']);
        }

        $range = [
            'price' => DB::raw(Price::APARTMENT_PRICE_SQL),
            // Compare FLOAT areas at the precision of the 0.1 m² slider.
            'square' => DB::raw('CAST(square AS DECIMAL(10, 1))'),
            'floor' => 'floor',
        ];

        foreach ($range as $field => $dbField) {
            if (isset($requestFilter[$field])) {
                $builder->whereBetween($dbField, [$requestFilter[$field]['min'], $requestFilter[$field]['max']]);
            }
        }

        if (isset($requestFilter['rooms'])) {
            $builder->whereIn('rooms', $requestFilter['rooms']);
        }

        if (isset($requestFilter['address'])) {
            $builder->whereIn('jk_id', $requestFilter['address']);
        }

        if (isset($requestFilter['project'])) {
            $builder->whereHas('jk', function (Builder $query) use ($requestFilter) {
                $query->whereIn('jk_project_id', $requestFilter['project']);
            });
        }

        if (isset($requestFilter['deliveryDate'])) {
            $builder->whereIn('time', $requestFilter['deliveryDate']);
        }
    }

    public static function setCommerce(Builder $builder): void
    {
        $requestFilter = self::prepareRequest();

        if (!$requestFilter) {
            return;
        }

        $range = [
            'commercePrice' => 'base_price',
            'commerceSquare' => 'square',
        ];

        foreach ($range as $field => $dbField) {
            if (isset($requestFilter[$field])) {
                $builder->whereBetween($dbField, [$requestFilter[$field]['min'], $requestFilter[$field]['max']]);
            }
        }

        if (isset($requestFilter['deliveryDate'])) {
            $builder->whereIn('lease', $requestFilter['deliveryDate']);
        }

        if (isset($requestFilter['address'])) {
            $builder->whereIn('address', $requestFilter['address']);
        }

        if (isset($requestFilter['project'])) {
            $builder->whereIn('jk_id', $requestFilter['project']);
        }

        if (isset($requestFilter['transactionType'])) {
            foreach ($requestFilter['transactionType'] as $i => $val) {
                if ($i === 0) {
                    $builder->whereJsonContains('type', $val);
                } else {
                    $builder->orWhereJSONContains('type', $val);
                }
            }
        }
    }
}
