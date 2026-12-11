<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin permission for reviewing monthly-target fine receipts.
 * Financial settings updates reuse settings.financial.update.
 * Manual reactivation continues to use resellers.approve.
 */
return new class extends Migration
{
    private const SLUG = 'resellers.monthly_target_fine.review';

    public function up(): void
    {
        $portalId = DB::table('portals')->where('code', 'ADMIN')->value('id');

        if (! $portalId) {
            return;
        }

        $now = now();
        $existingId = DB::table('permissions')
            ->where('portal_id', $portalId)
            ->where('slug', self::SLUG)
            ->whereNull('deleted_at')
            ->value('id');

        if ($existingId) {
            $permissionId = (int) $existingId;
        } else {
            $maxSort = (int) DB::table('permissions')
                ->where('portal_id', $portalId)
                ->max('sort_order');

            $permissionId = (int) DB::table('permissions')->insertGetId([
                'uuid' => strtoupper(Str::random(10)),
                'portal_id' => $portalId,
                'module' => 'Users',
                'group' => 'Resellers',
                'name' => 'Review Monthly Target Fine Receipts',
                'slug' => self::SLUG,
                'description' => null,
                'sort_order' => $maxSort + 10,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $superAdminRoleId = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'super-admin')
            ->whereNull('deleted_at')
            ->value('id');

        if ($superAdminRoleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $superAdminRoleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $portalId = DB::table('portals')->where('code', 'ADMIN')->value('id');

        if (! $portalId) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('portal_id', $portalId)
            ->where('slug', self::SLUG)
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
};
