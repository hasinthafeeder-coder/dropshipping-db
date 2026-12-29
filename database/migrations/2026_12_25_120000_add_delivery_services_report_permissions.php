<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registers the admin Report & Analytics permissions already referenced by
 * AdminMenu and the admin employee permission allowlist.
 *
 * Data only. No role is granted these permissions: SUPER_ADMIN bypasses
 * permission checks, and other admins must be granted access explicitly.
 *
 * Rows are inserted with fixed uuid markers so down() removes only rows this
 * migration created. Existing rows (active or soft-deleted) are left untouched.
 */
return new class extends Migration
{
    /**
     * @var list<array{module: string, group: string, name: string, slug: string, uuid: string}>
     */
    private array $permissions = [
        [
            'module' => 'Reports',
            'group' => 'Report & Analytics',
            'name' => 'View Reports',
            'slug' => 'reports.view',
            'uuid' => 'RPTVIEW0A1',
        ],
        [
            'module' => 'Reports',
            'group' => 'Report & Analytics',
            'name' => 'View Delivery Services Report',
            'slug' => 'reports.delivery-services',
            'uuid' => 'RPTDLVSV0A',
        ],
    ];

    public function up(): void
    {
        $portalId = DB::table('portals')->where('code', 'ADMIN')->value('id');

        if (! $portalId) {
            return;
        }

        $now = now();
        $maxSort = (int) DB::table('permissions')
            ->where('portal_id', $portalId)
            ->max('sort_order');

        foreach ($this->permissions as $permission) {
            // The unique key (portal_id, slug) also covers soft-deleted rows.
            $exists = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->where('slug', $permission['slug'])
                ->exists();

            if ($exists) {
                continue;
            }

            $uuidTaken = DB::table('permissions')
                ->where('uuid', $permission['uuid'])
                ->exists();

            if ($uuidTaken) {
                throw new RuntimeException(
                    'Permission uuid '.$permission['uuid'].' is already used by another permission. '
                    .'Refusing to register '.$permission['slug'].'.'
                );
            }

            $maxSort += 10;

            DB::table('permissions')->insert([
                'uuid' => $permission['uuid'],
                'portal_id' => $portalId,
                'module' => $permission['module'],
                'group' => $permission['group'],
                'name' => $permission['name'],
                'slug' => $permission['slug'],
                'description' => null,
                'sort_order' => $maxSort,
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

        foreach ($this->permissions as $permission) {
            $permissionId = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->where('slug', $permission['slug'])
                ->where('uuid', $permission['uuid'])
                ->value('id');

            if (! $permissionId) {
                continue;
            }

            DB::table('role_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('user_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
