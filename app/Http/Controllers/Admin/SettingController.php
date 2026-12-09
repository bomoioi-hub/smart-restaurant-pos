<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingService;
use App\Support\SettingCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(SettingService $settings): View
    {
        return view('admin.settings.edit', [
            'groups' => collect(SettingCatalog::definitions())->groupBy('group', preserveKeys: true),
            'values' => $settings->all(),
            'logo' => $settings->get('business_logo'),
        ]);
    }

    public function update(Request $request, SettingService $settings): RedirectResponse
    {
        $definitions = SettingCatalog::definitions();

        // Checkbox yang tidak dicentang tidak terkirim; anggap false.
        foreach ($definitions as $key => $def) {
            if ($def['type'] === 'boolean') {
                $request->merge([$key => $request->boolean($key)]);
            }
        }

        $validated = $request->validate(
            collect($definitions)->map(fn ($d) => $d['rules'])->all(),
            [],
            collect($definitions)->map(fn ($d) => mb_strtolower($d['label']))->all(),
        );

        $changed = $settings->update($validated, $request->user()->id);

        // Logo usaha untuk struk/invoice: unggahan tervalidasi, disimpan dengan nama acak.
        $request->validate(['logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:max_width=2000,max_height=2000']], [], ['logo' => 'logo']);
        if ($request->hasFile('logo')) {
            $old = $settings->get('business_logo');
            $settings->setRaw('business_logo', $request->file('logo')->store('branding', 'public'), 'Logo usaha', $request->user()->id);
            if ($old) {
                Storage::disk('public')->delete($old);
            }
            $changed['business_logo'] = true;
        } elseif ($request->boolean('remove_logo') && ($old = $settings->get('business_logo'))) {
            $settings->setRaw('business_logo', null, 'Logo usaha', $request->user()->id);
            Storage::disk('public')->delete($old);
            $changed['business_logo'] = true;
        }

        return redirect()->route('admin.settings.edit')->with('success',
            $changed === [] ? 'Tidak ada perubahan.' : count($changed).' pengaturan disimpan.');
    }
}
