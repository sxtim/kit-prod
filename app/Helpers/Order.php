<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Builder;

class Order
{
    private static function setActiveOrder(array &$orders): ?array
    {
        $request = request();
        $requestOrder = $request->get('order');

        if ( ! $requestOrder) {
            return null;
        }

        foreach ($orders as &$order) {
            if ($order['field'] === $requestOrder) {
                $order['active'] = true;

                return [
                    'field' => $order['field'],
                    'name' => $order['name'],
                ];
            }
        }

        return null;
    }

    public static function getApartments(): array
    {
        $result = [
            [
                'field' => 'price-asc',
                'name' => 'Сначала дешевле',
            ],
            [
                'field' => 'price-desc',
                'name' => 'Сначала дороже',
            ],
//            [
//                'field' => 'date-asc',
//                'name' => 'Срок сдачи (позже)',
//            ],
//            [
//                'field' => 'date-desc',
//                'name' => 'Срок сдачи (раньше)',
//            ],
            [
                'field' => 'square-desc',
                'name' => 'Площадь (больше)',
            ],
            [
                'field' => 'square-asc',
                'name' => 'Площадь (меньше)',
            ],
            [
                'field' => 'floor-desc',
                'name' => 'Этаж (выше)',
            ],
            [
                'field' => 'floor-asc',
                'name' => 'Этаж (ниже)',
            ],
        ];

        $active = self::setActiveOrder($result);

        return [
            'active' => $active,
            'result' => $result,
        ];
    }

    public static function setOrderToBuilderApartments(Builder $builder): void
    {
        $request = request();
        $requestOrder = $request->get('order');

        switch ($requestOrder) {
            case 'price-desc':
                $builder->orderByRaw(Price::APARTMENT_PRICE_SQL . ' DESC');
                break;
            case 'square-asc':
                $builder->orderBy('square');
                break;
            case 'square-desc':
                $builder->orderByDesc('square');
                break;
            case 'floor-asc':
                $builder->orderBy('floor');
                break;
            case 'floor-desc':
                $builder->orderByDesc('floor');
                break;
            case 'price-asc':
            default:
                $builder->orderByRaw(Price::APARTMENT_PRICE_SQL . ' ASC');
        }
    }
}
