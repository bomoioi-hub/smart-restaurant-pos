<?php

namespace App\Http\Requests\Inventory;

use App\Models\Ingredient;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IngredientRequest extends FormRequest
{
    private const QTY = ['numeric', 'min:0', 'max:99999999999', 'decimal:0,4'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('ingredients.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'is_active' => $this->boolean('is_active'),
            'opening_price' => $this->filled('opening_price') ? preg_replace('/[^0-9]/', '', (string) $this->input('opening_price')) : null,
        ]);
    }

    public function rules(): array
    {
        /** @var Ingredient|null $ingredient */
        $ingredient = $this->route('ingredient');
        $creating = $ingredient === null;

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('ingredients', 'code')->ignore($ingredient?->id)],
            'name' => ['required', 'string', 'max:150'],
            'ingredient_category_id' => ['nullable', 'integer', Rule::exists('ingredient_categories', 'id')],
            // Satuan dasar hanya bisa ditetapkan saat dibuat: mengubahnya akan merusak arti ledger.
            'base_unit_id' => $creating
                ? ['required', 'integer', Rule::exists('ingredient_units', 'id')->where('is_base', true)]
                : ['prohibited'],
            'default_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'min_stock' => ['required', ...self::QTY],
            'max_stock' => ['nullable', ...self::QTY],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['boolean'],
            'opening_quantity' => $creating ? ['nullable', 'numeric', 'gt:0', 'max:99999999999', 'decimal:0,4'] : ['prohibited'],
            'opening_unit_id' => $creating ? ['required_with:opening_quantity', 'nullable', 'integer', Rule::exists('ingredient_units', 'id')] : ['prohibited'],
            'opening_price' => $creating ? ['required_with:opening_quantity', 'nullable', 'integer', 'min:0', 'max:1000000000'] : ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'kode', 'name' => 'nama bahan', 'ingredient_category_id' => 'kategori',
            'base_unit_id' => 'satuan dasar', 'default_supplier_id' => 'supplier', 'min_stock' => 'stok minimum',
            'max_stock' => 'stok maksimum', 'lead_time_days' => 'lead time', 'opening_quantity' => 'jumlah stok awal',
            'opening_unit_id' => 'satuan stok awal', 'opening_price' => 'harga per satuan',
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Kode hanya boleh huruf, angka, titik, garis bawah, dan tanda hubung.',
            'base_unit_id.prohibited' => 'Satuan dasar tidak dapat diubah setelah bahan dibuat.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($this->filled('max_stock') && is_numeric($this->input('max_stock')) && is_numeric($this->input('min_stock'))
                && BigDecimal::of((string) $this->input('max_stock'))->isLessThan((string) $this->input('min_stock'))) {
                $v->errors()->add('max_stock', 'Stok maksimum tidak boleh lebih kecil dari stok minimum.');
            }
        }];
    }
}
