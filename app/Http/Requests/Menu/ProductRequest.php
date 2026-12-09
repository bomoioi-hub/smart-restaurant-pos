<?php

namespace App\Http\Requests\Menu;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('menu.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => strtoupper(trim((string) $this->input('sku'))),
            'barcode' => $this->filled('barcode') ? trim((string) $this->input('barcode')) : null,
            // "25.000" atau "25000" → 25000 (Rupiah utuh)
            'price' => preg_replace('/[^0-9]/', '', (string) $this->input('price')),
            'is_available' => $this->boolean('is_available'),
            'remove_photo' => $this->boolean('remove_photo'),
        ]);
    }

    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'sku' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('products', 'sku')->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'is_available' => ['boolean'],
            // Unggahan aman: hanya gambar raster umum, maks 2 MB, dimensi wajar.
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'remove_photo' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['category_id' => 'kategori', 'name' => 'nama menu', 'price' => 'harga jual', 'photo' => 'foto'];
    }

    public function messages(): array
    {
        return [
            'sku.regex' => 'SKU hanya boleh huruf, angka, titik, garis bawah, dan tanda hubung.',
            'barcode.regex' => 'Barcode hanya boleh huruf, angka, dan tanda hubung.',
        ];
    }
}
