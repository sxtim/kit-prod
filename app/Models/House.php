<?php

namespace App\Models;

use App\Helpers\Price;
use App\Models\Concerns\HasPublicSlug;
use Illuminate\Database\Eloquent\Model;
use Orchid\Screen\AsSource;
use Orchid\Attachment\Attachable;
use Orchid\Filters\Filterable;
use Orchid\Filters\Types\Like;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class House extends Model
{
    use AsSource, Attachable, Filterable, HasPublicSlug;

    public const FEATURES = [
        'keys' => 'С ключами',
        'family' => 'Для семей',
        'windows' => 'Окна на 2 стороны',
        'wardrobes' => 'С гардеробными',
    ];

    protected $casts = [
        'features' => 'array',
    ];

    protected $guarded = [];

    protected $allowedSorts = [
        'id',
        'active',
        'square',
        'rooms',
        'number',
        'created_at',
        'updated_at'
    ];

    protected $allowedFilters = [
        'square' => Like::class,
        'rooms' => Like::class,
        'number' => Like::class,
        'address' => Like::class,
    ];

    public function getPriceSquareAttribute(): ?int
    {
        return Price::perSquareMeter($this->base_price, $this->sale_price, $this->square);
    }

    public function jk(): BelongsTo
    {
        return $this->belongsTo(Jk::class);
    }

    public function finishing(): HasMany
    {
        return $this->hasMany(ApartmentFinishing::class);
    }

    public function getSimilar(): Collection|BaseCollection
    {
        if ($this->similar) {
            $similarIds = json_decode($this->similar, true);
            return House::whereIn('id', $similarIds)->get();
        }

        return collect();
    }

    public function publicSlugSource(): string
    {
        $jk = $this->relationLoaded('jk') ? $this->jk : Jk::find($this->jk_id);

        return trim(($jk?->title ?: '') . ' ' . $this->address . ' ' . $this->number);
    }
}
