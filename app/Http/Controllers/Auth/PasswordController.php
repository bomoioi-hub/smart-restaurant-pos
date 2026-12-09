<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('auth.change-password');
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ], [], [
            'current_password' => 'password saat ini',
            'password' => 'password baru',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->saveQuietly();

        $audit->log('password.changed', $user, [], [], 'Pengguna mengganti password sendiri');

        // Ganti identitas session setelah perubahan kredensial.
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'Password berhasil diganti.');
    }

    /** PIN 4–8 digit untuk menyetujui diskon/void/refund di perangkat kasir. Disimpan sebagai hash. */
    public function updatePin(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validateWithBag('pin', [
            'current_password' => ['required', 'current_password'],
            'pin' => ['required', 'digits_between:4,8', 'confirmed', 'not_in:0000,1234,12345,123456,1111,000000,111111'],
        ], ['pin.not_in' => 'PIN terlalu mudah ditebak.'], ['current_password' => 'password saat ini', 'pin' => 'PIN']);

        $user = $request->user();
        $user->forceFill(['pin_hash' => Hash::make($validated['pin']), 'pin_set_at' => now()])->saveQuietly();
        $audit->log('pin.changed', $user, [], [], 'Pengguna mengatur PIN otorisasi');

        return redirect()->route('password.change')->with('success', 'PIN otorisasi disimpan.');
    }
}
