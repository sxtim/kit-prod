<?php

namespace App\Orchid\Screens\House;

use App\Models\Jk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Orchid\Screen\Fields\Input;
use Orchid\Screen\Fields\Select;
use Orchid\Screen\Fields\Quill;
use Orchid\Screen\Fields\Relation;
use App\Orchid\Fields\SelectJson;
use App\Orchid\Fields\SelectJks;
use Orchid\Screen\Fields\TextArea;
use Orchid\Screen\Fields\Upload;
use Orchid\Screen\Fields\Cropper;
use Orchid\Screen\Fields\CheckBox;
use Orchid\Support\Facades\Layout;
use Orchid\Screen\Actions\Button;
use Orchid\Screen\Screen;
use Orchid\Support\Facades\Alert;
use App\Models\House;

class HouseEditScreen extends Screen
{
    /**
     * @var House
     */
    public $house;

    /**
     * Query data.
     *
     * @param House $house
     *
     * @return array
     */
    public function query(House $house): array
    {
        return [
            'house' => $house
        ];
    }

    /**
     * The name is displayed on the user's screen and in the headers
     */
    public function name(): ?string
    {
        return $this->house->exists ? 'Редактировать квартиру' : 'Добавить квартиру';
    }

    /**
     * The description is displayed on the user's screen under the heading
     */
    public function description(): ?string
    {
        return "Квартиры";
    }

    /**
     * Button commands.
     *
     * @return Link[]
     */
    public function commandBar(): array
    {
        return [
            Button::make('Cоздать')
                ->icon('pencil')
                ->method('createOrUpdate')
                ->canSee(!$this->house->exists),

            Button::make('Обновить')
                ->icon('note')
                ->method('createOrUpdate')
                ->canSee($this->house->exists),

            Button::make('Копировать')
                ->icon('copy')
                ->method('copy')
                ->canSee($this->house->exists),

            Button::make('Удалить')
                ->icon('trash')
                ->method('remove')
                ->canSee($this->house->exists),
        ];
    }

    /**
     * Views.
     *
     * @return Layout[]
     */
    public function layout(): array
    {
        return [
            Layout::rows([
                Input::make('redirect_query')
                    ->type('hidden')
                    ->value(request()->getQueryString()),

                CheckBox::make('house.active')
                    ->placeholder('Активность')
                    ->sendTrueOrFalse(),

                SelectJks::make('house.jk_id')
                    ->fromModel(Jk::class, 'title')
                    ->displayAppend('admin_title')
                    ->searchColumns('address')
                    ->title('ЖК')->required(),

                Input::make('house.rooms')
                    ->title('Количество комнат')
                    ->mask([
                        'mask' => '9',
                        'numericInput' => true
                    ])
                    ->required(),

                Input::make('house.number')
                    ->title('Номер квартиры')
                    ->required(),

                Input::make('house.slug')
                    ->title('ЧПУ-адрес')
                    ->help('Можно оставить пустым: адрес сгенерируется автоматически, например kvartira-235-10. Если заполнено вручную, используйте латиницу, цифры и дефисы.'),

                Input::make('house.address')
                    ->title('Адрес')
                    ->required(),

                Input::make('house.square')
                    ->title('Площадь')
                    ->required(),

                Input::make('house.houseroom')
                    ->title('Жилая площадь')
                    ->required(),

                Input::make('house.position')
                    ->title('Позиция')
                    ->required(),

                Input::make('house.floor')
                    ->title('Этаж')
                    ->required(),

                Input::make('house.ceiling_height')
                    ->title('Высота потолков')
                    ->required(),

                Input::make('house.view_window')
                    ->title('Вид из окна')
                    ->required(),

                Input::make('house.time')
                    ->title('Срок сдачи'),

                Input::make('house.square_kitchen')
                    ->title('Площадь кухни'),

                SelectJson::make('house.features')
                    ->setValues(House::FEATURES)
                    ->multiple()
                    ->title('Особенности'),

                Input::make('house.description_small')
                    ->title('Описание')
                    ->placeholder('Маленькое описание в карточке'),

                Quill::make('house.terms_text')
                    ->title('Условие покупки')
                    ->rows(3)
                    ->maxlength(1000),

                Input::make('house.base_price')
                    ->title('Цена')
                    ->required(),

                Input::make('house.sale_price')
                    ->title('Цена по акции'),

                Input::make('house.price_square')
                    ->title('Цена за квадратный метр'),

                Cropper::make('house.layout_img')
                    ->title('Планировка'),

                Cropper::make('house.size_img')
                    ->title('С размерами'),

                Cropper::make('house.floor_img')
                    ->title('На этаже'),

                Cropper::make('house.gen_plan_img')
                    ->title('На генплане'),

                SelectJson::make('house.similar')
                    ->fromModel(House::class, 'number')
                    ->multiple()
                    ->title('Похожие квартиры'),
            ])
        ];
    }

    /**
     * @param Request $request
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function createOrUpdate(Request $request)
    {
        $fields = $this->houseFields($request);
        abort_unless($this->house instanceof House, 400);
        $this->house->fill($fields)->save();

        Alert::info('Сохранено');

        return $this->redirectToList($request);
    }

    public function copy(Request $request)
    {
        $copyHouse = new House();
        $copyHouse->fill($this->houseFields($request))->save();

        Alert::info('Скопировано');

        return $this->redirectToEdit($copyHouse, $request);
    }

    private function houseFields(Request $request): array
    {
        $request->validate([
            'house.features' => ['nullable', 'array', 'list'],
            'house.features.*' => ['string', 'distinct', Rule::in(array_keys(House::FEATURES))],
        ]);

        $fields = $request->get('house');
        $fields['features'] = $fields['features'] ?? null;
        $fields['similar'] = isset($fields['similar']) ? json_encode($fields['similar']) : null;

        return $fields;
    }

    /**
     * @return \Illuminate\Http\RedirectResponse
     */
    public function remove(Request $request)
    {
        $this->house->delete();

        Alert::info('Удалено');

        return $this->redirectToList($request);
    }

    protected function redirectToList(Request $request)
    {
        $query = trim((string) $request->input('redirect_query'));
        $route = route('platform.apartments.list');

        return filled($query)
            ? redirect()->to($route.'?'.$query)
            : redirect()->to($route);
    }

    protected function redirectToEdit(House $house, Request $request)
    {
        $query = trim((string) $request->input('redirect_query'));
        $route = route('platform.apartments.edit', $house);

        return filled($query)
            ? redirect()->to($route.'?'.$query)
            : redirect()->to($route);
    }
}
