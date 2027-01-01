<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Supplier portal role and permissions for Manufacturer Reorder Desk.
 *
 * Data only. Owner receives management permissions. The dedicated
 * reorder-desk role receives desk operation permissions only.
 */
return new class extends Migration
{
    /**
     * @var list<array{module: string, group: string, name: string, slug: string, uuid: string, grant_to_owner: bool, grant_to_desk: bool}>
     */
    private array $permissions = [
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'View Reorder Desk Users',
            'slug' => 'reorder-desk-users.view',
            'uuid' => 'RDSKUSRVA1',
            'grant_to_owner' => true,
            'grant_to_desk' => false,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'Create Reorder Desk Users',
            'slug' => 'reorder-desk-users.create',
            'uuid' => 'RDSKUSRCR1',
            'grant_to_owner' => true,
            'grant_to_desk' => false,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'Update Reorder Desk Users',
            'slug' => 'reorder-desk-users.update',
            'uuid' => 'RDSKUSRUP1',
            'grant_to_owner' => true,
            'grant_to_desk' => false,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'Activate Reorder Desk Users',
            'slug' => 'reorder-desk-users.activate',
            'uuid' => 'RDSKUSRAA1',
            'grant_to_owner' => true,
            'grant_to_desk' => false,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'Deactivate Reorder Desk Users',
            'slug' => 'reorder-desk-users.deactivate',
            'uuid' => 'RDSKUSRDA1',
            'grant_to_owner' => true,
            'grant_to_desk' => false,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'View Manufacturer Reorder Desk',
            'slug' => 'reorder-desk.view',
            'uuid' => 'RDSKVIEW01',
            'grant_to_owner' => false,
            'grant_to_desk' => true,
        ],
        [
            'module' => 'Reorder Desk',
            'group' => 'Manufacturer Reorder Desk',
            'name' => 'Create Manufacturer Reorder Desk Orders',
            'slug' => 'reorder-desk.create',
            'uuid' => 'RDSKCREAT1',
            'grant_to_owner' => false,
            'grant_to_desk' => true,
        ],
    ];

    public function up(): void
    {
        $portalId = DB::table('portals')->where('code', 'SUPPLIER')->value('id');

        if (! $portalId) {
            return;
        }

        $now = now();
        $this->ensureDeskRole((int) $portalId, $now);

        $ownerRoleId = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'owner')
            ->whereNull('deleted_at')
            ->value('id');

        $deskRoleId = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'reorder-desk')
            ->whereNull('deleted_at')
            ->value('id');

        $maxSort = (int) DB::table('permissions')
            ->where('portal_id', $portalId)
            ->max('sort_order');

        foreach ($this->permissions as $permission) {
            $existingId = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->where('slug', $permission['slug'])
                ->value('id');

            if ($existingId) {
                $permissionId = (int) $existingId;
            } else {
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

                $permissionId = (int) DB::table('permissions')->insertGetId([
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

            if ($permission['grant_to_owner'] && $ownerRoleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $ownerRoleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($permission['grant_to_desk'] && $deskRoleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $deskRoleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $portalId = DB::table('portals')->where('code', 'SUPPLIER')->value('id');

        if (! $portalId) {
            return;
        }

        $slugs = array_column($this->permissions, 'slug');
        $permissionIds = DB::table('permissions')
            ->where('portal_id', $portalId)
            ->whereIn('slug', $slugs)
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('user_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'reorder-desk')
            ->delete();
    }

    private function ensureDeskRole(int $portalId, mixed $now): void
    {
        $exists = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'reorder-desk')
            ->whereNull('deleted_at')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('roles')->insert([
            'uuid' => strtoupper(Str::random(10)),
            'portal_id' => $portalId,
            'company_id' => null,
            'name' => 'Reorder Desk',
            'slug' => 'reorder-desk',
            'description' => 'Restricted Manufacturer Reorder Desk operator for a supplier company.',
            'is_system' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
