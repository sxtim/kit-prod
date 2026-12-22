<?php

namespace App\Http\Controllers;

use App\Helpers\Filter;
use App\Helpers\FilterBuilder;
use App\Helpers\Order;
use App\Models\Banks;
use App\Models\House;
use App\Models\Mortgage;
use App\Support\SlugGenerator;
use Illuminate\Http\Request;
use App\Helpers\Apartments;
use Illuminate\Support\Collection;

class HouseController extends Controller
{
    public function list()
    {
        // Keep catalog options and slider bounds independent of the current selection.
        $filter = Filter::getApartments();
        $appliedFilter = Apartments::getInstance()->get();
        $requestedFeatures = (array) ($appliedFilter['features'] ?? []);
        $appliedFilter['features'] = array_values(array_filter(
            array_keys($filter['features'] ?? []),
            fn ($key) => in_array($key, $requestedFeatures, true)
        ));

        $order = Order::getApartments();
        $items = House::with('jk')->where('active', 1);
        Order::setOrderToBuilderApartments($items);
        FilterBuilder::setApartments($items, $appliedFilter);
        $items = $items->get();

        return view(
            'pages.house.list',
            [
                'appliedFilter' => $appliedFilter,
                'filter' => $filter,
                'order' => $order,
                'items' => $items
            ]
        );
    }

    public function detail(string $house)
    {
        $item = House::where('slug', $house)->first();

        if (! $item) {
            $legacyItem = $this->findByLegacySlug($house);

            if ($legacyItem) {
                return redirect()->route('house_detail', ['house' => $legacyItem->slug], 301);
            }

            abort(404);
        }

        return $this->renderDetail($item);
    }

    private function renderDetail(House $house)
    {
        $mortgage = Mortgage::where('active', 1)->get();
        $banks = Banks::where('active', 1)->get();
        $house->loadMissing([
            'jk.attachments',
            'jk.finishings' => fn ($query) => $query->where('active', 1)->orderBy('sort'),
        ]);
        $finishing = $house->jk?->finishings ?? new Collection();
        $gallery = $house->jk?->attachments ?? new Collection();
        
        return view(
            'pages.house.detail',
            [
                'id' => $house->id,
                'item' => $house,
                'similar' => $house->getSimilar(),
                'finishing' => $finishing,
                'gallery' => $gallery,
                'mortgage' => $mortgage,
                'banks' => $banks,
            ]
        );
    }

    public function legacyDetail(House $house)
    {
        return redirect()->route('house_detail', ['house' => $house->slug], 301);
    }

    private function findByLegacySlug(string $slug): ?House
    {
        return House::query()
            ->get()
            ->first(fn (House $house) => SlugGenerator::normalize(trim($house->address . ' ' . $house->number)) === $slug);
    }
}
