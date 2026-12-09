<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::withCount(['users', 'permissions'])->orderBy('id')->get(),
        ]);
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role->load('permissions'),
            'groups' => Permission::orderBy('id')->get()->groupBy('group'),
        ]);
    }

    public function update(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        if ($role->isSuperAdmin()) {
            return back()->with('error', 'Hak akses Super Admin selalu penuh dan tidak dapat diubah.');
        }

        $validated = $request->validate([
            'permissions' => ['array'],
            'permissions.*' => ['integer', Rule::exists('permissions', 'id')],
        ]);

        $newIds = array_map('intval', $validated['permissions'] ?? []);

        DB::transaction(function () use ($role, $newIds, $audit) {
            $before = $role->permissions()->pluck('name')->sort()->values()->all();
            $role->permissions()->sync($newIds);
            $after = $role->permissions()->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                $audit->log('role.permissions_updated', $role,
                    ['permissions' => $before], ['permissions' => $after],
                    "Hak akses peran {$role->display_name} diubah");
            }
        });

        return redirect()->route('admin.roles.index')->with('success', "Hak akses {$role->display_name} disimpan.");
    }
}
