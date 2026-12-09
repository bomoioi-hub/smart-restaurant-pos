<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $users = User::query()
            ->with('role')
            ->when($filters['q'] ?? null, function ($query, $q) {
                $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                    ->orWhere('username', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%"));
            })
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role_id', $role))
            ->when($filters['status'] ?? null, fn ($query, $s) => $query->where('is_active', $s === 'active'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('id')->get(),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.users.form', [
            'user' => new User(['is_active' => true, 'must_change_password' => true]),
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = User::create($request->safe()->except('password_confirmation'));

        return redirect()->route('admin.users.index')->with('success', "Pengguna {$user->name} berhasil dibuat.");
    }

    public function edit(Request $request, User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->safe()->except('password_confirmation');
        if (empty($data['password'])) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data) {
            $this->guardLastSuperAdmin($user, $data);
            $user->update($data);
        });

        return redirect()->route('admin.users.index')->with('success', "Pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }
        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            abort(403);
        }

        DB::transaction(function () use ($user) {
            $this->guardLastSuperAdmin($user, ['is_active' => false]);
            // Soft delete: riwayat transaksi dan audit tetap merujuk akun ini.
            $user->forceFill(['is_active' => false])->save();
            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('success', "Pengguna {$user->name} dihapus (nonaktif permanen).");
    }

    /**
     * Sistem harus selalu memiliki minimal satu Super Admin aktif.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardLastSuperAdmin(User $user, array $data): void
    {
        if (! $user->isSuperAdmin()) {
            return;
        }

        $losesSuperAdmin = (isset($data['is_active']) && ! $data['is_active'])
            || (isset($data['role_id']) && (int) $data['role_id'] !== $user->role_id);

        if (! $losesSuperAdmin) {
            return;
        }

        $remaining = User::query()
            ->whereKeyNot($user->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', PermissionCatalog::SUPER_ADMIN))
            ->lockForUpdate()
            ->count();

        if ($remaining === 0) {
            abort(redirect()->back()->withInput()->with('error', 'Minimal harus ada satu Super Admin aktif.'));
        }
    }

    private function assignableRoles(User $actor)
    {
        return Role::query()
            ->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('name', '!=', PermissionCatalog::SUPER_ADMIN))
            ->orderBy('id')
            ->get();
    }
}
