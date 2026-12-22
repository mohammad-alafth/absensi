<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seed izin hak akses Kalender Hari Libur untuk role admin.
 *
 * Mengikuti pola migrasi P2.1 (permission registry + role mapping) namun
 * hanya untuk role admin, karena fitur Kalender Hari Libur eksklusif admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'holiday_calendar.view',
            'holiday_calendar.create',
            'holiday_calendar.update',
            'holiday_calendar.delete',
        ];

        DB::transaction(function () use ($permissions): void {
            $adminId = DB::table('users')->where('role', 'admin')->value('id');
            $changed = 0;

            foreach ($permissions as $permissionKey) {
                $permission = DB::table('permission_registry')
                    ->join('permission_modules', 'permission_modules.id', '=', 'permission_registry.module_id')
                    ->where('permission_registry.key', $permissionKey)
                    ->where('permission_registry.is_active', true)
                    ->where('permission_modules.is_active', true)
                    ->select('permission_registry.id')
                    ->first();

                if ($permission === null) {
                    continue;
                }

                $exists = DB::table('role_permissions')
                    ->where('role_key', 'admin')
                    ->where('permission_id', $permission->id)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('role_permissions')->insert([
                    'role_key' => 'admin',
                    'permission_id' => $permission->id,
                    'granted' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('permission_change_logs')->insert([
                    'actor_id' => $adminId,
                    'target_role_key' => 'admin',
                    'permission_id' => $permission->id,
                    'before_granted' => null,
                    'after_granted' => true,
                    'correlation_id' => 'holiday-calendar-seed',
                    'reason' => 'Seed hak akses Kalender Hari Libur untuk role admin.',
                    'created_at' => now(),
                ]);

                $changed++;
            }

            if ($changed > 0) {
                DB::table('permission_state_versions')
                    ->where('state_key', 'permission')
                    ->increment('version');
            }
        });
    }

    public function down(): void
    {
        // Sengaja tidak di-rollback: data akses historis tidak boleh dihapus.
    }
};
