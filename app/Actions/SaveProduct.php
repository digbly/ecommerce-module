<?php

namespace Modules\Ecommerce\Actions;

use Digbly\Core\Blog\Http\Controllers\Concerns\SyncsTranslations;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\Product;
use Modules\Ecommerce\Models\Variant;
use Modules\Ecommerce\Support\Money;

class SaveProduct
{
    use SyncsTranslations;

    /**
     * @param  array<string, mixed>  $data  validated product form data
     */
    public function handle(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $options = array_map(fn (array $option): array => [
                'name' => $option['name'],
                'values' => array_values($option['values']),
                'translations' => $this->optionTranslations($option),
            ], $data['options'] ?? []);

            $product->fill([
                'status' => $data['status'],
                'brand' => $data['brand'] ?? null,
                'options' => $options,
                'images' => array_values($data['images'] ?? []),
            ])->save();

            $this->syncTranslations($product, $data['translations']);
            $product->categories()->sync($data['categories'] ?? []);
            $this->syncVariants($product, $options, $data['variants']);

            do_action('ecommerce.product.saved', $product);

            return $product;
        });
    }

    /**
     * Keeps only the languages that translate something.
     *
     * @param  array<string, mixed>  $option
     * @return array<string, array{name: string, values: list<string>}>
     */
    protected function optionTranslations(array $option): array
    {
        $translations = [];

        foreach ($option['translations'] ?? [] as $locale => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $values = array_map(fn ($value) => trim((string) $value), array_values($row['values'] ?? []));

            if ($name !== '' || array_filter($values, fn (string $value) => $value !== '') !== []) {
                $translations[$locale] = ['name' => $name, 'values' => $values];
            }
        }

        return $translations;
    }

    /**
     * @param  array<int, array{name: string, values: list<string>}>  $options
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function syncVariants(Product $product, array $options, array $rows): void
    {
        $product->variants()->whereNotIn('id', array_filter(array_column($rows, 'id')))->delete();

        // Cleared first so two variants can swap SKUs within one save.
        $product->variants()->update(['sku' => null]);

        $existing = $product->variants()->lockForUpdate()->get()->keyBy('id');

        foreach (array_values($rows) as $position => $row) {
            $variant = $existing->get($row['id'] ?? '') ?? new Variant(['product_id' => $product->getKey()]);
            $stock = (int) $row['stock'];

            // Apply the admin's change as a difference, so units sold while the
            // form was open are not put back.
            if ($variant->exists && isset($row['original_stock'])) {
                $stock = max(0, $variant->stock + $stock - (int) $row['original_stock']);
            }

            $variant->fill([
                'options' => array_combine(array_column($options, 'name'), array_values($row['values'])),
                'sku' => $row['sku'] ?? null ?: null,
                'price' => Money::toCents($row['price']),
                'compare_at_price' => filled($row['compare_at_price'] ?? null) ? Money::toCents($row['compare_at_price']) : null,
                'stock' => $stock,
                'is_active' => (bool) ($row['is_active'] ?? false),
                'position' => $position,
            ])->save();
        }
    }
}
