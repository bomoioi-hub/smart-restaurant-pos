<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIN otorisasi (hash) untuk persetujuan diskon/void/refund di layar kasir,
 * dan permission baru discounts.approve. Keputusan bisnis: SEMUA diskon wajib
 * disetujui pemegang discounts.approve (bawaan: Owner, Manager, Super Admin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pin_hash')->nullable()->after('password');
            $table->timestamp('pin_set_at')->nullable()->after('pin_hash');
        });

        $now = now();
        if (! DB::table('permissions')->where('name', 'discounts.approve')->exists()) {
            $id = DB::table('permissions')->insertGetId([
                'name' => 'discounts.approve', 'display_name' => 'Menyetujui diskon', 'group' => 'Penjualan',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $roleIds = DB::table('roles')->whereIn('name', ['owner', 'manager', 'super_admin'])->pluck('id');
            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
        DB::table('permissions')->where('name', 'orders.discount')->update(['display_name' => 'Mengajukan diskon']);
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'discounts.approve')->value('id');
        if ($id) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pin_hash', 'pin_set_at']);
        });
    }
};
