<?php

namespace App\Http\Controllers\Menu;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductAvailabilitySchedule;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Varian, topping/modifier, dan jadwal ketersediaan sebuah menu. */
class ProductOptionController extends Controller
{
    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $data = $this->variantData($request, $product);
        DB::transaction(function () use ($product, $data) {
            if ($data['is_default']) {
                $product->variants()->update(['is_default' => false]);
            }
            $product->variants()->create($data);
        });

        return $this->back($product, 'variants', "Varian {$data['name']} ditambahkan.");
    }

    public function updateVariant(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);
        $data = $this->variantData($request, $product, $variant);
        DB::transaction(function () use ($product, $variant, $data) {
            if ($data['is_default']) {
                $product->variants()->whereKeyNot($variant->id)->update(['is_default' => false]);
            }
            $variant->update($data);
        });

        return $this->back($product, 'variants', "Varian {$variant->name} diperbarui.");
    }

    public function destroyVariant(Product $product, ProductVariant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);
        $variant->delete();

        return $this->back($product, 'variants', "Varian {$variant->name} dihapus.");
    }

    public function storeModifier(Request $request, Product $product): RedirectResponse
    {
        $data = $this->modifierData($request, $product);
        $product->modifiers()->create($data);

        return $this->back($product, 'modifiers', ProductModifier::TYPES[$data['type']]." {$data['name']} ditambahkan.");
    }

    public function updateModifier(Request $request, Product $product, ProductModifier $modifier): RedirectResponse
    {
        abort_unless($modifier->product_id === $product->id, 404);
        $modifier->update($this->modifierData($request, $product, $modifier));

        return $this->back($product, 'modifiers', "{$modifier->name} diperbarui.");
    }

    public function destroyModifier(Product $product, ProductModifier $modifier): RedirectResponse
    {
        abort_unless($modifier->product_id === $product->id, 404);
        $modifier->delete();

        return $this->back($product, 'modifiers', "{$modifier->name} dihapus.");
    }

    public function storeSchedule(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], ['end_time.after' => 'Jam selesai harus setelah jam mulai. Jadwal melewati tengah malam dibuat sebagai dua jadwal.'],
            ['days' => 'hari', 'start_time' => 'jam mulai', 'end_time' => 'jam selesai']);

        DB::transaction(function () use ($product, $data) {
            foreach (array_unique($data['days']) as $day) {
                $product->schedules()->create([
                    'day_of_week' => $day, 'start_time' => $data['start_time'].':00', 'end_time' => $data['end_time'].':00',
                ]);
            }
        });

        return $this->back($product, 'schedules', 'Jadwal ketersediaan ditambahkan.');
    }

    public function destroySchedule(Product $product, ProductAvailabilitySchedule $schedule): RedirectResponse
    {
        abort_unless($schedule->product_id === $product->id, 404);
        $schedule->delete();

        return $this->back($product, 'schedules', 'Jadwal dihapus.');
    }

    private function variantData(Request $request, Product $product, ?ProductVariant $variant = null): array
    {
        $request->merge([
            'price_adjustment' => preg_replace('/[^0-9-]/', '', (string) $request->input('price_adjustment', '0')) ?: '0',
            'is_default' => $request->boolean('is_default'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        $data = $request->validateWithBag('variant', [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('product_variants', 'name')->where('product_id', $product->id)->ignore($variant?->id)],
            'price_adjustment' => ['required', 'integer', 'min:-100000000', 'max:100000000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['name' => 'nama varian', 'price_adjustment' => 'selisih harga']);

        if ($product->price + (int) $data['price_adjustment'] < 0) {
            throw ValidationException::withMessages(['price_adjustment' => 'Harga akhir varian tidak boleh negatif.'])->errorBag('variant');
        }

        return $data + ['sort_order' => 0];
    }

    private function modifierData(Request $request, Product $product, ?ProductModifier $modifier = null): array
    {
        $request->merge([
            'price' => preg_replace('/[^0-9]/', '', (string) $request->input('price', '0')) ?: '0',
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return $request->validateWithBag('modifier', [
            'type' => ['required', Rule::in(array_keys(ProductModifier::TYPES))],
            'name' => ['required', 'string', 'max:100',
                Rule::unique('product_modifiers', 'name')->where('product_id', $product->id)
                    ->where('type', $request->input('type'))->ignore($modifier?->id)],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['type' => 'jenis', 'name' => 'nama', 'price' => 'harga']) + ['sort_order' => 0];
    }

    private function back(Product $product, string $anchor, string $message): RedirectResponse
    {
        return redirect()->to(route('menu.products.edit', $product).'#'.$anchor)->with('success', $message);
    }
}
