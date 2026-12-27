<?php

namespace Modules\Ecommerce\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model implements TranslatableContract
{
    use HasUuids, Translatable;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $table = 'ecommerce_products';

    protected $translationForeignKey = 'product_id';

    protected $fillable = ['status', 'brand', 'options', 'images'];

    public array $translatedAttributes = ['name', 'slug', 'description', 'content'];

    protected $casts = [
        'options' => 'array',
        'images' => 'array',
    ];

    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class, 'product_id')->orderBy('position');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'ecommerce_category_product', 'product_id', 'category_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * Options with the labels of a language. `value` stays the identifier that
     * variants are matched on; a missing translation falls back to it.
     *
     * @return list<array{name: string, label: string, values: list<array{value: string, label: string}>}>
     */
    public function localizedOptions(?string $locale = null): array
    {
        $locale ??= app('translator')->getLocale();

        return array_map(function (array $option) use ($locale): array {
            $translation = $option['translations'][$locale] ?? [];

            return [
                'name' => $option['name'],
                'label' => ($translation['name'] ?? '') ?: $option['name'],
                'values' => array_map(fn (string $value, int $index): array => [
                    'value' => $value,
                    'label' => ($translation['values'][$index] ?? '') ?: $value,
                ], $option['values'], array_keys($option['values'])),
            ];
        }, $this->options ?? []);
    }

    public function displayName(): string
    {
        return (string) ($this->translations->firstWhere('locale', app('translator')->getLocale())
            ?? $this->translations->first())?->name;
    }
}
