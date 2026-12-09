<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingService;
use App\Support\SettingCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(SettingService $settings): View
    {
        return view('admin.settings.edit', [
            'groups' => collect(SettingCatalog::definitions())->groupBy('group', preserveKeys: true),
            'values' => $settings->all(),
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

        return redirect()->route('admin.settings.edit')->with('success',
            $changed === [] ? 'Tidak ada perubahan.' : count($changed).' pengaturan disimpan.');
    }
}
